<?php

namespace App\Livewire\Antenne;

use App\Livewire\Concerns\TriDeListe;
use App\Models\Antenne;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Les antennes (siège et antennes régionales), tenues par le service du personnel : l'employé y est
 * rattaché depuis son dossier. Une antenne désactivée n'est plus proposée mais garde ses employés ;
 * une antenne qui en a encore ne peut pas être supprimée.
 */
#[Layout('layouts.app')]
class Index extends Component
{
    use TriDeListe;

    public bool $formulaireOuvert = false;

    public ?int $editId = null;

    public string $nom = '';

    public ?string $localite = '';

    public bool $actif = true;

    public ?string $information = null;

    public function mount(): void
    {
        $this->autoriserGestion();
    }

    public function render()
    {
        return view('livewire.antenne.index', [
            'antennes' => $this->appliquerTri(Antenne::query()->withCount('employes'))->get(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function colonnesTriables(): array
    {
        return [
            'nom' => 'nom',
            'localite' => 'localite',
            'employes' => 'employes_count',
            'actif' => 'actif',
        ];
    }

    /**
     * @return string[]
     */
    protected function colonnesDecroissantesDAbord(): array
    {
        return ['employes', 'actif'];
    }

    public function nouveau(): void
    {
        $this->autoriserGestion();
        $this->reinitialiserMessages();
        $this->resetForm();
        $this->formulaireOuvert = true;
    }

    public function editer(int $id): void
    {
        $this->autoriserGestion();
        $this->reinitialiserMessages();
        $this->resetForm();

        $antenne = Antenne::findOrFail($id);
        $this->editId = $antenne->id;
        $this->nom = $antenne->nom;
        $this->localite = $antenne->localite ?? '';
        $this->actif = $antenne->actif;
        $this->formulaireOuvert = true;
    }

    public function enregistrer(): void
    {
        $this->autoriserGestion();

        $this->nom = trim($this->nom);
        $this->localite = trim((string) $this->localite) ?: null;

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:255', Rule::unique('antennes', 'nom')->ignore($this->editId)],
            'localite' => ['nullable', 'string', 'max:255'],
            'actif' => ['boolean'],
        ]);

        Antenne::updateOrCreate(['id' => $this->editId], $donnees);

        $this->resetForm();
    }

    /**
     * Désactive ou réactive une antenne : elle n'est plus proposée dans le formulaire des employés,
     * sans que ceux qui y sont rattachés la perdent.
     */
    public function basculerActivite(int $id): void
    {
        $this->autoriserGestion();
        $this->reinitialiserMessages();

        $antenne = Antenne::findOrFail($id);
        $antenne->update(['actif' => ! $antenne->actif]);

        $this->information = sprintf('« %s » a été %s.', $antenne->nom, $antenne->actif ? 'réactivée' : 'désactivée');
    }

    /**
     * Une antenne qui a encore des employés ne se supprime pas : la base le refuse aussi (clé étrangère
     * RESTRICT), mais le cas est intercepté ici pour afficher un message clair.
     */
    public function supprimer(int $id): void
    {
        $this->autoriserGestion();
        $this->reinitialiserMessages();

        $antenne = Antenne::withCount('employes')->findOrFail($id);

        if ($antenne->employes_count > 0) {
            $this->addError('suppression', $this->messageSuppressionImpossible($antenne));

            return;
        }

        try {
            $antenne->delete();
        } catch (QueryException) {
            $this->addError('suppression', $this->messageSuppressionImpossible($antenne));
        }
    }

    public function annuler(): void
    {
        $this->resetForm();
    }

    /**
     * La liste des antennes est tenue par ceux qui ont le droit de les gérer (service du personnel,
     * DG, administrateur).
     */
    private function autoriserGestion(): void
    {
        abort_unless(auth()->user()->peutGererLesAntennes(), 403, "Vous n'avez pas le droit de gérer les antennes.");
    }

    private function messageSuppressionImpossible(Antenne $antenne): string
    {
        return sprintf(
            'Impossible de supprimer « %s » : des employés y sont rattachés. Désactivez-la plutôt, ou changez d\'abord l\'antenne de ces employés.',
            $antenne->nom,
        );
    }

    private function reinitialiserMessages(): void
    {
        $this->resetErrorBag('suppression');
        $this->information = null;
    }

    private function resetForm(): void
    {
        $this->reset(['formulaireOuvert', 'editId', 'nom', 'localite', 'actif']);
        $this->resetValidation();
    }
}
