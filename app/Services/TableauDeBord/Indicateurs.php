<?php

namespace App\Services\TableauDeBord;

use App\Enums\StatutConge;
use App\Enums\StatutFichePaie;
use App\Enums\StatutJustificatif;
use App\Enums\TypeConge;
use App\Models\Antenne;
use App\Models\Conge;
use App\Models\Contrat;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\FichePaie;
use App\Models\JustificatifAbsence;
use App\Models\User;
use App\Services\CalculJoursOuvres;
use App\Services\Pointages\CouvertureImports;
use App\Services\Pointages\RapportPresence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Les chiffres du tableau de bord de ceux qui tiennent le service (DG, personnel, paie) : ce qu'il y a à
 * faire, la présence de la dernière semaine importée et les variables de paie du mois écoulé. Chaque
 * indicateur suit les droits du compte, jamais son identité : la file de travail est celle du profil.
 */
class Indicateurs
{
    /** Un contrat qui se termine dans ce délai, sans suivant, est signalé. */
    public const JOURS_AVANT_FIN_DE_CONTRAT = 30;

    /** Noms cités dans le détail d'une tâche avant de renvoyer à l'écran concerné. */
    private const NOMS_CITES = 3;

    /** Semaines de la tendance de présence, la dernière finissant au dernier jour importé. */
    public const SEMAINES_DE_TENDANCE = 8;

    /** Taux de présence (en %) à partir duquel la semaine est bonne, puis simplement acceptable. */
    public const SEUIL_PRESENCE_BON = 95.0;

    public const SEUIL_PRESENCE_ALERTE = 90.0;

    /** Lignes du graphique d'effectif : au-delà, les plus petits groupes sont réunis. */
    public const UNITES_AFFICHEES = 10;

    /** Mois de l'historique de masse salariale, le mois en cours compris. */
    public const MOIS_DE_MASSE_SALARIALE = 6;

    public function __construct(
        private readonly RapportPresence $rapportPresence,
        private readonly CouvertureImports $couvertureImports,
        private readonly CalculJoursOuvres $calculJoursOuvres,
    ) {}

