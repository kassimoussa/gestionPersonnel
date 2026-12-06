<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Une migration rejouée sur une base vierge (installation en production) tourne avec les énumérations
 * d'aujourd'hui : un cas retiré depuis son écriture la fait échouer. Les tests, sur SQLite, ne le voient
 * pas quand l'instruction est propre à MySQL ; cette vérification lit donc les fichiers.
 */
class MigrationsEnumerationsTest extends TestCase
{
    public function test_les_migrations_ne_citent_que_des_cas_d_enumeration_qui_existent(): void
    {
        $absents = [];

        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') as $fichier) {
            $code = file_get_contents($fichier);

            preg_match_all('/^use (App\\\\Enums\\\\\w+);$/m', $code, $enumerations);

            foreach ($enumerations[1] as $enumeration) {
                $nom = substr(strrchr($enumeration, '\\'), 1);

                preg_match_all('/\b'.$nom.'::([A-Z]\w*)/', $code, $cas);

                foreach (array_unique($cas[1]) as $cas) {
                    if (! defined("{$enumeration}::{$cas}")) {
                        $absents[] = basename($fichier)." : {$nom}::{$cas}";
                    }
                }
            }
        }

        $this->assertSame([], $absents, 'Cas d\'énumération cités par une migration mais supprimés depuis.');
    }
}
