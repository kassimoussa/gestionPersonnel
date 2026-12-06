<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Models\Conge;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\FichePaie;
use App\Models\ParametresApplication;
use App\Models\User;
use App\Services\Documents\EcritureClasseurXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Import de la liste officielle des employés (classeur « EMPLOYES ANEFIP ») : la base est alignée sur la liste.
 * Les anciennes fiches et les comptes (sauf l'administrateur) sont supprimés, les fiches de la liste sont créées
 * avec leur poste, leur département, leur antenne et leur date d'embauche, et les fiches déjà liées à la pointeuse
 * gardent leur matricule. Sans « --appliquer », la commande n'écrit rien.
 */
class ImporterListeOfficielleTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string, 3: int|string}>  $agents  Nom, département, fonction, date d'embauche.
     */
    private function classeur(array $agents): string
    {
        $lignes = [['Liste des personnels Conventionnés'], [], [], ['NUM', 'NOM/PRENOM', 'Departement ', 'FONCTION', "Date d'embauche"]];

        foreach (array_values($agents) as $index => $agent) {
            $lignes[] = [$index + 1, ...$agent];
        }

        $chemin = tempnam(sys_get_temp_dir(), 'liste').'.xlsx';
        (new EcritureClasseurXlsx)->feuille('Conventionné', $lignes)->ecrire($chemin);

        return $this->fichiers[] = $chemin;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{0: int, 1: string}
     */
    private function lancer(string $fichier, array $options = []): array
    {
        $code = Artisan::call('employes:importer-liste', ['fichier' => $fichier, ...$options]);

        return [$code, Artisan::output()];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{0: int, 1: string}
     */
    private function appliquer(string $fichier, array $options = []): array
    {
        return $this->lancer($fichier, ['--appliquer' => true, '--force' => true, ...$options]);
    }

    public function test_sans_appliquer_la_commande_n_ecrit_rien_et_dit_ce_qui_serait_fait(): void
    {
        $admin = $this->creerCompteAdmin();
        $ancien = Employe::factory()->create(['prenom' => 'Ancien', 'nom' => 'Employé']);
        $compteSupprime = User::factory()->create(['employe_id' => $ancien->id]);
        $fichier = $this->classeur([['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187]]);

        [$code, $sortie] = $this->lancer($fichier);

        $this->assertSame(0, $code);
        $this->assertStringContainsString("Simulation : rien n'est enregistré", $sortie);
        $this->assertStringContainsString('Nouvelles fiches : 1', $sortie);
        $this->assertStringContainsString('Fiches supprimées : 1', $sortie);
        $this->assertStringContainsString('Comptes supprimés : 1', $sortie);
        $this->assertStringContainsString($compteSupprime->email, $sortie, 'Les comptes supprimés sont nommés.');
        $this->assertSame(['Employé'], Employe::pluck('nom')->all());
        $this->assertSame(2, User::count());
        $this->assertSame(0, Departement::count());
        $this->assertTrue($admin->fresh()->estAdmin());
    }

    public function test_sans_confirmation_rien_n_est_supprime(): void
    {
        Employe::factory()->create(['prenom' => 'Ancien', 'nom' => 'Employé']);
        $fichier = $this->classeur([['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187]]);

        $this->artisan('employes:importer-liste', ['fichier' => $fichier, '--appliquer' => true])
            ->expectsConfirmation('Appliquer ces changements ? Les fiches et les comptes listés seront supprimés définitivement.', 'no')
            ->assertFailed();

        $this->assertSame(['Employé'], Employe::pluck('nom')->all());
    }

    public function test_il_cree_les_fiches_avec_poste_departement_et_date_d_embauche(): void
    {
        $fichier = $this->classeur([
            ['MAHAMOUD OMAR GUELLEH', 'Direction Générale', 'Directeur Générale', 'Fonctionnaire'],
            ['ABDEK HOUSSEIN IDRISS', "Direction de l'Emploi", "Directeur de l'Emploi", 43187],
            ['FATOUMA-ZAHRA IDRISS AHMED', 'Direction RDC', 'employé de bureau ', 45474],
            ['MOHAMED -YACIN HOUSSEIN SIID', '', 'Chauffeur', 44287],
            ['NEIMA MOHAMED FARAH', 'Direction Général', 'Conseiller à l"emploi', 2020],
            ['KAYMOUN IBRAHIM BOURALEH', 'Service Informatique', 'EmployéE de bureau', ''],
        ]);

        [$code, $sortie] = $this->appliquer($fichier);

        $this->assertSame(0, $code, $sortie);
        $this->assertSame(6, Employe::count());

        $dg = Employe::where('prenom', 'Mahamoud')->sole();
        $this->assertSame('Omar Guelleh', $dg->nom);
        $this->assertSame('Directeur Générale', $dg->poste);
        $this->assertSame('Direction Générale', $dg->departement->nom);
        $this->assertNull($dg->date_embauche, '« Fonctionnaire » : la date reste vide.');
        $this->assertTrue($dg->actif);
        $this->assertNull($dg->matricule_pointeuse);

        // 43187 est un numéro de série Excel : le 28 mars 2018.
        $this->assertSame('2018-03-28', Employe::where('prenom', 'Abdek')->sole()->date_embauche->toDateString());

        $fatouma = Employe::where('prenom', 'Fatouma-Zahra')->sole();
        $this->assertSame('Idriss Ahmed', $fatouma->nom);
        $this->assertSame('Employé de bureau', $fatouma->poste);

        $mohamed = Employe::where('prenom', 'Mohamed-Yacin')->sole();
        $this->assertSame('Houssein Siid', $mohamed->nom);
        $this->assertSame('Vide', $mohamed->departement->nom, 'Un département vide devient « Vide ».');

        $neima = Employe::where('prenom', 'Neima')->sole();
        $this->assertSame("Conseiller à l'emploi", $neima->poste);
        $this->assertSame('Direction Générale', $neima->departement->nom, 'La faute « Direction Général » est corrigée.');
        $this->assertNull($neima->date_embauche, 'Une année seule ne fait pas une date.');
        $this->assertStringContainsString('2020', $sortie);

        $this->assertSame('Employée de bureau', Employe::where('prenom', 'Kaymoun')->sole()->poste, '« EmployéE » s\'écrit « Employée ».');

        $this->assertEqualsCanonicalizing(
            ['Direction Générale', "Direction de l'Emploi", 'Direction RDC', 'Vide', 'Service Informatique'],
            Departement::pluck('nom')->all(),
        );
    }

    public function test_l_antenne_se_deduit_de_la_fonction(): void
    {
        $fichier = $this->classeur([
            ['ADEN ISSE MOHAMED', "Direction de l'Emploi", 'Conseiller à l\'emploi antenne de PK12', 44000],
            ['MADINA MOHAMED HAISSAMA', "Direction de l'Emploi", 'Employée de bureau à Tadjourah', 44000],
            ['SAADA ISSA SOULDAN', 'Direction Générale', 'Femme de Ménage à l\'Ali sabieh', 44000],
            ['AHMED IBRAHIM MOUSSA', "Direction de l'Emploi", "Coordinateur d'antenne d'Arta ", 44000],
            ['ABDOULHAKIM ISMAIL IBRAHIM', "Direction de l'Emploi", 'détaché au Guichet Unique', 44000],
            ['EBLA DAHER GUEDI', 'Comptabilité', 'Agent Comptable', 44000],
        ]);

        $this->appliquer($fichier);

        $antenne = fn (string $prenom) => Employe::where('prenom', $prenom)->sole()->antenne?->nom;
        $this->assertSame('PK12', $antenne('Aden'));
        $this->assertSame('Tadjourah', $antenne('Madina'));
        $this->assertSame('Ali Sabieh', $antenne('Saada'));
        $this->assertSame('Arta', $antenne('Ahmed'));
        $this->assertNull($antenne('Abdoulhakim'), 'Un agent détaché ailleurs n\'a pas d\'antenne.');
        $this->assertSame('Siège', $antenne('Ebla'));
    }

    public function test_une_fiche_existante_est_remplacee_en_gardant_son_lien_avec_la_pointeuse(): void
    {
        Employe::factory()->create([
            'prenom' => 'Ibado', 'nom' => 'Bouh Guessod', 'matricule' => '1001', 'matricule_pointeuse' => '1001',
            'dispense_pointage' => true, 'telephone' => '77000000', 'sexe' => 'M', 'poste' => 'Ancien poste',
        ]);
        $fichier = $this->classeur([['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187]]);

        $this->appliquer($fichier);

        $ibado = Employe::sole();
        $this->assertSame('1001', $ibado->matricule_pointeuse);
        $this->assertSame('1001', $ibado->matricule);
        $this->assertTrue($ibado->dispense_pointage);
        $this->assertSame('77000000', $ibado->telephone);
        $this->assertSame('M', $ibado->sexe);
        $this->assertSame('Responsable de production', $ibado->poste, 'Les données de la liste l\'emportent.');
    }

    public function test_un_nom_tronque_par_la_pointeuse_ou_une_lettre_differente_retrouve_sa_fiche(): void
    {
        foreach ([['Abdourachid', 'Youssouf Ab', '1028'], ['Kaltoum', 'Idris Samrieh', '1040'], ['Nasra', 'Mohamed Idriss', '1030'], ['Kadija', 'Charmake Idris', '1129']] as [$prenom, $nom, $matricule]) {
            Employe::factory()->create(['prenom' => $prenom, 'nom' => $nom, 'matricule_pointeuse' => $matricule]);
        }
        $fichier = $this->classeur([
            ['ABDOURACHID YOUSSOUF ABDI', 'Service Informatique', 'Chef de Service Informatique', 42436],
            ['KALTOUN IDRIS SAMRIEH', "Direction de l'ONEQ", 'Chef de Service du système d\'information', 43252],
            ['NASRO MOHAMED IDRISS', "Direction de l'Emploi", 'Secrétaire', 42826],
            ['KADIDJA CHARMAKE IDRISS', "Direction de l'ONEQ", 'Employée de bureau', 46082],
        ]);

        $this->appliquer($fichier);

        $matricules = Employe::pluck('matricule_pointeuse', 'prenom')->all();
        $this->assertSame('1028', $matricules['Abdourachid']);
        $this->assertSame('1040', $matricules['Kaltoun']);
        $this->assertSame('1030', $matricules['Nasro']);
        $this->assertSame('1129', $matricules['Kadidja']);
    }

    public function test_deux_personnes_au_nom_proche_ne_sont_pas_confondues(): void
    {
        Employe::factory()->create(['prenom' => 'Deka', 'nom' => 'Ahmed Ismail', 'matricule_pointeuse' => '1130']);
        $fichier = $this->classeur([['SAIDA AHMED ISMAIL', 'Direction Générale', 'Femme de Ménage à Arta', 42887]]);

        $this->appliquer($fichier);

        $this->assertNull(Employe::sole()->matricule_pointeuse);
        $this->assertSame('Saida', Employe::sole()->prenom);
    }

    public function test_un_nom_tronque_qui_convient_a_deux_agents_est_a_confirmer(): void
    {
        $ancien = Employe::factory()->create(['prenom' => 'Abdoulkader', 'nom' => 'Abdillahi I', 'matricule_pointeuse' => '1116']);
        $fichier = $this->classeur([
            ['ABDOULKADER ABDILLAHI ISSE', "Direction de l'ONEQ", "Directeur de l'Observatoire", 43187],
            ['ABDOULKADER ABDILLAHI IBRAHIM', "Direction de l'ONEQ", 'Employé de bureau', 45474],
        ]);

        [, $simulation] = $this->lancer($fichier);
        $this->assertStringContainsString('À confirmer', $simulation);
        $this->assertStringContainsString('--apparier=1116:', $simulation);

        [$code, $sortie] = $this->appliquer($fichier);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('À confirmer', $sortie);
        $this->assertTrue($ancien->fresh()?->exists, 'Rien n\'est supprimé tant que le doute subsiste.');

        [$code] = $this->appliquer($fichier, ['--apparier' => ['1116:2']]);
        $this->assertSame(0, $code);
        $matricules = Employe::pluck('matricule_pointeuse', 'nom')->all();
        $this->assertSame('1116', $matricules['Abdillahi Ibrahim']);
        $this->assertNull($matricules['Abdillahi Isse']);
    }

    public function test_les_anciennes_fiches_et_les_comptes_sont_supprimes_sauf_l_administrateur(): void
    {
        $ficheAdmin = Employe::factory()->create(['prenom' => 'Kassim', 'nom' => 'Moussa']);
        $admin = $this->creerCompteAdmin();
        $admin->update(['employe_id' => $ficheAdmin->id]);

        $ancien = Employe::factory()->create(['prenom' => 'Ancien', 'nom' => 'Employé']);
        $compte = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PresenceConsulter);
        $compte->update(['employe_id' => $ancien->id]);
        $sansFiche = User::factory()->create();
        $fichier = $this->classeur([['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187]]);

        [$code, $sortie] = $this->appliquer($fichier);

        $this->assertSame(0, $code, $sortie);
        $this->assertSame([$admin->id], User::pluck('id')->all());
        $this->assertEqualsCanonicalizing([$ficheAdmin->id], Employe::where('prenom', 'Kassim')->pluck('id')->all(), 'La fiche de l\'administrateur est gardée.');
        $this->assertFalse(Employe::where('nom', 'Employé')->exists());
        $this->assertSame(2, Employe::count());
        $this->assertSame(0, DB::table('model_has_permissions')->count(), 'Les droits des comptes supprimés disparaissent avec eux.');
        $this->assertNotNull($sansFiche);
    }

    public function test_les_pieces_jointes_des_fiches_supprimees_sont_effacees(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('conges/formulaire.jpg', 'x');
        $ancien = Employe::factory()->create(['prenom' => 'Ancien', 'nom' => 'Employé']);
        Conge::factory()->for($ancien)->create(['formulaire_signe_path' => 'conges/formulaire.jpg', 'formulaire_signe_nom' => 'formulaire.jpg']);
        $fichier = $this->classeur([['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187]]);

        $this->appliquer($fichier);

        $this->assertSame(0, Conge::count());
        Storage::disk('local')->assertMissing('conges/formulaire.jpg');
    }

    public function test_une_fiche_de_paie_empeche_la_suppression_de_l_employe(): void
    {
        $ancien = Employe::factory()->create(['prenom' => 'Ancien', 'nom' => 'Employé']);
        FichePaie::factory()->for($ancien)->create();
        $fichier = $this->classeur([['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187]]);

        [$code, $sortie] = $this->appliquer($fichier);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('fiche(s) de paie', $sortie);
        $this->assertSame(['Employé'], Employe::pluck('nom')->all());
    }

    public function test_les_departements_sont_alignes_sur_la_liste_et_le_dg_est_designe(): void
    {
        $direction = Departement::factory()->create(['nom' => 'Direction générale']);
        Departement::factory()->create(['nom' => 'Service Comptable']);
        ParametresApplication::courants()->update(['direction_generale_id' => $direction->id]);
        $ancienDg = Employe::factory()->create(['prenom' => 'Ali', 'nom' => 'Omar', 'departement_id' => $direction->id]);
        $direction->update(['responsable_id' => $ancienDg->id]);
        $fichier = $this->classeur([
            ['MAHAMOUD OMAR GUELLEH', 'Direction Générale', 'Directeur Générale', 'Fonctionnaire'],
            ['MAHADO ISMAEL ELMI', 'Direction Générale', 'Assistante du Directeur Générale', 45000],
            ['EBLA DAHER GUEDI', 'Comptabilité', 'Agent Comptable', 'Fonctionnaire'],
        ]);

        $this->appliquer($fichier);

        $this->assertEqualsCanonicalizing(['Direction Générale', 'Comptabilité'], Departement::pluck('nom')->all());
        $direction = $direction->fresh();
        $this->assertSame('Direction Générale', $direction->nom, 'L\'unité existante est reprise, pas dupliquée.');
        $this->assertSame($direction->id, ParametresApplication::courants()->fresh()->direction_generale_id);
        $this->assertSame('Mahamoud', $direction->responsable->prenom, 'Le directeur général est celui de la liste, pas son assistante.');
    }

    public function test_relancer_l_import_ne_cree_pas_de_doublon_et_garde_les_matricules(): void
    {
        Employe::factory()->create(['prenom' => 'Ibado', 'nom' => 'Bouh Guessod', 'matricule_pointeuse' => '1001']);
        $fichier = $this->classeur([
            ['IBADO BOUH GUESSOD', 'Direction Générale', 'Responsable de production', 43187],
            ['EBLA DAHER GUEDI', 'Comptabilité', 'Agent Comptable', 'Fonctionnaire'],
        ]);

        $this->appliquer($fichier);
        $this->appliquer($fichier);

        $this->assertSame(2, Employe::count());
        $this->assertSame(2, Departement::count());
        $this->assertSame('1001', Employe::where('prenom', 'Ibado')->sole()->matricule_pointeuse);
    }

    public function test_un_fichier_introuvable_ou_sans_entetes_est_refuse(): void
    {
        [$code, $sortie] = $this->lancer('/chemin/inexistant.xlsx');
        $this->assertSame(2, $code);
        $this->assertStringContainsString('Fichier introuvable', $sortie);

        $chemin = tempnam(sys_get_temp_dir(), 'vide').'.xlsx';
        (new EcritureClasseurXlsx)->feuille('Feuille', [['Rien'], ['à voir']])->ecrire($chemin);
        $this->fichiers[] = $chemin;
        Employe::factory()->create();

        [$code, $sortie] = $this->appliquer($chemin);

        $this->assertSame(2, $code);
        $this->assertStringContainsString('NOM/PRENOM', $sortie);
        $this->assertSame(1, Employe::count());
    }
}
