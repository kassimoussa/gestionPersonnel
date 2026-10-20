<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Attestation de travail — {{ $employe->nomComplet() }}</title>
    <style>
        @include('documents.attestation.style')
    </style>
</head>
<body>
    @php
        $civilite = $employe->civilite();
        $accord = match ($employe->sexe) {
            'F' => 'e',
            'M' => '',
            default => '(e)',
        };
        $signataire = mb_strtoupper($parametres->signataireNom() ?? '…');
        $dateEnFrancais = fn ($jour) => mb_convert_case($jour->locale('fr')->isoFormat('DD MMMM YYYY'), MB_CASE_TITLE);
    @endphp

    @include('documents.attestation.entete', ['reference' => $attestation->reference(), 'dateDocument' => $attestation->date_attestation])

    <h1>ATTESTATION DE TRAVAIL</h1>

    <p>
        Je soussigné <span class="nom">{{ $signataire }}</span>, {{ $parametres->signataireFonction() }} de {{ $parametres->nomPourDocumentsAvecArticle() }}, certifie que
        {{ $civilite ? $civilite.' ' : '' }}<span class="nom">{{ mb_strtoupper($employe->nomComplet()) }}</span>
        est employé{{ $accord }} à {{ $parametres->nomPourDocumentsAvecArticle() }}@if($employe->poste) en qualité {{ $employe->prepositionDuPoste() }}<span class="nom">{{ $employe->poste }}</span>@endif@if($employe->departement) ({{ $employe->departement->nom }})@endif@if($employe->date_embauche) depuis le <span class="nom">{{ $dateEnFrancais($employe->date_embauche) }}</span>@endif.
    </p>

    <p>Cette attestation est établie pour servir et valoir ce que de droit.</p>

    @include('documents.attestation.signature')
</body>
</html>
