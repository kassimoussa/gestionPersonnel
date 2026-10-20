<?php

namespace Tests\Unit;

use App\Services\Documents\ArabePourPdf;
use PHPUnit\Framework\TestCase;

/**
 * Le moteur PDF dessine les caractères de gauche à droite, dans l'ordre où on les lui
 * donne, sans relier les lettres : le texte arabe lui est remis déjà relié (formes
 * isolée, initiale, médiane ou finale) et dans l'ordre visuel. Les attendus sont écrits
 * en points de code Unicode, d'après les tables du bloc « Formes de présentation arabes-B ».
 */
class ArabePourPdfTest extends TestCase
{
    private ArabePourPdf $arabe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->arabe = new ArabePourPdf;
    }

    public function test_les_lettres_se_relient_et_le_mot_est_remis_dans_l_ordre_visuel(): void
    {
        // « مرحبا » : meem initial, reh final, hah initial, beh médian, alef final.
        // Dans l'ordre visuel (de gauche à droite) le dernier mot-lettre vient en premier.
        $this->assertSame(
            "\u{FE8E}\u{FE92}\u{FEA3}\u{FEAE}\u{FEE3}",
            $this->arabe->visuel('مرحبا'),
        );
    }

    public function test_une_lettre_qui_ne_se_relie_pas_a_la_suivante_coupe_la_liaison(): void
    {
        // « رقم » : reh ne se relie pas au qaf qui suit, qaf initial, meem final.
        $this->assertSame(
            "\u{FEE2}\u{FED7}\u{FEAD}",
            $this->arabe->visuel('رقم'),
        );
    }

    public function test_lam_suivi_d_alef_forme_une_ligature(): void
    {
        $this->assertSame("\u{FEFB}", $this->arabe->visuel('لا'));
        // Reliée à la lettre qui précède, la ligature prend sa forme finale.
        $this->assertSame("\u{FEFC}\u{FE91}", $this->arabe->visuel('بلا'));
        $this->assertSame("\u{FEF7}", $this->arabe->visuel('لأ'));
    }

    public function test_les_mots_se_lisent_de_droite_a_gauche(): void
    {
        // Le premier mot est le plus à droite : il vient donc en dernier de gauche à droite.
        $this->assertSame(
            $this->arabe->visuel('جيبوتي').' '.$this->arabe->visuel('جمهورية'),
            $this->arabe->visuel('جمهورية جيبوتي'),
        );
    }

    public function test_les_chiffres_et_le_latin_gardent_leur_sens_de_lecture(): void
    {
        // « رقم : 4/ANEFIP » : la valeur latine se lit de gauche à droite, à gauche du libellé.
        $this->assertSame(
            "4/ANEFIP : \u{FEE2}\u{FED7}\u{FEAD}",
            $this->arabe->visuel('رقم : 4/ANEFIP'),
        );
    }

    public function test_une_date_melange_mots_arabes_et_nombres_dans_le_bon_ordre(): void
    {
        $this->assertSame(
            '2026 '.$this->arabe->visuel('أكتوبر').' 20 : '.$this->arabe->visuel('تاريخ'),
            $this->arabe->visuel('تاريخ : 20 أكتوبر 2026'),
        );
    }

    public function test_un_texte_sans_arabe_n_est_pas_modifie(): void
    {
        $this->assertSame('Réf : N° 4/ANEFIP', $this->arabe->visuel('Réf : N° 4/ANEFIP'));
        $this->assertSame('', $this->arabe->visuel(''));
    }

    public function test_une_ligne_longue_est_coupee_par_mots_dans_l_ordre_de_lecture(): void
    {
        $lignes = $this->arabe->lignes('وزارة العمل المكلفة بإضفاء الطابع الرسمي والحماية الاجتماعية', 30);

        $this->assertSame([
            $this->arabe->visuel('وزارة العمل المكلفة بإضفاء'),
            $this->arabe->visuel('الطابع الرسمي والحماية'),
            $this->arabe->visuel('الاجتماعية'),
        ], $lignes);
    }

    public function test_une_ligne_courte_reste_entiere(): void
    {
        $this->assertSame([$this->arabe->visuel('جمهورية جيبوتي')], $this->arabe->lignes('جمهورية جيبوتي', 30));
        $this->assertSame([], $this->arabe->lignes('', 30));
    }

    public function test_un_texte_se_coupe_par_mots_a_la_largeur_demandee(): void
    {
        $this->assertSame(
            ["Agence Nationale de l'Emploi, de", "la Formation et de l'Insertion", 'Professionnelle'],
            $this->arabe->coupe("Agence Nationale de l'Emploi, de la Formation et de l'Insertion Professionnelle", 34),
        );
        $this->assertSame([], $this->arabe->coupe('', 34));
    }

    public function test_un_texte_se_repartit_equitablement_sur_le_nombre_de_lignes_demande(): void
    {
        $this->assertSame(
            ['الوكالة الوطنية', 'للتوظيف والتدريب', 'والإدماج المهني'],
            $this->arabe->equilibre('الوكالة الوطنية للتوظيف والتدريب والإدماج المهني', 3),
        );
    }

    public function test_un_texte_ne_se_repartit_pas_sur_plus_de_lignes_que_de_mots(): void
    {
        $this->assertSame(['جمهورية', 'جيبوتي'], $this->arabe->equilibre('جمهورية جيبوتي', 5));
        $this->assertSame(['جمهورية جيبوتي'], $this->arabe->equilibre('جمهورية جيبوتي', 1));
    }
}
