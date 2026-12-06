<?php

use App\Models\SynchronisationPointeuse;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Congés : accumulation mensuelle des soldes
|--------------------------------------------------------------------------
|
| Le 1er de chaque mois, chaque employé actif reçoit les jours de congé
| annuel définis dans config('personnel.conges.jours_acquis_par_mois').
| La commande est idempotente (un mois n'est crédité qu'une fois).
|
| Test manuel : docker compose exec app php artisan conges:accumuler-soldes
| Le scheduler lui-même doit tourner en continu (schedule:work ou cron).
|
*/
Schedule::command('conges:accumuler-soldes')->monthly()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Pointeuse : synchronisation automatique des pointages
|--------------------------------------------------------------------------
|
| Chaque minute, les pointages du jour sont relus dans le logiciel de la pointeuse (ZKBio Time) et fusionnés
| dans l'application. Chaque nuit, les derniers jours sont relus aussi, pour récupérer les pointages arrivés
| en retard (machine restée hors réseau). Sans effet tant que POINTEUSE_SYNCHRO_ACTIVE n'est pas à « true ».
|
| Tester la connexion : docker compose exec app php artisan pointeuse:tester-connexion
|
*/
Schedule::command('pointeuse:synchroniser')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->when(fn () => SynchronisationPointeuse::estActive());

Schedule::command('pointeuse:synchroniser', ['--jours' => (int) config('pointeuse.synchronisation.rattrapage_jours', 3)])
    ->dailyAt('02:30')
    ->withoutOverlapping(30)
    ->when(fn () => SynchronisationPointeuse::estActive());
