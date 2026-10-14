<?php

namespace Database\Factories;

use App\Models\Kandidat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kandidat>
 */
class KandidatFactory extends Factory
{
    protected $model = Kandidat::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_kandidat' => fake()->unique()->numberBetween(1, 2_147_483_647),
            'nama' => fake()->name(),
            'nik' => fake()->unique()->numerify('################'),
            'email' => fake()->unique()->safeEmail(),
            'telepon' => fake()->phoneNumber(),
            'tanggal_anonimisasi' => null,
        ];
    }
}
