<x-page titre="Import des pointages" :sous-titre="$synchronisation ? 'Les pointages se synchronisent automatiquement avec la pointeuse, chaque minute. Le fichier CSV ne sert plus qu\'à rattraper une période manquante.' : 'Fichier CSV exporté par la pointeuse, à importer une fois par semaine. Format attendu (provisoire) : colonnes matricule_pointeuse;date;heure;type, voir docs/format-import-pointages.md.'">
    <x-slot name="actions">
        <button wire:click="nouveau" class="bouton-principal"><x-icone nom="arrow-up-tray" class="h-4 w-4" />Importer un fichier</button>
    </x-slot>

    @if($formulaireOuvert)
        <x-modale contexte="Présence" titre="Importer un fichier de pointeuse" sous-titre="Les lignes dont le matricule est inconnu sont signalées sans bloquer le reste de l'import." largeur="lg">
            <form wire:submit="importer">
                <div class="modale-corps">
                    <x-section-formulaire titre="Fichier" description="Export CSV de la machine à empreinte, 5 Mo maximum. Un fichier peut couvrir toute une semaine : les journées déjà importées sont fusionnées, sans doublon.">
                        <div class="sm:col-span-6">
                            <input id="fichier" type="file" wire:model="fichier" accept=".csv,.txt,text/csv" class="sr-only">
                            <label for="fichier" class="zone-fichier">
                                <span class="icone-mise-en-avant text-accent"><x-icone nom="document-arrow-up" /></span>
                                @if($fichier)
                                    <span class="text-sm font-semibold text-ink">{{ $fichier->getClientOriginalName() }}</span>
                                    <span class="text-sm text-tertiaire">Cliquez pour choisir un autre fichier</span>
                                @else
                                    <span class="text-sm font-semibold text-accent">Cliquez pour choisir un fichier CSV</span>
                                    <span class="text-sm text-tertiaire">Extensions .csv ou .txt</span>
                                @endif
                                <span class="text-sm text-tertiaire" wire:loading wire:target="fichier">Envoi du fichier…</span>
                            </label>
                            @error('fichier') <p class="erreur">{{ $message }}</p> @enderror
                        </div>
                    </x-section-formulaire>

                    <x-section-formulaire titre="Format attendu" description="Format provisoire, à ajuster lorsque l'export réel de la machine sera connu.">
                        <div class="sm:col-span-6">
                            <p class="text-sm text-secondaire">Une ligne d'en-tête puis une ligne par passage de badge, séparées par des points-virgules :</p>
                            <pre class="mt-3 overflow-x-auto rounded-lg bg-fond p-4 text-xs text-ink">matricule_pointeuse;date;heure;type
