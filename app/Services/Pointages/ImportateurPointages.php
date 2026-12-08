<?php

namespace App\Services\Pointages;

use App\Enums\SourcePointage;
use App\Enums\TypeEvenementPointeuse;
use App\Models\Employe;
use App\Models\ImportPointages;
use App\Models\Pointage;
use App\Models\User;
use App\Services\Pointages\Synchronisation\PointageBrut;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Applique en base le contenu d'un fichier de pointeuse lu par LecteurCsvPointeuse.
 *
 * Règles :
 * - une ligne dont le matricule ne correspond à aucun employé est journalisée
 *   en erreur et ignorée, sans interrompre l'import ;
 * - les événements d'un même employé et d'un même jour sont regroupés en un
 *   seul pointage : heure_arrivee = première entrée, heure_depart = dernière sortie ;
 * - un jour déjà importé est fusionné (arrivée la plus tôt, départ le plus tard),
 *   ce qui rend un ré-import idempotent ;
 * - un jour saisi manuellement fait foi : ses lignes sont ignorées et journalisées.
 *
 * La synchronisation automatique (SynchroniseurPointeuse) passe par appliquer() en mode « synchronisation » : elle
 * relit la journée à chaque minute, donc ne compte et n'écrit que les changements réels, n'enregistre pas
 * d'erreurs répétitives, et regroupe ses pointages dans un seul enregistrement par jour.
 */
class ImportateurPointages
{
    public function __construct(private LecteurCsvPointeuse $lecteur, private EnregistreurDePassages $passages) {}

    public function importer(string $chemin, string $nomFichier, User $importePar): ResultatImport
    {
        return $this->appliquer($this->lecteur->lire($chemin), $nomFichier, $importePar);
    }

