<x-page titre="Antennes" sous-titre="Les lieux de travail : le siège et les antennes régionales. Chaque employé y est rattaché depuis son dossier ; c'est une information de localisation, sans effet sur les droits.">
    <x-slot name="actions">
        <button wire:click="nouveau" class="bouton-principal"><x-icone nom="plus" class="h-4 w-4" />Ajouter une antenne</button>
    </x-slot>

    @if($formulaireOuvert)
        <x-modale contexte="Antennes" :titre="$editId ? 'Modifier l\'antenne' : 'Nouvelle antenne'" sous-titre="Nom et localité de l'antenne." largeur="sm">
            <form wire:submit="enregistrer">
                <div class="modale-corps">
                    <x-section-formulaire titre="Antenne" description="Le nom s'affiche dans le dossier des employés, le rapport de présence et le tableau de bord.">
                        <div class="sm:col-span-6">
                            <label for="antenne-nom" class="etiquette">Nom *</label>
                            <div class="champ-icone">
                                <x-icone nom="map-pin" />
                                <input id="antenne-nom" type="text" wire:model="nom" class="champ" placeholder="Antenne de Tadjourah">
                            </div>
                            @error('nom') <p class="erreur">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-6">
                            <label for="antenne-localite" class="etiquette">Localité</label>
                            <input id="antenne-localite" type="text" wire:model="localite" class="champ" placeholder="Tadjourah">
                            @error('localite') <p class="erreur">{{ $message }}</p> @enderror
                        </div>
                        <div class="border-t border-bordure pt-5 sm:col-span-6">
                            <x-interrupteur id="antenne-actif" wire:model="actif" titre="Antenne active" description="Une antenne inactive n'est plus proposée dans le formulaire des employés ; ceux qui y sont rattachés la gardent." />
                        </div>
                    </x-section-formulaire>
                </div>
                <div class="modale-pied">
                    <p class="text-sm text-tertiaire">* Champ obligatoire</p>
                    <div class="modale-pied-actions">
                        <button type="button" wire:click="annuler" class="bouton-secondaire">Annuler</button>
                        <button type="submit" class="bouton-principal">{{ $editId ? 'Enregistrer les modifications' : 'Créer l\'antenne' }}</button>
                    </div>
                </div>
            </form>
        </x-modale>
    @endif

    @error('suppression')
        <div class="message-erreur">{{ $message }}</div>
    @enderror

    @if($information)
        <div class="message-succes">{{ $information }}</div>
    @endif

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <x-entete-triable colonne="nom" :tri="$tri" :sens="$sens">Nom</x-entete-triable>
                    <x-entete-triable colonne="localite" :tri="$tri" :sens="$sens">Localité</x-entete-triable>
                    <x-entete-triable colonne="employes" :tri="$tri" :sens="$sens">Employés</x-entete-triable>
                    <x-entete-triable colonne="actif" :tri="$tri" :sens="$sens">Statut</x-entete-triable>
                    <th class="actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($antennes as $antenne)
                    <tr wire:key="antenne-{{ $antenne->id }}">
                        <td>
                            <div class="identite">
                                <span class="icone-mise-en-avant h-9 w-9"><x-icone nom="map-pin" class="h-4 w-4" /></span>
                                <span class="identite-nom">{{ $antenne->nom }}</span>
                            </div>
                        </td>
                        <td class="secondaire">{{ $antenne->localite ?? '—' }}</td>
                        <td class="secondaire">
                            @if($antenne->employes_count > 0 && auth()->user()->peutConsulterPersonnel())
                                <a href="{{ route('employes.index', ['antenne' => $antenne->id]) }}" wire:navigate class="hover:text-accent">{{ $antenne->employes_count }}</a>
                            @else
                                0
                            @endif
                        </td>
                        <td><x-badge :variante="$antenne->actif ? 'succes' : 'neutre'">{{ $antenne->actif ? 'Active' : 'Inactive' }}</x-badge></td>
                        <td class="actions">
                            <div class="actions-icones">
                                <x-bouton-icone icone="pencil-square" libelle="Modifier" wire:click="editer({{ $antenne->id }})" />
                                @if($antenne->actif)
                                    <x-bouton-icone icone="x-mark" libelle="Désactiver" wire:click="basculerActivite({{ $antenne->id }})" wire:confirm="Désactiver « {{ $antenne->nom }} » ? Elle ne sera plus proposée dans le formulaire des employés ; ceux qui y sont rattachés la gardent." />
                                @else
                                    <x-bouton-icone icone="check-badge" libelle="Réactiver" variante="succes" wire:click="basculerActivite({{ $antenne->id }})" />
                                @endif
                                @if($antenne->employes_count === 0)
                                    <x-bouton-icone icone="trash" libelle="Supprimer" variante="danger" wire:click="supprimer({{ $antenne->id }})" wire:confirm="Êtes-vous sûr de vouloir supprimer cette antenne ?" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="vide"><x-icone nom="map-pin" class="mx-auto mb-3 block h-8 w-8 text-bordure-forte" />Aucune antenne pour l'instant. Ajoutez le siège et les antennes régionales, puis rattachez-y les employés.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-page>
