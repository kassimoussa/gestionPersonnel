<?php

namespace App\Livewire\Presence;

use App\Enums\StatutPresence;
use App\Models\Antenne;
use App\Models\Pointage;
use App\Models\User;
use App\Services\Pointages\RapportPresence;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('layouts.app')]
class Rapport extends Component
{
    use WithPagination;

    /** Employés affichés par page : la grille jour par jour reste lisible et légère. */
    private const LIGNES_PAR_PAGE = 25;

    /** Mois proposés dans la fenêtre d'export des absences, le mois en cours compris. */
    private const MOIS_PROPOSES = 24;

    #[Url(as: 'du')]
    public string $date_debut = '';

    #[Url(as: 'au')]
    public string $date_fin = '';

    #[Url(as: 'departement')]
    public ?int $departement_id = null;

    #[Url(as: 'antenne')]
    public ?int $antenne_id = null;

    #[Url(as: 'q')]
    public string $recherche = '';

    #[Url]
    public string $filtre = RapportPresence::FILTRE_TOUS;

    /**
     * Fenêtre d'export des absences : ses filtres (le mois, le département, l'antenne) sont à elle,
     * distincts de ceux de la page. Le mois par défaut est le mois précédent, celui que l'on clôture.
     */
    public bool $exportOuvert = false;

    public string $exportMois = '';

    public ?int $exportDepartementId = null;

    public ?int $exportAntenneId = null;

    /** Cellule dont le détail est ouvert : l'employé et le jour. */
    public ?int $celluleEmployeId = null;

    public ?string $celluleDate = null;

    protected RapportPresence $rapportPresence;

    public function boot(RapportPresence $rapportPresence): void
    {
        $this->rapportPresence = $rapportPresence;
    }

    public function mount(): void
    {
        $user = auth()->user();

        abort_unless($user->peutConsulterPresence(), 403);

        if ($this->date_debut === '') {
            $this->date_debut = now()->startOfMonth()->toDateString();
        }

        if ($this->date_fin === '') {
            $this->date_fin = now()->toDateString();
        }

        // Un manager d'un seul département est directement positionné dessus.
        if ($this->departement_id === null && ! $user->estDg()) {
            $departements = $user->departementsSupervises()->pluck('id');
            $this->departement_id = $departements->count() === 1 ? $departements->first() : null;
        }
    }

    public function updatingDateDebut(): void
    {
        $this->resetPage();
    }

    public function updatingDateFin(): void
    {
        $this->resetPage();
    }

    public function updatingDepartementId(): void
    {
        $this->resetPage();
    }

    public function updatingAntenneId(): void
    {
        $this->resetPage();
    }

    public function updatingRecherche(): void
    {
        $this->resetPage();
    }

    public function updatingFiltre(): void
    {
        $this->resetPage();
    }

    /**
     * Raccourcis de période : aujourd'hui, les sept derniers jours, le mois en cours ou le précédent.
     */
    public function raccourci(string $nom): void
    {
        $aujourdhui = CarbonImmutable::today();

        $periode = match ($nom) {
            'aujourdhui' => [$aujourdhui, $aujourdhui],
            'sept_jours' => [$aujourdhui->subDays(6), $aujourdhui],
            'ce_mois' => [$aujourdhui->startOfMonth(), $aujourdhui],
            'mois_precedent' => [$aujourdhui->subMonthNoOverflow()->startOfMonth(), $aujourdhui->subMonthNoOverflow()->endOfMonth()],
            default => null,
        };

        if ($periode !== null) {
            [$this->date_debut, $this->date_fin] = [$periode[0]->toDateString(), $periode[1]->toDateString()];
            $this->resetPage();
        }
    }

    /**
     * Ouvre le détail d'une cellule du rapport, pour un employé actif du périmètre.
     */
    public function ouvrirCellule(int $employeId, string $date): void
    {
        try {
            $jour = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        } catch (Throwable) {
            return;
        }

        $employe = auth()->user()->employesSupervises()->where('actif', true)->soumisAuPointage()->find($employeId);

        if ($employe === null || $jour->toDateString() !== $date) {
            return;
        }

        $this->celluleEmployeId = $employe->id;
        $this->celluleDate = $date;
    }

