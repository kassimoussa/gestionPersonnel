<?php

namespace Database\Seeders;

use App\Enums\ProfilDroits;
use App\Enums\SourcePointage;
use App\Enums\StatutConge;
use App\Enums\StatutFichePaie;
use App\Enums\StatutJustificatif;
use App\Enums\TypeConge;
use App\Enums\TypeDepartement;
use App\Enums\TypeEvenementEmploye;
use App\Models\Antenne;
use App\Models\AttestationTravail;
use App\Models\Conge;
use App\Models\Contrat;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\EvenementEmploye;
use App\Models\FichePaie;
use App\Models\ImportPointages;
use App\Models\JustificatifAbsence;
use App\Models\ParametresApplication;
use App\Models\Pointage;
use App\Models\User;
use App\Services\CalculJoursOuvres;
use App\Services\Paie\AucunContratActif;
use App\Services\Paie\PaieCalculateur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jeu de données de démonstration : une agence fictive et cohérente pour présenter l'application sans
 * toucher aux vraies données. L'organigramme reprend les unités de l'ANEFIP ; les employés, contrats,
 * présences, congés et bulletins sont inventés. Toutes les dates se calculent à partir d'aujourd'hui, si
 * bien que les tableaux de bord sont pleins le jour de la présentation.
 *
 * Il ne se charge que dans une base vide (une base de démonstration dédiée) :
 *   php artisan migrate --force && php artisan db:seed --class=DemoSeeder --force
 */
class DemoSeeder extends Seeder
{
    public const MOT_DE_PASSE = 'Demo-2026';

    /** Taux de présence visé pour chacune des 8 dernières semaines, de la plus ancienne à la plus récente. */
    private const TAUX_PAR_SEMAINE = [0.97, 0.96, 0.95, 0.97, 0.88, 0.96, 0.95, 0.98];

    /**
     * Unités : code => [nom, type, parent].
     *
     * @var array<string, array{0: string, 1: TypeDepartement, 2: ?string}>
     */
    private const UNITES = [
        'dg' => ['Direction générale', TypeDepartement::Direction, null],
        'info' => ['Service Informatique', TypeDepartement::Departement, 'dg'],
        'sysres' => ['Service système et réseaux', TypeDepartement::Service, 'info'],
        'admin' => ['Service Administration', TypeDepartement::Service, 'dg'],
        'rh' => ['Service Ressources Humaines', TypeDepartement::Service, 'dg'],
        'emploi' => ["Direction de l'Emploi", TypeDepartement::Direction, 'dg'],
        'accueil' => ["Service d'accueil et d'orientation professionnelle", TypeDepartement::Service, 'emploi'],
        'prospection' => ['Service de la prospection, du placement et des antennes régionales', TypeDepartement::Service, 'emploi'],
        'suivi' => ['Service de suivi-évaluation des antennes régionales', TypeDepartement::Service, 'emploi'],
        'capacites' => ['Direction du Renforcement des Capacités', TypeDepartement::Direction, 'dg'],
        'renfo' => ["Service de renforcement des capacités des demandeurs d'emploi", TypeDepartement::Service, 'capacites'],
        'apprentissage' => ["Service d'insertion dans l'apprentissage et la formation aux métiers", TypeDepartement::Service, 'capacites'],
        'oneq' => ["Direction de l'Observatoire National de l'Emploi et de la Qualification (ONEQ)", TypeDepartement::Direction, 'dg'],
        'stat' => ['Service de la statistique et des études', TypeDepartement::Service, 'oneq'],
        'si' => ["Service du système d'information", TypeDepartement::Service, 'oneq'],
        'compta' => ['Service Comptable', TypeDepartement::Departement, 'dg'],
        'caisse' => ['Caisse', TypeDepartement::Service, 'compta'],
        'budget' => ['Service suivi budgétaire et trésorerie', TypeDepartement::Service, 'compta'],
        'autorisation' => ['Service Autorisation de Travail', TypeDepartement::Service, 'dg'],
        'com' => ['Service Communication', TypeDepartement::Service, 'dg'],
    ];

