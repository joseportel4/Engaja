<?php

namespace Database\Factories;

use App\Models\CapfParticipante;
use App\Models\Estado;
use App\Models\Municipio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CapfParticipante>
 */
class CapfParticipanteFactory extends Factory
{
    protected $model = CapfParticipante::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $municipio = Municipio::query()->inRandomOrder()->first();

        if (! $municipio) {
            $estado = Estado::query()->first() ?? Estado::factory()->create();
            $municipio = Municipio::factory()->create(['estado_id' => $estado->id]);
        }

        $organizacoes = config('engaja.organizacoes');

        return [
            'nome_completo' => $this->faker->name(),
            'cpf' => self::gerarCpfValido(),
            'data_nascimento' => $this->faker->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'email' => $this->faker->unique()->safeEmail(),
            'whatsapp' => '119'.$this->faker->numerify('########'),
            'estado_id' => $municipio->estado_id,
            'municipio_id' => $municipio->id,
            'tipo_organizacao' => $this->faker->randomElement($organizacoes ?: ['Outros']),
            'organizacao' => $this->faker->company(),
            'modalidade' => $this->faker->randomElement([
                CapfParticipante::MODALIDADE_INTERATIVA,
                CapfParticipante::MODALIDADE_AUTOFORMACAO,
            ]),
            'aceite_termos' => true,
            'aceite_termos_em' => now(),
            'rejeitado' => false,
            'ip_address' => $this->faker->ipv4(),
            'user_agent' => 'PHPUnit',
        ];
    }

    public static function gerarCpfValido(): string
    {
        do {
            $digits = [];
            for ($i = 0; $i < 9; $i++) {
                $digits[] = random_int(0, 9);
            }
        } while (count(array_unique($digits)) === 1);

        $sum = 0;
        for ($i = 0, $weight = 10; $i < 9; $i++, $weight--) {
            $sum += $digits[$i] * $weight;
        }
        $remainder = $sum % 11;
        $digits[] = $remainder < 2 ? 0 : 11 - $remainder;

        $sum = 0;
        for ($i = 0, $weight = 11; $i < 10; $i++, $weight--) {
            $sum += $digits[$i] * $weight;
        }
        $remainder = $sum % 11;
        $digits[] = $remainder < 2 ? 0 : 11 - $remainder;

        return implode('', $digits);
    }
}
