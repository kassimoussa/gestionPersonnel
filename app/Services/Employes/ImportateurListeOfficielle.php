<?php

namespace App\Services\Employes;

use App\Enums\TypeDepartement;
use App\Models\Antenne;
use App\Models\Conge;
use App\Models\Departement;
use App\Models\DocumentEmploye;
use App\Models\Employe;
use App\Models\EvenementEmploye;
use App\Models\JustificatifAbsence;
use App\Models\ParametresApplication;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Aligne la base sur la liste officielle des employés : toutes les anciennes fiches et tous les comptes (sauf
 * ceux des administrateurs, avec leur fiche) sont supprimés, les départements deviennent ceux de la liste, et
 * chaque agent de la liste reçoit une fiche. Une fiche existante qui correspond à un agent (même nom, nom
 * tronqué par la pointeuse ou lettre différente) transmet à sa nouvelle fiche ses matricules, sa dispense de
 * pointage et ses coordonnées : le lien avec la pointeuse n'est pas perdu.
 *
 * planifier() ne fait que lire ; appliquer() écrit, en une transaction.
 */
class ImportateurListeOfficielle
{
    /** Données d'une ancienne fiche reprises par la nouvelle quand elles sont renseignées. */
    private const DONNEES_REPRISES = [
        'matricule', 'matricule_pointeuse', 'dispense_pointage', 'sexe', 'date_naissance', 'lieu_naissance',
        'nationalite', 'situation_familiale', 'nombre_enfants', 'email', 'telephone', 'adresse',
        'contact_urgence_nom', 'contact_urgence_telephone', 'categorie', 'numero_piece_identite', 'numero_cnss',
        'banque', 'numero_compte_bancaire',
    ];

    /** Tables rattachées à une fiche et supprimées avec elle : table → libellé du compte rendu. */
    private const DONNEES_LIEES = [
        'conges' => 'congé(s)',
        'soldes_conges_annuels' => 'solde(s) de congé annuel',
        'documents_employe' => 'document(s)',
        'evenements_employe' => 'événement(s) de carrière',
        'justificatifs_absence' => 'justificatif(s) d\'absence',
        'pointages' => 'pointage(s)',
        'contrats' => 'contrat(s)',
        'attestations_travail' => 'attestation(s) de travail',
    ];

    /** Au-delà de cette longueur, un nom de la base a été coupé par la pointeuse. */
    private const LONGUEUR_NOM_TRONQUE = 20;

    public function __construct(private readonly LecteurListeOfficielle $lecteur) {}