    /**
     * Personnel fictif : code => [prénom, nom, sexe, poste, unité, date d'embauche, salaire de base, responsable de l'unité].
     * Les noms sont inventés ; Sagal (embauchée aujourd'hui) et les quatre CDD sont réglés dans creerContrats().
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: bool}>
     */
    private const PERSONNEL = [
        'dg' => ['Abdourahman', 'Idriss Waïs', 'M', 'Directeur général', 'dg', '2012-03-01', 650000, true],
        'secretaire' => ['Fatouma', 'Houssein Ali', 'F', 'Secrétaire de direction', 'dg', '2016-09-12', 160000, false],
        'hodan' => ['Hodan', 'Osman Farah', 'F', 'Cheffe du service administration', 'admin', '2014-02-03', 280000, true],
        'mahdi' => ['Mahdi', 'Daher Omar', 'M', 'Agent administratif', 'admin', '2019-05-20', 130000, false],
        'samira' => ['Samira', 'Abdi Robleh', 'F', 'Agente administrative', 'admin', '2021-01-11', 130000, false],
        'kadra' => ['Kadra', 'Moussa Ahmed', 'F', 'Cheffe du service ressources humaines', 'rh', '2013-06-17', 300000, true],
        'idriss' => ['Idriss', 'Houmed Said', 'M', 'Gestionnaire RH', 'rh', '2017-10-02', 195000, false],
        'amina' => ['Amina', 'Djama Hassan', 'F', 'Assistante RH', 'rh', '2022-03-14', 140000, false],
        'yacin' => ['Yacin', 'Mohamed Aden', 'M', 'Chef du service informatique', 'info', '2015-04-06', 300000, true],
        'ismael' => ['Ismaël', 'Abdillahi Guedi', 'M', 'Administrateur systèmes et réseaux', 'sysres', '2018-08-19', 230000, true],
        'ayan' => ['Ayan', 'Ibrahim Abdi', 'F', 'Technicienne support', 'sysres', '2023-02-06', 150000, false],
        'nasra' => ['Nasra', 'Ali Abdallah', 'F', 'Cheffe comptable', 'compta', '2012-11-05', 310000, true],
        'bachir' => ['Bachir', 'Omar Mahamoud', 'M', 'Caissier', 'caisse', '2016-01-18', 145000, true],
        'roda' => ['Roda', 'Youssouf Daoud', 'F', 'Responsable du suivi budgétaire', 'budget', '2015-07-13', 260000, true],
        'ahmed' => ['Ahmed', 'Hared Ali', 'M', 'Comptable', 'budget', '2020-09-07', 185000, false],
        'zahra' => ['Zahra', 'Abdirahman Dualeh', 'F', 'Cheffe du service autorisation de travail', 'autorisation', '2014-10-20', 270000, true],
        'ladan' => ['Ladan', 'Saïd Yonis', 'F', 'Agente', 'autorisation', '2026-01-01', 125000, false],
        'guelleh' => ['Guelleh', 'Dabar Kayad', 'M', 'Chargé de communication', 'com', '2019-03-11', 200000, true],
        'mohamed' => ['Mohamed', 'Ali Dini', 'M', "Directeur de l'emploi", 'emploi', '2011-05-09', 430000, true],
        'sahra' => ['Sahra', 'Mohamed Elmi', 'F', "Cheffe du service d'accueil et d'orientation", 'accueil', '2014-12-01', 275000, true],
        'daher' => ['Daher', 'Ismaïl Abdoulkader', 'M', 'Conseiller emploi', 'accueil', '2018-04-23', 190000, false],
        'mariam' => ['Mariam', 'Ahmed Barkat', 'F', 'Conseillère emploi', 'accueil', '2019-11-04', 190000, false],
        'hassan' => ['Hassan', 'Awaleh Ali', 'M', 'Conseiller principal', 'accueil', '2022-03-01', 235000, false],
        'abdoulkader' => ['Abdoulkader', 'Hassan Dirir', 'M', 'Chef du service de la prospection et du placement', 'prospection', '2013-09-16', 280000, true],
        'idil' => ['Idil', 'Omar Said', 'F', 'Chargée de placement', 'prospection', '2020-02-03', 185000, false],
        'moumin' => ['Moumin', 'Abdi Iltireh', 'M', 'Chargé de prospection', 'prospection', '2026-07-01', 175000, false],
        'ibrahim' => ['Ibrahim', 'Hamadou Houmed', 'M', 'Chef du service de suivi-évaluation', 'suivi', '2015-01-12', 270000, true],
        'asma' => ['Asma', 'Mahdi Hassan', 'F', 'Directrice du renforcement des capacités', 'capacites', '2012-08-27', 430000, true],
        'omar' => ['Omar', 'Douksieh Robleh', 'M', 'Chef du service de renforcement des capacités', 'renfo', '2016-06-06', 275000, true],
        'fowsia' => ['Fowsia', 'Abdillahi Ali', 'F', 'Formatrice', 'renfo', '2026-02-02', 165000, false],
        'salah' => ['Salah', 'Abdo Moussa', 'M', "Chef du service d'insertion dans l'apprentissage", 'apprentissage', '2014-03-24', 270000, true],
        'khadra' => ['Khadra', 'Hassan Ahmed', 'F', "Chargée d'insertion", 'apprentissage', '2021-09-13', 180000, false],
        'houssein' => ['Houssein', 'Mohamed Kamil', 'M', "Directeur de l'ONEQ", 'oneq', '2012-02-20', 430000, true],
        'farhan' => ['Farhan', 'Ali Moussa', 'M', 'Statisticien', 'stat', '2017-07-10', 215000, true],
        'leila' => ['Leila', 'Saïd Abdoulkader', 'F', 'Analyste', 'stat', '2026-08-01', 175000, false],
        'yonis' => ['Mohamed', 'Yonis Gouled', 'M', 'Responsable du système d\'information', 'si', '2016-10-03', 265000, true],
        'sagal' => ['Sagal', 'Abdirazak Houssein', 'F', 'Assistante administrative', 'admin', null, 0, false],
    ];

