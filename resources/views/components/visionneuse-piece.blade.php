@props(['url', 'chemin', 'nom', 'libelle', 'icone' => 'document-text', 'variante' => 'neutre'])
{{--
    Ouvre une pièce déposée (PDF ou image) sans la télécharger : un clic l'affiche dans une fenêtre sur la
    page, un clic du milieu ou le lien de la fenêtre l'ouvre dans un onglet séparé, et le téléchargement
    reste proposé. Le cadre n'est chargé qu'à l'ouverture. Un fichier que le navigateur ne sait pas afficher
    (Word) garde le téléchargement direct. Sans JavaScript, le lien ouvre simplement la pièce dans un onglet.
--}}
@php($type = \App\Services\Documents\ReponseDePiece::typeAffichable($chemin))
@if($type === null)
    <x-bouton-icone icone="arrow-down-tray" libelle="Télécharger le fichier" :href="$url" :variante="$variante" />
@else
    <span x-data="{ ouvert: false }" class="inline-flex">
        <x-bouton-icone :icone="$icone" :libelle="$libelle" :href="$url" :variante="$variante" target="_blank" rel="noopener" x-on:click.prevent="ouvert = true" />
        <template x-if="ouvert">
            <div class="modale-plein-ecran fixed inset-0 z-50" x-trap.noscroll="ouvert" x-on:keydown.escape.window="ouvert = false" role="dialog" aria-modal="true" aria-label="{{ $nom }}">
                <div class="modale-entete modale-aligne flex flex-wrap items-center justify-between gap-3" style="--largeur-modale: 90rem;">
                    <p class="min-w-0 truncate text-base font-semibold text-ink">{{ $nom }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="bouton-secondaire">Ouvrir dans un onglet</a>
                        <a href="{{ $url }}?telecharger=1" class="bouton-secondaire"><x-icone nom="arrow-down-tray" class="h-4 w-4" />Télécharger</a>
                        <button type="button" x-on:click="ouvert = false" class="bouton-icone" aria-label="Fermer" title="Fermer (Échap)">
                            <x-icone nom="x-mark" class="h-6 w-6" />
                        </button>
                    </div>
                </div>
                <div class="visionneuse-corps">
                    @if($type === 'pdf')
                        <iframe src="{{ $url }}" title="{{ $nom }}"></iframe>
                    @else
                        <img src="{{ $url }}" alt="{{ $nom }}">
                    @endif
                </div>
            </div>
        </template>
    </span>
@endif
