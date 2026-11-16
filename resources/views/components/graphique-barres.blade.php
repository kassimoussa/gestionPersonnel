@props(['lignes', 'titre'])
{{-- Barres horizontales triées : la plus grande valeur occupe toute la piste. Chaque ligne : libelle, valeur, texte, ton facultatif. --}}
@php
    $maximum = max(1, collect($lignes)->max('valeur'));
@endphp
<ul class="barres-liste" aria-label="{{ $titre }}">
    @foreach($lignes as $ligne)
        <li class="barre-ligne" @if($ligne['ton'] ?? null) data-ton="{{ $ligne['ton'] }}" @endif>
            <span class="truncate text-secondaire" title="{{ $ligne['libelle'] }}">{{ $ligne['libelle'] }}</span>
            <span class="barre-piste"><span class="barre-remplissage" style="width: {{ round($ligne['valeur'] / $maximum * 100, 1) }}%"></span></span>
            <span class="font-semibold tabular-nums text-ink">{{ $ligne['texte'] }}</span>
        </li>
    @endforeach
</ul>
