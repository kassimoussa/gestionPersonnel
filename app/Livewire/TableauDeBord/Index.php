<?php

namespace App\Livewire\TableauDeBord;

use App\Enums\StatutConge;
use App\Enums\StatutFichePaie;
use App\Models\Conge;
use App\Models\FichePaie;
use App\Models\SynchronisationPointeuse;
use App\Models\User;
use App\Services\Pointages\CouvertureImports;
use App\Services\TableauDeBord\Indicateurs;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Tableau de bord : indicateurs en lecture seule adaptés au rôle de l'utilisateur
 * (employé, manager, direction générale), sans logique métier propre.
 */
#[Layout('layouts.app')]
class Index extends Component
{
    /**
     * Demandes de congé encore dans le circuit, pour les employés du périmètre :
     * ce sont les dossiers qui attendent une action du service du personnel.
     */
    private function demandesDuPerimetre(User $user): Builder
    {
        if (! $user->peutEtablirAttestationConge()) {
            return Conge::query()->whereRaw('1 = 0');
        }

        return Conge::query()
            ->enCours()
            ->whereIn('employe_id', $user->employesSupervises()->select('id'));
    }

    /**
     * Derniers congés actés du périmètre : ce que le service vient de clore.
     *
     * @return Collection<int, Conge>
     */
    private function derniersCongesActes(User $user): Collection
    {
        if (! $user->peutEtablirAttestationConge()) {
            return collect();
        }

        return Conge::query()
            ->where('statut', StatutConge::Acte)
            ->whereIn('employe_id', $user->employesSupervises()->select('id'))
            ->with('employe')
            ->orderByDesc('date_decision_dg')
            ->orderByDesc('id')
            ->limit(4)
            ->get();
    }

    /**
     * Le panneau « À traiter » n'a de sens que pour les comptes qui ont au moins une tâche possible.
     */
    private function peutVoirLaFile(User $user): bool
    {
        return $user->peutEtablirAttestationConge()
            || $user->peutGererLesJustificatifs()
            || $user->peutValiderPaie()
            || $user->peutConsulterContrats()
            || $user->peutModifierEmploye()
            || $user->peutConsulterPaie();
    }

    /**
     * Une colonne par semaine : le taux, sa couleur d'état et le lien vers le rapport de la semaine. Une
     * semaine sans import n'a pas de colonne, seulement un trait.
     *
     * @param  list<array{debut: CarbonImmutable, fin: CarbonImmutable, taux: ?float, retards: int, absences: int}>  $semaines
     * @return list<array{libelle: string, valeur: ?float, texte: string, ton: ?string, infobulle: string, href: string}>
     */
    private function pointsDePresence(array $semaines, Indicateurs $indicateurs): array
    {
        return array_map(function (array $semaine) use ($indicateurs): array {
            $periode = 'Semaine du '.$semaine['debut']->format('d/m').' au '.$semaine['fin']->format('d/m');

            return [
                'libelle' => $semaine['debut']->format('d/m'),
                'valeur' => $semaine['taux'],
                'texte' => $semaine['taux'] === null ? '—' : number_format($semaine['taux'], 0).' %',
                'ton' => $indicateurs->niveauDePresence($semaine['taux']),
                'infobulle' => $semaine['taux'] === null
                    ? $periode.' : Aucun pointage importé cette semaine'
                    : sprintf('%s : %s %% de présence, %d retard(s), %d absence(s)', $periode, number_format($semaine['taux'], 1, ',', ' '), $semaine['retards'], $semaine['absences']),
                'href' => route('presence.rapport', ['du' => $semaine['debut']->toDateString(), 'au' => $semaine['fin']->toDateString()]),
            ];
        }, $semaines);
    }

    /**
     * @param  list<array{id: ?int, nom: string, effectif: int}>  $unites
     * @return list<array{libelle: string, valeur: int, texte: string}>
     */
    private function lignesDEffectif(array $unites): array
    {
        return array_map(fn (array $unite): array => [
            'libelle' => $unite['nom'],
            'valeur' => $unite['effectif'],
            'texte' => (string) $unite['effectif'],
        ], $unites);
    }

