<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Edita e elimina conteúdo sem alterar a identidade ou a sequência da mensagem.
 */
final class ServicoAlteracaoMensagens
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
        private readonly ServicoMencoesChat $mencoes,
    ) {}

    /** @param array<mixed> $ocorrencias */
    public function editar(
        Utilizador $autor,
        Conversa $conversa,
        int $mensagemId,
        int $versao,
        string $conteudo,
        array $ocorrencias = [],
    ): Mensagem {
        $conteudo = NormalizadorConteudoMensagem::normalizar($conteudo);
        abort_unless($conteudo !== null, Response::HTTP_UNPROCESSABLE_ENTITY);
        $ocorrencias = $this->mencoes->normalizar($conteudo, $ocorrencias);

        return DB::transaction(function () use ($autor, $conversa, $mensagemId, $versao, $conteudo, $ocorrencias): Mensagem {
            $atual = $this->acesso->bloquearConversaParaEnvio($autor, $conversa);
            $mensagem = $this->obterMensagemPropria($autor, $atual, $mensagemId);

            abort_if($mensagem->temConteudoEliminado(), Response::HTTP_CONFLICT);

            // Uma repetição sem alteração não produz uma nova revisão.
            if ($mensagem->conteudo === $conteudo && ($mensagem->mencoes ?? []) === $ocorrencias) {
                return $mensagem;
            }

            abort_unless($mensagem->versao === $versao, Response::HTTP_CONFLICT);
            $this->mencoes->validar($autor, $atual, $conteudo, $ocorrencias);

            $mensagem->conteudo = $conteudo;
            $mensagem->mencoes = $ocorrencias === [] ? null : $ocorrencias;
            $mensagem->editado_em = CarbonImmutable::now();

            return $this->guardarRevisao($atual, $mensagem);
        }, 3);
    }

    public function eliminar(Utilizador $autor, Conversa $conversa, int $mensagemId, int $versao): Mensagem
    {
        return DB::transaction(function () use ($autor, $conversa, $mensagemId, $versao): Mensagem {
            // O autor pode eliminar a própria mensagem mesmo com o envio indisponível.
            $atual = $this->acesso->bloquearConversaConsultavel($autor, $conversa);
            $mensagem = $this->obterMensagemPropria($autor, $atual, $mensagemId);

            if ($mensagem->temConteudoEliminado()) {
                return $mensagem;
            }

            abort_unless($mensagem->versao === $versao, Response::HTTP_CONFLICT);

            return $this->eliminarConteudoBloqueado($autor, $atual, $mensagem);
        }, 3);
    }

    /**
     * Operação interna: exige autorização prévia e bloqueios da conversa e mensagem.
     */
    public function eliminarConteudoBloqueado(Utilizador $autor, Conversa $conversa, Mensagem $mensagem): Mensagem
    {
        if (DB::transactionLevel() === 0 || $mensagem->conversa_id !== $conversa->id) {
            throw new LogicException('A eliminação exige a conversa e a mensagem bloqueadas.');
        }

        $mensagem->conteudo = null;
        $mensagem->mencoes = null;
        $mensagem->conteudo_eliminado_em = CarbonImmutable::now();
        $mensagem->eliminado_por_id = $autor->id;

        return $this->guardarRevisao($conversa, $mensagem);
    }

    private function obterMensagemPropria(Utilizador $autor, Conversa $conversa, int $mensagemId): Mensagem
    {
        $mensagem = Mensagem::query()
            ->where('conversa_id', $conversa->id)
            ->whereKey($mensagemId)
            ->lockForUpdate()
            ->first();

        abort_unless($mensagem !== null, Response::HTTP_NOT_FOUND);
        abort_unless($mensagem->utilizador_id === $autor->id, Response::HTTP_FORBIDDEN);

        return $mensagem;
    }

    private function guardarRevisao(Conversa $conversa, Mensagem $mensagem): Mensagem
    {
        if ($conversa->ultima_versao >= PHP_INT_MAX) {
            throw new LogicException('Foi atingido o limite de versões da conversa.');
        }

        $mensagem->versao = $conversa->ultima_versao + 1;
        $mensagem->save();

        $conversa->ultima_versao = $mensagem->versao;
        $conversa->save();

        return $mensagem;
    }
}
