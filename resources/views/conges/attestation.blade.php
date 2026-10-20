<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Attestation de congé — {{ $conge->employe?->nomComplet() }}</title>
    <style>
        @include('documents.attestation.style')
    </style>
</head>
<body>
    @php
        $employe = $conge->employe;
        $civilite = $employe?->civilite();
        $heureReprise = ltrim(str_replace(':', 'h', $parametres->heureDebutTravail()), '0');
        $signataire = mb_strtoupper($parametres->signataireNom() ?? '…');
        $fonctionSignataire = $parametres->signataireFonction();
        $dateEnFrancais = fn ($date) => mb_convert_case($date->locale('fr')->isoFormat('DD MMMM YYYY'), MB_CASE_TITLE);
    @endphp

    @include('documents.attestation.entete', ['reference' => $conge->referenceAttestation(), 'dateDocument' => $conge->date_attestation])

    <h1>ATTESTATION DE CONGÉ</h1>

    <p>
        Je soussigné <span class="nom">{{ $signataire }}</span>, {{ $fonctionSignataire }}
        de {{ $parametres->nomPourDocumentsAvecArticle() }}, atteste que
        {{ $civilite ? $civilite.' ' : '' }}<span class="nom">{{ mb_strtoupper($employe?->nomComplet() ?? '—') }}</span>,
        employé{{ $employe?->sexe === 'F' ? 'e' : '' }} à {{ $parametres->nomPourDocumentsAvecArticle() }}
        @if($employe?->poste)
            en qualité {{ $employe->prepositionDuPoste() }}<span class="nom">{{ $employe->poste }}</span>
        @endif
        @if($employe?->departement)
            ({{ $employe->departement->nom }})
        @endif
        bénéficie de son {{ $conge->type->libelleAttestation() }}, et ce, à compter du
        <span class="nom">{{ $dateEnFrancais($conge->date_debut) }}</span>.
    </p>

    <p>
        La Reprise du Travail est fixée au
        <span class="nom">{{ $dateEnFrancais($reprise) }}</span> à {{ $heureReprise }}.
    </p>

    <p>Cette attestation est établie pour servir et valoir ce que de droit.</p>

    @include('documents.attestation.signature')
</body>
</html>
