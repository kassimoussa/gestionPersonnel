<?php

namespace App\Console\Commands;

use App\Services\Employes\ImportateurListeOfficielle;
use App\Services\Employes\PlanDImportation;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Aligne les fiches employés sur la liste officielle (classeur « EMPLOYES ANEFIP »). Sans --appliquer, la commande
 * ne fait qu'afficher ce qu'elle ferait. Avec --appliquer, les anciennes fiches et les comptes (sauf
 * administrateurs) sont supprimés : faire une sauvegarde de la base avant.
 *
 *   docker compose exec app php artisan employes:importer-liste "EMPLOYES ANEFIP 2026.xlsx"
 *   docker compose exec app php artisan employes:importer-liste "EMPLOYES ANEFIP 2026.xlsx" --appliquer
 *   docker compose exec app php artisan employes:importer-liste "EMPLOYES ANEFIP 2026.xlsx" --appliquer --apparier=1116:96
 */
class ImporterListeOfficielle extends Command
{
    protected $signature = 'employes:importer-liste
        {fichier : Chemin du classeur .xlsx de la liste officielle}
        {--appliquer : Écrit dans la base (sans cette option, la commande n\'écrit rien)}
        {--force : Applique sans demander de confirmation}
        {--apparier=* : Tranche un doute, au format MATRICULE_POINTEUSE:NUMERO (numéro de la colonne NUM de la liste)}';

    protected $description = 'Aligne les fiches employés sur la liste officielle : supprime les anciennes fiches et comptes (sauf administrateurs), crée celles de la liste';

    /** Au-delà, les listes du compte rendu sont résumées. */
    private const LIGNES_AFFICHEES = 40;

    public function handle(ImportateurListeOfficielle $importateur): int
    {
        $fichier = (string) $this->argument('fichier');

        if (! is_file($fichier)) {
            $this->error("Fichier introuvable : {$fichier}");

            return self::INVALID;
        }

        try {
            $plan = $importateur->planifier($fichier, $this->appariements());
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage());

            return self::INVALID;
        } catch (Throwable $erreur) {
            $this->error("Le classeur n'a pas pu être lu : {$erreur->getMessage()}");

            return self::INVALID;
        }

        $this->afficher($plan);

        if (! $this->option('appliquer')) {
            $this->newLine();
            $this->info("Simulation : rien n'est enregistré. Relancez avec --appliquer pour appliquer.");

            return self::SUCCESS;
        }

        if (! $plan->estApplicable()) {
            $this->newLine();
            $this->error('Rien n\'est appliqué : réglez d\'abord les points « À confirmer » et les obstacles ci-dessus.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Appliquer ces changements ? Les fiches et les comptes listés seront supprimés définitivement.', false)) {
            $this->warn('Abandon : rien n\'est enregistré.');

            return self::FAILURE;
        }

        $importateur->appliquer($plan);

        $this->newLine();
        $this->info('Importation appliquée.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function appariements(): array
    {
        $appariements = [];

        foreach ((array) $this->option('apparier') as $valeur) {
            [$matricule, $numero] = array_pad(explode(':', (string) $valeur, 2), 2, '');
            $appariements[trim($matricule)] = trim($numero);
        }

        return $appariements;
    }

    private function afficher(PlanDImportation $plan): void
    {
        $this->info(sprintf('Liste officielle : %d agent(s) lu(s).', count($plan->lignes)));
        $this->line(sprintf('Fiches reprises, matricule pointeuse et coordonnées conservés : %d', count($plan->reprises)));
        $this->line(sprintf('Nouvelles fiches : %d', count($plan->lignes) - count($plan->reprises)));
        $this->line(sprintf('Fiches supprimées : %d', count($plan->fichesSupprimees)));
        $this->line(sprintf('Comptes supprimés : %d%s', count($plan->comptesASupprimer), $plan->comptesSupprimes === [] ? '' : ' ('.implode(', ', $plan->comptesSupprimes).')'));
        $this->line(sprintf('Départements créés : %d, supprimés : %d', count($plan->departementsACreer), count($plan->departementsASupprimer)));
        $this->line(sprintf('Antennes créées : %d%s', count($plan->antennesACreer), $plan->antennesACreer === [] ? '' : ' ('.implode(', ', $plan->antennesACreer).')'));

        if ($plan->donneesLiees !== []) {
            $this->line('Supprimé avec les anciennes fiches : '.implode(', ', array_map(fn (string $libelle, int $nombre) => "{$nombre} {$libelle}", array_keys($plan->donneesLiees), $plan->donneesLiees)));
        }

        $this->line('Conservés : '.($plan->comptesConserves === [] ? 'aucun compte administrateur' : implode(', ', $plan->comptesConserves)).($plan->fichesConservees === [] ? '' : ' ; fiche : '.implode(', ', $plan->fichesConservees)));

        if ($plan->fichesSupprimees !== []) {
            $this->newLine();
            $this->line('Fiches qui ne figurent pas dans la liste, donc supprimées :');
            $this->table(['Fiche', 'Matricule pointeuse'], array_map(fn (array $fiche) => [$fiche['nom'], $fiche['matricule_pointeuse'] ?? '—'], array_slice($plan->fichesSupprimees, 0, self::LIGNES_AFFICHEES)));
        }

        if ($plan->departementsASupprimer !== []) {
            $this->line('Départements supprimés : '.implode(' ; ', $plan->departementsASupprimer));
        }

        if ($plan->ambigus !== []) {
            $this->newLine();
            $this->warn('À confirmer : la liste ne dit pas à qui correspondent ces fiches (le matricule pointeuse est perdu sinon) :');

            foreach ($plan->ambigus as $ambigu) {
                $this->line("  « {$ambigu['ancienne']} » (matricule pointeuse ".($ambigu['matricule_pointeuse'] ?? '—').') peut être :');

                foreach ($ambigu['candidats'] as $candidat) {
                    $this->line("    n° {$candidat['numero']} {$candidat['nom']}   → --apparier={$ambigu['matricule_pointeuse']}:{$candidat['numero']}");
                }
            }
        }

        foreach ($plan->bloquants as $bloquant) {
            $this->error($bloquant);
        }

        if ($plan->alertes !== []) {
            $this->newLine();
            $this->line(sprintf('À vérifier (%d) :', count($plan->alertes)));

            foreach (array_slice($plan->alertes, 0, self::LIGNES_AFFICHEES) as $alerte) {
                $this->line("  - {$alerte}");
            }
        }
    }
}
