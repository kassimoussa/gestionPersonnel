<?php

namespace Tests\Unit;

use App\Services\Documents\EcritureClasseurXlsx;
use App\Services\LecteurClasseurXlsx;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Le classeur écrit sans dépendance se relit avec le lecteur du projet, qui ne lit que des
 * fichiers .xlsx conformes : textes, nombres, cellules vides et accents ressortent à l'identique.
 */
class EcritureClasseurXlsxTest extends TestCase
{
    private string $chemin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chemin = tempnam(sys_get_temp_dir(), 'xlsx');
    }

    protected function tearDown(): void
    {
        @unlink($this->chemin);

        parent::tearDown();
    }

    public function test_textes_nombres_et_cellules_vides_se_relisent_a_l_identique(): void
    {
        (new EcritureClasseurXlsx)
            ->feuille('Rapport', [
                ['Employé', 'Département', 'Présences'],
                ['Moussa Demandeur', null, 12],
                ['Hodan Ailleurs', 'Logistique', 7.5],
            ])
            ->ecrire($this->chemin);

        $this->assertSame([
            ['Employé', 'Département', 'Présences'],
            ['Moussa Demandeur', '', '12'],
            ['Hodan Ailleurs', 'Logistique', '7.5'],
        ], (new LecteurClasseurXlsx)->lignes($this->chemin));
    }

    public function test_les_caracteres_speciaux_du_xml_sont_proteges(): void
    {
        (new EcritureClasseurXlsx)
            ->feuille('Essai', [['A & B <c> "d" \'e\'', "Ligne\nsuivante"]])
            ->ecrire($this->chemin);

        $this->assertSame([['A & B <c> "d" \'e\'', "Ligne\nsuivante"]], (new LecteurClasseurXlsx)->lignes($this->chemin));
    }

    public function test_les_colonnes_au_dela_de_la_26e_gardent_leur_ordre(): void
    {
        $ligne = array_map(fn (int $numero) => "c{$numero}", range(1, 60));

        (new EcritureClasseurXlsx)->feuille('Large', [$ligne])->ecrire($this->chemin);

        $this->assertSame([$ligne], (new LecteurClasseurXlsx)->lignes($this->chemin));
    }

    public function test_les_styles_et_les_options_de_feuille_n_alterent_pas_les_valeurs(): void
    {
        (new EcritureClasseurXlsx(['present' => ['gras' => true, 'texte' => '027A48', 'fond' => 'D1FADF', 'centre' => true, 'bordure' => true]]))
            ->feuille(
                'Rapport',
                [['Employé', 'Jour'], ['Moussa', ['valeur' => 'P', 'style' => 'present']], ['Awa', ['valeur' => 5, 'style' => 'inconnu']]],
                largeurs: [30, 6],
                lignesFigees: 1,
                colonnesFigees: 1,
            )
            ->ecrire($this->chemin);

        $this->assertSame([['Employé', 'Jour'], ['Moussa', 'P'], ['Awa', '5']], (new LecteurClasseurXlsx)->lignes($this->chemin));
    }

    public function test_un_classeur_peut_porter_plusieurs_feuilles(): void
    {
        (new EcritureClasseurXlsx)
            ->feuille('Rapport', [['premiere']])
            ->feuille('Synthèse', [['seconde']])
            ->ecrire($this->chemin);

        $archive = new ZipArchive;
        $archive->open($this->chemin);

        $this->assertNotFalse($archive->getFromName('xl/worksheets/sheet2.xml'));
        $this->assertStringContainsString('name="Synthèse"', (string) $archive->getFromName('xl/workbook.xml'));
        $archive->close();

        // Le lecteur du projet ne lit que la première feuille.
        $this->assertSame([['premiere']], (new LecteurClasseurXlsx)->lignes($this->chemin));
    }

    public function test_le_nom_d_une_feuille_est_borne_et_nettoye(): void
    {
        (new EcritureClasseurXlsx)->feuille('Un nom/très*long?[et] interdit de plus de trente et un caractères', [['x']])->ecrire($this->chemin);

        $archive = new ZipArchive;
        $archive->open($this->chemin);
        preg_match('/<sheet name="([^"]+)"/u', (string) $archive->getFromName('xl/workbook.xml'), $nom);
        $archive->close();

        $this->assertLessThanOrEqual(31, mb_strlen($nom[1]));
        $this->assertDoesNotMatchRegularExpression('/[\/\\\\?*\[\]:]/', $nom[1]);
    }
}
