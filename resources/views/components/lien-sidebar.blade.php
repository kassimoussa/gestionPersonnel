@props(['href', 'actif' => false, 'icone' => null])
{{-- L'infobulle remplace le libellé quand la barre est réduite à ses icônes. --}}
<a href="{{ $href }}" wire:navigate title="{{ trim(strip_tags((string) $slot)) }}" @if($actif) aria-current="page" @endif {{ $attributes->merge(['class' => 'lien-sidebar'.($actif ? ' lien-sidebar-actif' : '')]) }}>
    @if($icone)
        <x-icone :nom="$icone" />
    @endif
    <span class="truncate">{{ $slot }}</span>
</a>
