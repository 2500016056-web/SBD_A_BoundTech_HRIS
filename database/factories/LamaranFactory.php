<?php

namespace Database\Factories;

use App\Models\Kandidat;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Models\Pengguna;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lamaran>
 */
class LamaranFactory extends Factory
{
    protected $model = Lamaran::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $status = fake()->randomElement(['baru', 'dalam_proses', 'diterima', 'ditolak']);

        return [
            'id_lamaran' => fake()->unique()->numberBetween(1, 2_147_483_647),
            'id_kandidat' => Kandidat::query()->inRandomOrder()->value('id_kandidat'),
            'id_lowongan' => Lowongan::query()->inRandomOrder()->value('id_lowongan'),
            'id_recruiter' => Pengguna::query()->inRandomOrder()->value('id_pengguna'),
            'sumber_lamaran' => fake()->randomElement(['website', 'referensi', 'job_portal']),
            'id_tahap_saat_ini' => null,
            'status_lamaran' => $status,
            'alasan_penolakan' => $status === 'ditolak' ? fake()->sentence() : null,
            'tanggal_lamaran' => fake()->dateTimeBetween('-180 days', 'now')->format('Y-m-d'),
            'tanggal_ditolak' => $status === 'ditolak' ? now()->toDateString() : null,
        ];
    }
}