    /** Antennes fictives : code => [nom, localité]. Le siège est l'antenne par défaut. */
    private const ANTENNES = [
        'siege' => ['Siège', 'Djibouti'],
        'ali-sabieh' => ["Antenne d'Ali Sabieh", 'Ali Sabieh'],
        'dikhil' => ['Antenne de Dikhil', 'Dikhil'],
        'tadjourah' => ['Antenne de Tadjourah', 'Tadjourah'],
        'obock' => ["Antenne d'Obock", 'Obock'],
        'arta' => ["Antenne d'Arta", 'Arta'],
    ];

    /** Les employés qui travaillent en région : code d'employé => code d'antenne. Les autres sont au siège. */
    private const ANTENNES_REGIONALES = [
        'daher' => 'ali-sabieh',
        'ibrahim' => 'ali-sabieh',
        'mariam' => 'dikhil',
        'khadra' => 'dikhil',
        'hassan' => 'tadjourah',
        'fowsia' => 'tadjourah',
        'idil' => 'obock',
        'moumin' => 'arta',
    ];

    /** Comptes : clé => [code du personnel, profil]. Les adresses sont « {clé}@demo.test ». */
    private const COMPTES = [
        'dg' => ['dg', null],
        'rh1' => ['kadra', ProfilDroits::Rh],
        'rh2' => ['idriss', ProfilDroits::Rh],
        'paie' => ['ahmed', ProfilDroits::Paie],
        'admin' => ['yacin', 'admin'],
    ];

    /** @var array<string, Departement> */
    private array $unites = [];

    /** @var array<string, Antenne> */
    private array $antennes = [];

    /** @var array<string, Employe> */
    private array $personnel = [];

    /** @var array<string, User> */
    private array $comptes = [];

    private CarbonImmutable $aujourdhui;

