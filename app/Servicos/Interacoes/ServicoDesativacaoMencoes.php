<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Desativa menções de conteúdos tornados indisponíveis por eliminação lógica.
 * Conserva os registos e o histórico de notificações.
 */
final class ServicoDesativacaoMencoes
{
    public static function daMetalThursday(int $identificador): void
    {
        self::validarTransacao();

        self::desativarDasSeccoes(
            DB::table('seccoes_metal_thursday')->select('id')->where('metal_thursday_id', $identificador),
        );

        self::desativar(DB::table('mencoes_comentarios')->whereIn(
            'comentario_id',
            DB::table('comentarios')->select('id')
                ->where('tipo_comentavel', 'metal_thursday')->where('comentavel_id', $identificador),
        ));
    }

    /** @param array<int, int> $identificadores */
    public static function dasSeccoes(array $identificadores): void
    {
        self::validarTransacao();

        self::desativarDasSeccoes(
            DB::table('seccoes_metal_thursday')->select('id')->whereIn('id', $identificadores),
        );
    }

    private static function desativarDasSeccoes(Builder $seccoes): void
    {
        self::desativar(DB::table('mencoes_seccoes')->whereIn('seccao_metal_thursday_id', $seccoes));
        self::desativar(DB::table('mencoes_comentarios')->whereIn(
            'comentario_id',
            DB::table('comentarios')->select('id')
                ->where('tipo_comentavel', 'seccao_metal_thursday')->whereIn('comentavel_id', $seccoes),
        ));
    }

    private static function desativar(Builder $consulta): void
    {
        $agora = now();
        $consulta->whereNull('removida_em')->update([
            'ocorrencias' => '[]',
            'removida_em' => $agora,
            'updated_at' => $agora,
        ]);
    }

    private static function validarTransacao(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A desativação de menções exige uma transação ativa.');
        }
    }
}
