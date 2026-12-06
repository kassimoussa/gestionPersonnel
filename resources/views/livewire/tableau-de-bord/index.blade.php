@use('App\Models\FichePaie')
@use('App\Services\TableauDeBord\Indicateurs')
@php
    $prenom = $employe?->prenom ?? $utilisateur->name;
@endphp
<x-page :titre="'Bonjour, '.$prenom" :sous-titre="ucfirst(now()->locale('fr')->isoFormat('dddd D MMMM YYYY')).'. Voici l\'essentiel du jour.'">
    @if($alerteSynchronisation)
        <div class="message-attention flex flex-wrap items-center justify-between gap-3">
            <p>
                La synchronisation avec la pointeuse est interrompue
                @if($alerteSynchronisation['depuis'])
                    depuis {{ $alerteSynchronisation['depuis']->format('d/m/Y à H:i') }}.
                @else
                    : elle n'a pas encore réussi.
                @endif
                Les pointages ne sont plus à jour.@if($alerteSynchronisation['message']) {{ $alerteSynchronisation['message'] }}@endif
            </p>
            <a href="{{ route('presence.import') }}" wire:navigate class="bouton-lien-principal">Voir l'état</a>
        </div>
    @endif

    @if($rappelImport)
        <div class="message-attention flex flex-wrap items-center justify-between gap-3">
            <p>
                @if($rappelImport['dernierJour'])
                    Les pointages n'ont pas été importés depuis {{ $rappelImport['jours'] }} jours (dernier jour importé : {{ $rappelImport['dernierJour']->format('d/m/Y') }}).
                @else
                    Aucun pointage n'a encore été importé.
                @endif
            </p>
            <a href="{{ route('presence.import') }}" wire:navigate class="bouton-lien-principal">Importer les pointages</a>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-carte-indicateur libelle="Effectif actif" icone="users" ton="accent" :href="$utilisateur->peutConsulterPersonnel() ? route('employes.index') : null">
            <p class="indicateur-valeur">{{ $effectifActif }}</p>
            <p class="mt-1 text-sm text-tertiaire">réparti dans {{ $nombreUnites }} unité(s)</p>
        </x-carte-indicateur>

        @if($presence)
            <x-carte-indicateur
                :libelle="$presence['dernierJour'] ? 'Présence · semaine du '.$presence['debut']->format('d/m').' au '.$presence['dernierJour']->format('d/m') : 'Présence'"
                icone="clock"
                :ton="$niveauPresence ?? 'accent'"
                :href="$presence['dernierJour'] ? route('presence.rapport', ['du' => $presence['debut']->toDateString(), 'au' => $presence['dernierJour']->toDateString()]) : route('presence.rapport')">
                <p class="indicateur-valeur">{{ $presence['taux'] !== null ? number_format($presence['taux'], 0).' %' : '—' }}</p>
                <p class="mt-1 text-sm text-tertiaire">
                    @if($presence['dernierJour'])
                        {{ $presence['retards'] }} retard(s) · {{ $presence['absences'] }} absence(s)
                    @else
                        Aucun pointage importé
                    @endif
                </p>
            </x-carte-indicateur>
        @endif

        @if($enConge !== null)
            <x-carte-indicateur libelle="En congé aujourd'hui" icone="calendar-days" ton="info" :href="$utilisateur->peutConsulterConges() ? route('conges.personnel') : null">
                <p class="indicateur-valeur">{{ $enConge->count() }}</p>
                <p class="mt-1 truncate text-sm text-tertiaire">
                    {{ $enConge->isEmpty() ? 'personne aujourd\'hui' : $enConge->take(2)->map(fn ($conge) => $conge->employe?->nomComplet())->filter()->join(', ').($enConge->count() > 2 ? '…' : '') }}
                </p>
            </x-carte-indicateur>
        @endif

        @if($paie)
            <x-carte-indicateur :libelle="'Masse salariale · '.$paie['periode']" icone="banknotes" ton="accent" :href="route('paie.generation')">
                <p class="indicateur-valeur">{{ FichePaie::montant($paie['brut']) }}</p>
                <p class="mt-1 text-sm text-tertiaire">{{ $paie['nombre'] }} fiche(s), dont {{ $paie['brouillons'] }} brouillon(s)</p>
            </x-carte-indicateur>
        @endif
    </div>

    @if($pointsDePresence !== [] || count($lignesDEffectif) >= 2 || count($lignesDEffectifParAntenne) >= 2 || $pointsDeMasseSalariale !== [])
        <div class="grid gap-6 grid-cols-[repeat(auto-fit,minmax(min(100%,20rem),1fr))]">
            @if($pointsDePresence !== [])
                <section class="panneau">
                    <h2 class="panneau-titre">Présence · {{ count($pointsDePresence) }} dernières semaines</h2>
                    <p class="panneau-sous-titre">Taux de présence par semaine, jusqu'au dernier jour importé. Un tiret : semaine sans pointage importé. Un clic ouvre le rapport de la semaine.</p>
                    <x-graphique-colonnes :points="$pointsDePresence" titre="Taux de présence par semaine" />
                    <p class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-tertiaire">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-succes"></span>{{ number_format(Indicateurs::SEUIL_PRESENCE_BON, 0) }} % et plus</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-attention"></span>{{ number_format(Indicateurs::SEUIL_PRESENCE_ALERTE, 0) }} % à {{ number_format(Indicateurs::SEUIL_PRESENCE_BON, 0) }} %</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-danger"></span>moins de {{ number_format(Indicateurs::SEUIL_PRESENCE_ALERTE, 0) }} %</span>
                    </p>
                </section>
            @endif

            @if(count($lignesDEffectif) >= 2)
                <section class="panneau">
                    <h2 class="panneau-titre">Effectif par unité</h2>
                    <p class="panneau-sous-titre">Employés actifs : {{ $effectifActif }} au total, chaque service compté dans sa direction.</p>
                    <div class="mt-5">
                        <x-graphique-barres :lignes="$lignesDEffectif" titre="Effectif par unité" />
                    </div>
                </section>
            @endif

            @if(count($lignesDEffectifParAntenne) >= 2)
                <section class="panneau">
                    <h2 class="panneau-titre">Effectif par antenne</h2>
                    <p class="panneau-sous-titre">Employés actifs : {{ $effectifActif }} au total, selon l'antenne où ils travaillent.</p>
                    <div class="mt-5">
                        <x-graphique-barres :lignes="$lignesDEffectifParAntenne" titre="Effectif par antenne" />
                    </div>
                </section>
            @endif

            @if($pointsDeMasseSalariale !== [])
                @php
                    $maximumMasse = max(array_filter(array_column($pointsDeMasseSalariale, 'valeur')));
                @endphp
                <section class="panneau">
                    <h2 class="panneau-titre">Masse salariale · {{ count($pointsDeMasseSalariale) }} derniers mois</h2>
                    <p class="panneau-sous-titre">Brut mensuel en francs Djibouti (k : milliers, M : millions). Le mois en cours est en bleu.</p>
                    <x-graphique-colonnes :points="$pointsDeMasseSalariale" titre="Masse salariale mensuelle" :maximum="$maximumMasse" />
                </section>
            @endif
        </div>
    @endif

    @if($peutVoirLaFile || $variables)
        <div class="grid gap-6 lg:grid-cols-3">
            @if($peutVoirLaFile)
                <section class="tableau-conteneur {{ $variables ? 'lg:col-span-2' : 'lg:col-span-3' }}">
                    <div class="border-b border-bordure px-5 py-4">
                        <h2 class="panneau-titre">À traiter</h2>
                        <p class="text-sm text-tertiaire">La même liste pour tous les comptes de votre service.</p>
                    </div>
                    <ul class="divide-y divide-bordure">
                        @forelse($fileDeTravail as $tache)
                            <li wire:key="tache-{{ $tache['cle'] }}">
                                <a href="{{ route($tache['route']) }}" wire:navigate class="flex items-center gap-4 px-5 py-3.5 transition hover:bg-fond">
                                    <span class="flex w-14 shrink-0 justify-start"><x-badge variante="attention" :point="false">{{ $tache['nombre'] }}</x-badge></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-medium text-ink">{{ $tache['libelle'] }}</span>
                                        @if($tache['detail'])
                                            <span class="block truncate text-xs text-tertiaire">{{ $tache['detail'] }}</span>
                                        @endif
                                    </span>
                                    <x-icone nom="chevron-right" class="h-4 w-4 text-bordure-forte" />
                                </a>
                            </li>
                        @empty
                            <li class="px-5 py-10 text-center">
                                <x-icone nom="check-badge" class="mx-auto mb-3 block h-8 w-8 text-bordure-forte" />
                                <p class="text-sm font-medium text-ink">Rien à traiter</p>
                                <p class="text-sm text-tertiaire">Tout est à jour pour les droits de votre compte.</p>
                            </li>
                        @endforelse
                    </ul>
                </section>
            @endif

            @if($variables)
                <section class="panneau">
                    <h2 class="panneau-titre">Variables de paie · {{ $variables['mois'] }}</h2>
                    <p class="text-sm text-tertiaire">À reporter dans le logiciel de paie.</p>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-secondaire">Absences non justifiées</dt>
                            <dd class="font-semibold text-ink">{{ $variables['absences'] }} j<span class="font-normal text-tertiaire"> · {{ $variables['employes_concernes'] }} employé(s)</span></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-secondaire">Absences justifiées</dt>
                            <dd class="font-semibold text-ink">{{ $variables['absences_justifiees'] }} j</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-secondaire">Retards</dt>
                            <dd class="font-semibold text-ink">{{ $variables['retards'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-secondaire">Congés sans solde</dt>
                            <dd class="font-semibold text-ink">{{ $variables['conges_sans_solde'] }} j</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-secondaire">Mises à pied</dt>
                            <dd class="font-semibold text-ink">{{ $variables['mises_a_pied'] }} j</dd>
                        </div>
                    </dl>
                    @if($variables['jours_sans_donnees'] > 0)
                        <p class="message-attention mt-4">{{ $variables['jours_sans_donnees'] }} jour(s) ouvré(s) du mois sans pointage importé : ils ne sont pas comptés en absence.</p>
                    @endif
                    @php($parametresRapport = ['du' => $variables['debut']->toDateString(), 'au' => $variables['fin']->toDateString()])
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a href="{{ route('presence.rapport', $parametresRapport) }}" wire:navigate class="bouton-secondaire">Ouvrir le rapport</a>
                        <a href="{{ route('presence.rapport.xlsx', $parametresRapport) }}" class="bouton-secondaire">Exporter en Excel</a>
                    </div>
                </section>
            @endif
        </div>
    @endif

    {{-- Le circuit des congés est tenu par ceux qui établissent les attestations : la paie n'a pas à le voir. --}}
    @if($utilisateur->peutEtablirAttestationConge())
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="tableau-conteneur lg:col-span-2">
                <div class="flex items-center justify-between gap-4 border-b border-bordure px-5 py-4">
                    <div>
                        <h2 class="panneau-titre">Demandes de congé en cours</h2>
                        <p class="text-sm text-tertiaire">Les plus anciennes en premier.</p>
                    </div>
                    <a href="{{ route('conges.personnel') }}" wire:navigate class="bouton-secondaire">Tout voir</a>
                </div>
                <ul class="divide-y divide-bordure">
                    @forelse($demandesATraiter as $conge)
                        <li wire:key="a-traiter-{{ $conge->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5">
                            <div class="identite min-w-[12rem] flex-1">
                                <x-avatar :nom="$conge->employe?->nomComplet() ?? '?'" :photo="$conge->employe?->photoUrl()" />
                                <div class="min-w-0">
                                    <span class="identite-nom">{{ $conge->employe?->nomComplet() ?? '—' }}</span>
                                    <span class="block truncate text-xs text-tertiaire">{{ $conge->type->libelle() }} · du {{ $conge->date_debut->format('d/m') }} au {{ $conge->date_fin->format('d/m/Y') }}</span>
                                </div>
                            </div>
                            <x-badge :variante="$conge->statut->varianteBadge()">{{ $conge->statut->libelle() }}</x-badge>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center">
                            <x-icone nom="check-badge" class="mx-auto mb-3 block h-8 w-8 text-bordure-forte" />
                            <p class="text-sm font-medium text-ink">Rien à valider</p>
                            <p class="text-sm text-tertiaire">Les demandes de votre équipe apparaîtront ici.</p>
                        </li>
                    @endforelse
                </ul>
            </section>

            <section class="tableau-conteneur">
                <div class="flex items-center justify-between gap-4 border-b border-bordure px-5 py-4">
                    <h2 class="panneau-titre">Derniers congés actés</h2>
                </div>
                <ul class="divide-y divide-bordure">
                    @forelse($dernierActes as $conge)
                        <li wire:key="acte-{{ $conge->id }}" class="flex items-center justify-between gap-3 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-ink">{{ $conge->employe?->nomComplet() ?? '—' }}</p>
                                <p class="text-xs text-tertiaire">{{ $conge->type->libelle() }} · du {{ $conge->date_debut->format('d/m') }} au {{ $conge->date_fin->format('d/m/Y') }}</p>
                            </div>
                            <x-badge variante="succes" :point="false">{{ number_format($conge->nombre_jours, 1, ',', ' ') }} j</x-badge>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-tertiaire">Aucun congé acté pour l'instant.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endif

    <section>
        <h2 class="panneau-titre">Accès rapides</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @php($raccourcis = array_values(array_filter([
                ['route' => 'organigramme.index', 'icone' => 'share', 'titre' => 'Organigramme', 'texte' => 'Directions et services'],
                $utilisateur->peutConsulterConges() ? ['route' => 'conges.personnel', 'icone' => 'calendar-days', 'titre' => 'Congés du personnel', 'texte' => 'Circuit des demandes'] : null,
                $utilisateur->peutGererLesJustificatifs() ? ['route' => 'presence.justificatifs', 'icone' => 'document-text', 'titre' => 'Justificatifs', 'texte' => 'Absences à justifier'] : null,
                $utilisateur->peutConsulterPersonnel() ? ['route' => 'employes.index', 'icone' => 'users', 'titre' => 'Employés', 'texte' => 'Liste du personnel'] : null,
                $presence ? ['route' => 'presence.rapport', 'icone' => 'chart-bar', 'titre' => 'Rapport de présence', 'texte' => 'Retards et absences'] : null,
                $utilisateur->peutConsulterPaie() ? ['route' => 'paie.historique', 'icone' => 'document-duplicate', 'titre' => 'Historique de la paie', 'texte' => 'Masse salariale'] : null,
            ])))
            @foreach($raccourcis as $raccourci)
                <a href="{{ route($raccourci['route']) }}" wire:navigate class="group flex items-center gap-3 rounded-xl border border-bordure bg-white p-4 shadow-xs transition hover:border-bordure-forte hover:shadow-sm">
                    <span class="icone-mise-en-avant group-hover:text-accent"><x-icone :nom="$raccourci['icone']" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-ink">{{ $raccourci['titre'] }}</span>
                        <span class="block truncate text-xs text-tertiaire">{{ $raccourci['texte'] }}</span>
                    </span>
                    <x-icone nom="chevron-right" class="h-4 w-4 text-bordure-forte group-hover:text-tertiaire" />
                </a>
            @endforeach
        </div>
    </section>
</x-page>
