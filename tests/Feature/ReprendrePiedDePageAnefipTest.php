<?php

namespace Tests\Feature;

use App\Models\ParametresApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le pied de page de l'agence, repris de ses documents officiels, remplit le réglage
 * resté vide ; un pied de page déjà saisi n'est jamais écrasé.
 */
class ReprendrePiedDePageAnefipTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_10_20_080000_add_pied_de_page_anefip_aux_parametres_application.php';

    public function test_le_pied_de_page_vide_recoit_les_coordonnees_de_l_agence(): void
    {
        ParametresApplication::courants()->update(['pied_page_documents' => null]);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame(
            'Rue Louis Dosé. Tél. : (253) 21.35.03.88 - B.P. 1835: 42 - Site Web : www.anefip.dj',
            ParametresApplication::courants()->fresh()->pied_page_documents,
        );
    }

    public function test_un_pied_de_page_deja_saisi_n_est_pas_ecrase(): void
    {
        ParametresApplication::courants()->update(['pied_page_documents' => 'NIF 000123']);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame('NIF 000123', ParametresApplication::courants()->fresh()->pied_page_documents);
    }
}
