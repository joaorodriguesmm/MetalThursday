<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Prepara em lote os dados necessários à apresentação das reações.
 *
 * @phpstan-type DadosReacoes array{
 *     tipoReacaoAtual: TipoReacao|null,
 *     contagensReacoes: array<string, int>
 * }
 *
 * @since 2.0.0
 */
final class ServicoApresentacaoReacoesConteudos
{
    /**
     * @param  list<int>  $identificadoresMetalThursdays
     * @param  list<int>  $identificadoresSeccoes
     * @return array{
     *     metal-thursday: array<int, DadosReacoes>,
     *     seccao-metal-thursday: array<int, DadosReacoes>
     * }
     */
    public function obter(
        array $identificadoresMetalThursdays,
        array $identificadoresSeccoes,
        int $identificadorUtilizador,
    ): array {
        if ($identificadorUtilizador < 1) {
            throw new LogicException('Identificador de utilizador inválido.');
        }

        return [
            'metal-thursday' => $this->obterPorTipo(
                'metal_thursday_id',
                $identificadoresMetalThursdays,
                $identificadorUtilizador,
            ),
            'seccao-metal-thursday' => $this->obterPorTipo(
                'seccao_metal_thursday_id',
                $identificadoresSeccoes,
                $identificadorUtilizador,
            ),
        ];
    }

    /**
     * @param  'metal_thursday_id'|'seccao_metal_thursday_id'  $coluna
     * @param  list<int>  $identificadores
     * @return array<int, DadosReacoes>
     */
    private function obterPorTipo(
        string $coluna,
        array $identificadores,
        int $identificadorUtilizador,
    ): array {
        if ($identificadores === []) {
            return [];
        }

        $contagens = [];

        foreach (TipoReacao::cases() as $tipo) {
            $contagens[$tipo->value] = 0;
        }

        $resultado = array_fill_keys($identificadores, [
            'tipoReacaoAtual' => null,
            'contagensReacoes' => $contagens,
        ]);

        $registos = DB::table('reacoes_conteudos')
            ->whereIn($coluna, $identificadores)
            ->select("{$coluna} as identificador", 'tipo_reacao')
            ->selectRaw('COUNT(*) AS quantidade')
            ->selectRaw(
                'MAX(CASE WHEN utilizador_id = ? THEN 1 ELSE 0 END) AS selecionada',
                [$identificadorUtilizador],
            )
            ->groupBy($coluna, 'tipo_reacao')
            ->get();

        foreach ($registos as $registo) {
            if (
                ! is_numeric($registo->identificador)
                || ! is_string($registo->tipo_reacao)
                || ! is_numeric($registo->quantidade)
                || ! is_numeric($registo->selecionada)
            ) {
                throw new LogicException('Resumo de reações inválido.');
            }

            $identificador = (int) $registo->identificador;
            $tipo = TipoReacao::tryFrom($registo->tipo_reacao);

            if ($tipo === null || ! isset($resultado[$identificador])) {
                throw new LogicException('Reação persistida inválida.');
            }

            $resultado[$identificador]['contagensReacoes'][$tipo->value] =
                (int) $registo->quantidade;

            if ((int) $registo->selecionada === 1) {
                $resultado[$identificador]['tipoReacaoAtual'] = $tipo;
            }
        }

        return $resultado;
    }
}
