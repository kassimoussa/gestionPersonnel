@props(['libelle', 'icone', 'href' => null, 'ton' => null])
{{-- Carte d'indicateur du tableau de bord : un lien vers l'écran concerné quand il existe, sinon une simple carte. Le ton (accent, info, succes, attention, danger) colore l'icône, et le chiffre quand il dit un état. --}}
@php($balise = $href ? 'a' : 'div')
<{{ $balise }} @if($href) href="{{ $href }}" wire:navigate @endif @if($ton) data-ton="{{ $ton }}" @endif {{ $attributes->merge(['class' => 'indicateur block'.($href ? ' transition hover:border-bordure-forte hover:shadow-sm' : '')]) }}>
    <div class="flex items-start justify-between gap-3">
        <p class="indicateur-libelle">{{ $libelle }}</p>
        <span class="icone-mise-en-avant"><x-icone :nom="$icone" /></span>
    </div>
    {{ $slot }}
</{{ $balise }}>