    /**
     * @param  array<string, string>  $appariements  Matricule pointeuse → numéro de la liste, pour trancher un doute.
     *
     * @throws RuntimeException Quand le classeur n'a pas les colonnes attendues.
     */
    public function planifier(string $chemin, array $appariements = []): PlanDImportation
    {
        ['lignes' => $lignes, 'alertes' => $alertes] = $this->lecteur->lire($chemin);

        $administrateurs = User::query()->whereHas('roles', fn ($requete) => $requete->where('name', User::ROLE_ADMIN))->get();
        $fichesConservees = Employe::query()->whereIn('id', $administrateurs->pluck('employe_id')->filter())->get();
        $anciennes = Employe::query()->whereNotIn('id', $fichesConservees->modelKeys())->orderBy('id')->get();
        $comptes = User::query()->whereNotIn('id', $administrateurs->modelKeys())->orderBy('id')->get();

        $bloquants = [];
        ['reprises' => $reprises, 'ambigus' => $ambigus] = $this->rapprocher($anciennes, $lignes, $appariements, $bloquants);

        $reprisesParId = collect($reprises)->mapWithKeys(fn (array $reprise) => [$reprise['id'] => true]);
        $fichesSupprimees = $anciennes
            ->reject(fn (Employe $employe) => $reprisesParId->has($employe->id))
            ->map(fn (Employe $employe) => ['nom' => $employe->nomComplet(), 'matricule_pointeuse' => $employe->matricule_pointeuse])
            ->values()->all();

        $directeurGeneral = $this->directeurGeneral($lignes);

        if ($directeurGeneral === null) {
            $alertes[] = 'Directeur général introuvable dans la liste : à désigner depuis les paramètres.';
        }

        $unitesExistantes = Departement::query()->get()->keyBy(fn (Departement $unite) => $this->cle($unite->nom));
        $unitesDeLaListe = collect($lignes)->map(fn (LigneDeLaListe $ligne) => $ligne->departement)->unique()->keyBy(fn (string $nom) => $this->cle($nom));
        $antennesExistantes = Antenne::query()->get()->keyBy(fn (Antenne $antenne) => $this->cle($antenne->nom));

        return new PlanDImportation(
            lignes: $lignes,
            alertes: $alertes,
            reprises: array_map(fn (array $reprise) => ['ancienne' => $reprise['ancienne'], 'donnees' => $reprise['donnees']], $reprises),
            fichesAEffacer: $anciennes->modelKeys(),
            fichesSupprimees: $fichesSupprimees,
            comptesASupprimer: $comptes->modelKeys(),
            comptesSupprimes: $comptes->map(fn (User $compte) => "{$compte->name} ({$compte->email})")->all(),
            comptesConserves: $administrateurs->map(fn (User $compte) => "{$compte->name} ({$compte->email})")->all(),
            fichesConservees: $fichesConservees->map(fn (Employe $employe) => $employe->nomComplet())->all(),
            departementsACreer: $unitesDeLaListe->reject(fn (string $nom, string $cle) => $unitesExistantes->has($cle))->values()->all(),
            departementsASupprimer: $unitesExistantes->reject(fn (Departement $unite, string $cle) => $unitesDeLaListe->has($cle))->map(fn (Departement $unite) => $unite->nom)->values()->all(),
            antennesACreer: collect($lignes)->pluck('antenne')->filter()->unique()->reject(fn (string $nom) => $antennesExistantes->has($this->cle($nom)))->values()->all(),
            donneesLiees: $this->donneesLiees($anciennes->modelKeys()),
            ambigus: $ambigus,
            bloquants: [...$bloquants, ...$this->fichesDePaie($anciennes)],
            directeurGeneral: $directeurGeneral,
        );
    }

    /**
     * Réalise le plan en une transaction ; les pièces jointes des fiches supprimées sont effacées une fois
     * la transaction validée.
     *
     * @throws RuntimeException Quand le plan a encore un point à confirmer ou un obstacle.
     */
    public function appliquer(PlanDImportation $plan): void
    {
        if (! $plan->estApplicable()) {
            throw new RuntimeException("L'importation ne peut pas être appliquée tant qu'un point reste à confirmer ou qu'un obstacle subsiste.");
        }

        $pieces = DB::transaction(function () use ($plan): array {
            $pieces = $this->piecesJointes($plan->fichesAEffacer);

            User::query()->whereIn('id', $plan->comptesASupprimer)->get()->each->delete();
            Employe::query()->whereIn('id', $plan->fichesAEffacer)->delete();

            $unites = $this->alignerLesDepartements($plan);
            $antennes = $this->creerLesAntennes($plan);
            $fiches = $this->creerLesFiches($plan, $unites, $antennes);
            $this->designerLeDirecteurGeneral($plan, $fiches, $unites);

            return $pieces;
        });

        foreach ($pieces as $disque => $chemins) {
            Storage::disk($disque)->delete($chemins);
        }
    }

