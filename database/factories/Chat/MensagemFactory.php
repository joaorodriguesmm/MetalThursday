<?php

declare(strict_types=1);

namespace Database\Factories\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use LogicException;

/**
 * Cria mensagens de teste com autores pertencentes à conversa.
 *
 * @extends Factory<Mensagem>
 */
final class MensagemFactory extends Factory
{
    /** @var class-string<Mensagem> */
    protected $model = Mensagem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'conversa_id' => Conversa::factory(),
            'utilizador_id' => static function (array $atributos): int {
                $conversa = Conversa::query()->findOrFail($atributos['conversa_id']);

                if ($conversa->eColetiva()) {
                    return Utilizador::factory()->create()->id;
                }

                return $conversa->utilizador_inferior_id
                    ?? throw new LogicException('A conversa privada não possui autor elegível.');
            },
            'conteudo' => 'Mensagem de teste.',
            'mensagem_resposta_id' => null,
            'sequencia' => 1,
            'versao' => static fn (array $atributos): int => (int) $atributos['sequencia'],
            'chave_submissao' => Str::uuid()->toString(),
            'assinatura_submissao' => hash('sha256', 'submissao-de-teste'),
            'editado_em' => null,
            'conteudo_eliminado_em' => null,
            'eliminado_por_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(static function (Mensagem $mensagem): void {
            Conversa::query()
                ->whereKey($mensagem->conversa_id)
                ->where('ultima_versao', '<', $mensagem->versao)
                ->update([
                    'ultima_versao' => $mensagem->versao,
                    'ultima_atividade_em' => $mensagem->created_at,
                ]);
        });
    }

    public function naConversa(
        Conversa $conversa,
        Utilizador $autor,
        int $sequencia = 1,
    ): static {
        return $this->state([
            'conversa_id' => $conversa->id,
            'utilizador_id' => $autor->id,
            'sequencia' => $sequencia,
            'versao' => $sequencia,
        ]);
    }
}
