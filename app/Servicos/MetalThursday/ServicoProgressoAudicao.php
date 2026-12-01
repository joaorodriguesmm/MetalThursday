<?php

declare(strict_types=1);

namespace App\Servicos\MetalThursday;

/**
 * Calcula o progresso individual de audição de uma MetalThursday.
 *
 * Utiliza exclusivamente os estados de audição das secções ativas
 * fornecidas pelo chamador, sem executar consultas à base de dados.
 */
final class ServicoProgressoAudicao
{
    public const TIPOS_MUSICAIS = ['lancamento', 'musica'];

    /**
     * Determina se um tipo de secção contribui para o progresso.
     */
    public static function tipoContaParaProgresso(
        string $tipo,
    ): bool {
        return in_array($tipo, self::TIPOS_MUSICAIS, true);
    }

    /**
     * @param  iterable<array{tipo: string, ouvido: bool}>  $seccoes
     * @return array{total: int, ouvidas: int, percentagem: int}|null
     */
    public function calcular(iterable $seccoes): ?array
    {
        $total = 0;
        $ouvidas = 0;

        foreach ($seccoes as $seccao) {
            if (! self::tipoContaParaProgresso($seccao['tipo'])) {
                continue;
            }

            $total++;

            if ($seccao['ouvido']) {
                $ouvidas++;
            }
        }

        if ($total === 0) {
            return null;
        }

        $percentagem = match (true) {
            $ouvidas === 0 => 0,
            $ouvidas === $total => 100,
            default => max(
                1,
                min(99, (int) round($ouvidas * 100 / $total)),
            ),
        };

        return [
            'total' => $total,
            'ouvidas' => $ouvidas,
            'percentagem' => $percentagem,
        ];
    }
}