    public function ouvrirExport(): void
    {
        $this->reset(['exportDepartementId', 'exportAntenneId']);
        $this->exportMois = $this->moisParDefaut();
        $this->exportOuvert = true;
    }

    public function fermerExport(): void
    {
        $this->exportOuvert = false;
    }

    public function fermerCellule(): void
    {
        $this->reset(['celluleEmployeId', 'celluleDate']);
    }

    public function render()
    {
        $user = auth()->user();
        $departements = $user->departementsSupervises()->orderBy('nom')->get();

        // Le filtre est borné au périmètre de l'utilisateur, même si la valeur est forcée côté client.
        if ($this->departement_id !== null && ! $departements->contains('id', $this->departement_id)) {
            $this->departement_id = null;
        }

        // L'antenne n'est pas un périmètre de droits : toute antenne existante est permise, une inconnue est ignorée.
        $antennes = Antenne::orderBy('nom')->get();

        if ($this->antenne_id !== null && ! $antennes->contains('id', $this->antenne_id)) {
            $this->antenne_id = null;
        }

        // La fenêtre d'export suit les mêmes règles : un mois hors liste, un département hors périmètre ou
        // une antenne inconnue sont écartés.
        $moisPossibles = $this->moisPossibles();

        if (! in_array($this->exportMois, array_column($moisPossibles, 'valeur'), true)) {
            $this->exportMois = $this->moisParDefaut();
        }

        if ($this->exportDepartementId !== null && ! $departements->contains('id', $this->exportDepartementId)) {
            $this->exportDepartementId = null;
        }

        if ($this->exportAntenneId !== null && ! $antennes->contains('id', $this->exportAntenneId)) {
            $this->exportAntenneId = null;
        }

        if (! in_array($this->filtre, [RapportPresence::FILTRE_TOUS, RapportPresence::FILTRE_ANOMALIES], true)) {
            $this->filtre = RapportPresence::FILTRE_TOUS;
        }

        [$debut, $fin, $erreurPeriode] = $this->periode();

        $resultat = $erreurPeriode === null
            ? $this->rapportPresence->consulter($user, $debut, $fin, $this->departement_id, $this->recherche, $this->filtre, $this->antenne_id)
            : ['lignes' => [], 'synthese' => $this->rapportPresence->synthese([]), 'joursSansDonnees' => []];

        $jours = [];

        if ($erreurPeriode === null) {
            for ($jour = $debut; $jour->lessThanOrEqualTo($fin); $jour = $jour->addDay()) {
                $jours[] = $jour;
            }
        }

        $detailCellule = $this->detailCellule($user);
        $paginateur = $this->paginer($resultat['lignes']);

        return view('livewire.presence.rapport', [
            'detailCellule' => $detailCellule,
            'paginateur' => $paginateur,
            'departements' => $departements,
            'antennes' => $antennes,
            // Ceux que le rapport ne suit pas, pour le dire plutôt que de les laisser disparaître sans explication.
            'dispenses' => $user->employesSupervises()->where('actif', true)->where('dispense_pointage', true)
                ->when($this->departement_id, fn ($q) => $q->where('departement_id', $this->departement_id))
                ->when($this->antenne_id, fn ($q) => $q->where('antenne_id', $this->antenne_id))
                ->orderBy('prenom')->orderBy('nom')->get(),
            'estDg' => $user->estDg(),
            'lignes' => $paginateur->items(),
            'jours' => $jours,
            'synthese' => $resultat['synthese'],
            'avecMisesAPied' => $resultat['synthese']['mises_a_pied'] > 0,
            'joursSansDonnees' => $resultat['joursSansDonnees'],
            'peutImporter' => $user->peutImporterPointages(),
            'urlPdf' => $erreurPeriode === null ? $this->urlExport('presence.rapport.pdf') : null,
            'urlExcel' => $erreurPeriode === null ? $this->urlExport('presence.rapport.xlsx') : null,
            'moisPossibles' => $moisPossibles,
            'urlAbsences' => $this->exportOuvert ? $this->urlAbsences() : null,
            'erreurPeriode' => $erreurPeriode,
            'statuts' => StatutPresence::cases(),
        ]);
    }

    /**
     * Une page de la liste des employés. Le rapport est calculé pour tout le périmètre, la synthèse
     * et les exports en dépendent : seule la grille affichée est découpée.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     */
    private function paginer(array $lignes): LengthAwarePaginator
    {
        $derniere = max(1, (int) ceil(count($lignes) / self::LIGNES_PAR_PAGE));
        $page = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $derniere);