    /**
     * Met en regard chaque ancienne fiche et un agent de la liste : même nom d'abord, puis nom tronqué ou
     * orthographe voisine. Quand une fiche convient à deux agents, ou deux fiches à un seul, rien n'est
     * décidé : elle est signalée, sauf si elle n'a rien à transmettre.
     *
     * @param  Collection<int, Employe>  $anciennes
     * @param  list<LigneDeLaListe>  $lignes
     * @param  array<string, string>  $appariements
     * @param  list<string>  $bloquants
     * @return array{reprises: array<int, array{id: int, ancienne: string, donnees: array<string, mixed>}>, ambigus: list<array{ancienne: string, matricule_pointeuse: ?string, candidats: list<array{numero: int, nom: string}>}>}
     */
    private function rapprocher(Collection $anciennes, array $lignes, array $appariements, array &$bloquants): array
    {
        $lignesParNumero = collect($lignes)->keyBy('numero');
        /** @var array<int, Employe> $reprises Numéro de la liste → ancienne fiche. */
        $reprises = [];
        $restantes = $anciennes->keyBy('id');

        foreach ($appariements as $matricule => $numero) {
            $fiche = $restantes->first(fn (Employe $employe) => (string) $employe->matricule_pointeuse === (string) $matricule);

            if ($fiche === null || ! $lignesParNumero->has((int) $numero) || isset($reprises[(int) $numero])) {
                $bloquants[] = "--apparier={$matricule}:{$numero} : aucune fiche n'a ce matricule pointeuse, ou ce numéro n'existe pas dans la liste.";

                continue;
            }

            $reprises[(int) $numero] = $fiche;
            $restantes->forget($fiche->id);
        }

        foreach ($restantes as $fiche) {
            $cle = $this->cleSansOrdre($fiche->nomComplet());
            $ligne = $lignesParNumero->first(fn (LigneDeLaListe $ligne) => ! isset($reprises[$ligne->numero]) && $this->cleSansOrdre($ligne->nomComplet()) === $cle);

            if ($ligne !== null) {
                $reprises[$ligne->numero] = $fiche;
                $restantes->forget($fiche->id);
            }
        }

        $candidats = [];

        foreach ($restantes as $fiche) {
            $candidats[$fiche->id] = $lignesParNumero
                ->filter(fn (LigneDeLaListe $ligne) => ! isset($reprises[$ligne->numero]) && $this->nomsVoisins($fiche->nomComplet(), $ligne->nomComplet()))
                ->keys()->all();
        }

        $ambigus = [];

        foreach ($restantes as $fiche) {
            $numeros = $candidats[$fiche->id];
            $concurrentes = collect($candidats)->filter(fn (array $autres, int $id) => $id !== $fiche->id && array_intersect($autres, $numeros) !== []);

            if (count($numeros) === 1 && $concurrentes->isEmpty()) {
                $reprises[$numeros[0]] = $fiche;
            } elseif ($numeros !== [] && $this->donneesRepriseDe($fiche) !== []) {
                $ambigus[] = [
                    'ancienne' => $fiche->nomComplet(),
                    'matricule_pointeuse' => $fiche->matricule_pointeuse,
                    'candidats' => array_map(fn (int $numero) => ['numero' => $numero, 'nom' => $lignesParNumero[$numero]->nomComplet()], $numeros),
                ];
            }
        }

        return [
            'reprises' => collect($reprises)->map(fn (Employe $fiche) => [
                'id' => $fiche->id,
                'ancienne' => $fiche->nomComplet(),
                'donnees' => $this->donneesRepriseDe($fiche),
            ])->all(),
            'ambigus' => $ambigus,
        ];
    }

