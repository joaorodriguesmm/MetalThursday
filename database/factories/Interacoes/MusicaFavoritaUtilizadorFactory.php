<?php

declare(strict_types=1);

namespace Database\Factories\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\Musica\Musica;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Cria dados de teste para favoritos pessoais de músicas.
 *
 * @extends Factory<MusicaFavoritaUtilizador>
 *
 * @since 2.0.0
 */
final class MusicaFavoritaUtilizadorFactory extends Factory
{
    /** @var class-string<MusicaFavoritaUtilizador> */
    protected $model = MusicaFavoritaUtilizador::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'utilizador_id' => Utilizador::factory(),
            'musica_id' => Musica::factory(),
        ];
    }
}
