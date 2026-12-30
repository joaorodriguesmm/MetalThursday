<?php

declare(strict_types=1);

namespace Database\Factories\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Cria bloqueios entre membros distintos.
 *
 * @extends Factory<BloqueioUtilizador>
 */
final class BloqueioUtilizadorFactory extends Factory
{
    /** @var class-string<BloqueioUtilizador> */
    protected $model = BloqueioUtilizador::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'bloqueador_id' => Utilizador::factory(),
            'bloqueado_id' => Utilizador::factory(),
        ];
    }
}
