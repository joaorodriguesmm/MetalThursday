<?php

declare(strict_types=1);

namespace Database\Factories\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Database\Eloquent\Factories\Factory;
use InvalidArgumentException;

/**
 * Cria conversas privadas para testes, sem duplicar a conversa Geral.
 *
 * @extends Factory<Conversa>
 */
final class ConversaFactory extends Factory
{
    /** @var class-string<Conversa> */
    protected $model = Conversa::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tipo' => TipoConversa::Privada,
            'nome' => null,
            'utilizador_inferior_id' => Utilizador::factory(),
            'utilizador_superior_id' => Utilizador::factory(),
            'chave' => static fn (array $atributos): string => 'privada:'
                .$atributos['utilizador_inferior_id']
                .':'.$atributos['utilizador_superior_id'],
            'ultima_versao' => 0,
            'ultima_atividade_em' => null,
        ];
    }

    public function privadaEntre(
        Utilizador $primeiro,
        Utilizador $segundo,
    ): static {
        if (! $primeiro->exists || ! $segundo->exists || $primeiro->id === $segundo->id) {
            throw new InvalidArgumentException(
                'A conversa privada exige dois utilizadores persistidos e distintos.',
            );
        }

        $inferior = min($primeiro->id, $segundo->id);
        $superior = max($primeiro->id, $segundo->id);

        return $this->state([
            'tipo' => TipoConversa::Privada,
            'nome' => null,
            'utilizador_inferior_id' => $inferior,
            'utilizador_superior_id' => $superior,
            'chave' => "privada:{$inferior}:{$superior}",
        ]);
    }
}
