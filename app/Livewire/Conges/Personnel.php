<?php

namespace App\Livewire\Conges;

use App\Enums\StatutConge;
use App\Enums\TypeConge;
use App\Livewire\Concerns\RechercheEmploye;
use App\Livewire\Concerns\TriDeListe;
use App\Models\Conge;
use App\Models\Employe;
use App\Services\Conges\CalculPeriodeConge;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

/**
 * Congés du personnel : le service du personnel conduit tout le circuit. Il saisit
 * la demande quand l'employé rapporte sa lettre visée par son chef, ce qui établit
 * l'attestation et le récapitulatif pour la direction, puis il enregistre la
 * signature du directeur général qui acte le congé.
 */
#[Layout('layouts.app')]
class Personnel extends Component
{
    use AuthorizesRequests, RechercheEmploye, TriDeListe, WithFileUploads, WithPagination;

    public bool $formulaireOuvert = false;

    public ?int $employe_id = null;

    public string $type = 'conge_annuel';

    public string $date_debut = '';

    public string $date_fin = '';

    public ?string $motif = '';

    /** Congé déjà accordé hors application : enregistré comme acté, sans circuit. */
    public bool $dejaAccorde = false;

    public int $nombreJours = 0;

    public ?string $dateReprise = null;

    /** Scan facultatif de la lettre de demande visée par le chef. */
    public $lettreSignee = null;

    /** Demande dont la signature est en cours de saisie. */
    public ?int $etapeId = null;

    public string $dateSignature = '';

    public $attestationSignee = null;

    public ?int $refusId = null;

    public string $motifRefus = '';

    public ?int $filtreEmployeId = null;

    public string $filtreStatut = 'en_cours';

    public ?string $information = null;

    protected CalculPeriodeConge $calculPeriode;

