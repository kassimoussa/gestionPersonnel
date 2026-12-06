<?php

namespace Tests\Feature;

use App\Enums\Droit;
use App\Enums\ProfilDroits;
use App\Livewire\Comptes\Index as ComptesIndex;
use App\Livewire\Conges\Personnel as CongesPersonnel;
use App\Livewire\Contrat\Index as ContratsIndex;
use App\Livewire\Employe\Fiche;
use App\Livewire\Employe\Index as EmployesIndex;
use App\Livewire\Presence\Justificatifs;
use App\Models\Conge;
use App\Models\Contrat;
use App\Models\Employe;
use App\Models\SoldeCongeAnnuel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Chaque module a ses droits propres : voir la liste n'ouvre pas la fiche, créer ne désactive pas, consulter
 * un contrat ne le modifie pas. Un droit ne vaut que pour ce qu'il dit.
 */
class DroitsParModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_anciens_droits_globaux_n_existent_plus(): void
    {
        $this->assertNull(Droit::tryFrom('personnel.gerer'));
        $this->assertNull(Droit::tryFrom('contrats.gerer'));

        $this->assertSame(
            ['Personnel', 'Contrats', 'Congés', 'Présence', 'Paie', 'Administration'],
            array_keys(Droit::parGroupe()),
        );
    }

    public function test_un_droit_suppose_ceux_dont_il_a_besoin(): void
    {
        $this->assertSame(['personnel.consulter', 'personnel.fiche', 'personnel.pieces'], Droit::completer(['personnel.pieces']));
        $this->assertSame(
            ['personnel.consulter', 'conges.consulter', 'conges.attestation'],
            Droit::completer(['conges.attestation']),
        );
        $this->assertSame(['contrats.consulter', 'contrats.modifier'], Droit::completer(['contrats.modifier']));
        $this->assertSame(['paie.consulter', 'paie.valider'], Droit::completer(['paie.valider']));
        $this->assertSame(['personnel.consulter', 'conges.consulter', 'conges.solde'], Droit::completer(['conges.solde']));
        // Un droit qui ne suppose rien reste seul ; une valeur inconnue est ignorée.
        $this->assertSame(['presence.importer'], Droit::completer(['presence.importer', 'inconnu']));
        $this->assertSame([], Droit::completer([]));
    }

    public function test_la_liste_des_employes_n_ouvre_pas_la_fiche_detaillee(): void
    {
        $employe = Employe::factory()->create(['prenom' => 'Awa', 'nom' => 'Liste']);
        $consultation = $this->creerCompteAvecDroits(Droit::PersonnelConsulter);

        $this->actingAs($consultation)->get(route('employes.index'))->assertOk()->assertSee('Awa Liste')->assertDontSeeHtml(route('employes.fiche', $employe));
        $this->actingAs($consultation)->get(route('employes.fiche', $employe))->assertForbidden();

        $avecFiche = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelFiche);
        $this->actingAs($avecFiche)->get(route('employes.index'))->assertSeeHtml(route('employes.fiche', $employe));
        $this->actingAs($avecFiche)->get(route('employes.fiche', $employe))->assertOk();
    }

    public function test_la_fiche_montre_les_pieces_la_discipline_et_les_donnees_sensibles_a_part(): void
    {
        $employe = Employe::factory()->create();
        $voir = fn (Droit ...$droits) => Livewire::actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelFiche, ...$droits))
            ->test(Fiche::class, ['employe' => $employe]);

        $voir()->assertDontSee('Documents du dossier')->assertDontSee('Discipline et parcours')->assertDontSee('Administratif et paie');
        $voir(Droit::PersonnelPieces)->assertSee('Documents du dossier')->assertDontSee('Discipline et parcours')->assertDontSee('Administratif et paie');
        $voir(Droit::PersonnelDiscipline)->assertSee('Discipline et parcours')->assertDontSee('Documents du dossier')->assertDontSee('Administratif et paie');
        $voir(Droit::PersonnelDonneesSensibles)->assertSee('Administratif et paie')->assertDontSee('Documents du dossier')->assertDontSee('Discipline et parcours');
    }

    public function test_creer_et_modifier_ne_donnent_pas_le_droit_de_desactiver(): void
    {
        $existant = Employe::factory()->create(['prenom' => 'Idil', 'nom' => 'Existante', 'poste' => 'Agente', 'actif' => true]);
        $compte = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelCreer, Droit::PersonnelModifier);

        // Créer : l'employé est créé actif, même si l'interrupteur est forcé.
        Livewire::actingAs($compte)->test(EmployesIndex::class)
            ->call('nouveau')
            ->set('prenom', 'Awa')->set('nom', 'Nouvelle')->set('actif', false)
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertTrue(Employe::where('nom', 'Nouvelle')->firstOrFail()->actif);

        // Modifier : le poste change, pas le statut.
        Livewire::actingAs($compte)->test(EmployesIndex::class)
            ->call('editer', $existant->id)
            ->set('poste', 'Cheffe')->set('actif', false)
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('Cheffe', $existant->fresh()->poste);
        $this->assertTrue($existant->fresh()->actif);

        // Désactiver, réactiver et supprimer restent refusés, et leurs boutons ne sont pas proposés.
        Livewire::actingAs($compte)->test(EmployesIndex::class)->call('basculerActivite', $existant->id)->assertForbidden();
        Livewire::actingAs($compte)->test(EmployesIndex::class)->call('supprimer', $existant->id)->assertForbidden();
        Livewire::actingAs($compte)->test(EmployesIndex::class)
            ->assertSeeHtml("editer({$existant->id})")
            ->assertDontSeeHtml("basculerActivite({$existant->id})")
            ->assertDontSeeHtml("supprimer({$existant->id})");
        $this->assertModelExists($existant);
    }

    public function test_chaque_action_sur_les_employes_a_son_droit(): void
    {
        $employe = Employe::factory()->create(['actif' => true]);

        $creation = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelCreer);
        Livewire::actingAs($creation)->test(EmployesIndex::class)->call('nouveau')->assertHasNoErrors();
        Livewire::actingAs($creation)->test(EmployesIndex::class)->call('editer', $employe->id)->assertForbidden();

        $desactivation = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelDesactiver);
        Livewire::actingAs($desactivation)->test(EmployesIndex::class)->call('nouveau')->assertForbidden();
        Livewire::actingAs($desactivation)->test(EmployesIndex::class)->call('editer', $employe->id)->assertForbidden();
        Livewire::actingAs($desactivation)->test(EmployesIndex::class)->call('basculerActivite', $employe->id)->assertHasNoErrors();
        $this->assertFalse($employe->fresh()->actif);

        $suppression = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelSupprimer);
        Livewire::actingAs($suppression)->test(EmployesIndex::class)->call('basculerActivite', $employe->id)->assertForbidden();
        Livewire::actingAs($suppression)->test(EmployesIndex::class)->call('supprimer', $employe->id)->assertHasNoErrors();
        $this->assertModelMissing($employe);
    }

    public function test_corriger_le_solde_de_conge_a_son_propre_droit(): void
    {
        $employe = Employe::factory()->create();
        SoldeCongeAnnuel::factory()->for($employe)->create(['annee' => now()->year, 'jours_acquis' => 10]);
        $modification = [Droit::PersonnelConsulter, Droit::PersonnelModifier];

        // Modifier une fiche ne donne pas la main sur le compteur de congé : il n'est ni affiché ni enregistré.
        Livewire::actingAs($this->creerCompteAvecDroits(...$modification))->test(EmployesIndex::class)
            ->call('editer', $employe->id)
            ->assertDontSee('Jours acquis en')
            ->assertSet('jours_conge_acquis', '')
            ->set('poste', 'Cheffe')->set('jours_conge_acquis', '99')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('Cheffe', $employe->fresh()->poste);
        $this->assertEqualsWithDelta(10.0, $employe->fresh()->joursCongeAcquis(), 0.001);

        // Avec le droit dédié, le compteur se corrige.
        Livewire::actingAs($this->creerCompteAvecDroits(...[...$modification, Droit::CongesConsulter, Droit::CongesSolde]))->test(EmployesIndex::class)
            ->call('editer', $employe->id)
            ->assertSee('Jours acquis en')
            ->assertSet('jours_conge_acquis', '10')
            ->set('jours_conge_acquis', '22,5')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertEqualsWithDelta(22.5, $employe->fresh()->joursCongeAcquis(), 0.001);

        // Le droit seul, sans pouvoir ouvrir le formulaire, ne permet rien d'autre.
        Livewire::actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::CongesConsulter, Droit::CongesSolde))
            ->test(EmployesIndex::class)->call('editer', $employe->id)->assertForbidden();
    }

    public function test_la_migration_donne_la_correction_du_solde_a_ceux_qui_modifiaient_les_fiches(): void
    {
        $role = Role::findOrCreate(User::ROLE_ADMIN, 'web');
        $modifier = Permission::findOrCreate('personnel.modifier', 'web');
        $modificateur = User::factory()->create();
        $modificateur->givePermissionTo($modifier);
        $lecteur = User::factory()->create();
        $lecteur->givePermissionTo('personnel.consulter');
        Permission::findByName('conges.solde')->delete();

        (require glob(database_path('migrations/*_ajouter_le_droit_conges_solde.php'))[0])->up();

        $this->assertEqualsCanonicalizing(['personnel.modifier', 'conges.solde'], $modificateur->fresh()->droitsAttribues());
        $this->assertSame(['personnel.consulter'], $lecteur->fresh()->droitsAttribues());
        $this->assertTrue($role->fresh()->hasPermissionTo('conges.solde'));
    }

    public function test_delivrer_une_attestation_de_travail_a_son_propre_droit(): void
    {
        $employe = Employe::factory()->create();
        $sans = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelModifier);

        Livewire::actingAs($sans)->test(EmployesIndex::class)->call('delivrerAttestationTravail', $employe->id)->assertForbidden();
        Livewire::actingAs($sans)->test(EmployesIndex::class)->assertDontSeeHtml("delivrerAttestationTravail({$employe->id})");

        $avec = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PersonnelAttestationTravail);
        Livewire::actingAs($avec)->test(EmployesIndex::class)->assertSeeHtml("delivrerAttestationTravail({$employe->id})");
    }

    public function test_les_contrats_se_consultent_se_creent_se_modifient_et_se_suppriment_separement(): void
    {
        $contrat = Contrat::factory()->for(Employe::factory())->create();

        $lecture = $this->creerCompteAvecDroits(Droit::ContratsConsulter);
        $this->actingAs($lecture)->get(route('contrats.index'))->assertOk()->assertDontSee('Ajouter un contrat');
        Livewire::actingAs($lecture)->test(ContratsIndex::class)
            ->assertDontSeeHtml("editer({$contrat->id})")->assertDontSeeHtml("supprimer({$contrat->id})")
            ->call('nouveau')->assertForbidden();

        $creation = $this->creerCompteAvecDroits(Droit::ContratsConsulter, Droit::ContratsCreer);
        Livewire::actingAs($creation)->test(ContratsIndex::class)->assertSee('Ajouter un contrat')->call('nouveau')->assertHasNoErrors();
        Livewire::actingAs($creation)->test(ContratsIndex::class)->call('editer', $contrat->id)->assertForbidden();
        Livewire::actingAs($creation)->test(ContratsIndex::class)->call('supprimer', $contrat->id)->assertForbidden();

        $modification = $this->creerCompteAvecDroits(Droit::ContratsConsulter, Droit::ContratsModifier);
        Livewire::actingAs($modification)->test(ContratsIndex::class)->call('nouveau')->assertForbidden();
        Livewire::actingAs($modification)->test(ContratsIndex::class)->call('editer', $contrat->id)
            ->set('salaire_base', '321000')->call('enregistrer')->assertHasNoErrors();
        $this->assertEquals(321000, $contrat->fresh()->salaire_base);
        Livewire::actingAs($modification)->test(ContratsIndex::class)->call('supprimer', $contrat->id)->assertForbidden();

        $suppression = $this->creerCompteAvecDroits(Droit::ContratsConsulter, Droit::ContratsSupprimer);
        Livewire::actingAs($suppression)->test(ContratsIndex::class)->call('editer', $contrat->id)->assertForbidden();
        Livewire::actingAs($suppression)->test(ContratsIndex::class)->call('supprimer', $contrat->id)->assertHasNoErrors();
        $this->assertModelMissing($contrat);
    }

    public function test_consulter_les_conges_ne_permet_ni_de_saisir_ni_de_conduire_le_circuit(): void
    {
        $employe = Employe::factory()->create();
        $conge = Conge::factory()->for($employe)->attestationASigner()->create();
        $lecture = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::CongesConsulter);

        $this->actingAs($lecture)->get(route('conges.personnel'))->assertOk();
        Livewire::actingAs($lecture)->test(CongesPersonnel::class)
            ->assertDontSee('Saisir une demande')
            ->assertDontSee('Signature reçue')
            ->assertDontSeeHtml("supprimer({$conge->id})")
            ->assertDontSeeHtml("refuser({$conge->id})");
        Livewire::actingAs($lecture)->test(CongesPersonnel::class)->call('ouvrirSignature', $conge->id)->assertForbidden();
        Livewire::actingAs($lecture)->test(CongesPersonnel::class)->call('supprimer', $conge->id)->assertForbidden();
        $this->actingAs($lecture)->get(route('conges.attestation', $conge))->assertForbidden();
        $this->assertModelExists($conge);

        // Les soldes de congé se consultent avec ce droit-là, pas avec la seule liste des employés.
        $this->actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter))->get(route('employes.soldes-conges.xlsx'))->assertForbidden();
        $this->actingAs($lecture)->get(route('employes.soldes-conges.xlsx'))->assertOk();
        Livewire::actingAs($this->creerCompteAvecDroits(Droit::PersonnelConsulter))->test(EmployesIndex::class)->assertDontSee('Exporter les soldes de congé');
        Livewire::actingAs($lecture)->test(EmployesIndex::class)->assertSee('Exporter les soldes de congé');
    }

    public function test_les_justificatifs_et_les_pointages_ont_chacun_leur_droit(): void
    {
        $justificatifs = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PresenceJustificatifs);
        $this->actingAs($justificatifs)->get(route('presence.justificatifs'))->assertOk();
        $this->actingAs($justificatifs)->get(route('presence.saisie'))->assertForbidden();

        $pointages = $this->creerCompteAvecDroits(Droit::PersonnelConsulter, Droit::PresenceSaisir);
        $this->actingAs($pointages)->get(route('presence.saisie'))->assertOk();
        $this->actingAs($pointages)->get(route('presence.justificatifs'))->assertForbidden();

        Livewire::actingAs($justificatifs)->test(Justificatifs::class)->assertOk();
    }

    public function test_consulter_la_paie_n_autorise_ni_a_preparer_ni_a_valider(): void
    {
        $lecture = $this->creerCompteAvecDroits(Droit::PaieConsulter);
        $this->actingAs($lecture)->get(route('paie.historique'))->assertOk();
        $this->actingAs($lecture)->get(route('paie.generation'))->assertForbidden();

        $preparation = $this->creerCompteAvecDroits(Droit::PaieConsulter, Droit::PaiePreparer);
        $this->actingAs($preparation)->get(route('paie.generation'))->assertOk();
        $this->assertFalse($preparation->peutValiderPaie());
    }

    public function test_le_directeur_general_a_les_droits_de_gestion_mais_pas_ceux_de_l_administration(): void
    {
        $dg = $this->creerCompteDg();

        foreach (Droit::cases() as $droit) {
            $attendu = $droit->groupe() !== Droit::GROUPE_ADMINISTRATION;
            $this->assertSame($attendu, $dg->aLeDroit($droit), "DG : {$droit->value}");
        }
    }

    public function test_le_profil_paie_ne_donne_pas_les_fiches_detaillees(): void
    {
        $employe = Employe::factory()->create();
        $paie = $this->creerCompteAvecDroits(...ProfilDroits::Paie->droits());

        $this->actingAs($paie)->get(route('employes.index'))->assertOk();
        $this->actingAs($paie)->get(route('employes.fiche', $employe))->assertForbidden();
        $this->actingAs($paie)->get(route('paie.generation'))->assertOk();

        // Le service du personnel, lui, a tous les droits des dossiers.
        $this->actingAs($this->creerCompteRh())->get(route('employes.fiche', $employe))->assertOk();
    }

    public function test_cocher_un_droit_dans_le_formulaire_coche_ceux_qu_il_suppose(): void
    {
        $compte = User::factory()->create();
        $formulaire = Livewire::actingAs($this->creerCompteAdmin())->test(ComptesIndex::class)->call('editer', $compte->id);

        $formulaire->set('droits', [Droit::PersonnelPieces->value])
            ->assertSet('droits', ['personnel.consulter', 'personnel.fiche', 'personnel.pieces']);

        // Décocher la liste des employés alors que la fiche reste cochée ne la retire pas.
        $formulaire->set('droits', ['personnel.fiche', 'personnel.pieces'])
            ->assertSet('droits', ['personnel.consulter', 'personnel.fiche', 'personnel.pieces']);

        $formulaire->set('droits', [Droit::CongesAttestation->value])->call('enregistrer')->assertHasNoErrors();
        $this->assertEqualsCanonicalizing(['personnel.consulter', 'conges.consulter', 'conges.attestation'], $compte->fresh()->droitsAttribues());
    }

    public function test_la_migration_convertit_les_anciens_droits_sans_rien_retirer_ni_donner_de_plus(): void
    {
        $role = Role::findOrCreate(User::ROLE_ADMIN, 'web');
        $anciens = collect(['personnel.consulter', 'personnel.gerer', 'personnel.donnees-sensibles', 'contrats.gerer', 'presence.saisir', 'paie.preparer'])
            ->mapWithKeys(fn (string $nom) => [$nom => Permission::findOrCreate($nom, 'web')]);
        $role->givePermissionTo($anciens->get('personnel.gerer'));

        $lecteur = User::factory()->create();
        $lecteur->givePermissionTo('personnel.consulter');
        $gestionnaire = User::factory()->create();
        $gestionnaire->givePermissionTo('personnel.gerer', 'contrats.gerer', 'paie.preparer');
        $pointages = User::factory()->create();
        $pointages->givePermissionTo('presence.saisir', 'personnel.donnees-sensibles');

        (require glob(database_path('migrations/*_convertir_les_droits_par_module.php'))[0])->up();

        $this->assertDatabaseMissing('permissions', ['name' => 'personnel.gerer']);
        $this->assertDatabaseMissing('permissions', ['name' => 'contrats.gerer']);
        // « Consulter les dossiers » ouvrait la fiche détaillée : le droit séparé est donné pour que rien ne change.
        $this->assertEqualsCanonicalizing(['personnel.consulter', 'personnel.fiche'], $lecteur->fresh()->droitsAttribues());
        $this->assertEqualsCanonicalizing([
            'personnel.consulter', 'personnel.fiche', 'personnel.creer', 'personnel.modifier', 'personnel.desactiver', 'personnel.supprimer',
            'personnel.attestation-travail', 'antennes.gerer',
            'contrats.consulter', 'contrats.creer', 'contrats.modifier', 'contrats.supprimer',
            'paie.preparer', 'paie.consulter',
        ], $gestionnaire->fresh()->droitsAttribues());
        $this->assertEqualsCanonicalizing([
            'presence.saisir', 'presence.justificatifs', 'personnel.consulter',
            'personnel.donnees-sensibles', 'personnel.fiche', 'personnel.pieces', 'personnel.discipline',
        ], $pointages->fresh()->droitsAttribues());

        // L'administrateur reçoit tout le nouveau catalogue.
        foreach (Droit::valeurs() as $valeur) {
            $this->assertTrue($role->fresh()->hasPermissionTo($valeur), $valeur);
        }
    }
}
