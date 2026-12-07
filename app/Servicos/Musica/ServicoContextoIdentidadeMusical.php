<?php

declare(strict_types=1);

namespace App\Servicos\Musica;

use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Musica;
use Illuminate\Support\Facades\DB;

/**
 * Apresenta contexto para distinguir músicas homónimas.
 *
 * Apenas considera referências compatíveis com o artista selecionado
 * e aparições em MetalThursdays já publicadas.
 *
 * @phpstan-type ContextoMusical array{
 *     lancamentos: list<array{
 *         id: int,
 *         titulo: string,
 *         ano: int|null
 *     }>,
 *     aparicoes: list<array{
 *         metal_thursday_id: int,
 *         data: string,
 *         ano: int|null
 *     }>
 * }
 *
 * @since 2.0.0
 */
final class ServicoContextoIdentidadeMusical
{
    private const LIMITE_CONTEXTO = 5;

    /**
     * @return ContextoMusical
     */
    public function obterContexto(
        Musica $musica,
        int $identificadorArtista,
    ): array {
        return $this->obterContextos(
            [$musica->id],
            $identificadorArtista,
        )[$musica->id];
    }

    /**
     * Obtém os contextos conjuntamente, sem consultas por música.
     *
     * @param  list<int>  $identificadoresMusicas
     * @return array<int, ContextoMusical>
     */
    public function obterContextos(
        array $identificadoresMusicas,
        int $identificadorArtista,
    ): array {
        if ($identificadoresMusicas === []) {
            return [];
        }

        /** @var array<int, ContextoMusical> $contextos */
        $contextos = [];

        foreach ($identificadoresMusicas as $identificador) {
            $contextos[$identificador] = [
                'lancamentos' => [],
                'aparicoes' => [],
            ];
        }

        $lancamentosDiretos = DB::table('artista_lancamento')
            ->where('artista_id', $identificadorArtista)
            ->select('lancamento_id');

        $lancamentosPublicados = DB::table('seccoes_metal_thursday as s')
            ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
            ->where('s.artista_id', $identificadorArtista)
            ->where('t.identificador', 'lancamento')
            ->where('t.exige_detalhes', true)
            ->whereNull('s.deleted_at')
            ->whereNotNull('s.lancamento_id')
            ->whereIn(
                's.metal_thursday_id',
                MetalThursday::query()->publicadas()->select('id'),
            )
            ->select('s.lancamento_id');

        $lancamentosDistintos = DB::table('faixas_lancamento as f')
            ->join('lancamentos as l', 'l.id', '=', 'f.lancamento_id')
            ->whereIn('f.musica_id', $identificadoresMusicas)
            ->whereNull('l.deleted_at')
            ->whereIn(
                'l.id',
                $lancamentosDiretos->union($lancamentosPublicados),
            )
            ->select([
                'f.musica_id',
                'l.id',
                'l.titulo',
                'l.ano_original',
            ])
            ->distinct();

        $lancamentosOrdenados = DB::query()
            ->fromSub($lancamentosDistintos, 'referencias')
            ->select('referencias.*')
            ->selectRaw(
                'ROW_NUMBER() OVER (
                    PARTITION BY musica_id
                    ORDER BY ano_original, titulo, id
                ) AS posicao_contexto',
            );

        $lancamentos = DB::query()
            ->fromSub($lancamentosOrdenados, 'contexto_lancamentos')
            ->where('posicao_contexto', '<=', self::LIMITE_CONTEXTO)
            ->orderBy('musica_id')
            ->orderBy('posicao_contexto')
            ->get();

        foreach ($lancamentos as $lancamento) {
            $identificador = (int) $lancamento->musica_id;

            if (! isset($contextos[$identificador])) {
                throw new \LogicException(
                    'Foi obtido um lançamento para uma música não solicitada.',
                );
            }

            $contextos[$identificador]['lancamentos'][] = [
                'id' => (int) $lancamento->id,
                'titulo' => (string) $lancamento->titulo,
                'ano' => $lancamento->ano_original === null
                    ? null
                    : (int) $lancamento->ano_original,
            ];
        }

        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->select(['id', 'data']);

        $aparicoesOrdenadas = DB::table('seccoes_metal_thursday as s')
            ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
            ->joinSub(
                $publicacoes,
                'mt',
                'mt.id',
                '=',
                's.metal_thursday_id',
            )
            ->whereIn('s.musica_id', $identificadoresMusicas)
            ->where('s.artista_id', $identificadorArtista)
            ->where('t.identificador', 'musica')
            ->where('t.exige_detalhes', true)
            ->whereNull('s.deleted_at')
            ->select([
                's.musica_id',
                's.metal_thursday_id',
                'mt.data',
                's.ano',
            ])
            ->selectRaw(
                'ROW_NUMBER() OVER (
                    PARTITION BY s.musica_id
                    ORDER BY mt.data DESC, s.id
                ) AS posicao_contexto',
            );

        $aparicoes = DB::query()
            ->fromSub($aparicoesOrdenadas, 'contexto_aparicoes')
            ->where('posicao_contexto', '<=', self::LIMITE_CONTEXTO)
            ->orderBy('musica_id')
            ->orderBy('posicao_contexto')
            ->get();

        foreach ($aparicoes as $aparicao) {
            $identificador = (int) $aparicao->musica_id;

            if (! isset($contextos[$identificador])) {
                throw new \LogicException(
                    'Foi obtida uma aparição para uma música não solicitada.',
                );
            }

            $contextos[$identificador]['aparicoes'][] = [
                'metal_thursday_id' => (int) $aparicao->metal_thursday_id,
                'data' => (string) $aparicao->data,
                'ano' => $aparicao->ano === null
                    ? null
                    : (int) $aparicao->ano,
            ];
        }

        return $contextos;
    }
}
