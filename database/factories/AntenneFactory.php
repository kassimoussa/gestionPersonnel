<?php

namespace Database\Factories;

use App\Models\Antenne;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Antenne>
 */
class AntenneFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nom' => 'Antenne '.fake()->unique()->city(),
            'localite' => fake()->city(),
            'actif' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['actif' => false]);
    }
}
