@php
    $signataire = mb_strtoupper($parametres->signataireNom() ?? '…');
    $titreSignataire = mb_strtoupper($parametres->signataireFonction().' DE '.$parametres->nomPourDocumentsAvecArticle());
@endphp
<div class="signature">
    <div class="bloc-signataire">
        <div>{{ $signataire }}</div>
        <div>{{ $titreSignataire }}</div>
    </div>
    <div class="espace"></div>
</div>

@if($parametres->pied_page_documents)
    <div class="pied">{{ $parametres->pied_page_documents }}</div>
@endif
