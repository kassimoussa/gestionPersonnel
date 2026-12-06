<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Synchronisation automatique avec le logiciel de la pointeuse
    |--------------------------------------------------------------------------
    |
    | L'application interroge chaque minute l'API du logiciel (ZKBio Time / BioTime) et importe les nouveaux
    | pointages : le retard maximal est d'une minute. Désactivée tant que POINTEUSE_SYNCHRO_ACTIVE n'est pas à
    | « true » et que l'adresse n'est pas renseignée. Voir docs/synchronisation-pointeuse.md.
    |
    */

    'synchronisation' => [
        'active' => (bool) env('POINTEUSE_SYNCHRO_ACTIVE', false),

        // Adresse du logiciel, sans barre finale : http://192.168.1.20:8081
        'url' => env('POINTEUSE_URL'),

        // Compte de l'API : un compte en lecture seule suffit.
        'utilisateur' => env('POINTEUSE_UTILISATEUR'),
        'mot_de_passe' => env('POINTEUSE_MOT_DE_PASSE'),

        // Faux seulement pour un serveur interne au certificat auto-signé.
        'verifier_ssl' => (bool) env('POINTEUSE_VERIFIER_SSL', true),

        // Fuseau des heures de la pointeuse, celui de l'application par défaut.
        'fuseau' => env('POINTEUSE_FUSEAU'),

        'delai_http_secondes' => (int) env('POINTEUSE_DELAI_HTTP', 15),

        // Deux badges plus rapprochés que cela ne font pas une arrivée puis un départ (double badgeage).
        'ecart_minimal_minutes' => (int) env('POINTEUSE_ECART_MINIMAL', 10),

        // Au-delà de ce délai sans synchronisation réussie, l'application alerte ceux qui importent les pointages.
        'alerte_apres_minutes' => (int) env('POINTEUSE_ALERTE_APRES', 15),

        // Jours relus chaque nuit pour récupérer les pointages arrivés en retard (machine restée hors réseau).
        'rattrapage_jours' => (int) env('POINTEUSE_RATTRAPAGE_JOURS', 3),
    ],

];