    private CalculJoursOuvres $joursOuvres;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Le jeu de démonstration ne se charge jamais en production.');
        }

        if (Employe::query()->exists() || User::query()->exists()) {
            throw new RuntimeException('Le jeu de démonstration exige une base vide : utilisez une base dédiée, pas celle du travail.');
        }

        mt_srand(2026);
        $this->aujourdhui = CarbonImmutable::today();

        $this->call([RoleSeeder::class, ParametresApplicationSeeder::class]);
        $this->joursOuvres = app(CalculJoursOuvres::class);

        $this->creerOrganigramme();
        $this->creerAntennes();
        $this->creerPersonnel();
        $this->creerComptes();
        $this->creerContrats();
        $conges = $this->creerConges();
        $this->creerPresence($conges);
        $this->creerPaie();
        $this->creerDossiers();

        Artisan::call('conges:regulariser-soldes');

        $this->command?->info('Jeu de démonstration chargé. Comptes (mot de passe : '.self::MOT_DE_PASSE.') : '
            .implode(', ', array_map(fn (string $cle) => "{$cle}@demo.test", array_keys(self::COMPTES))));
    }

    private function creerOrganigramme(): void
    {
        foreach (self::UNITES as $code => [$nom, $type, $parent]) {
            $this->unites[$code] = Departement::create([
                'nom' => $nom,
                'type' => $type,
                'parent_departement_id' => $parent === null ? null : $this->unites[$parent]->id,
            ]);
        }

        ParametresApplication::courants()->update(['direction_generale_id' => $this->unites['dg']->id]);
    }

    private function creerAntennes(): void
    {
        foreach (self::ANTENNES as $code => [$nom, $localite]) {
            $this->antennes[$code] = Antenne::create(['nom' => $nom, 'localite' => $localite]);
        }
    }

    private function creerPersonnel(): void
    {
        $matricule = 0;

        foreach (self::PERSONNEL as $code => [$prenom, $nom, $sexe, $poste, $unite, $embauche, , $responsable]) {
            $matricule++;
            $embauche ??= $this->aujourdhui->toDateString();

            $this->personnel[$code] = Employe::create([
                'matricule' => sprintf('ANF-%04d', $matricule),
                'matricule_pointeuse' => (string) (1000 + $matricule),
                'prenom' => $prenom,
                'nom' => $nom,
                'sexe' => $sexe,
                'date_naissance' => CarbonImmutable::create(1970, 1, 1)->addDays(mt_rand(0, 365 * 29))->toDateString(),
                'lieu_naissance' => 'Djibouti',
                'nationalite' => 'Djiboutienne',
                'situation_familiale' => mt_rand(0, 3) === 0 ? 'celibataire' : 'marie',
                'nombre_enfants' => mt_rand(0, 4),
                'email' => Str::slug("{$prenom}.{$nom}", '.').'@demo.test',
                'telephone' => sprintf('77 00 00 %02d', $matricule),
                'poste' => $poste,
                'departement_id' => $this->unites[$unite]->id,
                'antenne_id' => $this->antennes[self::ANTENNES_REGIONALES[$code] ?? 'siege']->id,
                // Le directeur général ne badge pas : il est dispensé de pointage.
                'dispense_pointage' => $code === 'dg',
                'date_embauche' => $embauche,
                'actif' => true,
                'numero_piece_identite' => sprintf('DEMO-%06d', mt_rand(0, 999999)),
                'numero_cnss' => sprintf('%09d', mt_rand(0, 999999999)),
                'banque' => 'Banque de démonstration',
                'numero_compte_bancaire' => sprintf('DJ00 %04d %04d %04d', mt_rand(0, 9999), mt_rand(0, 9999), mt_rand(0, 9999)),
            ]);

            if ($responsable) {
                $this->unites[$unite]->update(['responsable_id' => $this->personnel[$code]->id]);
            }
        }
    }

    private function creerComptes(): void
    {
        foreach (self::COMPTES as $cle => [$code, $profil]) {
            $employe = $this->personnel[$code];

            $compte = User::create([
                'name' => $employe->nomComplet(),
                'email' => "{$cle}@demo.test",
                'password' => self::MOT_DE_PASSE,
                'employe_id' => $employe->id,
            ]);
            $compte->forceFill(['email_verified_at' => now()])->save();

            if ($profil === 'admin') {
                $compte->assignRole(User::ROLE_ADMIN);
            } elseif ($profil instanceof ProfilDroits) {
                $compte->syncPermissions(array_map(fn ($droit) => $droit->value, $profil->droits()));
            }

            $this->comptes[$cle] = $compte;
        }
    }

    /**
     * Un CDI pour chacun, sauf quatre CDD récents (dont un qui se termine dans 18 jours : le tableau de bord
     * le signale), un parcours CDD puis CDI pour Hassan, et aucun contrat pour Sagal, arrivée aujourd'hui.
     */
    private function creerContrats(): void
    {
        $cdd = [
            'ladan' => [$this->aujourdhui->subMonthsNoOverflow(11)->startOfMonth(), $this->aujourdhui->addDays(18)],
            'moumin' => [$this->aujourdhui->subMonthsNoOverflow(4)->startOfMonth(), $this->aujourdhui->addMonthsNoOverflow(8)],
            'leila' => [$this->aujourdhui->subMonthsNoOverflow(3)->startOfMonth(), $this->aujourdhui->addMonthsNoOverflow(9)],
            'fowsia' => [$this->aujourdhui->subMonthsNoOverflow(9)->startOfMonth(), $this->aujourdhui->addMonthsNoOverflow(3)],
        ];

        foreach (self::PERSONNEL as $code => [, , , , , $embauche, $salaire]) {
            $employe = $this->personnel[$code];

            if ($code === 'sagal') {
                continue;
            }

            if (isset($cdd[$code])) {
                [$debut, $fin] = $cdd[$code];
                $employe->update(['date_embauche' => $debut->toDateString()]);
                Contrat::create(['employe_id' => $employe->id, 'type' => 'CDD', 'date_debut' => $debut, 'date_fin' => $fin, 'salaire_base' => $salaire]);

                continue;
            }

            if ($code === 'hassan') {
                Contrat::create(['employe_id' => $employe->id, 'type' => 'CDD', 'date_debut' => '2022-03-01', 'date_fin' => '2023-02-28', 'salaire_base' => 190000]);
                $embauche = '2023-03-01';
            }

            Contrat::create(['employe_id' => $employe->id, 'type' => 'CDI', 'date_debut' => $embauche, 'date_fin' => null, 'salaire_base' => $salaire]);
        }
    }

    /**
     * Les congés, du plus ancien au plus récent pour que les numéros d'attestation suivent les dates.
     *
     * @return array<string, array{0: Employe, 1: CarbonImmutable, 2: CarbonImmutable}> jours de congé acté par code d'employé
     */
    private function creerConges(): array
    {
        $rh = $this->comptes['rh1'];
        $dg = $this->comptes['dg'];
        $moisDernier = $this->aujourdhui->subMonthNoOverflow()->startOfMonth();
        $actes = [];

        $acter = function (string $code, TypeConge $type, CarbonImmutable $debut, CarbonImmutable $fin, ?string $motif = null) use ($rh, $dg, &$actes): void {
            $conge = $this->creerConge($code, $type, $debut, $fin, $motif);
            $conge->etablirAttestationPar($rh);
            $conge->forceFill(['date_attestation' => $debut->subDays(5)])->save();
            $conge->acterPar($dg, $debut->subDays(3), null, null);
            $actes[$code][] = [$debut, $fin];
        };

        $acter('mahdi', TypeConge::CongeAnnuel, $this->jourOuvre($this->aujourdhui->subDays(40)), $this->jourOuvre($this->aujourdhui->subDays(34)));
        $acter('mariam', TypeConge::CongeAnnuel, $this->jourOuvre($moisDernier->addDays(6)), $this->jourOuvre($moisDernier->addDays(12)));
        $acter('farhan', TypeConge::SansSolde, $this->jourOuvre($moisDernier->addDays(13)), $this->jourOuvre($moisDernier->addDays(15)), 'Affaires personnelles');
        $acter('ladan', TypeConge::Maladie, $this->jourOuvre($this->aujourdhui->subDays(15)), $this->jourOuvre($this->aujourdhui->subDays(13)), 'Certificat médical');
        $acter('hodan', TypeConge::CongeAnnuel, $this->jourOuvre($this->aujourdhui->subDays(2)), $this->jourOuvre($this->aujourdhui->addDays(7)));

        // Attestations établies et numérotées, que le DG doit encore signer.
        foreach ([['amina', 10, 19], ['daher', 3, 9]] as [$code, $dans, $jusqua]) {
            $conge = $this->creerConge($code, TypeConge::CongeAnnuel, $this->jourOuvre($this->aujourdhui->addDays($dans)), $this->jourOuvre($this->aujourdhui->addDays($jusqua)));
            $conge->etablirAttestationPar($rh);
        }

        // Une demande saisie, dont l'attestation reste à établir, et une demande refusée.
        $this->creerConge('idil', TypeConge::CongeAnnuel, $this->jourOuvre($this->aujourdhui->addDays(25)), $this->jourOuvre($this->aujourdhui->addDays(30)));
        $this->creerConge('samira', TypeConge::CongeAnnuel, $this->jourOuvre($this->aujourdhui->addDays(5)), $this->jourOuvre($this->aujourdhui->addDays(12)))
            ->refuserPar($dg, 'Effectif insuffisant sur la période');

        return $actes;
    }

    private function creerConge(string $code, TypeConge $type, CarbonImmutable $debut, CarbonImmutable $fin, ?string $motif = null): Conge
    {
        return Conge::create([
            'employe_id' => $this->personnel[$code]->id,
            'type' => $type,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'nombre_jours' => $this->joursOuvres->entre($debut, $fin),
            'motif' => $motif,
            'statut' => StatutConge::AttestationASigner,
            'saisi_par_id' => $this->comptes['rh2']->id,
        ]);
    }

    /**
     * Pointages importés des 8 dernières semaines, jusqu'au dernier jeudi, avec le taux visé pour chaque
     * semaine (un creux marqué trois semaines plus tôt). Les absences et les retards sont tirés au sort,
     * sauf les jours de congé (aucun pointage) et trois absences justifiées, qu'un justificatif couvre.
     *
     * @param  array<string, array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>>  $conges
     */
    private function creerPresence(array $conges): void
    {
        $dernierJour = $this->aujourdhui->subDay();
        while ($dernierJour->dayOfWeek !== CarbonImmutable::THURSDAY) {
            $dernierJour = $dernierJour->subDay();
        }

        $absencesJustifiees = [
            ['samira', $dernierJour->subDays(13), 'Rendez-vous médical', StatutJustificatif::EnAttente],
            ['zahra', $dernierJour->subDays(20), 'Décès dans la famille', StatutJustificatif::EnAttente],
            ['ahmed', $dernierJour->subDays(27), 'Certificat médical', StatutJustificatif::Accepte],
        ];
        $forcees = [];
        foreach ($absencesJustifiees as [$code, $jour]) {
            $jour = $this->jourOuvre($jour);
            $forcees[$this->personnel[$code]->id.'|'.$jour->toDateString()] = true;
        }

        $actifs = collect(self::PERSONNEL)->keys()->reject(fn (string $code) => $code === 'sagal');

        foreach (self::TAUX_PAR_SEMAINE as $rang => $taux) {
            $debut = $dernierJour->subDays(55 - 7 * $rang);
            $fin = $debut->addDays(6);

            $import = ImportPointages::create([
                'nom_fichier' => 'pointages-'.$fin->format('Y-m-d').'.csv',
                'importe_par_id' => $this->comptes['rh1']->id,
                'date_debut' => $debut,
                'date_fin' => $fin,
                'nombre_lignes_traitees' => 0,
                'nombre_erreurs' => 0,
                'pointages_crees' => 0,
                'pointages_mis_a_jour' => 0,
                'jours_ignores' => 0,
            ]);

            $creneaux = [];
            for ($jour = $debut; $jour->lessThanOrEqualTo($fin); $jour = $jour->addDay()) {
                if (! $this->joursOuvres->estOuvre($jour)) {
                    continue;
                }
                foreach ($actifs as $code) {
                    $employe = $this->personnel[$code];

                    if ($jour->lessThan(CarbonImmutable::parse($employe->date_embauche)) || $this->enConge($conges[$code] ?? [], $jour)) {
                        continue;
                    }
                    $creneaux[] = [$employe->id, $jour->toDateString()];
                }
            }

            $imposes = array_values(array_filter($creneaux, fn (array $c) => isset($forcees[$c[0].'|'.$c[1]])));
            $libres = array_values(array_filter($creneaux, fn (array $c) => ! isset($forcees[$c[0].'|'.$c[1]])));
            shuffle($libres);

            $absents = array_slice($libres, 0, max(0, (int) round(count($creneaux) * (1 - $taux)) - count($imposes)));
            $presents = array_slice($libres, count($absents));
            $enRetard = array_flip(array_keys(array_slice($presents, 0, (int) round(count($presents) * 0.1))));

            $lignes = [];
            foreach ($presents as $position => [$employeId, $date]) {
                $retard = isset($enRetard[$position]);
                $lignes[] = [
                    'employe_id' => $employeId,
                    'date' => $date,
                    'heure_arrivee' => $retard ? sprintf('08:%02d:00', mt_rand(20, 55)) : sprintf('07:%02d:00', mt_rand(38, 59)),
                    'heure_depart' => sprintf('%02d:%02d:00', mt_rand(16, 17), mt_rand(0, 1) ? mt_rand(30, 59) : mt_rand(0, 25)),
                    'source' => SourcePointage::Import->value,
                    'import_id' => $import->id,
                    'created_at' => $fin->addDay(),
                    'updated_at' => $fin->addDay(),
                ];
            }

            foreach (array_chunk($lignes, 500) as $morceau) {
                Pointage::query()->insert($morceau);
            }

            $import->forceFill([
                'nombre_lignes_traitees' => count($lignes) * 2,
                'pointages_crees' => count($lignes),
                'created_at' => $fin->addDay()->setTime(9, 30),
                'updated_at' => $fin->addDay()->setTime(9, 30),
            ])->save();
        }

        foreach ($absencesJustifiees as [$code, $jour, $motif, $statut]) {
            JustificatifAbsence::create([
                'employe_id' => $this->personnel[$code]->id,
                'date' => $this->jourOuvre($jour),
                'motif' => $motif,
                'statut' => $statut,
                'saisi_par_id' => $this->comptes['rh2']->id,
                'decide_par_id' => $statut === StatutJustificatif::Accepte ? $this->comptes['rh1']->id : null,
                'date_decision' => $statut === StatutJustificatif::Accepte ? $this->aujourdhui->subDays(20) : null,
            ]);
        }
    }

    /**
     * Six mois de paie : les cinq premiers mois validés par le DG, le mois en cours en brouillon à valider.
     * Les responsables d'unité touchent une prime de responsabilité, tous une indemnité de transport.
     */
    private function creerPaie(): void
    {
        $calculateur = app(PaieCalculateur::class);
        $responsables = collect(self::PERSONNEL)->filter(fn (array $p) => $p[7])->keys()->all();

        for ($ecart = 5; $ecart >= 0; $ecart--) {
            $mois = $this->aujourdhui->startOfMonth()->subMonthsNoOverflow($ecart);

            foreach (Employe::query()->with('contrats')->get() as $employe) {
                $code = array_search($employe->id, array_map(fn (Employe $e) => $e->id, $this->personnel), true);

                try {
                    $montants = $calculateur->calculer($employe, $mois->year, $mois->month, in_array($code, $responsables, true) ? 20000.0 : 0.0, 8000.0);
                } catch (AucunContratActif) {
                    continue;
                }

                FichePaie::create([
                    'employe_id' => $employe->id,
                    'annee' => $mois->year,
                    'mois' => $mois->month,
                    'statut' => $ecart === 0 ? StatutFichePaie::Brouillon : StatutFichePaie::Validee,
                    'validee_par_id' => $ecart === 0 ? null : $this->comptes['dg']->id,
                    'validee_le' => $ecart === 0 ? null : $mois->endOfMonth()->subDays(3),
                    ...$montants->attributsFiche(),
                ]);
            }
        }
    }

    /**
     * Faits de carrière et attestations de travail délivrées : de quoi remplir quelques fiches.
     */
    private function creerDossiers(): void
    {
        $rh = $this->comptes['rh1'];

        foreach ([
            ['hassan', TypeEvenementEmploye::Promotion, '2023-03-01', 'Nommé conseiller principal'],
            ['fowsia', TypeEvenementEmploye::Formation, $this->aujourdhui->subMonthsNoOverflow(2)->toDateString(), "Formation à l'animation d'ateliers d'insertion"],
            ['guelleh', TypeEvenementEmploye::Distinction, $this->aujourdhui->subMonthsNoOverflow(5)->toDateString(), 'Félicitations de la direction pour la campagne de communication'],
        ] as [$code, $type, $date, $motif]) {
            EvenementEmploye::create([
                'employe_id' => $this->personnel[$code]->id,
                'type' => $type,
                'date_debut' => $date,
                'motif' => $motif,
                'enregistre_par_id' => $rh->id,
            ]);
        }

        foreach (['idil', 'salah'] as $code) {
            AttestationTravail::delivrerPour($this->personnel[$code], $rh);
        }
    }

    /**
     * Le jour ouvré le plus proche en remontant : un congé ou une absence ne tombe pas un jour chômé.
     */
    private function jourOuvre(CarbonImmutable $jour): CarbonImmutable
    {
        while (! $this->joursOuvres->estOuvre($jour)) {
            $jour = $jour->subDay();
        }

        return $jour;
    }

    /**
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $periodes
     */
    private function enConge(array $periodes, CarbonImmutable $jour): bool
    {
        foreach ($periodes as [$debut, $fin]) {
            if ($jour->betweenIncluded($debut, $fin)) {
                return true;
            }
        }

        return false;
    }
}
