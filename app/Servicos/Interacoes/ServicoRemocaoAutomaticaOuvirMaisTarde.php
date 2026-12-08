<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Remove conteúdos guardados após transições efetivas de audição.
 *
 * O chamador deve possuir uma transação ativa e manter bloqueada
 * a publicação cuja audição está a ser alterada.
 */
final class ServicoRemocaoAutomaticaOuvirMaisTarde
{
    /**
     * @param  list<int>  $seccoesOuvidasAgora
     */
    public function removerAposAudicao(
        MetalThursday $publicacao,
        int $identificadorUtilizador,
        array $seccoesOuvidasAgora,
        bool $publicacaoOuvidaAgora,
    ): void {
        if (
            DB::transactionLevel() < 1
            || ! $publicacao->exists
            || $publicacao->trashed()
            || ! $publicacao->estaPublicada()
            || $identificadorUtilizador < 1
        ) {
            throw new LogicException(
                'Contexto inválido para remover conteúdos ouvidos.',
            );
        }

        if ($seccoesOuvidasAgora === [] && ! $publicacaoOuvidaAgora) {
            return;
        }

        $utilizador = Utilizador::query()
            ->whereKey($identificadorUtilizador)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $utilizador->temAcessoAtivo()) {
            abort(403);
        }

        if (! $utilizador->remover_guardados_ao_ouvir) {
            return;
        }

        if ($publicacaoOuvidaAgora) {
            ConteudoOuvirMaisTarde::query()
                ->where('utilizador_id', $identificadorUtilizador)
                ->where('metal_thursday_id', $publicacao->id)
                ->delete();
        }

        if ($seccoesOuvidasAgora === []) {
            return;
        }

        foreach ([
            'lancamento' => 'lancamento_id',
            'musica' => 'musica_id',
        ] as $tipo => $campo) {
            $identificadores = SeccaoMetalThursday::query()
                ->where('metal_thursday_id', $publicacao->id)
                ->whereIntegerInRaw('id', $seccoesOuvidasAgora)
                ->whereIn(
                    'tipo_seccao_id',
                    TipoSeccao::query()
                        ->where('identificador', $tipo)
                        ->where('exige_detalhes', true)
                        ->select('id'),
                )
                ->whereNotNull($campo)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck($campo)
                ->all();

            if ($identificadores === []) {
                continue;
            }

            ConteudoOuvirMaisTarde::query()
                ->where('utilizador_id', $identificadorUtilizador)
                ->whereIn($campo, $identificadores)
                ->delete();
        }
    }
}