    public function boot(CalculPeriodeConge $calculPeriode): void
    {
        $this->calculPeriode = $calculPeriode;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->peutConsulterConges(), 403);
    }

    public function updatingFiltreEmployeId(): void
    {
        $this->resetPage();
    }

    public function updatingFiltreStatut(): void
    {
        $this->resetPage();
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['date_debut', 'date_fin'], true)) {
            $this->nombreJours = $this->calculerNombreJours();
            $this->dateReprise = $this->calculerDateReprise();
        }
    }

    public function render()
    {
        $utilisateur = auth()->user();

        $conges = Conge::query()
            ->whereIn('employe_id', $utilisateur->employesSupervises()->select('id'))
            ->when($this->filtreStatut === 'en_cours', fn ($q) => $q->enCours())
            ->when($this->filtreStatut === 'acte', fn ($q) => $q->where('statut', StatutConge::Acte))
            ->when($this->filtreStatut === 'clos', fn ($q) => $q->whereIn('statut', [StatutConge::Refuse, StatutConge::Annule]))
            ->when($this->filtreEmployeId, fn ($q) => $q->where('employe_id', $this->filtreEmployeId))
            ->with(['employe.departement.responsable', 'saisiPar', 'chefVisa', 'acteePar'])
            ->tap(fn ($requete) => $this->appliquerTri($requete))
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.conges.personnel', [
            'conges' => $conges,
            'employes' => $utilisateur->employesSupervises()->where('actif', true)->orderBy('prenom')->orderBy('nom')->get(),
            'employesTrouves' => $this->employesTrouves(),
            'employeChoisi' => $this->employeChoisi(),
            'types' => TypeConge::cases(),
            'soldeDisponible' => $this->soldeDisponibleEmployeChoisi(),
            'peutEnregistrerAccorde' => $utilisateur->can('enregistrerCommeAccorde', Conge::class),
            'peutSaisir' => $utilisateur->peutSaisirCongePourAutrui(),
            'peutConduire' => $utilisateur->peutEtablirAttestationConge(),
            'etape' => $this->etapeId ? Conge::with('employe.departement.responsable')->find($this->etapeId) : null,
            'congeRefuse' => $this->refusId ? Conge::with('employe')->find($this->refusId) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function colonnesTriables(): array
    {
        return [
            'date_debut' => 'date_debut',
            'employe' => [
                Employe::select('prenom')->whereColumn('employes.id', 'conges.employe_id'),
                Employe::select('nom')->whereColumn('employes.id', 'conges.employe_id'),
            ],
            'type' => 'type',
            'nombre_jours' => 'nombre_jours',
            'statut' => 'statut',
        ];
    }

    /**
     * @return string[]
     */
    protected function colonnesDecroissantesDAbord(): array
    {
        return ['date_debut', 'nombre_jours'];
    }

    public function nouveau(): void
    {
        $this->reinitialiser();
        $this->formulaireOuvert = true;
    }

    public function annuler(): void
    {
        $this->reinitialiser();
    }

    /**
     * Étape 1 : saisir la demande que l'employé rapporte visée par son chef, puis
     * établir aussitôt l'attestation si l'utilisateur en a le droit.
     */
    public function enregistrer(): void
    {
        $utilisateur = auth()->user();
        $this->motif = $this->motif ?: null;
        $this->information = null;

        $donnees = $this->validate([
            'employe_id' => ['required', Rule::exists('employes', 'id')],
            'type' => ['required', Rule::enum(TypeConge::class)],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'motif' => ['nullable', 'string', 'max:1000'],
            'lettreSignee' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ], [
            'lettreSignee.max' => 'La lettre ne doit pas dépasser 2 Mo.',
        ]);

        $employe = Employe::findOrFail($donnees['employe_id']);

        $this->authorize('creerPour', [Conge::class, $employe]);

        if ($this->dejaAccorde) {
            $this->authorize('enregistrerCommeAccorde', Conge::class);
        }

        $type = TypeConge::from($donnees['type']);
        $nombreJours = $this->calculPeriode->nombreJours($donnees['date_debut'], $donnees['date_fin']);

        if (! $this->calculPeriode->contientUnJourTravaille($donnees['date_debut'], $donnees['date_fin'])) {
            throw ValidationException::withMessages([
                'date_fin' => 'La période tombe entièrement sur des jours chômés : aucun jour ne serait décompté.',
            ]);
        }

        if ($type->consommeSolde()) {
            $anneeDemande = (int) substr($donnees['date_debut'], 0, 4);
            $disponible = $employe->soldeCongeDisponible($anneeDemande);

            if ($nombreJours > $disponible) {
                throw ValidationException::withMessages([
                    'date_fin' => sprintf(
                        'Solde de congé annuel insuffisant pour %d : %d jour(s) demandé(s), %s jour(s) disponible(s).',
                        $anneeDemande,
                        $nombreJours,
                        number_format($disponible, 1, ',', ' '),
                    ),
                ]);
            }
        }

        $conge = DB::transaction(function () use ($employe, $type, $donnees, $nombreJours, $utilisateur): Conge {
            $conge = $employe->conges()->create([
                'type' => $type,
                'date_debut' => $donnees['date_debut'],
                'date_fin' => $donnees['date_fin'],
                'nombre_jours' => $nombreJours,
                'motif' => $donnees['motif'],
                'statut' => $this->dejaAccorde ? StatutConge::Acte : StatutConge::AttestationASigner,
                'saisi_par_id' => $utilisateur->id,
                'formulaire_signe_path' => $this->lettreSignee?->store(Conge::DOSSIER, Conge::DISQUE),
                'formulaire_signe_nom' => $this->lettreSignee?->getClientOriginalName(),
            ]);

            if (! $this->dejaAccorde && $utilisateur->peutEtablirAttestationConge()) {
                $conge->etablirAttestationPar($utilisateur);
            }

            return $conge;
        });

        $message = match (true) {
            $this->dejaAccorde => sprintf('Congé de %s enregistré comme déjà accordé.', $employe->nomComplet()),
            $conge->attestationEtablie() => sprintf(
                'Demande saisie pour %s. Attestation n° %s établie : imprimez-la avec le récapitulatif pour la signature du directeur général.',
                $employe->nomComplet(),
                $conge->referenceAttestation(),
            ),
            default => sprintf("Demande saisie pour %s : le service du personnel doit encore établir l'attestation.", $employe->nomComplet()),
        };

        $this->reinitialiser();
        $this->information = $message;
    }

    /**
     * Attestation d'une demande saisie par un compte qui ne pouvait pas l'établir.
     */
    public function etablirAttestation(int $id): void
    {
        $conge = $this->congeConduit($id);

        abort_unless(
            $conge->statut === StatutConge::AttestationASigner && ! $conge->attestationEtablie(),
            403,
            "L'attestation est déjà établie ou la demande est close.",
        );

        $conge->etablirAttestationPar(auth()->user());

        $this->information = sprintf(
            'Attestation n° %s établie : imprimez-la avec le récapitulatif pour la signature du directeur général.',
            $conge->fresh()->referenceAttestation(),
        );
    }

    /**
     * Étape 2 : la signature du directeur général acte le congé.
     */
    public function ouvrirSignature(int $id): void
    {
        $conge = $this->congeConduit($id);

        abort_unless($conge->attestationEtablie(), 403, "L'attestation doit être établie avant d'enregistrer la signature.");

        $this->reinitialiser();
        $this->etapeId = $conge->id;
        $this->dateSignature = now()->toDateString();
    }

    public function enregistrerSignature(): void
    {
        $conge = $this->congeConduit($this->etapeId);

        $donnees = $this->validate([
            'dateSignature' => ['required', 'date', 'before_or_equal:today'],
            'attestationSignee' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ], [
            'attestationSignee.max' => "L'attestation ne doit pas dépasser 2 Mo.",
        ]);

        $conge->acterPar(
            auth()->user(),
            CarbonImmutable::parse($donnees['dateSignature']),
            $this->attestationSignee?->store(Conge::DOSSIER, Conge::DISQUE),
            $this->attestationSignee?->getClientOriginalName(),
        );

        $this->reinitialiser();
        $this->information = "Congé acté : le solde de l'employé est décompté.";
    }

    public function refuser(int $id): void
    {
        $this->congeConduit($id);

        $this->reinitialiser();
        $this->refusId = $id;
    }

    public function confirmerRefus(): void
    {
        $conge = $this->congeConduit($this->refusId);

        $this->validate(['motifRefus' => ['required', 'string', 'max:1000']]);

        $conge->refuserPar(auth()->user(), $this->motifRefus);

        $this->reinitialiser();
        $this->information = 'Demande refusée : le motif reste au dossier.';
    }

    public function annulerEtape(): void
    {
        $this->reinitialiser();
    }

    /**
     * Retire une demande ouverte par erreur, tant qu'elle n'est pas actée.
     */
    public function supprimer(int $id): void
    {
        $conge = Conge::findOrFail($id);

        $this->authorize('annuler', $conge);

        $conge->delete();

        $this->information = 'Demande retirée.';
    }

    private function congeConduit(?int $id): Conge
    {
        $conge = Conge::with('employe.departement')->findOrFail($id);

        $this->authorize('conduire', $conge);

        return $conge;
    }

    /**
     * Périmètre de la recherche : les employés actifs que l'utilisateur suit.
     */
    protected function employesRecherchables(): Builder
    {
        return auth()->user()->employesSupervises()->where('actif', true)->with('departement');
    }

    private function soldeDisponibleEmployeChoisi(): ?float
    {
        if ($this->employe_id === null) {
            return null;
        }

        $annee = $this->date_debut !== '' ? (int) substr($this->date_debut, 0, 4) : now()->year;

        return Employe::find($this->employe_id)?->soldeCongeDisponible($annee);
    }

    private function calculerNombreJours(): int
    {
        if ($this->date_debut === '' || $this->date_fin === '') {
            return 0;
        }

        try {
            return $this->calculPeriode->nombreJours($this->date_debut, $this->date_fin);
        } catch (Throwable) {
            return 0;
        }
    }

    private function calculerDateReprise(): ?string
    {
        if ($this->date_fin === '') {
            return null;
        }

        try {
            return $this->calculPeriode->jourReprise($this->date_fin)->format('d/m/Y');
        } catch (Throwable) {
            return null;
        }
    }

    private function reinitialiser(): void
    {
        $this->reset([
            'formulaireOuvert', 'employe_id', 'type', 'date_debut', 'date_fin', 'motif', 'dejaAccorde',
            'nombreJours', 'dateReprise', 'lettreSignee', 'etapeId',
            'dateSignature', 'attestationSignee', 'refusId', 'motifRefus', 'rechercheEmploye',
        ]);
        $this->resetValidation();
    }
}
