<?php

namespace App\Services\Documents;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sert une pièce déposée dans l'application (dossier du personnel, décision, justificatif, lettre de congé).
 * Les PDF et les images s'ouvrent dans le navigateur, dans la visionneuse de la page ou dans un onglet ;
 * tout le reste (un document Word) se télécharge. Le paramètre « telecharger » force le téléchargement.
 *
 * Seuls ces types sont servis « en ligne » : jamais de HTML ni de SVG, que le navigateur exécuterait depuis
 * le domaine de l'application. Le type se lit dans l'extension du fichier stocké, pas dans le nom d'origine,
 * que l'utilisateur choisit.
 */
class ReponseDePiece
{
    /** Extension du fichier stocké => type de contenu servi. */
    private const TYPES_AFFICHABLES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    /**
     * Comment la visionneuse montre ce fichier : « pdf » (cadre), « image », ou null quand il n'est pas affichable.
     *
     * @return 'pdf'|'image'|null
     */
    public static function typeAffichable(?string $chemin): ?string
    {
        $extension = self::extension((string) $chemin);

        return match (true) {
            $extension === 'pdf' => 'pdf',
            isset(self::TYPES_AFFICHABLES[$extension]) => 'image',
            default => null,
        };
    }

    public function servir(string $disque, string $chemin, string $nom, Request $requete): StreamedResponse
    {
        $contenu = self::TYPES_AFFICHABLES[self::extension($chemin)] ?? null;

        if ($contenu === null || $requete->boolean('telecharger')) {
            return Storage::disk($disque)->download($chemin, $nom);
        }

        return Storage::disk($disque)->response($chemin, $nom, [
            'Content-Type' => $contenu,
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private static function extension(string $chemin): string
    {
        return strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
    }
}
