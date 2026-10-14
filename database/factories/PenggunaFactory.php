<?php

namespace Database\Factories;

use App\Models\Cabang;
use App\Models\Departeman;
use App\Models\Pengguna;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pengguna>
 */
class PenggunaFactory extends Factory
{
    protected $model = Pengguna::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_pengguna' => fake()->unique()->numberBetween(1, 2_147_483_647),
            'nama' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'akun' => fake()->unique()->userName(),
            'peran' => fake()->randomElement(['admin', 'recruiter', 'interviewer']),
            'status_akun' => fake()->randomElement(['aktif', 'nonaktif']),
            'id_cabang' => Cabang::query()->inRandomOrder()->value('id_cabang'),
            'id_departemen' => Departeman::query()->inRandomOrder()->value('id_departemen'),
        ];
    }
}
