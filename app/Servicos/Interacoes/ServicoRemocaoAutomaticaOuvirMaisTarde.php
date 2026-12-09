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
     * @return list<array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: false
     * }>
     */
    public function removerAposAudicao(
        MetalThursday $publicacao,
        int $identificadorUtilizador,
        array $seccoesOuvidasAgora,
        bool $publicacaoOuvidaAgora,
    ): array {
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
            return [];
        }

        $utilizador = Utilizador::query()
            ->whereKey($identificadorUtilizador)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $utilizador->temAcessoAtivo()) {
            abort(403);
        }

        if (! $utilizador->remover_guardados_ao_ouvir) {
            return [];
        }

        $estados = [];

        if ($publicacaoOuvidaAgora) {
            ConteudoOuvirMaisTarde::query()
                ->where('utilizador_id', $identificadorUtilizador)
                ->where('metal_thursday_id', $publicacao->id)
                ->delete();

            $estados[] = [
                'tipo_conteudo' => 'metal_thursday',
                'identificador_conteudo' => $publicacao->id,
                'guardado_para_ouvir_mais_tarde' => false,
            ];
        }

        if ($seccoesOuvidasAgora === []) {
            return $estados;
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
                ->get([$campo])
                ->map(static function (SeccaoMetalThursday $seccao) use ($campo): int {
                    $identificador = $campo === 'musica_id'
                        ? $seccao->musica_id
                        : $seccao->lancamento_id;

                    if ($identificador === null || $identificador < 1) {
                        throw new LogicException(
                            'Identificador de conteúdo guardado inválido.',
                        );
                    }

                    return $identificador;
                })
                ->all();

            if ($identificadores === []) {
                continue;
            }

            ConteudoOuvirMaisTarde::query()
                ->where('utilizador_id', $identificadorUtilizador)
                ->whereIn($campo, $identificadores)
                ->delete();

            foreach (array_unique($identificadores) as $identificador) {
                $estados[] = [
                    'tipo_conteudo' => $tipo,
                    'identificador_conteudo' => $identificador,
                    'guardado_para_ouvir_mais_tarde' => false,
                ];
            }
        }

        return $estados;
    }
}
