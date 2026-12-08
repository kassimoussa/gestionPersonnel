<?php

namespace Tests\Feature;

use App\Models\Conge;
use App\Models\Departement;
use App\Models\Employe;
use App\Models\ParametresApplication;
use App\Services\Documents\ArabePourPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Attestation de congé présentée au directeur général : en-tête bilingue
 * français-arabe, références, corps du texte et bloc de signature.
 */
class AttestationCongePdfTest extends TestCase
{
    use RefreshDatabase;

    private Conge $conge;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-11-08 est un dimanche ; le weekend configuré est vendredi-samedi.
        $this->travelTo('2026-10-17 09:00:00');

        ParametresApplication::courants()->update([
            'nom_application' => 'ANEFIP',
            'entete_documents' => "République de Djibouti\nUnité - Égalité - Paix\nMinistère du Travail\nAgence Nationale de l'Emploi",
            'entete_documents_ar' => "جمهورية جيبوتي\nوحدة - مساواة - سلام\nوزارة العمل\nالوكالة الوطنية للتوظيف",
        ]);

        $this->conge = Conge::factory()
            ->for(Employe::factory()->create([
                'prenom' => 'Ladane', 'nom' => 'Assoweh Elmi', 'sexe' => 'F', 'poste' => 'Coordinatrice',
                'departement_id' => Departement::factory()->create(['nom' => 'Direction Emploi'])->id,
            ]))
            ->attestationASigner()
            ->create([
                'date_debut' => '2026-11-08', 'date_fin' => '2026-11-12', 'nombre_jours' => 5,
                'annee_attestation' => 2026, 'numero_attestation' => 12, 'date_attestation' => '2026-10-17 09:00:00',
            ]);
    }

    public function test_l_en_tete_reprend_le_francais_et_sa_traduction_arabe(): void
    {
        $html = $this->htmlDeLAttestation();

        foreach (['République de Djibouti', 'Unité - Égalité - Paix', 'Ministère du Travail', "Agence Nationale de l'Emploi"] as $ligne) {
            $this->assertStringContainsString(e($ligne), $html);
        }

        // L'arabe est remis à dompdf relié et dans l'ordre visuel.
        foreach (['جمهورية جيبوتي', 'وحدة - مساواة - سلام', 'وزارة العمل', 'الوكالة الوطنية للتوظيف'] as $ligne) {
            $this->assertStringContainsString((new ArabePourPdf)->visuel($ligne), $html);
        }
    }

    public function test_chaque_ligne_francaise_est_sur_la_meme_rangee_que_sa_traduction_arabe(): void
    {
        $html = $this->htmlDeLAttestation();
        $arabe = new ArabePourPdf;

        $paires = [
            ['République de Djibouti', 'جمهورية جيبوتي'],
            ['Unité - Égalité - Paix', 'وحدة - مساواة - سلام'],
            ['Ministère du Travail', 'وزارة العمل'],
            ["Agence Nationale de l'Emploi", 'الوكالة الوطنية للتوظيف'],
            ['Réf : N° 12/RH', 'رقم : 12/RH'],
            ['Date : 17 Octobre 2026', 'تاريخ : 17 أكتوبر 2026'],
            ['Le Directeur Général', 'المدير العام'],
        ];

        // Deux lignes de la même colonne ne partagent jamais une rangée : l'alignement vertical
        // des deux langues tient à ce que chaque ligne et sa traduction ouvrent la leur.
        foreach ($paires as $index => [$francais, $traduction]) {
            $rangee = $this->rangeeContenant($html, e($francais));

            $this->assertStringContainsString($arabe->visuel($traduction), $rangee);

            foreach ($paires as $autreIndex => [$autreFrancais]) {
                if ($autreIndex !== $index) {
                    $this->assertStringNotContainsString(e($autreFrancais), $rangee);
                }
            }
        }
    }

    public function test_chaque_bloc_de_l_en_tete_a_autant_de_lignes_en_arabe_qu_en_francais(): void
    {
        ParametresApplication::courants()->update([
            'entete_documents' => "République de Djibouti\nUnité - Égalité - Paix\nMinistère du Travail, chargé de la Formalisation et de la Protection Sociale\nAgence Nationale de l'Emploi, de la Formation et de l'Insertion Professionnelle",
            'entete_documents_ar' => "جمهورية جيبوتي\nوحدة - مساواة - سلام\nوزارة العمل المكلفة بإضفاء الطابع الرسمي والحماية الاجتماعية\nالوكالة الوطنية للتوظيف والتدريب والإدماج المهني",
        ]);

        $html = $this->htmlDeLAttestation();

        // Ligne pour ligne, les deux colonnes se terminent au même niveau : l'arabe est réparti
        // sur autant de lignes que le français, qui passe à la ligne selon la largeur de sa colonne.
        $this->assertSame([1, 1], $this->lignesParColonne($html, 'République de Djibouti'));
        $this->assertSame([1, 1], $this->lignesParColonne($html, 'Unité - Égalité - Paix'));
        $this->assertSame([3, 3], $this->lignesParColonne($html, 'Ministère du Travail'));
        $this->assertSame([3, 3], $this->lignesParColonne($html, "Agence Nationale de l'Emploi"));
    }

    public function test_sans_traduction_arabe_l_en_tete_reste_en_francais(): void
    {
        ParametresApplication::courants()->update(['entete_documents_ar' => null]);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('République de Djibouti', $html);
        $this->assertStringNotContainsString((new ArabePourPdf)->visuel('جمهورية جيبوتي'), $html);
    }

    public function test_sans_logo_televerse_l_attestation_porte_la_marque_par_defaut_et_le_nom_de_l_agence(): void
    {
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('class="marque">ANEFIP<', $html);
    }

    public function test_le_logo_televerse_remplace_la_marque_par_defaut(): void
    {
        Storage::fake('public');
        ParametresApplication::courants()->update([
            'logo_path' => UploadedFile::fake()->image('logo.png', 200, 80)->store('logos', 'public'),
        ]);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('data:image/svg+xml', $html);
        $this->assertStringNotContainsString('class="marque"', $html);
    }

    public function test_l_unite_de_l_agent_n_est_pas_rappelee_entre_parentheses_apres_son_poste(): void
    {
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('Coordinatrice', $html);
        $this->assertStringNotContainsString('Direction Emploi', $html);
        $this->assertStringNotContainsString('(Direction', $html);
    }

    public function test_la_reference_et_la_date_sont_reprises_en_arabe(): void
    {
        $html = $this->htmlDeLAttestation();

        $this->assertSame(2, substr_count($html, '12/RH'));
        $this->assertStringContainsString('17 Octobre 2026', $html);
        $arabe = new ArabePourPdf;
        $this->assertStringContainsString($arabe->visuel('رقم : 12/RH'), $html);
        $this->assertStringContainsString($arabe->visuel('تاريخ : 17 أكتوبر 2026'), $html);
    }

    public function test_la_fonction_du_signataire_est_donnee_en_arabe_quand_elle_est_connue(): void
    {
        $arabe = new ArabePourPdf;
        $this->assertStringContainsString($arabe->visuel('المدير العام'), $this->htmlDeLAttestation());

        // Une fonction personnalisée n'a pas de traduction : l'arabe du directeur général serait faux.
        ParametresApplication::courants()->update(['signataire_fonction' => 'Directeur Général par intérim']);
        $html = $this->htmlDeLAttestation();
        $this->assertStringContainsString('Directeur Général par intérim', $html);
        $this->assertStringNotContainsString($arabe->visuel('المدير العام'), $html);

        ParametresApplication::courants()->update(['signataire_fonction_ar' => 'المدير العام بالنيابة']);
        $this->assertStringContainsString($arabe->visuel('المدير العام بالنيابة'), $this->htmlDeLAttestation());
    }

    public function test_le_corps_nomme_l_agent_en_majuscules_et_les_mois_prennent_une_majuscule(): void
    {
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('Madame', $html);
        $this->assertStringContainsString('LADANE ASSOWEH ELMI', $html);
        $this->assertStringContainsString('à compter du', $html);
        $this->assertStringContainsString('08 Novembre 2026', $html);
        // Le congé se termine un jeudi : la reprise tombe le dimanche suivant.
        $this->assertStringContainsString('15 Novembre 2026', $html);
    }

    public function test_l_organisme_est_precede_de_l_article_elide_quand_son_nom_commence_par_une_voyelle(): void
    {
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString(e("de l'ANEFIP"), $html);
        $this->assertStringContainsString(e("à l'ANEFIP"), $html);

        // Un nom qui commence par une consonne s'écrit tel quel : l'article ne se devine pas.
        ParametresApplication::courants()->update(['nom_legal_entreprise' => 'Société Exemple']);
        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('de Société Exemple', $html);
        $this->assertStringContainsString('à Société Exemple', $html);
    }

    public function test_la_preposition_du_poste_s_elide_devant_une_voyelle(): void
    {
        $this->conge->employe->update(['poste' => 'Agent administratif']);

        $this->assertStringContainsString(e("en qualité d'").'<span class="nom">Agent administratif</span>', $this->htmlDeLAttestation());
    }

    public function test_le_titre_du_signataire_est_imprime_sous_son_nom(): void
    {
        $this->creerCompteDg(['prenom' => 'Abdoulkader', 'nom' => 'Abdillahi Isse']);

        $html = $this->htmlDeLAttestation();
        $signature = substr($html, strpos($html, 'class="signature"'));

        $this->assertStringContainsString(e("DIRECTEUR GÉNÉRAL DE L'ANEFIP"), $signature);
        $this->assertLessThan(
            strpos($signature, e("DIRECTEUR GÉNÉRAL DE L'ANEFIP")),
            strpos($signature, 'ABDOULKADER ABDILLAHI ISSE'),
        );

        // Une fonction personnalisée donne son propre titre.
        ParametresApplication::courants()->update(['signataire_fonction' => 'Directeur Général par intérim']);
        $this->assertStringContainsString(e("DIRECTEUR GÉNÉRAL PAR INTÉRIM DE L'ANEFIP"), $this->htmlDeLAttestation());
    }

    public function test_le_pied_de_page_des_parametres_est_imprime_en_bas_de_l_attestation(): void
    {
        $pied = 'Rue Louis Dosé. Tél. : (253) 21.35.03.88 - B.P. 1835: 42 - Site Web : www.anefip.dj';

        ParametresApplication::courants()->update(['pied_page_documents' => null]);
        $this->assertStringNotContainsString('class="pied"', $this->htmlDeLAttestation());

        ParametresApplication::courants()->update(['pied_page_documents' => $pied]);

        $this->assertStringContainsString('<div class="pied">'.e($pied).'</div>', $this->htmlDeLAttestation());
    }

    public function test_le_signataire_par_defaut_est_le_directeur_general_de_l_organigramme(): void
    {
        $this->creerCompteDg(['prenom' => 'Abdoulkader', 'nom' => 'Abdillahi Isse']);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('ABDOULKADER ABDILLAHI ISSE', $html);
        $this->assertStringNotContainsString('…', $html);
    }

    public function test_le_signataire_des_parametres_prevaut_sur_le_directeur_general(): void
    {
        $this->creerCompteDg(['prenom' => 'Abdoulkader', 'nom' => 'Abdillahi Isse']);
        ParametresApplication::courants()->update(['signataire_nom' => 'Abdi Directeur']);

        $html = $this->htmlDeLAttestation();

        $this->assertStringContainsString('ABDI DIRECTEUR', $html);
        $this->assertStringNotContainsString('ABDOULKADER', $html);
    }

    private function htmlDeLAttestation(): string
    {
        return $this->htmlDuPdf('conges.attestation', route('conges.attestation', $this->conge), $this->creerCompteRh());
    }

    private function rangeeContenant(string $html, string $texte): string
    {
        foreach (explode('</tr>', $html) as $rangee) {
            if (str_contains($rangee, $texte)) {
                return $rangee;
            }
        }

        $this->fail("Aucune rangée ne contient « {$texte} ».");
    }

    /**
     * @return int[] Nombre de lignes de la colonne française puis de la colonne arabe de la rangée.
     */
    private function lignesParColonne(string $html, string $texteFrancais): array
    {
        preg_match_all('/<td class="colonne[^"]*">(.*?)<\/td>/s', $this->rangeeContenant($html, e($texteFrancais)), $cellules);

        return array_map(fn (string $cellule) => substr_count($cellule, '<div>'), $cellules[1]);
    }
}
