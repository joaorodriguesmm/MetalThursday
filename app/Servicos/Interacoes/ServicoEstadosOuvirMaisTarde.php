<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Carrega os estados pessoais de audição futura em lote.
 *
 * Apenas são devolvidas origens publicadas e conteúdos disponíveis.
 * As consultas são limitadas ao proprietário da lista pessoal.
 *
 * @phpstan-type Estado array{
 *     tipo_conteudo: string,
 *     identificador_conteudo: int,
 *     guardado_para_ouvir_mais_tarde: bool
 * }
 *
 * @since 2.0.0
 */
final class ServicoEstadosOuvirMaisTarde
{
    /**
     * @param  list<int>  $identificadoresMetalThursdays
     * @param  list<int>  $identificadoresSeccoes
     * @return array{
     *     metal-thursday: array<int, Estado>,
     *     seccao-metal-thursday: array<int, Estado>
     * }
     */
    public function obter(
        array $identificadoresMetalThursdays,
        array $identificadoresSeccoes,
        int $identificadorUtilizador,
    ): array {
        if ($identificadorUtilizador < 1) {
            throw new LogicException(
                'Identificador de utilizador inválido.',
            );
        }

        foreach ([
            ...$identificadoresMetalThursdays,
            ...$identificadoresSeccoes,
        ] as $identificador) {
            if ($identificador < 1) {
                throw new LogicException(
                    'Identificador de origem inválido.',
                );
            }
        }

        $mapa = [
            'metal-thursday' => [],
            'seccao-metal-thursday' => [],
        ];

        if ($identificadoresMetalThursdays !== []) {
            $consulta = DB::query()->fromSub(
                MetalThursday::query()
                    ->publicadas()
                    ->whereIntegerInRaw('id', $identificadoresMetalThursdays)
                    ->select('id'),
                'p',
            );

            $mapa['metal-thursday'] = $this->consultarEstados(
                $consulta,
                'p.id',
                'p.id',
                'metal_thursday',
                $identificadorUtilizador,
            );
        }

        if ($identificadoresSeccoes === []) {
            return $mapa;
        }

        foreach ([
            'lancamento' => 'lancamentos',
            'musica' => 'musicas',
        ] as $tipo => $tabela) {
            $campo = $tipo.'_id';

            $consulta = DB::table('seccoes_metal_thursday as s')
                ->joinSub(
                    MetalThursday::query()->publicadas()->select('id'),
                    'p',
                    'p.id',
                    '=',
                    's.metal_thursday_id',
                )
                ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
                ->join($tabela.' as c', 'c.id', '=', 's.'.$campo)
                ->whereIntegerInRaw('s.id', $identificadoresSeccoes)
                ->where('t.identificador', $tipo)
                ->where('t.exige_detalhes', true)
                ->whereNull('s.deleted_at')
                ->whereNull('c.deleted_at');

            $estados = $this->consultarEstados(
                $consulta,
                's.id',
                'c.id',
                $tipo,
                $identificadorUtilizador,
            );

            $mapa['seccao-metal-thursday'] = array_replace(
                $mapa['seccao-metal-thursday'],
                $estados,
            );
        }

        return $mapa;
    }

    /**
     * @return array<int, Estado>
     */
    private function consultarEstados(
        Builder $consulta,
        string $colunaOrigem,
        string $colunaConteudo,
        string $tipo,
        int $identificadorUtilizador,
    ): array {
        $campo = 'g.'.$tipo.'_id';

        $registos = $consulta
            ->leftJoin(
                'conteudos_ouvir_mais_tarde as g',
                static function (JoinClause $juncao) use (
                    $campo,
                    $colunaConteudo,
                    $identificadorUtilizador,
                ): void {
                    $juncao
                        ->on($campo, '=', $colunaConteudo)
                        ->where(
                            'g.utilizador_id',
                            '=',
                            $identificadorUtilizador,
                        );
                },
            )
            ->get([
                $colunaOrigem.' as origem_id',
                $colunaConteudo.' as conteudo_id',
                'g.id as guardado_id',
            ]);

        $estados = [];

        foreach ($registos as $registo) {
            $estados[(int) $registo->origem_id] = [
                'tipo_conteudo' => $tipo,
                'identificador_conteudo' => (int) $registo->conteudo_id,
                'guardado_para_ouvir_mais_tarde' => $registo->guardado_id !== null,
            ];
        }

        return $estados;
    }
}
