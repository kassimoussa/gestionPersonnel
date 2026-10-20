@php
    // dompdf ne sait pas écrire l'arabe : il lui est remis relié et dans l'ordre visuel.
    $arabe = app(\App\Services\Documents\ArabePourPdf::class);
    $largeurColonneArabe = 30;
    $largeurColonneFrancaise = 34;
    $pointilles = str_repeat('.', 30);
    $lignesFrancais = $parametres->lignesEnteteDocuments();
    $lignesArabes = $parametres->lignesEnteteDocumentsArabes();
    $fonctionSignataire = $parametres->signataireFonction();
    $fonctionArabe = $parametres->signataireFonctionArabe();
    $dateEnFrancais = fn ($date) => mb_convert_case($date->locale('fr')->isoFormat('DD MMMM YYYY'), MB_CASE_TITLE);
@endphp
@php
    // Une rangée par ligne d'en-tête : chaque ligne française et sa traduction partent de la même
    // hauteur et occupent le même nombre de lignes, l'arabe étant réparti sur celles du français.
    $nombreRangees = max(count($lignesFrancais), count($lignesArabes));
    $nombreTraits = count(array_filter([1, 2], fn (int $rang) => $rang < $nombreRangees));
    $rangees = [];

    for ($rang = 0; $rang < $nombreRangees; $rang++) {
        $francais = $arabe->coupe($lignesFrancais[$rang] ?? '', $largeurColonneFrancaise);
        $traduction = $arabe->coupe($lignesArabes[$rang] ?? '', $largeurColonneArabe);

        if ($traduction !== [] && count($traduction) < count($francais)) {
            $traduction = $arabe->equilibre($lignesArabes[$rang], count($francais));
        }

        $rangees[$rang] = ['francais' => $francais, 'arabe' => array_map(fn (string $ligne) => $arabe->visuel($ligne), $traduction)];
    }
@endphp
<table class="entete">
    @for($rang = 0; $rang < $nombreRangees; $rang++)
        <tr>
            <td class="colonne francais {{ $rang < 2 ? 'fort' : '' }}">
                @foreach($rangees[$rang]['francais'] as $ligne)
                    <div>{{ $ligne }}</div>
                @endforeach
            </td>
            @if($rang === 0)
                <td class="logo" rowspan="{{ $nombreRangees + $nombreTraits }}">
                    @if($parametres->logoDataUri())
                        <img src="{{ $parametres->logoDataUri() }}" alt="">
                    @else
                        <img src="{{ $parametres->marqueParDefautDataUri() }}" alt="">
                        <div class="marque">{{ $parametres->nom_application }}</div>
                    @endif
                </td>
            @endif
            <td class="colonne arabe {{ $rang < 2 ? 'fort' : '' }}">
                @foreach($rangees[$rang]['arabe'] as $ligne)
                    <div>{{ $ligne }}</div>
                @endforeach
            </td>
        </tr>
        @if($rang === 1 || $rang === 2)
            <tr>
                <td class="separateur francais"><div class="trait"></div></td>
                <td class="separateur arabe"><div class="trait"></div></td>
            </tr>
        @endif
    @endfor
</table>

<table class="references">
    <tr>
        <td class="colonne">Réf : {{ $reference !== null ? 'N° '.$reference : $pointilles }}</td>
        <td></td>
        <td class="colonne arabe">{{ $lignesArabes !== [] ? $arabe->visuel('رقم : '.($reference ?? $pointilles)) : '' }}</td>
    </tr>
    <tr>
        <td class="colonne">Date : {{ $dateDocument ? $dateEnFrancais($dateDocument) : '' }}</td>
        <td></td>
        <td class="colonne arabe">{{ $lignesArabes !== [] ? $arabe->visuel('تاريخ : '.$dateDocument?->locale('ar')->isoFormat('DD MMMM YYYY')) : '' }}</td>
    </tr>
    <tr class="fonction">
        <td class="colonne">Le {{ $fonctionSignataire }}</td>
        <td></td>
        <td class="colonne arabe">{{ $lignesArabes !== [] && $fonctionArabe ? $arabe->visuel($fonctionArabe) : '' }}</td>
    </tr>
</table>