        if ($page !== $this->getPage()) {
            $this->setPage($page);
        }

        return new LengthAwarePaginator(
            array_slice($lignes, ($page - 1) * self::LIGNES_PAR_PAGE, self::LIGNES_PAR_PAGE),
            count($lignes),
            self::LIGNES_PAR_PAGE,
            $page,
            ['path' => route('presence.rapport')],
        );
    }

    /**
     * Détail du jour de la cellule ouverte, avec ce que l'utilisateur peut y faire.
     *
     * @return array<string, mixed>|null
     */
    private function detailCellule(User $utilisateur): ?array
    {
        if ($this->celluleEmployeId === null || $this->celluleDate === null) {
            return null;
        }

        $employe = $utilisateur->employesSupervises()->where('actif', true)->soumisAuPointage()->with('departement')->find($this->celluleEmployeId);

        if ($employe === null) {
            $this->fermerCellule();

            return null;
        }

        $jour = CarbonImmutable::createFromFormat('!Y-m-d', $this->celluleDate);

        return [
            'employe' => $employe,
            'jour' => $jour,
            'peutAgir' => $utilisateur->can('saisir', [Pointage::class, $employe]),
            ...$this->rapportPresence->detailJour($employe, $jour),
        ];
    }

    /**
     * Adresse de l'export des absences : le mois entier choisi dans la fenêtre, avec le département et
     * l'antenne de la fenêtre. Les filtres de la page n'y entrent pas.
     */
    private function urlAbsences(): string
    {
        $mois = CarbonImmutable::createFromFormat('!Y-m', $this->exportMois);

        return route('presence.rapport.absences', array_filter([
            'du' => $mois->startOfMonth()->toDateString(),
            'au' => $mois->endOfMonth()->toDateString(),
            'departement' => $this->exportDepartementId,
            'antenne' => $this->exportAntenneId,
        ], fn ($valeur) => $valeur !== null));
    }

    private function moisParDefaut(): string
    {
        return CarbonImmutable::today()->subMonthNoOverflow()->format('Y-m');
    }

    /**
     * Les derniers mois, du plus récent au plus ancien.
     *
     * @return list<array{valeur: string, libelle: string}>
     */
    private function moisPossibles(): array
    {
        $courant = CarbonImmutable::today()->startOfMonth();

        return array_map(function (int $recul) use ($courant): array {
            $mois = $courant->subMonthsNoOverflow($recul);

            return ['valeur' => $mois->format('Y-m'), 'libelle' => ucfirst($mois->locale('fr')->isoFormat('MMMM YYYY'))];
        }, range(0, self::MOIS_PROPOSES - 1));
    }

    /**
     * Adresse d'un export (PDF, Excel), avec les filtres affichés : la période, le département, la
     * antenne, la recherche et, si elle n'est pas celle par défaut, la sélection des anomalies.
     */
    private function urlExport(string $route): string
    {
        return route($route, array_filter([
            'du' => $this->date_debut,
            'au' => $this->date_fin,
            'departement' => $this->departement_id,
            'antenne' => $this->antenne_id,
            'q' => $this->recherche,
            'filtre' => $this->filtre === RapportPresence::FILTRE_ANOMALIES ? $this->filtre : null,
        ], fn ($valeur) => $valeur !== null && $valeur !== ''));
    }

    /**
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: ?string}
     */
    private function periode(): array
    {
        try {
            $debut = CarbonImmutable::createFromFormat('!Y-m-d', $this->date_debut);
            $fin = CarbonImmutable::createFromFormat('!Y-m-d', $this->date_fin);
        } catch (Throwable) {
            return [null, null, 'Les deux dates sont obligatoires.'];
        }

        if ($fin->lessThan($debut)) {
            return [null, null, 'La date de fin doit être postérieure ou égale à la date de début.'];
        }

        if ($debut->diffInDays($fin) + 1 > RapportPresence::JOURS_MAXIMUM) {
            return [null, null, sprintf('La période ne peut pas dépasser %d jours.', RapportPresence::JOURS_MAXIMUM)];
        }

        return [$debut, $fin, null];
    }
}
