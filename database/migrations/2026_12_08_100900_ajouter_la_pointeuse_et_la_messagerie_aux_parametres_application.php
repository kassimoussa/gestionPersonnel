<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les réglages de la pointeuse (ZKBio Time) et de la messagerie (SMTP) que l'administrateur saisit dans l'écran
     * Connexions. Un réglage vide retombe sur le fichier .env. Les mots de passe sont chiffrés par le modèle.
     */
    public function up(): void
    {
        Schema::table('parametres_application', function (Blueprint $table) {
            $table->boolean('pointeuse_active')->nullable();
            $table->string('pointeuse_url')->nullable();
            $table->string('pointeuse_utilisateur')->nullable();
            $table->text('pointeuse_mot_de_passe')->nullable();
            $table->boolean('pointeuse_verifier_ssl')->nullable();

            $table->string('courriel_serveur')->nullable();
            $table->unsignedSmallInteger('courriel_port')->nullable();
            $table->string('courriel_utilisateur')->nullable();
            $table->text('courriel_mot_de_passe')->nullable();
            $table->string('courriel_expediteur_adresse')->nullable();
            $table->string('courriel_expediteur_nom')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parametres_application', function (Blueprint $table) {
            $table->dropColumn([
                'pointeuse_active', 'pointeuse_url', 'pointeuse_utilisateur', 'pointeuse_mot_de_passe', 'pointeuse_verifier_ssl',
                'courriel_serveur', 'courriel_port', 'courriel_utilisateur', 'courriel_mot_de_passe',
                'courriel_expediteur_adresse', 'courriel_expediteur_nom',
            ]);
        });
    }
};