    /**
     * Ce qu'il y a à faire pour ce compte : une ligne par sujet, seulement s'il y a quelque chose à traiter.
     *
     * @return list<array{cle: string, libelle: string, nombre: int, detail: ?string, route: string}>
     */
    public function fileDeTravail(User $utilisateur): array
    {
        $taches = [];

        $ajouter = function (string $cle, string $libelle, int $nombre, string $route, ?string $detail = null) use (&$taches): void {
            if ($nombre > 0) {
                $taches[] = compact('cle', 'libelle', 'nombre', 'detail', 'route');
            }
        };

        if ($utilisateur->peutEtablirAttestationConge()) {
            $enCours = Conge::query()->enCours()->whereIn('employe_id', $utilisateur->employesSupervises()->select('id'));

            $ajouter('attestations_a_signer', 'Attestations de congé à faire signer', (clone $enCours)->whereNotNull('numero_attestation')->count(), 'conges.personnel');
            $ajouter('attestations_a_etablir', "Demandes de congé dont l'attestation reste à établir", (clone $enCours)->whereNull('numero_attestation')->count(), 'conges.personnel');
        }

        if ($utilisateur->peutGererLesJustificatifs()) {
            $ajouter(
                'justificatifs',
                "Justificatifs d'absence à décider",
                JustificatifAbsence::query()
                    ->where('statut', StatutJustificatif::EnAttente)
                    ->whereIn('employe_id', $utilisateur->employesSupervises()->select('id'))
                    ->count(),
                'presence.justificatifs',
            );
        }

        if ($utilisateur->peutValiderPaie()) {
            $ajouter('fiches_a_valider', 'Fiches de paie à valider', FichePaie::query()->where('statut', StatutFichePaie::Brouillon)->count(), 'paie.generation');
        }

        if ($utilisateur->peutConsulterContrats()) {
            $contrats = $this->contratsQuiSeTerminent($utilisateur);

            $ajouter(
                'contrats',
                sprintf('Contrats qui se terminent sous %d jours', self::JOURS_AVANT_FIN_DE_CONTRAT),
                $contrats->count(),
                'contrats.index',
                $this->citer($contrats->map(fn (Contrat $contrat) => sprintf('%s (%s)', $contrat->employe->nomComplet(), $contrat->date_fin->format('d/m/Y')))),
            );
        }

        if ($utilisateur->peutConsulterPaie() || $utilisateur->peutConsulterContrats()) {
            $sansContrat = $this->employesActifs($utilisateur)->whereDoesntHave('contrats', fn (Builder $q) => $this->contratEnVigueur($q))->get();

            $ajouter(
                'sans_contrat',
                'Employés sans contrat actif',
                $sansContrat->count(),
                'employes.index',
                'aucune fiche de paie possible pour eux · '.$this->citer($sansContrat->map(fn (Employe $employe) => $employe->nomComplet())),
            );
        }

        if ($utilisateur->peutModifierEmploye()) {
            $incompletes = $this->employesActifs($utilisateur)
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $sansMatricule) => $sansMatricule
                        ->where('dispense_pointage', false)
                        ->where(fn (Builder $vide) => $vide->whereNull('matricule_pointeuse')->orWhere('matricule_pointeuse', '')))
                    ->orWhereNull('date_embauche')
                    ->orWhereNull('departement_id')
                    ->orWhereNull('antenne_id'))
                ->get();

            $manques = array_filter([
                'sans matricule pointeuse' => $incompletes->filter(fn (Employe $e) => ! $e->dispense_pointage && blank($e->matricule_pointeuse))->count(),
                "sans date d'embauche" => $incompletes->filter(fn (Employe $e) => $e->date_embauche === null)->count(),
                'sans unité' => $incompletes->filter(fn (Employe $e) => $e->departement_id === null)->count(),
                'sans antenne' => $incompletes->filter(fn (Employe $e) => $e->antenne_id === null)->count(),
            ]);

            $ajouter(
                'fiches_incompletes',
                'Fiches employé à compléter',
                $incompletes->count(),
                'employes.index',
                implode(' · ', array_map(fn (string $manque, int $nombre) => "{$nombre} {$manque}", array_keys($manques), $manques)),
            );
        }

        return $taches;
    }

    /**
     * Présence de la semaine qui finit au dernier jour importé : l'import est hebdomadaire, « aujourd'hui »
     * n'aurait pas de sens. Sans import, rien à calculer.
     *
     * @return array{dernierJour: ?CarbonImmutable, debut: ?CarbonImmutable, taux: ?float, retards: int, absences: int, effectif: int}
     */
    public function presenceDeLaSemaine(User $utilisateur): array
    {
        $dernierJour = $this->couvertureImports->dernierJourImporte();

        if ($dernierJour === null) {
            return ['dernierJour' => null, 'debut' => null, 'taux' => null, 'retards' => 0, 'absences' => 0, 'effectif' => 0];
        }

        $debut = $dernierJour->subDays(6);
        $synthese = $this->rapportPresence->consulter($utilisateur, $debut, $dernierJour)['synthese'];

        return [
            'dernierJour' => $dernierJour,
            'debut' => $debut,
            'taux' => $synthese['taux_presence'],
            'retards' => $synthese['retards'],
            'absences' => $synthese['absences'],
            'effectif' => $synthese['employes'],
        ];
    }

    /**
     * Le taux de présence de chacune des dernières semaines, de la plus ancienne à la plus récente, en
     * une seule lecture du rapport. Une semaine où la pointeuse n'a rien importé n'a pas de taux : ce
     * serait faux d'en conclure que personne n'est venu.
     *
     * @return list<array{debut: CarbonImmutable, fin: CarbonImmutable, taux: ?float, retards: int, absences: int}>
     */
    public function tendanceDePresence(User $utilisateur): array
    {
        $dernierJour = $this->couvertureImports->dernierJourImporte();

        if ($dernierJour === null) {
            return [];
        }

        $debut = $dernierJour->subDays(self::SEMAINES_DE_TENDANCE * 7 - 1);
        $lignes = $this->rapportPresence->consulter($utilisateur, $debut, $dernierJour)['lignes'];
        $semaines = [];

        for ($rang = 0; $rang < self::SEMAINES_DE_TENDANCE; $rang++) {
            $debutSemaine = $debut->addDays($rang * 7);
            $finSemaine = $debutSemaine->addDays(6);

            $synthese = $this->rapportPresence->synthese(array_map(
                fn (array $ligne) => ['totaux' => $this->rapportPresence->totauxDesJours(array_filter(
                    $ligne['jours'],
                    fn (string $jour) => $jour >= $debutSemaine->toDateString() && $jour <= $finSemaine->toDateString(),
                    ARRAY_FILTER_USE_KEY,
                ))],
                $lignes,
            ));

            $semaines[] = [
                'debut' => $debutSemaine,
                'fin' => $finSemaine,
                'taux' => $synthese['taux_presence'],
                'retards' => $synthese['retards'],
                'absences' => $synthese['absences'],
            ];
        }

        return $semaines;
    }

    /**
     * Comment lire un taux de présence : bon, à surveiller ou préoccupant. Null quand il n'y a pas de taux.
     *
     * @return 'succes'|'attention'|'danger'|null
     */
    public function niveauDePresence(?float $taux): ?string
    {
        return match (true) {
            $taux === null => null,
            $taux >= self::SEUIL_PRESENCE_BON => 'succes',
            $taux >= self::SEUIL_PRESENCE_ALERTE => 'attention',
            default => 'danger',
        };
    }

    /**
     * Les employés actifs du périmètre par unité, de la plus grande à la plus petite. Un service compte dans
     * la direction placée sous la Direction générale (l'unité du premier niveau) : des dizaines de petits
     * services ne feraient pas un graphique lisible. Au-delà de UNITES_AFFICHEES lignes, les plus petits
     * groupes sont réunis sous « Autres unités ».
     *
     * @return list<array{id: ?int, nom: string, effectif: int}>
     */
    public function effectifParUnite(User $utilisateur): array
    {
        if (! $utilisateur->peutConsulterPersonnel()) {
            return [];
        }

        $parents = Departement::query()->pluck('parent_departement_id', 'id');
        $noms = Departement::query()->pluck('nom', 'id');

        $groupes = [];

        $utilisateur->employesSupervises()
            ->where('actif', true)
            ->selectRaw('departement_id, count(*) as effectif')
            ->groupBy('departement_id')
            ->pluck('effectif', 'departement_id')
            ->each(function ($effectif, $departementId) use ($parents, $noms, &$groupes): void {
                $direction = $departementId === '' ? null : $this->directionDeRattachement((int) $departementId, $parents);

                $groupes[$direction ?? 0] ??= ['id' => $direction, 'nom' => $direction === null ? 'Sans unité' : $noms->get($direction, 'Sans unité'), 'effectif' => 0];
                $groupes[$direction ?? 0]['effectif'] += (int) $effectif;
            });

        $unites = collect($groupes)
            ->sort(fn (array $a, array $b) => [$b['effectif'], $a['nom']] <=> [$a['effectif'], $b['nom']])
            ->values();

        if ($unites->count() <= self::UNITES_AFFICHEES) {
            return $unites->all();
        }

        return $unites->take(self::UNITES_AFFICHEES - 1)->push([
            'id' => null,
            'nom' => 'Autres unités',
            'effectif' => (int) $unites->skip(self::UNITES_AFFICHEES - 1)->sum('effectif'),
        ])->all();
    }

    /**
     * Les employés actifs du périmètre par antenne, de la plus grande à la plus petite, avec ceux qui n'en
     * ont pas encore sous « Sans antenne ». Une antenne sans employé actif n'a pas de ligne.
     *
     * @return list<array{id: ?int, nom: string, effectif: int}>
     */
    public function effectifParAntenne(User $utilisateur): array
    {
        if (! $utilisateur->peutConsulterPersonnel()) {
            return [];
        }

        $noms = Antenne::query()->pluck('nom', 'id');

        return $utilisateur->employesSupervises()
            ->where('actif', true)
            ->selectRaw('antenne_id, count(*) as effectif')
            ->groupBy('antenne_id')
            ->pluck('effectif', 'antenne_id')
            ->map(fn ($effectif, $antenneId) => [
                'id' => $antenneId === '' ? null : (int) $antenneId,
                'nom' => $noms->get($antenneId) ?? 'Sans antenne',
                'effectif' => (int) $effectif,
            ])
            ->sort(fn (array $a, array $b) => [$b['effectif'], $a['nom']] <=> [$a['effectif'], $b['nom']])
            ->values()
            ->all();
    }

    /**
     * L'unité du premier niveau sous la racine (la Direction générale) à laquelle se rattache cette unité ;
     * la racine elle-même pour ses propres employés.
     *
     * @param  Collection<int, ?int>  $parents  identifiant d'unité => identifiant de l'unité parente
     */
    private function directionDeRattachement(int $departementId, Collection $parents): int
    {
        // Le plafond de remontées protège d'un organigramme circulaire mal saisi.
        for ($remontees = 0; $remontees < 10; $remontees++) {
            $parent = $parents->get($departementId);

            if ($parent === null || $parents->get($parent) === null) {
                break;
            }

            $departementId = $parent;
        }

        return $departementId;
    }

    /**
     * Le brut payé chaque mois sur les derniers mois, du plus ancien au mois en cours. Un mois sans fiche a
     * un brut nul. Moins de deux mois de paie ne font pas une tendance : la liste est alors vide, comme pour
     * un compte qui ne prépare pas la paie.
     *
     * @return list<array{annee: int, mois: int, libelle: string, periode: string, brut: ?float, fiches: int, brouillons: int}>
     */
    public function masseSalariale(User $utilisateur): array
    {
        if (! $utilisateur->peutConsulterPaie()) {
            return [];
        }

        $dernier = CarbonImmutable::today()->startOfMonth();
        $premier = $dernier->subMonthsNoOverflow(self::MOIS_DE_MASSE_SALARIALE - 1);

        $fiches = FichePaie::query()
            ->selectRaw('annee, mois, sum(brut) as brut, count(*) as fiches, sum(case when statut = ? then 1 else 0 end) as brouillons', [StatutFichePaie::Brouillon->value])
            ->whereRaw('annee * 12 + mois between ? and ?', [$premier->year * 12 + $premier->month, $dernier->year * 12 + $dernier->month])
            ->groupBy('annee', 'mois')
            ->get()
            ->keyBy(fn (FichePaie $fiche) => $fiche->annee.'-'.$fiche->mois);

        $mois = [];

        for ($jour = $premier; $jour->lessThanOrEqualTo($dernier); $jour = $jour->addMonthNoOverflow()) {
            $fiche = $fiches->get($jour->year.'-'.$jour->month);

            $mois[] = [
                'annee' => $jour->year,
                'mois' => $jour->month,
                'libelle' => $jour->locale('fr')->isoFormat('MMM'),
                'periode' => FichePaie::libellePeriode($jour->year, $jour->month),
                'brut' => $fiche === null ? null : (float) $fiche->brut,
                'fiches' => (int) ($fiche->fiches ?? 0),
                'brouillons' => (int) ($fiche->brouillons ?? 0),
            ];
        }

        return count(array_filter($mois, fn (array $unMois) => $unMois['brut'] !== null)) >= 2 ? $mois : [];
    }

    /**
     * Employés en congé approuvé aujourd'hui, parmi ceux dont le compte peut consulter les dossiers.
     *
     * @return Collection<int, Conge>
     */
    public function enCongeAujourdhui(User $utilisateur): Collection
    {
        if (! $utilisateur->peutConsulterConges()) {
            return collect();
        }

        $aujourdhui = CarbonImmutable::today()->toDateString();

        return Conge::query()
            ->where('statut', StatutConge::Acte)
            ->whereDate('date_debut', '<=', $aujourdhui)
            ->whereDate('date_fin', '>=', $aujourdhui)
            ->whereIn('employe_id', $utilisateur->employesSupervises()->where('actif', true)->select('id'))
            ->with('employe')
            ->orderBy('date_fin')
            ->get();
    }

    /**
     * Les variables de paie du mois écoulé, à reporter dans le logiciel de paie : absences, retards,
     * congés sans solde et mises à pied, avec les jours où la pointeuse n'a pas été importée.
     *
     * @return array{mois: string, debut: CarbonImmutable, fin: CarbonImmutable, absences: int, absences_justifiees: int, retards: int, conges_sans_solde: int, mises_a_pied: int, employes_concernes: int, jours_sans_donnees: int}
     */
    public function variablesDuMois(User $utilisateur): array
    {
        $debut = CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth();
        $fin = $debut->endOfMonth()->startOfDay();

        $rapport = $this->rapportPresence->consulter($utilisateur, $debut, $fin);
        $synthese = $rapport['synthese'];

        return [
            'mois' => ucfirst($debut->locale('fr')->isoFormat('MMMM YYYY')),
            'debut' => $debut,
            'fin' => $fin,
            'absences' => $synthese['absences'],
            'absences_justifiees' => $synthese['absences_justifiees'],
            'retards' => $synthese['retards'],
            'conges_sans_solde' => $this->joursDeCongeSansSolde($utilisateur, $debut, $fin),
            'mises_a_pied' => $synthese['mises_a_pied'],
            'employes_concernes' => count(array_filter($rapport['lignes'], fn (array $ligne) => $ligne['totaux']['absence'] > 0)),
            'jours_sans_donnees' => count($rapport['joursSansDonnees']),
        ];
    }

    /**
     * Jours ouvrés de congé sans solde approuvé dans la période : ils se retiennent sur le salaire.
     */
    private function joursDeCongeSansSolde(User $utilisateur, CarbonImmutable $debut, CarbonImmutable $fin): int
    {
        return (int) Conge::query()
            ->where('statut', StatutConge::Acte)
            ->where('type', TypeConge::SansSolde)
            ->whereIn('employe_id', $utilisateur->employesSupervises()->select('id'))
            ->whereDate('date_debut', '<=', $fin->toDateString())
            ->whereDate('date_fin', '>=', $debut->toDateString())
            ->get()
            ->sum(fn (Conge $conge) => $this->calculJoursOuvres->entre(
                $conge->date_debut->greaterThan($debut) ? $conge->date_debut : $debut,
                $conge->date_fin->lessThan($fin) ? $conge->date_fin : $fin,
            ));
    }

    /**
     * Contrats d'employés actifs qui se terminent dans le délai, sans contrat qui leur succède.
     *
     * @return Collection<int, Contrat>
     */
    private function contratsQuiSeTerminent(User $utilisateur): Collection
    {
        $aujourdhui = CarbonImmutable::today();

        return Contrat::query()
            ->whereDate('date_fin', '>=', $aujourdhui->toDateString())
            ->whereDate('date_fin', '<=', $aujourdhui->addDays(self::JOURS_AVANT_FIN_DE_CONTRAT)->toDateString())
            ->whereIn('employe_id', $this->employesActifs($utilisateur)->select('employes.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contrats as suivants')
                ->whereColumn('suivants.employe_id', 'contrats.employe_id')
                ->whereColumn('suivants.date_debut', '>', 'contrats.date_debut'))
            ->with('employe')
            ->orderBy('date_fin')
            ->get();
    }

    /**
     * Employés actifs dont le compte peut consulter le dossier.
     *
     * @return Builder<Employe>
     */
    private function employesActifs(User $utilisateur): Builder
    {
        return $utilisateur->employesSupervises()->where('actif', true)->orderBy('prenom')->orderBy('nom');
    }

    /**
     * Contrat qui couvre aujourd'hui : commencé, et sans fin ou pas encore terminé.
     *
     * @param  Builder<Contrat>  $requete
     */
    private function contratEnVigueur(Builder $requete): Builder
    {
        $aujourdhui = CarbonImmutable::today()->toDateString();

        return $requete
            ->whereDate('date_debut', '<=', $aujourdhui)
            ->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $aujourdhui));
    }

    /**
     * Les premiers noms d'une liste, suivis de « … » s'il y en a d'autres.
     *
     * @param  Collection<int, string>  $noms
     */
    private function citer(Collection $noms): string
    {
        return $noms->take(self::NOMS_CITES)->implode(', ').($noms->count() > self::NOMS_CITES ? '…' : '');
    }
}
