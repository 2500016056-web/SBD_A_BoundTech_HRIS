<?php

namespace Database\Factories;

use App\Models\Cabang;
use App\Models\Departeman;
use App\Models\Lowongan;
use App\Models\Posisi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lowongan>
 */
class LowonganFactory extends Factory
{
    protected $model = Lowongan::class;

    private ?array $posisiIds = null;

    private ?array $departemenIds = null;

    private ?array $cabangIds = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $this->posisiIds ??= Posisi::query()->pluck('id_posisi')->all();
        $this->departemenIds ??= Departeman::query()->pluck('id_departemen')->all();
        $this->cabangIds ??= Cabang::query()->pluck('id_cabang')->all();

        $tanggalBuka = fake()->dateTimeBetween('-90 days', 'now');
        $tanggalTutup = (clone $tanggalBuka)
            ->modify('+'.fake()->numberBetween(14, 90).' days');

        return [
            'id_lowongan' => fake()->unique()->numberBetween(1, 2_147_483_647),
            'id_posisi' => fake()->randomElement($this->posisiIds),
            'id_departemen' => fake()->randomElement($this->departemenIds),
            'id_cabang' => fake()->randomElement($this->cabangIds),
            'jumlah_posisi' => fake()->numberBetween(1, 10),
            'status_lowongan' => fake()->randomElement(['draft', 'dibuka', 'ditutup']),
            'tanggal_buka' => $tanggalBuka->format('Y-m-d'),
            'tanggal_tutup' => $tanggalTutup->format('Y-m-d'),
            'id_pengaju' => null,
            'id_pembuka' => null,
        ];
    }
}
