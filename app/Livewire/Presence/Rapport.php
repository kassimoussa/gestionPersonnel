<?php

namespace App\Livewire\Presence;

use App\Enums\StatutPresence;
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

    #[Url(as: 'du')]
    public string $date_debut = '';

    #[Url(as: 'au')]
    public string $date_fin = '';

    #[Url(as: 'departement')]
    public ?int $departement_id = null;

    #[Url(as: 'q')]
    public string $recherche = '';

    #[Url]
    public string $filtre = RapportPresence::FILTRE_TOUS;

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

        $employe = auth()->user()->employesSupervises()->where('actif', true)->find($employeId);

        if ($employe === null || $jour->toDateString() !== $date) {
            return;
        }

        $this->celluleEmployeId = $employe->id;
        $this->celluleDate = $date;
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

        if (! in_array($this->filtre, [RapportPresence::FILTRE_TOUS, RapportPresence::FILTRE_ANOMALIES], true)) {
            $this->filtre = RapportPresence::FILTRE_TOUS;
        }

        [$debut, $fin, $erreurPeriode] = $this->periode();

        $resultat = $erreurPeriode === null
            ? $this->rapportPresence->consulter($user, $debut, $fin, $this->departement_id, $this->recherche, $this->filtre)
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
            'estDg' => $user->estDg(),
            'lignes' => $paginateur->items(),
            'jours' => $jours,
            'synthese' => $resultat['synthese'],
            'avecMisesAPied' => $resultat['synthese']['mises_a_pied'] > 0,
            'joursSansDonnees' => $resultat['joursSansDonnees'],
            'peutImporter' => $user->peutImporterPointages(),
            'urlPdf' => $erreurPeriode === null ? $this->urlExport('presence.rapport.pdf') : null,
            'urlExcel' => $erreurPeriode === null ? $this->urlExport('presence.rapport.xlsx') : null,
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

        $employe = $utilisateur->employesSupervises()->where('actif', true)->with('departement')->find($this->celluleEmployeId);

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
     * Adresse d'un export (PDF, Excel), avec les filtres affichés : la période, le département, la
     * recherche et, si elle n'est pas celle par défaut, la sélection des anomalies.
     */
    private function urlExport(string $route): string
    {
        return route($route, array_filter([
            'du' => $this->date_debut,
            'au' => $this->date_fin,
            'departement' => $this->departement_id,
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
