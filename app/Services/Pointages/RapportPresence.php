<?php

namespace App\Services\Pointages;

use App\Enums\SourcePointage;
use App\Enums\StatutConge;
use App\Enums\StatutPresence;
use App\Models\Conge;
use App\Models\Employe;
use App\Models\EvenementEmploye;
use App\Models\JustificatifAbsence;
use App\Models\PassagePointeuse;
use App\Models\Pointage;
use App\Models\User;
use App\Services\CalculJoursOuvres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Calcule, pour chaque employé et chaque jour d'une période, un statut de
 * présence en croisant les pointages, les congés approuvés (module Congés)
 * et le calendrier (jours de weekend de config/personnel.php).
 */
class RapportPresence
{
    /** Longueur maximale de la période affichée, en jours. */
    public const JOURS_MAXIMUM = 92;

    public const FILTRE_TOUS = 'tous';

    public const FILTRE_ANOMALIES = 'anomalies';

    public function __construct(private CalculJoursOuvres $calculJoursOuvres) {}

    /**
     * Le rapport tel qu'un utilisateur le consulte : les employés actifs de son périmètre, hors dispensés de pointage,
     * restreints au département et à l'antenne choisis et à la recherche, avec la synthèse de tout ce périmètre.
     * Le filtre « anomalies » ne retire des lignes que pour l'affichage : la synthèse garde
     * tout le périmètre, pour que le taux de présence ne soit pas faussé.
     *
     * @return array{lignes: array<int, array<string, mixed>>, synthese: array<string, mixed>, joursSansDonnees: CarbonImmutable[]}
     */
    public function consulter(
        User $utilisateur,
        CarbonImmutable $debut,
        CarbonImmutable $fin,
        ?int $departementId = null,
        string $recherche = '',
        string $filtre = self::FILTRE_TOUS,
        ?int $antenneId = null,
    ): array {
        // Le département choisi est borné au périmètre de l'utilisateur, même s'il est forcé côté client.
        if ($departementId !== null && ! $utilisateur->departementsSupervises()->whereKey($departementId)->exists()) {
            $departementId = null;
        }

        $mots = preg_split('/\s+/u', trim($recherche), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $employes = $utilisateur->employesSupervises()
            ->where('actif', true)
            ->soumisAuPointage()
            ->when($departementId, fn ($q) => $q->where('departement_id', $departementId))
            ->when($antenneId, fn ($q) => $q->where('antenne_id', $antenneId))
            ->where(function ($q) use ($mots) {
                foreach ($mots as $mot) {
                    $motif = '%'.addcslashes($mot, '%_\\').'%';

                    $q->where(fn ($qq) => $qq
                        ->where('nom', 'like', $motif)
                        ->orWhere('prenom', 'like', $motif)
                        ->orWhere('matricule', 'like', $motif));
                }
            })
            ->with(['departement', 'antenne'])
            ->orderBy('prenom')
            ->orderBy('nom')
            ->get();

        $lignes = $this->generer($employes, $debut, $fin);
        $synthese = $this->synthese($lignes);

        if ($filtre === self::FILTRE_ANOMALIES) {
            $lignes = array_values(array_filter(
                $lignes,
                fn (array $ligne) => $ligne['totaux']['retard'] > 0 || $ligne['totaux']['absence'] > 0,
            ));
        }

        return [
            'lignes' => $lignes,
            'synthese' => $synthese,
            'joursSansDonnees' => $this->joursSansDonnees($debut, $fin),
        ];
    }

    /**
     * @param  Collection<int, Employe>  $employes
     * @return array<int, array{
     *     employe: Employe,
     *     jours: array<string, array{statut: StatutPresence, pointage: ?Pointage}>,
     *     totaux: array{present: int, retard: int, conge: int, mise_a_pied: int, absence: int, absence_justifiee: int}
     * }>
     */
    public function generer(Collection $employes, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $debut = $debut->startOfDay();
        $fin = $fin->startOfDay();
        $identifiants = $employes->pluck('id');

        $pointages = Pointage::query()
            ->whereIn('employe_id', $identifiants)
            ->whereDate('date', '>=', $debut->toDateString())
            ->whereDate('date', '<=', $fin->toDateString())
            ->get()
            ->keyBy(fn (Pointage $pointage) => $pointage->employe_id.'|'.$pointage->date->toDateString());

        $conges = Conge::query()
            ->whereIn('employe_id', $identifiants)
            ->where('statut', StatutConge::Acte)
            ->whereDate('date_debut', '<=', $fin->toDateString())
            ->whereDate('date_fin', '>=', $debut->toDateString())
            ->get()
            ->groupBy('employe_id');

        // Une mise à pied suspend le travail : ce n'est ni une présence ni une absence.
        $misesAPied = EvenementEmploye::query()
            ->misesAPied()
            ->whereIn('employe_id', $identifiants)
            ->whereDate('date_debut', '<=', $fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $debut->toDateString()))
            ->get()
            ->groupBy('employe_id');

        // Une absence justifiée acceptée change le statut de la journée.
        $justifications = JustificatifAbsence::query()
            ->acceptes()
            ->whereIn('employe_id', $identifiants)
            ->whereDate('date', '>=', $debut->toDateString())
            ->whereDate('date', '<=', $fin->toDateString())
            ->get()
            ->keyBy(fn (JustificatifAbsence $justificatif) => $justificatif->employe_id.'|'.$justificatif->date->toDateString());

        $joursAvecPointage = $this->joursAvecPointage($debut, $fin);

        $aujourdhui = CarbonImmutable::today();
        $lignes = [];

        foreach ($employes as $employe) {
            $jours = [];

            for ($jour = $debut; $jour->lessThanOrEqualTo($fin); $jour = $jour->addDay()) {
                $cle = $jour->toDateString();
                $pointage = $pointages->get($employe->id.'|'.$cle);

                $statut = $this->determinerStatut(
                    $employe,
                    $jour,
                    $pointage,
                    $conges->get($employe->id, collect()),
                    $aujourdhui,
                    $justifications->has($employe->id.'|'.$cle),
                    $misesAPied->get($employe->id, collect()),
                    ! isset($joursAvecPointage[$cle]),
                );

                $jours[$cle] = ['statut' => $statut, 'pointage' => $pointage];
            }

            $lignes[] = ['employe' => $employe, 'jours' => $jours, 'totaux' => $this->totauxDesJours($jours)];
        }

        return $lignes;
    }

