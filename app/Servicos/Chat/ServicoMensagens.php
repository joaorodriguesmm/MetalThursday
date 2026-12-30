<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gere a persistência transacional e idempotente de mensagens.
 *
 * @since 2.0.0
 */
final class ServicoMensagens
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
        private readonly ServicoParticipantesConversas $participantes,
    ) {}

    /**
     * @return array{mensagem: Mensagem, novo: bool}
     */
    public function enviar(
        Utilizador $utilizador,
        Conversa $conversa,
        string $conteudo,
        string $chaveSubmissao,
        ?int $mensagemRespondidaId = null,
    ): array {
        $conteudo = NormalizadorConteudoMensagem::normalizar($conteudo);

        abort_unless($conteudo !== null, Response::HTTP_UNPROCESSABLE_ENTITY);

        abort_unless(Str::isUuid($chaveSubmissao), Response::HTTP_UNPROCESSABLE_ENTITY);
        abort_if($mensagemRespondidaId !== null && $mensagemRespondidaId <= 0, Response::HTTP_UNPROCESSABLE_ENTITY);

        $chaveSubmissao = strtolower($chaveSubmissao);

        return DB::transaction(function () use ($utilizador, $conversa, $conteudo, $chaveSubmissao, $mensagemRespondidaId): array {
            $conversaAtual = $this->acesso->bloquearConversaParaEnvio($utilizador, $conversa);

            $assinatura = hash('sha256', json_encode([
                $conversaAtual->id,
                $conteudo,
                $mensagemRespondidaId,
            ], JSON_THROW_ON_ERROR));

            $existente = Mensagem::query()
                ->where('utilizador_id', $utilizador->id)
                ->where('chave_submissao', $chaveSubmissao)
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                abort_unless(
                    $existente->conversa_id === $conversaAtual->id
                        && hash_equals($existente->assinatura_submissao, $assinatura),
                    Response::HTTP_CONFLICT,
                );

                return ['mensagem' => $existente, 'novo' => false];
            }

            if ($mensagemRespondidaId !== null) {
                $respondida = Mensagem::query()
                    ->where('conversa_id', $conversaAtual->id)
                    ->whereKey($mensagemRespondidaId)
                    ->lockForUpdate()
                    ->first();

                abort_unless(
                    $respondida !== null && $respondida->conteudo_eliminado_em === null,
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            if ($conversaAtual->ultima_versao >= PHP_INT_MAX) {
                throw new LogicException('Foi atingido o limite de versões da conversa.');
            }

            // Inicializa o estado antes de inserir, sem avançar a leitura existente.
            $this->participantes->obterOuCriar($utilizador, $conversaAtual);

            $versao = $conversaAtual->ultima_versao + 1;
            $agora = CarbonImmutable::now();

            $mensagem = new Mensagem;
            $mensagem->conversa_id = $conversaAtual->id;
            $mensagem->utilizador_id = $utilizador->id;
            $mensagem->conteudo = $conteudo;
            $mensagem->mensagem_resposta_id = $mensagemRespondidaId;
            $mensagem->sequencia = $versao;
            $mensagem->versao = $versao;
            $mensagem->chave_submissao = $chaveSubmissao;
            $mensagem->assinatura_submissao = $assinatura;
            $mensagem->created_at = $agora;
            $mensagem->updated_at = $agora;
            $mensagem->save();

            $conversaAtual->ultima_versao = $versao;
            $conversaAtual->ultima_atividade_em = $agora;
            $conversaAtual->save();

            return ['mensagem' => $mensagem, 'novo' => true];
        }, 3);
    }
}
