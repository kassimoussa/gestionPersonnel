<?php

namespace Database\Factories;

use App\Models\AttestationTravail;
use App\Models\Employe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttestationTravail>
 */
class AttestationTravailFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employe_id' => Employe::factory(),
            'annee' => now()->year,
            'numero' => fake()->unique()->numberBetween(1, 9999),
            'delivree_par_id' => null,
            'date_attestation' => now(),
        ];
    }
}
