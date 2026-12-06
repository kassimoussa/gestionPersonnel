<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport de présence — du {{ $debut->format('d/m/Y') }} au {{ $fin->format('d/m/Y') }}</title>
    <style>
        @page { margin: 8mm 8mm 10mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #111827; }
        h1 { margin: 0 0 1mm; font-size: 13pt; }
        .sous-titre { margin: 0 0 3mm; color: #4b5563; font-size: 8pt; }
        .synthese { width: 100%; margin-bottom: 3mm; border-collapse: separate; border-spacing: 2mm 0; table-layout: fixed; }
        .synthese td { border: 1px solid #d1d5db; padding: 1.5mm 2mm; }
        .synthese .valeur { font-size: 12pt; font-weight: bold; }
        .synthese .libelle { color: #4b5563; font-size: 7pt; }
        .alerte { margin-bottom: 3mm; border: 1px solid #fedf89; background: #fffaeb; padding: 1.5mm 2mm; color: #93370d; font-size: 7pt; }
        .rapport { width: 100%; border-collapse: collapse; }
        .rapport thead { display: table-header-group; }
        .rapport tr { page-break-inside: avoid; }
        .rapport th, .rapport td { border: 0.5pt solid #d1d5db; padding: 0.4mm 0; text-align: center; font-size: 6.5pt; }
        .rapport th { background: #f3f4f6; font-weight: bold; }
        .rapport th.nom, .rapport td.nom { width: {{ $avecGrille ? '40mm' : '90mm' }}; padding-left: 1mm; text-align: left; }
        .rapport td.nom .departement { display: block; color: #6b7280; font-size: 5.5pt; }
        .rapport th.jour { width: 5.2mm; font-size: 5.5pt; font-weight: normal; }
        .rapport th.jour .numero { display: block; font-size: 6.5pt; font-weight: bold; }
        .rapport .total { width: 8mm; }
        .rapport td.total { font-size: 7pt; }
        .legende { margin-top: 3mm; font-size: 6.5pt; color: #4b5563; }
        .legende span.pastille { display: inline-block; width: 4mm; padding: 0.3mm 0; margin-left: 2mm; text-align: center; font-weight: bold; }
        .note { margin-top: 2mm; font-size: 7pt; color: #4b5563; }
        .rapport td.cellule { font-weight: bold; }
        @foreach($statuts as $statut)
        .s-{{ $statut->value }} { background: {{ $statut->couleursPdf()['fond'] }}; color: {{ $statut->couleursPdf()['texte'] }}; }
        @endforeach
        .rapport th.jour-weekend { background: #e5e7eb; color: #6b7280; }
    </style>
</head>
<body>
    @php
        $weekend = $parametres->joursWeekend();
        // Weekend et jours fériés : une cellule grisée, sans lettre répétée sur chaque ligne.
        $sansLettre = ['weekend' => true, 'ferie' => true];
        $dateEnFrancais = fn ($jour) => ucfirst($jour->locale('fr')->isoFormat('dd'));
    @endphp

    <h1>Rapport de présence</h1>
    <p class="sous-titre">
        du {{ $debut->format('d/m/Y') }} au {{ $fin->format('d/m/Y') }} · {{ $perimetre }}
        @if($antenne !== null) · antenne « {{ $antenne }} » @endif
        @if($recherche !== '') · recherche « {{ $recherche }} » @endif
        @if($seulementAnomalies) · seulement les employés avec des retards ou absences @endif
        · édité le {{ $genereLe->format('d/m/Y') }} par {{ $genereePar }}
    </p>

    <table class="synthese">
        <tr>
            <td>
                <div class="libelle">Taux de présence</div>
                <div class="valeur">{{ $synthese['taux_presence'] !== null ? number_format($synthese['taux_presence'], 0).' %' : '—' }}</div>
                <div class="libelle">
                    @if($synthese['taux_presence'] !== null)
                        {{ $synthese['jours_presence'] }} {{ $synthese['jours_presence'] > 1 ? 'jours' : 'jour' }} de présence sur {{ $synthese['jours_attendus'] }} attendu{{ $synthese['jours_attendus'] > 1 ? 's' : '' }}
                    @else
                        aucun jour de travail à évaluer
                    @endif
                </div>
            </td>
            <td>
                <div class="libelle">Retards</div>
                <div class="valeur">{{ $synthese['retards'] }}</div>
                <div class="libelle">sur {{ $synthese['employes'] }} employé{{ $synthese['employes'] > 1 ? 's' : '' }}</div>
            </td>
            <td>
                <div class="libelle">Absences non justifiées</div>
                <div class="valeur">{{ $synthese['absences'] }}</div>
                <div class="libelle">et {{ $synthese['absences_justifiees'] }} justifiée{{ $synthese['absences_justifiees'] > 1 ? 's' : '' }}</div>
            </td>
            <td>
                <div class="libelle">Congés</div>
                <div class="valeur">{{ $synthese['conges'] }} j</div>
                <div class="libelle">{{ $synthese['mises_a_pied'] }} j de mise à pied</div>
            </td>
        </tr>
    </table>

    @if($joursSansDonnees !== [])
        <div class="alerte">
            {{ count($joursSansDonnees) }} {{ count($joursSansDonnees) > 1 ? 'jours ouvrés sans pointage importé' : 'jour ouvré sans pointage importé' }} de la pointeuse :
            {{ collect($joursSansDonnees)->take(10)->map(fn ($jour) => $jour->format('d/m/Y'))->join(', ') }}{{ count($joursSansDonnees) > 10 ? '…' : '' }}.
            Ces jours ne sont pas comptés en absence : les pointages n'ont sans doute pas été importés.
        </div>
    @endif

    <table class="rapport">
        <thead>
            <tr>
                <th class="nom">Employé</th>
                @if($avecGrille)
                    @foreach($jours as $jour)
                        <th class="jour {{ in_array($jour->dayOfWeekIso, $weekend, true) ? 'jour-weekend' : '' }}">
                            <span class="numero">{{ $jour->format('d') }}</span>{{ $dateEnFrancais($jour) }}
                        </th>
                    @endforeach
                @endif
                <th class="total">Prés.</th>
                <th class="total">Ret.</th>
                <th class="total">Abs.</th>
                <th class="total">Just.</th>
                <th class="total">Cong.</th>
                @if($avecMisesAPied)
                    <th class="total">M.à.p.</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($lignes as $ligne)
                <tr>
                    <td class="nom">{{ $ligne['employe']->nomComplet() }}<span class="departement">{{ $ligne['employe']->departement?->nom ?? 'Sans département' }}@if($ligne['employe']->antenne) · {{ $ligne['employe']->antenne->nom }}@endif</span></td>
                    @if($avecGrille)
                        @foreach($ligne['jours'] as $cellule)
                            <td class="cellule s-{{ $cellule['statut']->value }}">{{ isset($sansLettre[$cellule['statut']->value]) ? '' : $cellule['statut']->abreviation() }}</td>
                        @endforeach
                    @endif
                    <td class="total">{{ $ligne['totaux']['present'] + $ligne['totaux']['retard'] }}</td>
                    <td class="total">{{ $ligne['totaux']['retard'] }}</td>
                    <td class="total">{{ $ligne['totaux']['absence'] }}</td>
                    <td class="total">{{ $ligne['totaux']['absence_justifiee'] }}</td>
                    <td class="total">{{ $ligne['totaux']['conge'] }}</td>
                    @if($avecMisesAPied)
                        <td class="total">{{ $ligne['totaux']['mise_a_pied'] }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ ($avecGrille ? count($jours) : 0) + ($avecMisesAPied ? 7 : 6) }}">Aucun employé ne correspond à ces critères.</td></tr>
            @endforelse
        </tbody>
    </table>

    @unless($avecGrille)
        <p class="note">Le détail par jour n'est pas imprimé pour une période de plus de 31 jours ou un effectif trop important : seuls les totaux de la période figurent ici.</p>
    @endunless

    <p class="legende">
        Légende :
        @foreach($statuts as $statut)
            <span class="pastille s-{{ $statut->value }}">{{ $statut->abreviation() }}</span> {{ $statut->libelle() }}
        @endforeach
    </p>
</body>
</html>