    /**
     * Une colonne par mois, le mois en cours mis en avant. Le brut s'écrit en millions ou en milliers pour
     * tenir au-dessus de la colonne ; l'infobulle donne le montant exact.
     *
     * @param  list<array{annee: int, mois: int, libelle: string, periode: string, brut: ?float, fiches: int, brouillons: int}>  $mois
     * @return list<array{libelle: string, valeur: ?float, texte: string, ton: ?string, infobulle: string, href: null}>
     */
    private function pointsDeMasseSalariale(array $mois): array
    {
        $dernier = array_key_last($mois);

        return array_map(function (array $unMois, int $rang) use ($dernier): array {
            $brut = $unMois['brut'];

            return [
                'libelle' => $unMois['libelle'],
                'valeur' => $brut,
                'texte' => match (true) {
                    $brut === null => '—',
                    $brut >= 1_000_000 => number_format($brut / 1_000_000, 1, ',', ' ').' M',
                    default => number_format($brut / 1_000, 0, ',', ' ').' k',
                },
                'ton' => $rang === $dernier ? 'accent' : null,
                'infobulle' => $brut === null
                    ? $unMois['periode'].' : aucune fiche de paie'
                    : sprintf(
                        '%s : %s brut, %d fiche(s)%s',
                        $unMois['periode'],
                        FichePaie::montant($brut),
                        $unMois['fiches'],
                        $unMois['brouillons'] > 0 ? sprintf(', dont %d brouillon(s)', $unMois['brouillons']) : '',
                    ),
                'href' => null,
            ];
        }, $mois, array_keys($mois));
    }

    public function render(CouvertureImports $couvertureImports, Indicateurs $indicateurs)
    {
        $user = auth()->user();
        $employe = $user->employe;

        $paie = null;

        // La paie du mois : ceux qui préparent la paie, dont le DG et le service du personnel, en voient le total.
        if ($user->peutConsulterPaie()) {
            $fichesDuMois = FichePaie::query()->where('annee', now()->year)->where('mois', now()->month);

            $paie = [
                'periode' => FichePaie::libellePeriode(now()->year, now()->month),
                'nombre' => (clone $fichesDuMois)->count(),
                'brouillons' => (clone $fichesDuMois)->where('statut', StatutFichePaie::Brouillon->value)->count(),
                'brut' => (float) (clone $fichesDuMois)->sum('brut'),
            ];
        }

        $presence = $user->peutConsulterPresence() ? $indicateurs->presenceDeLaSemaine($user) : null;

        // Rappel de l'import hebdomadaire de la pointeuse, pour ceux qui peuvent le faire.
        // Avec la synchronisation automatique, il n'y a plus d'import hebdomadaire à rappeler : on alerte seulement
        // quand la synchronisation est interrompue.
        $synchronisationActive = SynchronisationPointeuse::estActive();
        $rappelImport = ! $synchronisationActive && $user->peutImporterPointages() && $couvertureImports->estEnRetard()
            ? ['jours' => $couvertureImports->joursDepuisLeDernierImport(), 'dernierJour' => $couvertureImports->dernierJourImporte()]
            : null;
        $synchronisation = $synchronisationActive && $user->peutImporterPointages() ? SynchronisationPointeuse::courante() : null;
        $alerteSynchronisation = $synchronisation?->estEnPanne()
            ? ['depuis' => $synchronisation->derniere_reussite_at, 'message' => $synchronisation->dernier_message]
            : null;

        return view('livewire.tableau-de-bord.index', [
            'rappelImport' => $rappelImport,
            'alerteSynchronisation' => $alerteSynchronisation,
            'utilisateur' => $user,
            'employe' => $employe,
            'effectifActif' => $user->employesSupervises()->where('actif', true)->count(),
            'nombreUnites' => $user->departementsSupervises()->count(),
            'nombreATraiter' => $this->demandesDuPerimetre($user)->count(),
            'demandesATraiter' => $this->demandesDuPerimetre($user)
                ->with('employe.departement')
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit(5)
                ->get(),
            'dernierActes' => $this->derniersCongesActes($user),
            'presence' => $presence,
            'niveauPresence' => $presence ? $indicateurs->niveauDePresence($presence['taux']) : null,
            'pointsDePresence' => $this->pointsDePresence($user->peutConsulterPresence() ? $indicateurs->tendanceDePresence($user) : [], $indicateurs),
            'lignesDEffectif' => $this->lignesDEffectif($indicateurs->effectifParUnite($user)),
            'lignesDEffectifParAntenne' => $this->lignesDEffectif($indicateurs->effectifParAntenne($user)),
            'pointsDeMasseSalariale' => $this->pointsDeMasseSalariale($indicateurs->masseSalariale($user)),
            'enConge' => $user->peutConsulterConges() ? $indicateurs->enCongeAujourdhui($user) : null,
            'fileDeTravail' => $indicateurs->fileDeTravail($user),
            'peutVoirLaFile' => $this->peutVoirLaFile($user),
            'variables' => $user->peutConsulterPaie() && $user->peutConsulterPresence() ? $indicateurs->variablesDuMois($user) : null,
            'paie' => $paie,
        ]);
    }
}
