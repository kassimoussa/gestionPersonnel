<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Traduction arabe de l'en-tête officiel, reprise en colonne de droite de l'attestation
     * de congé, une ligne par retour à la ligne comme la version française.
     */
    private const ENTETE_ANEFIP_AR = "جمهورية جيبوتي\nوحدة - مساواة - سلام\nوزارة العمل المكلفة بإضفاء الطابع الرسمي والحماية الاجتماعية\nالوكالة الوطنية للتوظيف والتدريب والإدماج المهني";

    public function up(): void
    {
        Schema::table('parametres_application', function (Blueprint $table) {
            $table->text('entete_documents_ar')->nullable()->after('entete_documents');
            $table->string('signataire_fonction_ar')->nullable()->after('signataire_fonction');
        });

        DB::table('parametres_application')
            ->where('id', 1)
            ->whereNull('entete_documents_ar')
            ->update(['entete_documents_ar' => self::ENTETE_ANEFIP_AR]);
    }

    public function down(): void
    {
        Schema::table('parametres_application', function (Blueprint $table) {
            $table->dropColumn(['entete_documents_ar', 'signataire_fonction_ar']);
        });
    }
};
