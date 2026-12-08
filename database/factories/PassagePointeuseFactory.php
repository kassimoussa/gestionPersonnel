<?php

namespace Database\Factories;

use App\Models\Employe;
use App\Models\PassagePointeuse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PassagePointeuse>
 */
class PassagePointeuseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employe_id' => Employe::factory(),
            'moment' => now()->setTime(8, 0)->toDateTimeString(),
        ];
    }
}
