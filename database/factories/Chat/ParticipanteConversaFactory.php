<?php

declare(strict_types=1);

namespace Database\Factories\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\ParticipanteConversa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Cria o estado individual de um membro numa conversa.
 *
 * @extends Factory<ParticipanteConversa>
 */
final class ParticipanteConversaFactory extends Factory
{
    /** @var class-string<ParticipanteConversa> */
    protected $model = ParticipanteConversa::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'conversa_id' => static fn (): int => Conversa::query()
                ->where('chave', 'geral')
                ->firstOrFail()->id,
            'utilizador_id' => Utilizador::factory(),
            'ultima_sequencia_lida' => 0,
            'silenciada' => false,
            'arquivada_em' => null,
        ];
    }

    public function paraConversa(
        Conversa $conversa,
        Utilizador $utilizador,
    ): static {
        return $this->state([
            'conversa_id' => $conversa->id,
            'utilizador_id' => $utilizador->id,
        ]);
    }
}