    /**
     * Applique des lignes déjà lues, d'un fichier ou de la synchronisation.
     */
    public function appliquer(ResultatLecture $lecture, string $nomSource, ?User $importePar, bool $synchronisation = false): ResultatImport
    {
        $erreurs = $lecture->erreurs;

        $employes = $this->employesParMatricule($lecture->lignes);
        $journees = [];

        foreach ($lecture->lignes as $ligne) {
            $employe = $employes->get($ligne->matricule);

            if ($employe === null) {
                if ($synchronisation) {
                    continue;
                }

                $erreurs[] = [
                    'ligne' => $ligne->numeroLigne,
                    'message' => "Aucun employé avec le matricule pointeuse « {$ligne->matricule} ».",
                    'contenu' => $ligne->brut,
                ];

                continue;
            }

            $cle = $employe->id.'|'.$ligne->date;
            $journees[$cle] ??= [
                'employe' => $employe,
                'date' => $ligne->date,
                'arrivee' => null,
                'depart' => null,
                'lignes' => [],
            ];
            $journees[$cle]['lignes'][] = $ligne->numeroLigne;

            if ($ligne->type === TypeEvenementPointeuse::Entree) {
                if ($journees[$cle]['arrivee'] === null || $ligne->heure < $journees[$cle]['arrivee']) {
                    $journees[$cle]['arrivee'] = $ligne->heure;
                }
            } elseif ($journees[$cle]['depart'] === null || $ligne->heure > $journees[$cle]['depart']) {
                $journees[$cle]['depart'] = $ligne->heure;
            }
        }

        $crees = 0;
        $misAJour = 0;
        $ignores = 0;

        $import = DB::transaction(function () use ($nomSource, $importePar, $lecture, $journees, $synchronisation, &$erreurs, &$crees, &$misAJour, &$ignores): ImportPointages {
            $import = ($synchronisation ? ImportPointages::query()->where('nom_fichier', $nomSource)->whereNull('importe_par_id')->first() : null)
                ?? ImportPointages::create([
                    'nom_fichier' => $nomSource,
                    'importe_par_id' => $importePar?->id,
                ]);

            // Tous les passages du fichier sont gardés, pas seulement l'arrivée et le départ de chaque journée. La
            // synchronisation, elle, enregistre les siens avant d'appeler ici : elle voit tous les passages du jour.
            if (! $synchronisation) {
                $this->passages->enregistrer(array_map(
                    fn (LignePointeuse $ligne) => new PointageBrut($ligne->matricule, CarbonImmutable::parse($ligne->date.' '.$ligne->heure)),
                    $lecture->lignes,
                ));
            }

            foreach ($journees as $journee) {
                /** @var Employe $employe */
                $employe = $journee['employe'];

                $existant = Pointage::query()
                    ->where('employe_id', $employe->id)
                    ->whereDate('date', $journee['date'])
                    ->first();

                if ($existant === null) {
                    Pointage::create([
                        'employe_id' => $employe->id,
                        'date' => $journee['date'],
                        'heure_arrivee' => $journee['arrivee'],
                        'heure_depart' => $journee['depart'],
                        'source' => SourcePointage::Import,
                        'import_id' => $import->id,
                    ]);
                    $crees++;

                    continue;
                }

                if ($existant->source === SourcePointage::Manuel) {
                    // La synchronisation relit la journée chaque minute : un pointage saisi à la main fait foi, sans bruit.
                    if ($synchronisation) {
                        continue;
                    }

                    $erreurs[] = [
                        'ligne' => $journee['lignes'][0],
                        'message' => sprintf(
                            'Pointage saisi manuellement déjà présent pour %s le %s : ligne(s) %s ignorée(s).',
                            $employe->nomComplet(),
                            $journee['date'],
                            implode(', ', $journee['lignes']),
                        ),
                        'contenu' => '',
                    ];
                    $ignores++;

                    continue;
                }

                $arrivee = $this->plusTot($existant->heure_arrivee, $journee['arrivee']);
                $depart = $this->plusTard($existant->heure_depart, $journee['depart']);

                // Relue chaque minute, la journée ne change le plus souvent pas : on n'y touche pas.
                if ($synchronisation && $arrivee === $existant->heure_arrivee && $depart === $existant->heure_depart) {
                    continue;
                }

                $existant->heure_arrivee = $arrivee;
                $existant->heure_depart = $depart;
                $existant->import_id = $import->id;
                $existant->save();
                $misAJour++;
            }

            usort($erreurs, fn (array $a, array $b) => $a['ligne'] <=> $b['ligne']);

            // Période couverte par le fichier : de sa première à sa dernière date lue, matricule connu ou non.
            $dates = array_map(fn (LignePointeuse $ligne) => $ligne->date, $lecture->lignes);

            if ($synchronisation) {
                // Un seul enregistrement par jour : les compteurs s'additionnent d'une minute à l'autre, et une
                // minute sans changement n'en laisse aucun.
                if ($crees + $misAJour === 0 && $import->wasRecentlyCreated) {
                    $import->delete();

                    return $import;
                }

                $import->update([
                    'date_debut' => $dates === [] ? $import->date_debut : min(array_filter([$import->date_debut?->toDateString(), min($dates)])),
                    'date_fin' => $dates === [] ? $import->date_fin : max(array_filter([$import->date_fin?->toDateString(), max($dates)])),
                    'pointages_crees' => $import->pointages_crees + $crees,
                    'pointages_mis_a_jour' => $import->pointages_mis_a_jour + $misAJour,
                ]);

                return $import;
            }

            $import->update([
                'date_debut' => $dates === [] ? null : min($dates),
                'date_fin' => $dates === [] ? null : max($dates),
                'nombre_lignes_traitees' => $lecture->nombreLignes(),
                'nombre_erreurs' => count($erreurs),
                'pointages_crees' => $crees,
                'pointages_mis_a_jour' => $misAJour,
                'jours_ignores' => $ignores,
                'erreurs_detail' => $erreurs === [] ? null : $erreurs,
            ]);

            return $import;
        });

        return new ResultatImport($import, $crees, $misAJour, $ignores);
    }

    /**
     * @param  LignePointeuse[]  $lignes
     * @return Collection<string, Employe>
     */
    private function employesParMatricule(array $lignes)
    {
        $matricules = array_values(array_unique(array_map(fn (LignePointeuse $ligne) => $ligne->matricule, $lignes)));

        if ($matricules === []) {
            return collect();
        }

        return Employe::query()
            ->whereIn('matricule_pointeuse', $matricules)
            ->get()
            ->keyBy('matricule_pointeuse');
    }

    private function plusTot(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return min($a, $b);
    }

    private function plusTard(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return max($a, $b);
    }
}