    /**
     * Deux noms qui n'en font qu'un à une lettre près, ou dont le premier a été coupé par la pointeuse
     * (« Abdoulkader Abdillahi I » pour « ABDOULKADER ABDILLAHI ISSE »). Les mots sont comparés dans l'ordre,
     * et un mot de moins de cinq lettres doit être identique : « Deka » et « Saida » restent deux personnes.
     */
    private function nomsVoisins(string $enBase, string $dansLaListe): bool
    {
        $a = $this->mots($enBase);
        $b = $this->mots($dansLaListe);

        if (count($a) !== count($b)) {
            return false;
        }

        $tronque = mb_strlen(implode(' ', $a)) >= self::LONGUEUR_NOM_TRONQUE;

        foreach ($a as $position => $mot) {
            $autre = $b[$position];

            if ($mot === $autre) {
                continue;
            }

            if ($tronque && $position === array_key_last($a) && str_starts_with($autre, $mot)) {
                continue;
            }

            if (strlen($mot) >= 5 && strlen($autre) >= 5 && levenshtein($mot, $autre) <= 1) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * Ce que la nouvelle fiche reprend de l'ancienne : les champs renseignés (une dispense à « non » ou un
     * nombre d'enfants à zéro ne sont pas des informations).
     *
     * @return array<string, mixed>
     */
    private function donneesRepriseDe(Employe $fiche): array
    {
        return array_filter(
            $fiche->only(self::DONNEES_REPRISES),
            fn (mixed $valeur) => $valeur !== null && $valeur !== '' && $valeur !== false && $valeur !== 0,
        );
    }

    /**
     * Les fiches de paie sont des pièces comptables : elles interdisent la suppression de leur employé.
     *
     * @param  Collection<int, Employe>  $anciennes
     * @return list<string>
     */
    private function fichesDePaie(Collection $anciennes): array
    {
        $nombres = DB::table('fiches_paie')->whereIn('employe_id', $anciennes->modelKeys())
            ->groupBy('employe_id')->selectRaw('employe_id, count(*) as nombre')->pluck('nombre', 'employe_id');

        return $anciennes->filter(fn (Employe $employe) => $nombres->has($employe->id))
            ->map(fn (Employe $employe) => "{$employe->nomComplet()} : {$nombres[$employe->id]} fiche(s) de paie, suppression impossible.")
            ->values()->all();
    }

    /**
     * @param  list<int>  $identifiants
     * @return array<string, int>
     */
    private function donneesLiees(array $identifiants): array
    {
        $total = [];

        foreach (self::DONNEES_LIEES as $table => $libelle) {
            $nombre = DB::table($table)->whereIn('employe_id', $identifiants)->count();

            if ($nombre > 0) {
                $total[$libelle] = $nombre;
            }
        }

        return $total;
    }

    /**
     * Le directeur général : le seul agent de la « Direction Générale » dont la fonction est « Directeur Général(e) »
     * (son assistante, elle, est « Assistante du Directeur Général »).
     *
     * @param  list<LigneDeLaListe>  $lignes
     */
    private function directeurGeneral(array $lignes): ?int
    {
        $directeurs = array_values(array_filter($lignes, fn (LigneDeLaListe $ligne) => $this->cle($ligne->departement) === 'direction generale'
            && preg_match('/^direct(?:eur|rice) general(?:e)?$/', $this->cle($ligne->poste)) === 1));

        return count($directeurs) === 1 ? $directeurs[0]->numero : null;
    }

    /**
     * Les pièces jointes des fiches à supprimer, par disque : leurs lignes partent avec les fiches, mais pas les
     * fichiers.
     *
     * @param  list<int>  $identifiants
     * @return array<string, list<string>>
     */
    private function piecesJointes(array $identifiants): array
    {
        $sources = [
            [Conge::DISQUE, 'conges', 'employe_id', 'formulaire_signe_path'],
            [Conge::DISQUE, 'conges', 'employe_id', 'attestation_signee_path'],
            [DocumentEmploye::DISQUE, 'documents_employe', 'employe_id', 'fichier_path'],
            [EvenementEmploye::DISQUE, 'evenements_employe', 'employe_id', 'fichier_path'],
            [JustificatifAbsence::DISQUE, 'justificatifs_absence', 'employe_id', 'fichier_path'],
            ['public', 'employes', 'id', 'photo_path'],
        ];
        $pieces = [];

        foreach ($sources as [$disque, $table, $cleEtrangere, $colonne]) {
            $chemins = DB::table($table)->whereIn($cleEtrangere, $identifiants)->whereNotNull($colonne)->pluck($colonne)->all();
            $pieces[$disque] = [...($pieces[$disque] ?? []), ...$chemins];
        }

        return $pieces;
    }

    /**
     * Les départements de la liste : ceux qui existent déjà (même nom, sans tenir compte des accents ni de la casse)
     * sont gardés, les autres créés ; tous les autres sont supprimés.
     *
     * @return array<string, int> Clé du département → identifiant.
     */
    private function alignerLesDepartements(PlanDImportation $plan): array
    {
        $existants = Departement::query()->get()->keyBy(fn (Departement $unite) => $this->cle($unite->nom));
        $unites = [];

        foreach (array_unique(array_map(fn (LigneDeLaListe $ligne) => $ligne->departement, $plan->lignes)) as $nom) {
            $unite = $existants->get($this->cle($nom)) ?? Departement::create(['nom' => $nom, 'type' => $this->typeDeLUnite($nom)]);

            if ($unite->nom !== $nom) {
                $unite->update(['nom' => $nom]);
            }

            $unites[$this->cle($nom)] = $unite->id;
        }

        Departement::query()->whereNotIn('id', array_values($unites))->delete();

        return $unites;
    }

    private function typeDeLUnite(string $nom): TypeDepartement
    {
        return match (explode(' ', $this->cle($nom))[0]) {
            'direction' => TypeDepartement::Direction,
            'service' => TypeDepartement::Service,
            default => TypeDepartement::Departement,
        };
    }

    /**
     * @return array<string, int> Clé de l'antenne → identifiant.
     */
    private function creerLesAntennes(PlanDImportation $plan): array
    {
        $existantes = Antenne::query()->get()->keyBy(fn (Antenne $antenne) => $this->cle($antenne->nom));
        $antennes = [];

        foreach (array_unique(array_filter(array_map(fn (LigneDeLaListe $ligne) => $ligne->antenne, $plan->lignes))) as $nom) {
            $antennes[$this->cle($nom)] = ($existantes->get($this->cle($nom)) ?? Antenne::create(['nom' => $nom]))->id;
        }

        return $antennes;
    }

    /**
     * @param  array<string, int>  $unites
     * @param  array<string, int>  $antennes
     * @return array<int, int> Numéro de la liste → identifiant de la fiche.
     */
    private function creerLesFiches(PlanDImportation $plan, array $unites, array $antennes): array
    {
        $fiches = [];

        foreach ($plan->lignes as $ligne) {
            $fiches[$ligne->numero] = Employe::create([
                ...($plan->reprises[$ligne->numero]['donnees'] ?? []),
                'prenom' => $ligne->prenom,
                'nom' => $ligne->nom,
                'poste' => $ligne->poste !== '' ? $ligne->poste : null,
                'departement_id' => $unites[$this->cle($ligne->departement)],
                'antenne_id' => $ligne->antenne !== null ? $antennes[$this->cle($ligne->antenne)] : null,
                'date_embauche' => $ligne->dateEmbauche,
                'actif' => true,
            ])->id;
        }

        return $fiches;
    }

    /**
     * Le directeur général de la liste devient le responsable de l'unité « Direction générale » des paramètres
     * (ou de l'unité de sa fonction quand les paramètres n'en désignent aucune).
     *
     * @param  array<int, int>  $fiches
     * @param  array<string, int>  $unites
     */
    private function designerLeDirecteurGeneral(PlanDImportation $plan, array $fiches, array $unites): void
    {
        if ($plan->directeurGeneral === null) {
            return;
        }

        $parametres = ParametresApplication::courants()->fresh();
        $ligne = collect($plan->lignes)->firstWhere('numero', $plan->directeurGeneral);
        $unite = Departement::find($parametres->direction_generale_id ?? $unites[$this->cle($ligne->departement)]);

        $unite->update(['responsable_id' => $fiches[$plan->directeurGeneral]]);

        if ($parametres->direction_generale_id === null) {
            $parametres->update(['direction_generale_id' => $unite->id]);
        }
    }

    /**
     * @return list<string>
     */
    private function mots(string $texte): array
    {
        $cle = $this->cle($texte);

        return $cle === '' ? [] : explode(' ', $cle);
    }

    /**
     * Le nom sans tenir compte de l'ordre des mots : la pointeuse et la liste n'écrivent pas toujours prénom et nom
     * dans le même ordre.
     */
    private function cleSansOrdre(string $nom): string
    {
        $mots = $this->mots($nom);
        sort($mots);

        return implode(' ', $mots);
    }

    /**
     * Texte comparable : sans accent ni casse, ponctuation remplacée par des espaces.
     */
    private function cle(string $texte): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii($texte))) ?? '');
    }
}
