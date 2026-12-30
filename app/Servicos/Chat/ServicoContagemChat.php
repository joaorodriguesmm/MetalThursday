<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Obtém os indicadores globais sem depender da paginação das conversas.
 */
final class ServicoContagemChat
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
    ) {}

    /** @return array{mensagens_nao_lidas: int, notificacoes_nao_lidas: int} */
    public function contar(Utilizador $utilizador): array
    {
        return DB::transaction(function () use ($utilizador): array {
            $autor = $this->acesso->bloquearMembroParaListagem($utilizador);

            $mensagens = DB::table('mensagens')
                ->join('conversas', 'conversas.id', '=', 'mensagens.conversa_id')
                ->leftJoin('participantes_conversas as estado', static function (JoinClause $juncao) use ($autor): void {
                    $juncao->on('estado.conversa_id', '=', 'mensagens.conversa_id')
                        ->where('estado.utilizador_id', '=', $autor->id);
                })
                ->where(static function (Builder $consulta) use ($autor): void {
                    $consulta->where(static function (Builder $geral): void {
                        $geral->where('conversas.tipo', 'coletiva')
                            ->where('conversas.chave', 'geral')
                            ->whereNotNull('estado.id');
                    })->orWhere(static function (Builder $privada) use ($autor): void {
                        $privada->where('conversas.tipo', 'privada')
                            ->where(static function (Builder $par) use ($autor): void {
                                $par->where('conversas.utilizador_inferior_id', $autor->id)
                                    ->orWhere('conversas.utilizador_superior_id', $autor->id);
                            });
                    });
                })
                ->where('mensagens.utilizador_id', '<>', $autor->id)
                ->whereNull('mensagens.conteudo_eliminado_em')
                ->whereRaw('mensagens.sequencia > COALESCE(estado.ultima_sequencia_lida, 0)')
                ->count();

            return [
                'mensagens_nao_lidas' => $mensagens,
                'notificacoes_nao_lidas' => $autor->notificacoesPorLer()->count(),
            ];
        }, 3);
    }
}