    /**
     * Les jours comptabilisés d'une ligne du rapport, par statut. Les jours sans données, en cours,
     * hors période ou chômés n'y figurent pas : ils ne disent rien de la présence.
     *
     * @param  array<string, array{statut: StatutPresence}>  $jours
     * @return array{present: int, retard: int, conge: int, mise_a_pied: int, absence: int, absence_justifiee: int}
     */
    public function totauxDesJours(array $jours): array
    {
        $totaux = ['present' => 0, 'retard' => 0, 'conge' => 0, 'mise_a_pied' => 0, 'absence' => 0, 'absence_justifiee' => 0];

        foreach ($jours as $jour) {
            if ($jour['statut']->estComptabilise()) {
                $totaux[$jour['statut']->value]++;
            }
        }

        return $totaux;
    }

    /**
     * Jours ouvrés déjà passés sans aucun pointage importé de la pointeuse, dans toute l'entreprise :
     * les pointages de ces journées n'ont sans doute pas été importés, et le rapport ne peut pas conclure
     * à des absences.
     *
     * @return CarbonImmutable[]
     */
    public function joursSansDonnees(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $debut = $debut->startOfDay();
        $fin = $fin->startOfDay();
        $joursAvecPointage = $this->joursAvecPointage($debut, $fin);
        $aujourdhui = CarbonImmutable::today();
        $jours = [];

        for ($jour = $debut; $jour->lessThanOrEqualTo($fin); $jour = $jour->addDay()) {
            if ($jour->lessThan($aujourdhui) && $this->calculJoursOuvres->estOuvre($jour) && ! isset($joursAvecPointage[$jour->toDateString()])) {
                $jours[] = $jour;
            }
        }

        return $jours;
    }

    /**
     * Ce que dit le rapport d'un employé pour un jour : le statut, le pointage, le justificatif
     * déposé et le congé approuvé qui couvre ce jour.
     *
     * @return array{statut: StatutPresence, pointage: ?Pointage, justificatif: ?JustificatifAbsence, conge: ?Conge}
     */
    public function detailJour(Employe $employe, CarbonImmutable $jour): array
    {
        $jour = $jour->startOfDay();
        $cellule = $this->generer(collect([$employe]), $jour, $jour)[0]['jours'][$jour->toDateString()];

        return [
            'statut' => $cellule['statut'],
            'pointage' => $cellule['pointage'],
            'passages' => $this->passagesDuJour($employe, $jour),
            'justificatif' => JustificatifAbsence::query()
                ->where('employe_id', $employe->id)
                ->whereDate('date', $jour->toDateString())
                ->latest('id')
                ->first(),
            'conge' => Conge::query()
                ->where('employe_id', $employe->id)
                ->where('statut', StatutConge::Acte)
                ->whereDate('date_debut', '<=', $jour->toDateString())
                ->whereDate('date_fin', '>=', $jour->toDateString())
                ->first(),
        ];
    }

    /**
     * Les badgeages de la journée, dans l'ordre, pour la fenêtre de détail. Un double badgeage (deux passages à moins
     * de l'écart minimal) ne compte qu'une fois. Avec exactement quatre badgeages, ils se lisent comme une journée
     * complète : arrivée, départ en pause, retour de pause, départ ; sinon seules les heures sont données.
     *
     * @return list<array{heure: string, libelle: ?string}>
     */
    public function passagesDuJour(Employe $employe, CarbonImmutable $jour): array
    {
        $ecart = (int) config('pointeuse.synchronisation.ecart_minimal_minutes', 10);
        $retenus = [];

        $passages = PassagePointeuse::query()
            ->where('employe_id', $employe->id)
            ->whereBetween('moment', [$jour->startOfDay(), $jour->endOfDay()])
            ->orderBy('moment')
            ->get();

        foreach ($passages as $passage) {
            $precedent = $retenus === [] ? null : $retenus[array_key_last($retenus)];

            if ($precedent === null || $passage->moment->diffInMinutes($precedent, true) >= $ecart) {
                $retenus[] = $passage->moment;
            }
        }

        $libelles = count($retenus) === 4 ? ['Arrivée', 'Départ en pause', 'Retour de pause', 'Départ'] : [];

        return array_map(
            fn ($moment, int $rang) => ['heure' => $moment->format('H:i'), 'libelle' => $libelles[$rang] ?? null],
            $retenus,
            array_keys($retenus),
        );
    }

