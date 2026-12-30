<?php

declare(strict_types=1);

namespace Database\Factories\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\Chat\MotivoDenunciaMensagem;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\DenunciaMensagem;
use App\Models\Chat\Mensagem;
use Illuminate\Database\Eloquent\Factories\Factory;
use LogicException;

/**
 * Cria denúncias de teste, preservando o conteúdo e a versão da mensagem.
 *
 * @extends Factory<DenunciaMensagem>
 */
final class DenunciaMensagemFactory extends Factory
{
    /** @var class-string<DenunciaMensagem> */
    protected $model = DenunciaMensagem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'mensagem_id' => Mensagem::factory(),
            'denunciante_id' => static function (array $atributos): int {
                $mensagem = Mensagem::query()->findOrFail($atributos['mensagem_id']);
                $conversa = Conversa::query()->findOrFail($mensagem->conversa_id);

                if ($conversa->eColetiva()) {
                    return Utilizador::factory()->create()->id;
                }

                $denunciante = $mensagem->utilizador_id === $conversa->utilizador_inferior_id
                    ? $conversa->utilizador_superior_id
                    : $conversa->utilizador_inferior_id;

                return $denunciante
                    ?? throw new LogicException('A conversa privada não possui denunciante elegível.');
            },
            'motivo' => MotivoDenunciaMensagem::Spam,
            'detalhes' => null,
            'conteudo_denunciado' => static fn (array $atributos): string => Mensagem::query()
                ->findOrFail($atributos['mensagem_id'])->conteudo
                    ?? throw new LogicException('A mensagem de teste não possui conteúdo.'),
            'versao_mensagem' => static fn (array $atributos): int => Mensagem::query()
                ->findOrFail($atributos['mensagem_id'])->versao,
            'estado' => EstadoDenunciaMensagem::Pendente,
            'moderador_id' => null,
            'decidida_em' => null,
        ];
    }
}
