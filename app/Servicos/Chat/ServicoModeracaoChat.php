<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\Chat\MotivoDenunciaMensagem;
use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\DenunciaMensagem;
use App\Models\Chat\Mensagem;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ServicoModeracaoChat
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
        private readonly ServicoAlteracaoMensagens $alteracoes,
    ) {}

    /**
     * Preserva exclusivamente a versão denunciada, nunca os dados fornecidos pelo cliente.
     * Uma repetição do mesmo pedido não cria outra denúncia.
     */
    public function denunciar(
        Utilizador $autor,
        Conversa $conversa,
        int $mensagemId,
        int $versao,
        MotivoDenunciaMensagem $motivo,
        ?string $detalhes,
    ): bool {
        $detalhes = $detalhes === null ? null : trim($detalhes);
        $detalhes = $detalhes === '' ? null : $detalhes;
        abort_if($motivo->exigeDetalhes() && $detalhes === null, Response::HTTP_UNPROCESSABLE_ENTITY);
        abort_if($detalhes !== null && mb_strlen($detalhes) > 1000, Response::HTTP_UNPROCESSABLE_ENTITY);

        return DB::transaction(function () use ($autor, $conversa, $mensagemId, $versao, $motivo, $detalhes): bool {
            $atual = $this->acesso->bloquearConversaConsultavel($autor, $conversa);
            $mensagem = Mensagem::query()
                ->where('conversa_id', $atual->id)
                ->whereKey($mensagemId)
                ->lockForUpdate()
                ->first();

            abort_unless($mensagem !== null, Response::HTTP_NOT_FOUND);
            abort_if($mensagem->utilizador_id === $autor->id, Response::HTTP_FORBIDDEN);

            $existente = DenunciaMensagem::query()
                ->where('mensagem_id', $mensagem->id)
                ->where('denunciante_id', $autor->id)
                ->exists();

            if ($existente) {
                return false;
            }

            abort_if(
                $mensagem->conteudo === null || $mensagem->temConteudoEliminado() || $mensagem->versao !== $versao,
                Response::HTTP_CONFLICT,
            );

            $denuncia = new DenunciaMensagem;
            $denuncia->mensagem_id = $mensagem->id;
            $denuncia->denunciante_id = $autor->id;
            $denuncia->motivo = $motivo;
            $denuncia->detalhes = $detalhes;
            $denuncia->conteudo_denunciado = $mensagem->conteudo;
            $denuncia->versao_mensagem = $mensagem->versao;
            $denuncia->estado = EstadoDenunciaMensagem::Pendente;
            $denuncia->save();

            $moderadores = Utilizador::query()
                ->comAcessoAtivo()
                ->whereNotNull('email_verified_at')
                ->whereIn('papel', [PapelUtilizador::Administrador->value, PapelUtilizador::SuperAdministrador->value])
                ->whereNotIn('id', [$autor->id, $mensagem->utilizador_id])
                ->get();

            foreach ($moderadores as $moderador) {
                $this->notificar($moderador, 'Nova denúncia no chat', 'Existe uma denúncia por analisar.', route('chat.moderacao.indice', [], false));
            }

            return true;
        }, 3);
    }

    /** @return LengthAwarePaginator<int, DenunciaMensagem> */
    public function listar(Utilizador $moderador, EstadoDenunciaMensagem $estado): LengthAwarePaginator
    {
        return DB::transaction(function () use ($moderador, $estado): LengthAwarePaginator {
            $atual = $this->moderadorAtual($moderador);

            return $this->denunciasDisponiveis($atual)
                ->where('estado', $estado->value)
                ->with([
                    'mensagem:id,conversa_id,utilizador_id,versao,conteudo_eliminado_em',
                    'mensagem.conversa:id,tipo',
                    'mensagem.autor:id,nome',
                    'denunciante:id,nome',
                    'moderador:id,nome',
                ])
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString();
        }, 3);
    }

    public function contarPendentes(Utilizador $moderador): int
    {
        return DB::transaction(function () use ($moderador): int {
            $atual = $this->moderadorAtual($moderador);

            return $this->denunciasDisponiveis($atual)
                ->where('estado', EstadoDenunciaMensagem::Pendente->value)
                ->count();
        }, 3);
    }

    /**
     * Decide sobre o conteúdo denunciado. Uma edição posterior não é eliminada.
     * O acesso de moderação não concede acesso ao histórico da conversa.
     */
    public function decidir(Utilizador $moderador, int $id, EstadoDenunciaMensagem $decisao): bool
    {
        abort_if($decisao === EstadoDenunciaMensagem::Pendente, Response::HTTP_UNPROCESSABLE_ENTITY);

        return DB::transaction(function () use ($moderador, $id, $decisao): bool {
            $atual = $this->moderadorAtual($moderador);
            $referencia = $this->denunciasDisponiveis($atual)
                ->with('mensagem:id,conversa_id')
                ->find($id);

            abort_unless($referencia !== null && $referencia->mensagem !== null, Response::HTTP_NOT_FOUND);

            $conversa = Conversa::query()->whereKey($referencia->mensagem->conversa_id)->lockForUpdate()->first();
            abort_unless($conversa !== null, Response::HTTP_NOT_FOUND);

            $mensagem = Mensagem::query()
                ->where('conversa_id', $conversa->id)
                ->whereKey($referencia->mensagem_id)
                ->lockForUpdate()
                ->first();
            abort_unless($mensagem !== null && $mensagem->utilizador_id !== $atual->id, Response::HTTP_NOT_FOUND);

            $denuncia = DenunciaMensagem::query()->whereKey($id)->lockForUpdate()->first();
            abort_unless($denuncia !== null && $denuncia->denunciante_id !== $atual->id, Response::HTTP_NOT_FOUND);
            abort_unless($denuncia->estaPendente(), Response::HTTP_CONFLICT);

            $eliminada = false;
            if ($decisao === EstadoDenunciaMensagem::Aceite
                && ! $mensagem->temConteudoEliminado()
                && $mensagem->versao === $denuncia->versao_mensagem) {
                $this->alteracoes->eliminarConteudoBloqueado($atual, $conversa, $mensagem);
                $eliminada = true;
            }

            $denuncia->estado = $decisao;
            $denuncia->moderador_id = $atual->id;
            $denuncia->decidida_em = CarbonImmutable::now();
            $denuncia->save();

            $denunciante = Utilizador::query()
                ->comAcessoAtivo()
                ->whereNotNull('email_verified_at')
                ->find($denuncia->denunciante_id);

            if ($denunciante !== null) {
                $this->notificar(
                    $denunciante,
                    'Denúncia analisada',
                    $decisao === EstadoDenunciaMensagem::Aceite ? 'A tua denúncia foi aceite.' : 'A tua denúncia foi rejeitada.',
                    route('chat.indice', [], false),
                );
            }

            return $eliminada;
        }, 3);
    }

    private function notificar(Utilizador $destinatario, string $titulo, string $mensagem, string $ligacao): void
    {
        $destinatario->notificacoes()->create([
            'id' => (string) Str::uuid(),
            'type' => 'chat.moderacao',
            'data' => [
                'icone' => 'bi-shield-check',
                'cor' => 'text-primary',
                'titulo' => $titulo,
                'mensagem' => $mensagem,
                'ligacao' => $ligacao,
            ],
            'read_at' => null,
        ]);
    }

    private function moderadorAtual(Utilizador $moderador): Utilizador
    {
        $atual = $this->acesso->bloquearMembroParaListagem($moderador);
        abort_unless($atual->possuiPrivilegiosAdministrativos(), Response::HTTP_FORBIDDEN);

        return $atual;
    }

    /** @return Builder<DenunciaMensagem> */
    private function denunciasDisponiveis(Utilizador $moderador): Builder
    {
        // Nem o denunciante nem o autor podem decidir sobre a sua própria denúncia.
        return DenunciaMensagem::query()
            ->where('denunciante_id', '<>', $moderador->id)
            ->whereHas('mensagem', static fn (Builder $consulta) => $consulta->where('utilizador_id', '<>', $moderador->id));
    }
}
