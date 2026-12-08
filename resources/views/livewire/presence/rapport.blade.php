@php($parametres = \App\Models\ParametresApplication::courants())
<x-page titre="Rapport de présence" :sous-titre="'Statut par employé et par jour, calculé à partir des pointages, des congés approuvés et du calendrier (retard au-delà de '.$parametres->heureDebutTravail().' + '.$parametres->toleranceRetardMinutes().' min).'">
    <x-slot name="actions">
        <button type="button" wire:click="ouvrirExport" class="bouton-secondaire"><x-icone nom="arrow-down-tray" class="h-4 w-4" />Exporter les absences</button>
        @if($urlPdf)
            <a href="{{ $urlExcel }}" class="bouton-secondaire"><x-icone nom="document-duplicate" class="h-4 w-4" />Exporter en Excel</a>
            <a href="{{ $urlPdf }}" class="bouton-secondaire"><x-icone nom="document-text" class="h-4 w-4" />Exporter en PDF</a>
        @endif
    </x-slot>

    @if($exportOuvert)
        <x-modale contexte="Rapport de présence" titre="Exporter les absences" sous-titre="Une ligne par employé absent sur le mois choisi, avec ses jours d'absence non justifiée et justifiée." largeur="sm" fermer="fermerExport">
            <form x-on:submit.prevent>
                <div class="modale-corps">
                    <x-section-formulaire titre="Mois et périmètre" description="Ces filtres sont propres à l'export : ceux de la page ne changent pas. Les jours sans pointage importé ne sont pas comptés en absence.">
                        <div class="sm:col-span-6">
                            <label for="export-mois" class="etiquette">Mois</label>
                            <select id="export-mois" wire:model.live="exportMois" class="champ">
                                @foreach($moisPossibles as $mois)
                                    <option value="{{ $mois['valeur'] }}">{{ $mois['libelle'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-6">
                            <label for="export-departement" class="etiquette">Département</label>
                            <select id="export-departement" wire:model.live="exportDepartementId" class="champ">
                                <option value="">{{ $estDg ? 'Tous les départements' : 'Tous mes départements' }}</option>
                                @foreach($departements as $departement)
                                    <option value="{{ $departement->id }}">{{ $departement->nom }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if($antennes->isNotEmpty())
                            <div class="sm:col-span-6">
                                <label for="export-antenne" class="etiquette">Antenne</label>
                                <select id="export-antenne" wire:model.live="exportAntenneId" class="champ">
                                    <option value="">Toutes les antennes</option>
                                    @foreach($antennes as $antenne)
                                        <option value="{{ $antenne->id }}">{{ $antenne->nom }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </x-section-formulaire>
                </div>
                <div class="modale-pied">
                    <p class="text-sm text-tertiaire">Classeur Excel (.xlsx)</p>
                    <div class="modale-pied-actions">
                        <button type="button" wire:click="fermerExport" class="bouton-secondaire">Annuler</button>
                        <a href="{{ $urlAbsences }}" wire:click="fermerExport" class="bouton-principal"><x-icone nom="arrow-down-tray" class="h-4 w-4" />Exporter en Excel</a>
                    </div>
                </div>
            </form>
        </x-modale>
    @endif

    <div class="panneau space-y-4">
        {{-- Période : deux dates et des raccourcis, sur une seule ligne. --}}
        <div class="flex flex-wrap items-end gap-x-4 gap-y-2">
            <div class="w-full sm:w-52">
                <label class="etiquette">Du</label>
                <input type="date" wire:model.live="date_debut" class="champ">
            </div>
            <div class="w-full sm:w-52">
                <label class="etiquette">Au</label>
                <input type="date" wire:model.live="date_fin" class="champ">
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="raccourci('aujourdhui')" class="bouton-secondaire">Aujourd'hui</button>
                <button type="button" wire:click="raccourci('sept_jours')" class="bouton-secondaire">7 derniers jours</button>
                <button type="button" wire:click="raccourci('ce_mois')" class="bouton-secondaire">Ce mois</button>
                <button type="button" wire:click="raccourci('mois_precedent')" class="bouton-secondaire">Mois précédent</button>
            </div>
        </div>

        {{-- Périmètre : qui est affiché. --}}
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="etiquette">Département</label>
                <select wire:model.live="departement_id" class="champ">
                    <option value="">{{ $estDg ? 'Tous les départements' : 'Tous mes départements' }}</option>
                    @foreach($departements as $departement)
                        <option value="{{ $departement->id }}">{{ $departement->nom }}</option>
                    @endforeach
                </select>
            </div>
            @if($antennes->isNotEmpty())
                <div>
                    <label class="etiquette">Antenne</label>
                    <select wire:model.live="antenne_id" class="champ">
                        <option value="">Toutes les antennes</option>
                        @foreach($antennes as $antenne)
                            <option value="{{ $antenne->id }}">{{ $antenne->nom }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="etiquette">Employé</label>
                <div class="champ-icone">
                    <x-icone nom="magnifying-glass" />
                    <input type="search" wire:model.live.debounce.300ms="recherche" class="champ" placeholder="Nom, prénom ou matricule">
                </div>
            </div>
            <div>
                <label class="etiquette">Afficher</label>
                <select wire:model.live="filtre" class="champ">
                    <option value="tous">Tous les employés</option>
                    <option value="anomalies">Avec retards ou absences seulement</option>
                </select>
            </div>
        </div>

        @if($erreurPeriode)
            <p class="erreur">{{ $erreurPeriode }}</p>
        @endif
    </div>

    @if($dispenses->isNotEmpty())
        <p class="text-sm text-tertiaire">
            <x-icone nom="information-circle" class="inline h-4 w-4 align-text-bottom" />
            {{ $dispenses->count() }} {{ $dispenses->count() > 1 ? 'employés dispensés de pointage ne figurent' : 'employé dispensé de pointage ne figure' }} pas dans ce rapport :
            {{ $dispenses->take(8)->map(fn ($employe) => $employe->nomComplet())->join(', ') }}{{ $dispenses->count() > 8 ? '…' : '' }}.
        </p>
    @endif

    @if($joursSansDonnees !== [])
        {{-- Fermée, l'alerte le reste dans ce navigateur tant que la liste des jours ne change pas (clé = les jours). --}}
        <div class="message-attention relative pe-10"
             x-data="{
                 cle: @js('alerte-jours-sans-pointage:'.md5(collect($joursSansDonnees)->map(fn ($jour) => $jour->toDateString())->join(','))),
                 ferme: false,
                 init() { try { this.ferme = localStorage.getItem(this.cle) === '1'; } catch (e) {} },
                 fermer() { this.ferme = true; try { localStorage.setItem(this.cle, '1'); } catch (e) {} },
             }"
             x-show="! ferme">
            <button type="button" x-on:click="fermer()" class="absolute end-2 top-2 rounded p-1 opacity-70 transition hover:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-attention" aria-label="Fermer cette alerte" title="Fermer cette alerte">
                <x-icone nom="x-mark" class="h-4 w-4" />
            </button>
            <p class="font-medium">
                {{ count($joursSansDonnees) }} {{ count($joursSansDonnees) > 1 ? 'jours ouvrés sans pointage importé' : 'jour ouvré sans pointage importé' }} de la pointeuse :
                {{ collect($joursSansDonnees)->take(10)->map(fn ($jour) => $jour->format('d/m/Y'))->join(', ') }}{{ count($joursSansDonnees) > 10 ? '…' : '' }}.
            </p>
            <p class="mt-1">
                Ces jours ne sont pas comptés en absence (« ? » dans la grille) : les pointages n'ont sans doute pas été importés.
                @if($peutImporter)
                    <a href="{{ route('presence.import') }}" wire:navigate class="bouton-lien-principal">Importer les pointages</a>
                @endif
            </p>
        </div>
    @endif

    @if($erreurPeriode === null && $lignes !== [])
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="indicateur">
                <div class="flex items-start justify-between gap-3">
                    <p class="indicateur-libelle">Taux de présence</p>
                    <span class="icone-mise-en-avant"><x-icone nom="check-badge" /></span>
                </div>
                <p class="indicateur-valeur">{{ $synthese['taux_presence'] !== null ? number_format($synthese['taux_presence'], 0).' %' : '—' }}</p>
                <p class="mt-1 text-sm text-tertiaire">
                    @if($synthese['taux_presence'] !== null)
                        {{ $synthese['jours_presence'] }} {{ $synthese['jours_presence'] > 1 ? 'jours' : 'jour' }} de présence sur {{ $synthese['jours_attendus'] }} attendu{{ $synthese['jours_attendus'] > 1 ? 's' : '' }}
                    @else
                        aucun jour de travail à évaluer
                    @endif
                </p>
            </div>
            <div class="indicateur">
                <div class="flex items-start justify-between gap-3">
                    <p class="indicateur-libelle">Retards</p>
                    <span class="icone-mise-en-avant"><x-icone nom="clock" /></span>
                </div>
                <p class="indicateur-valeur">{{ $synthese['retards'] }}</p>
                <p class="mt-1 text-sm text-tertiaire">sur {{ $synthese['employes'] }} employé{{ $synthese['employes'] > 1 ? 's' : '' }}</p>
            </div>
            <div class="indicateur">
                <div class="flex items-start justify-between gap-3">
                    <p class="indicateur-libelle">Absences non justifiées</p>
                    <span class="icone-mise-en-avant"><x-icone nom="x-mark" /></span>
                </div>
                <p class="indicateur-valeur">{{ $synthese['absences'] }}</p>
                <p class="mt-1 text-sm text-tertiaire">et {{ $synthese['absences_justifiees'] }} justifiée{{ $synthese['absences_justifiees'] > 1 ? 's' : '' }}</p>
            </div>
            <div class="indicateur">
                <div class="flex items-start justify-between gap-3">
                    <p class="indicateur-libelle">Congés</p>
                    <span class="icone-mise-en-avant"><x-icone nom="calendar-days" /></span>
                </div>
                <p class="indicateur-valeur">{{ $synthese['conges'] }}<span class="text-base font-medium text-tertiaire"> j</span></p>
                <p class="mt-1 text-sm text-tertiaire">{{ $synthese['mises_a_pied'] }} j de mise à pied</p>
            </div>
        </div>
    @endif

    @if($detailCellule)
        <x-modale contexte="Rapport de présence" :titre="$detailCellule['employe']->nomComplet()" :sous-titre="ucfirst($detailCellule['jour']->locale('fr')->isoFormat('dddd D MMMM YYYY')).' · '.($detailCellule['employe']->departement?->nom ?? 'Sans département')" fermer="fermerCellule" largeur="sm">
            <div>
                <div class="modale-corps">
                    <div class="flex items-center gap-3">
                        <span class="cellule-presence badge-{{ $detailCellule['statut']->varianteCellule() }} h-9 w-9 text-sm">{{ $detailCellule['statut']->abreviation() }}</span>
                        <p class="text-base font-semibold text-ink">{{ $detailCellule['statut']->libelle() }}</p>
                    </div>

                    <dl class="mt-4 space-y-3 text-sm">
                        @if($detailCellule['pointage'])
                            <div>
                                <dt class="text-xs font-medium text-tertiaire">Pointage</dt>
                                <dd class="mt-1 text-ink">arrivée {{ $detailCellule['pointage']->heureArriveeCourte() ?? '—' }} · départ {{ $detailCellule['pointage']->heureDepartCourte() ?? '—' }}
                                    <span class="sous-ligne">{{ $detailCellule['pointage']->source->libelle() }}@if($detailCellule['pointage']->commentaire) · {{ $detailCellule['pointage']->commentaire }}@endif</span>
                                </dd>
                            </div>
                        @endif
                        @if($detailCellule['passages'] !== [])
                            <div>
                                <dt class="text-xs font-medium text-tertiaire">Badgeages de la pointeuse</dt>
                                <dd class="mt-1">
                                    <ul class="space-y-0.5 text-ink">
                                        @foreach($detailCellule['passages'] as $passage)
                                            <li class="flex items-baseline gap-2">
                                                <span class="font-semibold tabular-nums">{{ $passage['heure'] }}</span>
                                                @if($passage['libelle'])
                                                    <span class="sous-ligne">{{ $passage['libelle'] }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </dd>
                            </div>
                        @endif
                        @if($detailCellule['conge'])
                            <div>
                                <dt class="text-xs font-medium text-tertiaire">Congé approuvé</dt>
                                <dd class="mt-1 text-ink">{{ $detailCellule['conge']->type->libelle() }} du {{ $detailCellule['conge']->date_debut->format('d/m/Y') }} au {{ $detailCellule['conge']->date_fin->format('d/m/Y') }}</dd>
                            </div>
                        @endif
                        @if($detailCellule['justificatif'])
                            <div>
                                <dt class="text-xs font-medium text-tertiaire">Justificatif d'absence · {{ $detailCellule['justificatif']->statut->libelle() }}</dt>
                                <dd class="mt-1 text-ink">{{ $detailCellule['justificatif']->motif }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
                <div class="modale-pied">
                    <p class="text-sm text-tertiaire">{{ $detailCellule['peutAgir'] ? 'Vous pouvez corriger ce jour.' : 'Consultation seule.' }}</p>
                    <div class="modale-pied-actions">
                        <button type="button" wire:click="fermerCellule" class="bouton-secondaire">Fermer</button>
                        @if($detailCellule['peutAgir'])
                            @if($detailCellule['statut'] === \App\Enums\StatutPresence::Absence)
                                <a href="{{ route('presence.justificatifs', ['employe' => $detailCellule['employe']->id, 'date' => $detailCellule['jour']->toDateString()]) }}" wire:navigate class="bouton-secondaire">Enregistrer une justification</a>
                            @endif
                            <a href="{{ route('presence.saisie', ['employe' => $detailCellule['employe']->id, 'date' => $detailCellule['jour']->toDateString()]) }}" wire:navigate class="bouton-principal">Corriger le pointage</a>
                        @endif
                    </div>
                </div>
            </div>
        </x-modale>
    @endif

    <div class="tableau-conteneur">
        <table class="tableau tableau-grille w-auto min-w-full">
            <thead>
                <tr>
                    <th class="sticky left-0 z-10 bg-fond">Employé</th>
                    @foreach($jours as $jour)
                        <th class="compact {{ in_array($jour->dayOfWeekIso, $parametres->joursWeekend(), true) ? 'opacity-60' : '' }}">
                            <span class="block text-[10px]">{{ ucfirst($jour->locale('fr')->isoFormat('dd')) }}</span>
                            <span class="block">{{ $jour->format('d') }}</span>
                        </th>
                    @endforeach
                    <th class="compact" title="Jours de présence, retards compris">Prés.</th>
                    <th class="compact" title="Jours de présence en retard">Ret.</th>
                    <th class="compact" title="Absences non justifiées">Abs.</th>
                    <th class="compact" title="Absences justifiées">Just.</th>
                    <th class="compact" title="Jours de congé approuvé">Cong.</th>
                    @if($avecMisesAPied)
                        <th class="compact" title="Jours de mise à pied">M.à.p.</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($lignes as $ligne)
                    <tr wire:key="ligne-{{ $ligne['employe']->id }}">
                        <td class="sticky left-0 z-10 whitespace-nowrap bg-white">
                            <div class="identite identite-bornee">
                                <x-avatar :nom="$ligne['employe']->nomComplet()" :photo="$ligne['employe']->photoUrl()" taille="sm" />
                                <div class="min-w-0">
                                    <span class="identite-nom">{{ $ligne['employe']->nomComplet() }}</span>
                                    <span class="sous-ligne" title="{{ collect([$ligne['employe']->antenne?->nom, $ligne['employe']->departement?->nom])->filter()->join(' · ') }}">@if($ligne['employe']->antenne){{ $ligne['employe']->antenne->nom }} · @endif{{ $ligne['employe']->departement?->nom ?? 'Sans département' }}</span>
                                </div>
                            </div>
                        </td>
                        @foreach($ligne['jours'] as $date => $cellule)
                            @php($pointage = $cellule['pointage'])
                            @php($nonTravaille = in_array($cellule['statut'], [\App\Enums\StatutPresence::Weekend, \App\Enums\StatutPresence::Ferie], true))
                            @php($titreCellule = \Carbon\Carbon::parse($date)->format('d/m/Y').' : '.$cellule['statut']->libelle().($pointage ? ' (arrivée '.($pointage->heureArriveeCourte() ?? '—').', départ '.($pointage->heureDepartCourte() ?? '—').')' : ''))
                            {{-- Weekend et jours fériés : une colonne grisée, sans lettre répétée sur chaque ligne. --}}
                            <td class="compact {{ $nonTravaille ? 'bg-fond' : '' }}" @if($nonTravaille) title="{{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} : {{ $cellule['statut']->libelle() }}" @endif>
                                @unless($nonTravaille)
                                    @if($cellule['statut'] === \App\Enums\StatutPresence::NonApplicable)
                                        <span class="cellule-presence badge-{{ $cellule['statut']->varianteCellule() }}" title="{{ $titreCellule }}">{{ $cellule['statut']->abreviation() }}</span>
                                    @else
                                        <button type="button" wire:click="ouvrirCellule({{ $ligne['employe']->id }}, '{{ $date }}')"
                                                class="cellule-presence badge-{{ $cellule['statut']->varianteCellule() }} cursor-pointer"
                                                title="{{ $titreCellule }}">{{ $cellule['statut']->abreviation() }}</button>
                                    @endif
                                @endunless
                            </td>
                        @endforeach
                        <td class="compact tabular-nums">{{ $ligne['totaux']['present'] + $ligne['totaux']['retard'] }}</td>
                        <td class="compact tabular-nums {{ $ligne['totaux']['retard'] > 0 ? 'text-attention' : 'secondaire' }}">{{ $ligne['totaux']['retard'] }}</td>
                        <td class="compact tabular-nums {{ $ligne['totaux']['absence'] > 0 ? 'text-danger' : 'secondaire' }}">{{ $ligne['totaux']['absence'] }}</td>
                        <td class="compact tabular-nums {{ $ligne['totaux']['absence_justifiee'] > 0 ? 'text-attention' : 'secondaire' }}">{{ $ligne['totaux']['absence_justifiee'] }}</td>
                        <td class="compact tabular-nums {{ $ligne['totaux']['conge'] > 0 ? 'text-ink' : 'secondaire' }}">{{ $ligne['totaux']['conge'] }}</td>
                        @if($avecMisesAPied)
                            <td class="compact tabular-nums {{ $ligne['totaux']['mise_a_pied'] > 0 ? 'text-danger' : 'secondaire' }}">{{ $ligne['totaux']['mise_a_pied'] }}</td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($jours) + ($avecMisesAPied ? 7 : 6) }}" class="vide"><x-icone nom="magnifying-glass" class="mx-auto mb-3 block h-8 w-8 text-bordure-forte" />
                            {{ $erreurPeriode ? 'Corrigez la période pour afficher le rapport.' : 'Aucun employé ne correspond à ces critères.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($paginateur->total() > 0)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-tertiaire">
                Employés {{ $paginateur->firstItem() }} à {{ $paginateur->lastItem() }} sur {{ $paginateur->total() }}
                · {{ $paginateur->total() }} employé{{ $paginateur->total() > 1 ? 's' : '' }} dans ce périmètre
            </p>
            @if($paginateur->hasPages())
                <nav class="flex items-center gap-2" aria-label="Pagination du rapport">
                    <button type="button" wire:click="previousPage" @disabled($paginateur->onFirstPage()) class="bouton-secondaire">Précédent</button>
                    <span class="px-1 text-sm text-secondaire">Page {{ $paginateur->currentPage() }} sur {{ $paginateur->lastPage() }}</span>
                    <button type="button" wire:click="nextPage" @disabled(! $paginateur->hasMorePages()) class="bouton-secondaire">Suivant</button>
                </nav>
            @endif
        </div>
    @endif

    <div class="flex flex-wrap gap-x-4 gap-y-2 text-xs text-secondaire">
        @foreach($statuts as $statut)
            <span class="inline-flex items-center gap-1.5">
                <span class="cellule-presence badge-{{ $statut->varianteCellule() }} h-5 w-5">{{ $statut->abreviation() }}</span>
                {{ $statut->libelle() }}
            </span>
        @endforeach
    </div>
</x-page>
