<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pied de page des documents officiels de l'agence : adresse, téléphone, boîte postale et
     * site web, centrés sous un trait. Un pied de page déjà saisi dans les paramètres est conservé.
     */
    private const PIED_ANEFIP = 'Rue Louis Dosé. Tél. : (253) 21.35.03.88 - B.P. 1835: 42 - Site Web : www.anefip.dj';

    public function up(): void
    {
        DB::table('parametres_application')
            ->where('id', 1)
            ->whereNull('pied_page_documents')
            ->update(['pied_page_documents' => self::PIED_ANEFIP]);
    }

    public function down(): void
    {
        DB::table('parametres_application')
            ->where('id', 1)
            ->where('pied_page_documents', self::PIED_ANEFIP)
            ->update(['pied_page_documents' => null]);
    }
};