    /**
     * Synthèse d'un rapport : effectif, jours de présence rapportés aux jours attendus (présences,
     * retards, absences, ce qui exclut congés, mises à pied et jours sans données), et totaux.
     *
     * @param  array<int, array{totaux: array<string, int>}>  $lignes
     * @return array{employes: int, jours_presence: int, jours_attendus: int, retards: int, absences: int, absences_justifiees: int, conges: int, mises_a_pied: int, taux_presence: ?float}
     */
    public function synthese(array $lignes): array
    {
        $somme = fn (string $cle): int => (int) array_sum(array_map(fn (array $ligne) => $ligne['totaux'][$cle], $lignes));

        $joursPresence = $somme('present') + $somme('retard');
        $joursAttendus = $joursPresence + $somme('absence') + $somme('absence_justifiee');

        return [
            'employes' => count($lignes),
            'jours_presence' => $joursPresence,
            'jours_attendus' => $joursAttendus,
            'retards' => $somme('retard'),
            'absences' => $somme('absence'),
            'absences_justifiees' => $somme('absence_justifiee'),
            'conges' => $somme('conge'),
            'mises_a_pied' => $somme('mise_a_pied'),
            'taux_presence' => $joursAttendus > 0 ? round($joursPresence / $joursAttendus * 100, 1) : null,
        ];
    }

    /**
     * Dates de la période où la pointeuse a été importée : au moins un pointage importé, quel que
     * soit le périmètre. Un pointage saisi à la main corrige un employé, il ne prouve pas que les
     * pointages des autres ont été chargés ce jour-là.
     *
     * @return array<string, true>
     */
    private function joursAvecPointage(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        return Pointage::query()
            ->where('source', SourcePointage::Import)
            ->whereDate('date', '>=', $debut->toDateString())
            ->whereDate('date', '<=', $fin->toDateString())
            ->where(fn ($q) => $q->whereNotNull('heure_arrivee')->orWhereNotNull('heure_depart'))
            ->distinct()
            ->pluck('date')
            ->mapWithKeys(fn ($date) => [CarbonImmutable::parse($date)->toDateString() => true])
            ->all();
    }

    /**
     * Ordre des règles : pointage réel > weekend ou jour férié > mise à pied > congé approuvé > hors période
     * > en cours (jour courant sans pointage) > absence justifiée > aucune donnée (personne n'a pointé ce
     * jour-là) > absence.
     *
     * @param  Collection<int, Conge>  $congesApprouves
     */
    public function determinerStatut(
        Employe $employe,
        CarbonImmutable $jour,
        ?Pointage $pointage,
        Collection $congesApprouves,
        CarbonImmutable $aujourdhui,
        bool $absenceJustifiee = false,
        ?Collection $misesAPied = null,
        bool $jourSansDonnees = false,
    ): StatutPresence {
        $suspendu = ($misesAPied ?? collect())
            ->contains(fn (EvenementEmploye $evenement) => $evenement->couvre($jour));
        $jourOuvre = $this->calculJoursOuvres->estOuvre($jour);

        if ($pointage !== null && ($pointage->heure_arrivee !== null || $pointage->heure_depart !== null)) {
            return $jourOuvre && $pointage->estEnRetard() ? StatutPresence::Retard : StatutPresence::Present;
        }

        if (! $jourOuvre) {
            return $this->calculJoursOuvres->estFerie($jour) ? StatutPresence::Ferie : StatutPresence::Weekend;
        }

        // La mise à pied prime sur le congé et sur l'absence : l'agent est écarté du service.
        if ($suspendu) {
            return StatutPresence::MiseAPied;
        }

        $enConge = $congesApprouves->contains(
            fn (Conge $conge) => $conge->date_debut->lessThanOrEqualTo($jour) && $conge->date_fin->greaterThanOrEqualTo($jour)
        );

        if ($enConge) {
            return StatutPresence::Conge;
        }

        $avantEmbauche = $employe->date_embauche !== null && $jour->lessThan($employe->date_embauche->toImmutable()->startOfDay());

        if ($jour->greaterThan($aujourdhui) || $avantEmbauche) {
            return StatutPresence::NonApplicable;
        }

        // Jour courant sans pointage : la journée n'est pas terminée, on ne conclut pas à l'absence.
        if ($jour->equalTo($aujourdhui)) {
            return StatutPresence::EnCours;
        }

        if ($absenceJustifiee) {
            return StatutPresence::AbsenceJustifiee;
        }

        return $jourSansDonnees ? StatutPresence::AucuneDonnee : StatutPresence::Absence;
    }
}
