<?php

namespace App\Services\Parametres;

use App\Models\ParametresApplication;
use Illuminate\Database\QueryException;

/**
 * Applique à la configuration de Laravel les réglages de la pointeuse et de la messagerie que l'administrateur a
 * saisis dans l'écran Connexions. Le fichier .env reste la valeur de départ : un réglage laissé vide ne change rien.
 *
 * Appliqué au démarrage de chaque processus (requête web, commande, tâche planifiée) : un changement d'écran vaut donc
 * pour la requête suivante, sans redémarrer le serveur.
 */
class ConfigurationDesConnexions
{
    /**
     * Lit les réglages en base et les applique. Sans base ou sans table (première installation, commande lancée avant
     * « migrate »), le fichier .env suffit.
     */
    public function appliquerDepuisLaBase(): void
    {
        try {
            $parametres = ParametresApplication::courants();
        } catch (QueryException) {
            return;
        }

        $this->appliquerLesParametres($parametres);
    }

    public function appliquerLesParametres(ParametresApplication $parametres): void
    {
        // Un mot de passe illisible (clé de l'application changée) est signalé dans le journal sans empêcher le démarrage.
        $this->appliquerLaPointeuse(
            active: $parametres->pointeuse_active === null ? null : (bool) $parametres->pointeuse_active,
            url: $parametres->pointeuse_url,
            utilisateur: $parametres->pointeuse_utilisateur,
            motDePasse: rescue(fn () => $parametres->pointeuse_mot_de_passe, null),
            verifierSsl: $parametres->pointeuse_verifier_ssl === null ? null : (bool) $parametres->pointeuse_verifier_ssl,
        );

        $this->appliquerLaMessagerie(
            serveur: $parametres->courriel_serveur,
            port: $parametres->courriel_port,
            utilisateur: $parametres->courriel_utilisateur,
            motDePasse: rescue(fn () => $parametres->courriel_mot_de_passe, null),
            expediteurAdresse: $parametres->courriel_expediteur_adresse,
            expediteurNom: $parametres->courriel_expediteur_nom,
        );
    }

    /**
     * Les valeurs vides (null ou chaîne vide) laissent la configuration telle qu'elle est.
     */
    public function appliquerLaPointeuse(?bool $active, ?string $url, ?string $utilisateur, ?string $motDePasse, ?bool $verifierSsl): void
    {
        $valeurs = [
            'active' => $active,
            'url' => filled($url) ? $url : null,
            'utilisateur' => filled($utilisateur) ? $utilisateur : null,
            'mot_de_passe' => filled($motDePasse) ? $motDePasse : null,
            'verifier_ssl' => $verifierSsl,
        ];

        foreach ($valeurs as $cle => $valeur) {
            if ($valeur !== null) {
                config(["pointeuse.synchronisation.{$cle}" => $valeur]);
            }
        }
    }

    /**
     * Dès qu'un serveur est saisi, l'écran décide de tout le bloc SMTP : un identifiant laissé vide veut dire « sans
     * authentification », et non « celui du fichier .env ». L'expéditeur est indépendant.
     */
    public function appliquerLaMessagerie(?string $serveur, ?int $port, ?string $utilisateur, ?string $motDePasse, ?string $expediteurAdresse, ?string $expediteurNom): void
    {
        if (filled($serveur)) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $serveur,
                'mail.mailers.smtp.username' => filled($utilisateur) ? $utilisateur : null,
                'mail.mailers.smtp.password' => filled($motDePasse) ? $motDePasse : null,
            ]);

            if ($port !== null) {
                config(['mail.mailers.smtp.port' => $port]);
            }
        }

        if (filled($expediteurAdresse)) {
            config(['mail.from.address' => $expediteurAdresse]);
        }

        if (filled($expediteurNom)) {
            config(['mail.from.name' => $expediteurNom]);
        }
    }
}
