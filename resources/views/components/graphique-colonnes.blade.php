@props(['points', 'titre', 'maximum' => 100.0])
{{--
    Colonnes en HTML pur. Chaque point : libelle (sous la colonne), valeur (null = pas de donnée, un trou),
    texte (au-dessus), ton (couleur de la colonne), infobulle et href (la colonne mène à l'écran concerné).
--}}
<div role="group" aria-label="{{ $titre }}">
    <div class="graphique-colonnes">
        @foreach($points as $point)
            @php
                $balise = ($point['href'] ?? null) ? 'a' : 'div';
                $hauteur = $point['valeur'] === null || $maximum <= 0 ? 0 : max(0, min(100, round($point['valeur'] / $maximum * 100, 1)));
            @endphp
            <{{ $balise }}
                @if($point['href'] ?? null) href="{{ $point['href'] }}" wire:navigate @endif
                @if($point['ton'] ?? null) data-ton="{{ $point['ton'] }}" @endif
                class="graphique-colonne"
                title="{{ $point['infobulle'] }}"
                aria-label="{{ $point['infobulle'] }}"
            >
                @if($point['valeur'] === null)
                    <span class="graphique-valeur graphique-valeur-absente" style="bottom: 4px">—</span>
                @else
                    <span class="graphique-barre" style="height: {{ $hauteur }}%"></span>
                    <span class="graphique-valeur" style="bottom: calc({{ $hauteur }}% + 4px)">{{ $point['texte'] }}</span>
                @endif
            </{{ $balise }}>
        @endforeach
    </div>
    <div class="graphique-etiquettes">
        @foreach($points as $point)
            <span>{{ $point['libelle'] }}</span>
        @endforeach
    </div>
</div>
