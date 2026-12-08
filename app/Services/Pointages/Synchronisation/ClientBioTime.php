<?php

namespace App\Services\Pointages\Synchronisation;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Lit les passages de badge dans l'API de ZKBio Time / BioTime : un jeton s'obtient avec le compte de l'API
 * (POST /jwt-api-token-auth/), puis les pointages se lisent page par page (GET /iclock/api/transactions/).
 *
 * Les noms de clés suivent le manuel de l'API BioTime ; ils peuvent varier d'une version à l'autre. En cas de
 * doute, la commande « pointeuse:tester-connexion » affiche ce que le serveur répond réellement, et ce client est
 * le seul endroit à ajuster.
 */
class ClientBioTime implements SourcePointeuse
{
    private const CLE_JETON = 'pointeuse.jeton';

    private const DUREE_JETON_MINUTES = 30;

    private const TAILLE_PAGE = 500;

    /** Garde-fou contre une pagination qui ne finirait pas. */
    private const PAGES_MAXIMUM = 200;

    /**
     * Le jeton est gardé en cache : il faut l'oublier quand le compte ou l'adresse change, sinon l'ancien reste en
     * usage jusqu'à son expiration.
     */
    public static function oublierLeJeton(): void
    {
        Cache::forget(self::CLE_JETON);
    }

    public function pointagesEntre(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $this->verifierLaConfiguration();

        try {
            $passages = $this->lireToutesLesPages($debut, $fin);
        } catch (ConnectionException $exception) {
            throw new ErreurPointeuse(sprintf(
                "Le logiciel de la pointeuse n'est pas joignable à l'adresse %s (%s).",
                $this->configuration('url'),
                $exception->getMessage(),
            ), previous: $exception);
        }

        usort($passages, fn (PointageBrut $a, PointageBrut $b) => $a->moment <=> $b->moment);

        return $passages;
    }

    /**
     * @return list<PointageBrut>
     */
    private function lireToutesLesPages(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $passages = [];
        $page = 1;

        do {
            $reponse = $this->lirePage($debut, $fin, $page);
            $lignes = $reponse->json('data') ?? $reponse->json('results');

            if (! is_array($lignes)) {
                throw new ErreurPointeuse("Réponse inattendue du logiciel de la pointeuse : ni « data » ni « results » dans la page {$page}.");
            }

            array_push($passages, ...$this->convertir($lignes));

            $page++;
        } while ($reponse->json('next') !== null && $page <= self::PAGES_MAXIMUM);

        return $passages;
    }

    private function lirePage(CarbonImmutable $debut, CarbonImmutable $fin, int $page): Response
    {
        for ($tentative = 0; $tentative < 2; $tentative++) {
            $reponse = $this->requete()
                ->withHeaders(['Authorization' => 'JWT '.$this->jeton(renouveler: $tentative > 0)])
                ->get('/iclock/api/transactions/', [
                    'start_time' => $debut->format('Y-m-d H:i:s'),
                    'end_time' => $fin->format('Y-m-d H:i:s'),
                    'page' => $page,
                    'page_size' => self::TAILLE_PAGE,
                ]);

            // Un jeton expiré se renouvelle une fois ; un deuxième refus est une vraie erreur.
            if (! in_array($reponse->status(), [401, 403], true)) {
                break;
            }

            Cache::forget(self::CLE_JETON);
        }

        if ($reponse->failed()) {
            throw new ErreurPointeuse(sprintf('Le logiciel de la pointeuse a répondu par une erreur (%d) en lisant les pointages.', $reponse->status()));
        }

        return $reponse;
    }

    /**
     * @param  array<int, mixed>  $lignes
     * @return list<PointageBrut>
     */
    private function convertir(array $lignes): array
    {
        $fuseau = $this->configuration('fuseau') ?: config('app.timezone');
        $passages = [];

        foreach ($lignes as $ligne) {
            if (! is_array($ligne) || ! isset($ligne['emp_code'], $ligne['punch_time']) || trim((string) $ligne['emp_code']) === '') {
                continue;
            }

            $passages[] = new PointageBrut(trim((string) $ligne['emp_code']), CarbonImmutable::parse((string) $ligne['punch_time'], $fuseau));
        }

        if ($lignes !== [] && $passages === []) {
            throw new ErreurPointeuse(
                "Réponse inattendue du logiciel de la pointeuse : les pointages n'ont ni « emp_code » ni « punch_time » (clés reçues : "
                .implode(', ', array_keys((array) reset($lignes))).').',
            );
        }

        return $passages;
    }

    private function jeton(bool $renouveler): string
    {
        if ($renouveler) {
            Cache::forget(self::CLE_JETON);
        }

        return Cache::remember(self::CLE_JETON, now()->addMinutes(self::DUREE_JETON_MINUTES), function (): string {
            $reponse = $this->requete()->post('/jwt-api-token-auth/', [
                'username' => $this->configuration('utilisateur'),
                'password' => $this->configuration('mot_de_passe'),
            ]);

            if ($reponse->clientError()) {
                throw new ErreurPointeuse('Le logiciel de la pointeuse a refusé les identifiants de connexion : vérifiez le compte et le mot de passe (Paramètres, Connexions).');
            }

            if ($reponse->failed()) {
                throw new ErreurPointeuse(sprintf('Le logiciel de la pointeuse a répondu par une erreur (%d) à la connexion.', $reponse->status()));
            }

            $jeton = $reponse->json('token');

            if (! is_string($jeton) || $jeton === '') {
                throw new ErreurPointeuse('Réponse inattendue du logiciel de la pointeuse : aucun jeton de connexion reçu.');
            }

            return $jeton;
        });
    }

    private function requete(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->configuration('url'), '/'))
            ->timeout((int) ($this->configuration('delai_http_secondes') ?: 15))
            ->acceptJson()
            ->withOptions(['verify' => (bool) $this->configuration('verifier_ssl')]);
    }

    private function verifierLaConfiguration(): void
    {
        foreach (['url', 'utilisateur', 'mot_de_passe'] as $cle) {
            if (blank($this->configuration($cle))) {
                throw new ErreurPointeuse("La synchronisation de la pointeuse n'est pas configurée (adresse, utilisateur et mot de passe : écran Connexions des paramètres, ou POINTEUSE_URL dans le fichier .env).");
            }
        }
    }

    private function configuration(string $cle): mixed
    {
        return config("pointeuse.synchronisation.{$cle}");
    }
}
