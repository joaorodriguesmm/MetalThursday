<?php

declare(strict_types=1);

namespace App\Servicos\Musica;

use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Support\Facades\DB;

/**
 * Apresenta contexto para distinguir músicas homónimas.
 *
 * Apenas considera referências compatíveis com o artista selecionado
 * e aparições em MetalThursdays já publicadas.
 *
 * @since 2.0.0
 */
final class ServicoContextoIdentidadeMusical
{
    private const LIMITE_CONTEXTO = 5;

    /**
     * @return array{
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
     */
    public function obterContexto(
        Musica $musica,
        int $identificadorArtista,
    ): array {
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

        $lancamentos = Lancamento::query()
            ->whereIn(
                'id',
                DB::table('faixas_lancamento')
                    ->where('musica_id', $musica->id)
                    ->select('lancamento_id'),
            )
            ->whereIn(
                'id',
                $lancamentosDiretos->union($lancamentosPublicados),
            )
            ->orderBy('ano_original')
            ->orderBy('titulo')
            ->orderBy('id')
            ->limit(self::LIMITE_CONTEXTO)
            ->get(['id', 'titulo', 'ano_original'])
            ->map(static fn (Lancamento $lancamento): array => [
                'id' => $lancamento->id,
                'titulo' => $lancamento->titulo,
                'ano' => $lancamento->ano_original,
            ])
            ->values()
            ->all();

        $aparicoes = SeccaoMetalThursday::query()
            ->where('musica_id', $musica->id)
            ->where('artista_id', $identificadorArtista)
            ->whereIn(
                'tipo_seccao_id',
                DB::table('tipos_seccao')
                    ->where('identificador', 'musica')
                    ->where('exige_detalhes', true)
                    ->select('id'),
            )
            ->whereIn(
                'metal_thursday_id',
                MetalThursday::query()->publicadas()->select('id'),
            )
            ->with('metalThursday:id,data')
            ->orderByDesc(
                MetalThursday::query()
                    ->select('data')
                    ->whereColumn(
                        'metal_thursdays.id',
                        'seccoes_metal_thursday.metal_thursday_id',
                    ),
            )
            ->orderBy('id')
            ->limit(self::LIMITE_CONTEXTO)
            ->get()
            ->map(static fn (SeccaoMetalThursday $seccao): array => [
                'metal_thursday_id' => $seccao->metal_thursday_id,
                'data' => $seccao->metalThursday->data->format('Y-m-d'),
                'ano' => $seccao->ano,
            ])
            ->values()
            ->all();

        return [
            'lancamentos' => array_values($lancamentos),
            'aparicoes' => array_values($aparicoes),
        ];
    }
}
