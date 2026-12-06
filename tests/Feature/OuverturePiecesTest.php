<?php

namespace Tests\Feature;

use App\Livewire\Employe\Fiche;
use App\Livewire\Presence\Justificatifs;
use App\Models\Conge;
use App\Models\DocumentEmploye;
use App\Models\Employe;
use App\Models\EvenementEmploye;
use App\Models\JustificatifAbsence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les fichiers déposés dans l'application (pièces du dossier, décisions, justificatifs, lettres de congé)
 * s'ouvrent dans le navigateur : dans une fenêtre sur la page ou dans un onglet séparé, au lieu de se
 * télécharger. Seuls les PDF et les images s'affichent en ligne ; un document Word reste un téléchargement.
 */
class OuverturePiecesTest extends TestCase
{
    use RefreshDatabase;

    private Employe $employe;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->employe = Employe::factory()->create();
    }

    public function test_un_pdf_s_ouvre_dans_le_navigateur_sur_chaque_ecran(): void
    {
        foreach ($this->adressesDesPieces('scan.pdf') as $adresse) {
            $this->actingAs($this->creerCompteRh())->get($adresse)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'inline; filename=scan.pdf')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_une_image_s_ouvre_dans_le_navigateur(): void
    {
        foreach (['photo.png' => 'image/png', 'photo.jpg' => 'image/jpeg', 'photo.jpeg' => 'image/jpeg'] as $nom => $type) {
            $adresse = $this->adressesDesPieces($nom, Employe::factory()->create())['document'];

            $this->actingAs($this->creerCompteRh())->get($adresse)
                ->assertOk()
                ->assertHeader('Content-Type', $type)
                ->assertHeader('Content-Disposition', 'inline; filename='.$nom);
        }
    }

    public function test_le_parametre_telecharger_force_le_telechargement(): void
    {
        foreach ($this->adressesDesPieces('scan.pdf') as $adresse) {
            $this->actingAs($this->creerCompteRh())->get($adresse.'?telecharger=1')
                ->assertOk()
                ->assertDownload('scan.pdf');
        }
    }

    public function test_un_document_word_se_telecharge_toujours(): void
    {
        foreach ($this->adressesDesPieces('lettre.docx') as $adresse) {
            $this->actingAs($this->creerCompteRh())->get($adresse)
                ->assertOk()
                ->assertDownload('lettre.docx');
        }
    }

    public function test_un_fichier_actif_n_est_jamais_servi_en_ligne(): void
    {
        // Même si un fichier de ce type se glissait dans le stockage : le navigateur ne l'exécuterait pas sur notre domaine.
        foreach (['page.html', 'dessin.svg'] as $nom) {
            $this->actingAs($this->creerCompteRh())->get($this->adressesDesPieces($nom, Employe::factory()->create())['document'])
                ->assertOk()
                ->assertDownload($nom);
        }
    }

    public function test_les_droits_d_acces_aux_pieces_ne_changent_pas(): void
    {
        foreach ($this->adressesDesPieces('scan.pdf') as $adresse) {
            $intrus = User::factory()->create(['employe_id' => Employe::factory()->create()->id]);

            $this->actingAs($intrus)->get($adresse)->assertForbidden();
        }
    }

    public function test_la_fiche_ouvre_un_pdf_dans_une_fenetre_ou_un_onglet_et_garde_le_telechargement(): void
    {
        $adresses = $this->adressesDesPieces('contrat.pdf');

        $page = Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $this->employe]);

        // Document du dossier et pièce d'un événement : la visionneuse, un lien d'onglet et un lien de téléchargement.
        foreach (['document', 'evenement'] as $piece) {
            $page->assertSeeHtml('href="'.$adresses[$piece].'"')
                ->assertSeeHtml('href="'.$adresses[$piece].'?telecharger=1"');
        }

        $page->assertSee('Ouvrir dans un onglet')
            ->assertSeeHtml('target="_blank"')
            ->assertSeeHtml('<iframe');
    }

    public function test_la_fiche_affiche_une_image_dans_la_visionneuse(): void
    {
        $this->adressesDesPieces('scan.png');

        Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $this->employe])
            ->assertSee('Ouvrir dans un onglet')
            ->assertSeeHtml('<img src="'.route('employes.document', DocumentEmploye::firstOrFail()).'"')
            ->assertDontSeeHtml('<iframe');
    }

    public function test_la_fiche_propose_seulement_le_telechargement_d_un_document_word(): void
    {
        $adresses = $this->adressesDesPieces('lettre.docx');

        Livewire::actingAs($this->creerCompteRh())->test(Fiche::class, ['employe' => $this->employe])
            ->assertSeeHtml('href="'.$adresses['document'].'"')
            ->assertDontSee('Ouvrir dans un onglet')
            ->assertDontSeeHtml('<iframe');
    }

    public function test_la_liste_des_justificatifs_ouvre_la_piece_dans_la_visionneuse(): void
    {
        $adresses = $this->adressesDesPieces('certificat.pdf');

        Livewire::actingAs($this->creerCompteRh())->test(Justificatifs::class)
            ->assertSeeHtml('href="'.$adresses['justificatif'].'"')
            ->assertSee('Ouvrir dans un onglet');
    }

    /**
     * Dépose un fichier de ce nom sous chaque type de pièce de l'application et rend l'adresse de chacune.
     *
     * @param  ?Employe  $employe  Le titulaire des pièces (l'employé du test par défaut) ; un nouveau à chaque appel quand on dépose plusieurs fichiers.
     * @return array{document: string, evenement: string, justificatif: string, conge: string}
     */
    private function adressesDesPieces(string $nom, ?Employe $employe = null): array
    {
        $employe ??= $this->employe;
        $chemin = fn (string $dossier) => tap($dossier.'/'.$nom, fn (string $cible) => Storage::disk('local')->put($cible, 'contenu'));

        $document = DocumentEmploye::factory()->for($employe)->create([
            'fichier_path' => $chemin(DocumentEmploye::DOSSIER), 'fichier_nom' => $nom,
        ]);
        $evenement = EvenementEmploye::factory()->for($employe)->create([
            'fichier_path' => $chemin(EvenementEmploye::DOSSIER), 'fichier_nom' => $nom,
        ]);
        $justificatif = JustificatifAbsence::factory()->for($employe)->create([
            'date' => '2026-09-14', 'fichier_path' => $chemin(JustificatifAbsence::DOSSIER), 'fichier_nom' => $nom,
        ]);
        $conge = Conge::factory()->for($employe)->attestationASigner()->create([
            'formulaire_signe_path' => $chemin(Conge::DOSSIER), 'formulaire_signe_nom' => $nom,
        ]);

        return [
            'document' => route('employes.document', $document),
            'evenement' => route('employes.evenement.piece', $evenement),
            'justificatif' => route('presence.justificatif.piece', $justificatif),
            'conge' => route('conges.piece', [$conge, 'formulaire']),
        ];
    }
}