A001;2026-09-14;07:58;entree
A001;2026-09-14;17:31;sortie</pre>
                            <p class="aide">La première entrée et la dernière sortie de chaque jour forment le pointage de l'employé.</p>
                        </div>
                    </x-section-formulaire>
                </div>
                <div class="modale-pied">
                    <p class="text-sm text-tertiaire">Documentation : docs/format-import-pointages.md</p>
                    <div class="modale-pied-actions">
                        <button type="button" wire:click="annuler" class="bouton-secondaire">Annuler</button>
                        <button type="submit" class="bouton-principal" wire:loading.attr="disabled" wire:target="importer, fichier">
                            <span wire:loading.remove wire:target="importer">Importer</span>
                            <span wire:loading wire:target="importer">Import en cours…</span>
                        </button>
                    </div>
                </div>
            </form>
        </x-modale>
    @endif

    @if($synchronisation)
        {{-- Synchronisation automatique : le logiciel de la pointeuse est relu chaque minute. --}}
        @php($enPanne = $synchronisation->estEnPanne())
        <div class="{{ $enPanne ? 'message-attention' : 'message-succes' }} max-w-3xl space-y-1">
            <p class="font-medium">Synchronisation automatique avec la pointeuse</p>
            @if($synchronisation->derniere_reussite_at)
                <p>Dernière synchronisation réussie : {{ $synchronisation->derniere_reussite_at->format('d/m/Y à H:i') }} ({{ $synchronisation->derniere_reussite_at->diffForHumans() }}), {{ $synchronisation->pointages_lus }} passage(s) de badge lu(s) aujourd'hui.</p>
            @else
                <p>Aucune synchronisation n'a encore réussi.</p>
            @endif
            @if($synchronisation->dernier_message)
                <p>Dernière erreur ({{ $synchronisation->echecs_consecutifs }} échec(s) de suite) : {{ $synchronisation->dernier_message }}</p>
            @endif
            @if($enPanne)
                <p>Les pointages ne sont plus à jour. En attendant, vous pouvez importer le fichier de la pointeuse.</p>
            @else
                <p>Les pointages se mettent à jour chaque minute : l'import d'un fichier n'est plus nécessaire, sauf pour rattraper une période manquante.</p>
            @endif
            <p><button type="button" wire:click="synchroniserMaintenant" wire:loading.attr="disabled" wire:target="synchroniserMaintenant" class="bouton-lien-principal"><span wire:loading.remove wire:target="synchroniserMaintenant">Synchroniser maintenant</span><span wire:loading wire:target="synchroniserMaintenant">Synchronisation en cours…</span></button></p>
        </div>

        @if($informationSynchronisation)
            <div class="{{ $erreurSynchronisation ? 'message-erreur' : 'message-succes' }} max-w-3xl">{{ $informationSynchronisation }}</div>
        @endif

        @if(! empty($synchronisation->matricules_inconnus))
            <div class="message-attention max-w-3xl space-y-1">
                <p class="font-medium">{{ count($synchronisation->matricules_inconnus) }} matricule(s) lu(s) dans la pointeuse sont inconnus de l'application</p>
                <p>{{ implode(', ', array_slice($synchronisation->matricules_inconnus, 0, 15)) }}{{ count($synchronisation->matricules_inconnus) > 15 ? '…' : '' }}. Renseignez le « matricule pointeuse » de ces employés dans leur fiche : leurs pointages ne sont pas pris en compte tant qu'ils sont inconnus.</p>
            </div>
        @endif
    @else
    {{-- Rythme hebdomadaire : jusqu'où les pointages sont importés, et un rappel au-delà de sept jours. --}}
    <div class="{{ $enRetard ? 'message-attention' : 'message-succes' }} max-w-3xl space-y-1">
        @if($dernierJourImporte)
            <p class="font-medium">Dernier jour importé : {{ $dernierJourImporte->format('d/m/Y') }} · il y a {{ $joursDepuisLeDernierImport }} {{ $joursDepuisLeDernierImport > 1 ? 'jours' : 'jour' }}</p>
            <p>
                @if($enRetard)
                    Import en retard : les pointages n'ont pas été importés depuis {{ $joursDepuisLeDernierImport }} jours. Exportez le fichier de la pointeuse et importez-le ici.
                @else
                    Les pointages sont à jour pour cette semaine. Prochain import conseillé dans la semaine qui suit.
                @endif
            </p>
        @else
            <p class="font-medium">Aucun pointage n'a encore été importé.</p>
            <p>Exportez le fichier de la pointeuse et importez-le ici : un import par semaine suffit.</p>
        @endif
    </div>
    @endif

    @if($dernierImport)
        <div class="{{ $dernierImport->nombre_erreurs > 0 ? 'message-attention' : 'message-succes' }} max-w-3xl space-y-1">
            <p class="font-medium">Import de « {{ $dernierImport->nom_fichier }} » terminé</p>
            <p>{{ $dernierImport->nombre_lignes_traitees }} ligne(s) traitée(s), {{ $dernierImport->nombre_erreurs }} erreur(s).</p>
            <p>{{ $pointagesCrees }} pointage(s) créé(s), {{ $pointagesMisAJour }} mis à jour, {{ $joursIgnores }} journée(s) ignorée(s) car déjà saisie(s) manuellement.</p>
        </div>
    @endif

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Fichier</th>
                    <th>Période couverte</th>
                    <th>Importé par</th>
                    <th class="montant">Lignes traitées</th>
                    <th>Pointages</th>
                    <th>Erreurs</th>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($imports as $import)
                    <tr wire:key="import-{{ $import->id }}">
                        <td class="secondaire whitespace-nowrap">{{ $import->created_at->format('d/m/Y H:i') }}</td>
                        <td class="font-medium">{{ $import->nom_fichier }}</td>
                        <td class="secondaire whitespace-nowrap">
                            @if($import->date_debut && $import->date_fin)
                                du {{ $import->date_debut->format('d/m/Y') }} au {{ $import->date_fin->format('d/m/Y') }}
                                <span class="sous-ligne">{{ (int) $import->date_debut->diffInDays($import->date_fin) + 1 }} jour(s)</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="secondaire">{{ $import->importePar?->name ?? ($import->importe_par_id === null && str_starts_with($import->nom_fichier, 'Synchronisation') ? 'Automatique' : '—') }}</td>
                        <td class="montant">{{ $import->importe_par_id === null && str_starts_with($import->nom_fichier, 'Synchronisation') ? '—' : $import->nombre_lignes_traitees }}</td>
                        <td class="secondaire whitespace-nowrap">
                            {{ $import->pointages_crees }} créés · {{ $import->pointages_mis_a_jour }} mis à jour
                            @if($import->jours_ignores > 0)
                                <span class="sous-ligne">{{ $import->jours_ignores }} journée(s) ignorée(s)</span>
                            @endif
                        </td>
                        <td><x-badge :variante="$import->nombre_erreurs > 0 ? 'danger' : 'succes'" :point="false">{{ $import->nombre_erreurs }}</x-badge></td>
                        <td class="actions">
                            @if($import->nombre_erreurs > 0)
                                <button wire:click="voirDetails({{ $import->id }})" class="bouton-lien">
                                    {{ $detailsImportId === $import->id ? 'Masquer les erreurs' : 'Voir les erreurs' }}
                                </button>
                            @endif
                        </td>
                    </tr>
                    @if($importDetaille && $importDetaille->id === $import->id)
                        <tr wire:key="details-{{ $import->id }}">
                            <td colspan="8" class="bg-fond">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="text-left text-secondaire">
                                            <th class="w-16 py-1.5 pe-2 font-medium">Ligne</th>
                                            <th class="py-1.5 pe-2 font-medium">Erreur</th>
                                            <th class="py-1.5 font-medium">Contenu</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-bordure">
                                        @foreach($importDetaille->erreurs_detail ?? [] as $erreur)
                                            <tr>
                                                <td class="py-1.5 pe-2 text-secondaire">{{ $erreur['ligne'] ?? '—' }}</td>
                                                <td class="py-1.5 pe-2 text-danger">{{ $erreur['message'] }}</td>
                                                <td class="py-1.5 text-secondaire">{{ $erreur['contenu'] ?? '' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="8" class="vide"><x-icone nom="magnifying-glass" class="mx-auto mb-3 block h-8 w-8 text-bordure-forte" />Aucun import pour l'instant.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-page>
