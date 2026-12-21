<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Carrega em lote os estados pessoais de favoritos de músicas.
 *
 * O mapa é indexado pela secção e pela música: uma ocorrência indisponível
 * não recebe estado, mesmo que a música esteja disponível noutra secção.
 *
 * @since 2.0.0
 */
final class ServicoEstadosFavoritosMusicas
{
    /**
     * @param  list<int>  $identificadoresSeccoes
     * @return array<int, array<int, bool>> Estados das músicas por secção.
     */
    public function obter(
        array $identificadoresSeccoes,
        int $identificadorUtilizador,
    ): array {
        if ($identificadorUtilizador < 1) {
            throw new LogicException('Identificador de utilizador inválido.');
        }

        foreach ($identificadoresSeccoes as $identificador) {
            if ($identificador < 1) {
                throw new LogicException('Identificador de secção inválido.');
            }
        }

        if ($identificadoresSeccoes === []) {
            return [];
        }

        $origens = $this->consultaOrigens($identificadoresSeccoes);

        $individuais = (clone $origens)
            ->join('musicas as m', 'm.id', '=', 's.musica_id')
            ->where('t.identificador', 'musica')
            ->whereNull('m.deleted_at')
            ->select(['s.id as seccao_id', 'm.id as musica_id']);

        $faixas = (clone $origens)
            ->join('lancamentos as l', 'l.id', '=', 's.lancamento_id')
            ->join('faixas_lancamento as f', 'f.lancamento_id', '=', 'l.id')
            ->join('musicas as m', 'm.id', '=', 'f.musica_id')
            ->where('t.identificador', 'lancamento')
            ->whereNull('l.deleted_at')
            ->whereNull('m.deleted_at')
            ->select(['s.id as seccao_id', 'm.id as musica_id']);

        // UNION elimina várias ocorrências da mesma música na mesma secção.
        $registos = DB::query()
            ->fromSub($individuais->union($faixas), 'origens')
            ->leftJoin(
                'musicas_favoritas_utilizadores as favoritos',
                static function (JoinClause $juncao) use ($identificadorUtilizador): void {
                    $juncao
                        ->on('favoritos.musica_id', '=', 'origens.musica_id')
                        ->where('favoritos.utilizador_id', '=', $identificadorUtilizador);
                },
            )
            ->orderBy('origens.seccao_id')
            ->orderBy('origens.musica_id')
            ->get([
                'origens.seccao_id',
                'origens.musica_id',
                'favoritos.id as favorito_id',
            ]);

        $estados = [];

        foreach ($registos as $registo) {
            $estados[(int) $registo->seccao_id][(int) $registo->musica_id] =
                $registo->favorito_id !== null;
        }

        return $estados;
    }

    /**
     * @param  list<int>  $identificadoresSeccoes
     */
    private function consultaOrigens(array $identificadoresSeccoes): Builder
    {
        return DB::table('seccoes_metal_thursday as s')
            ->joinSub(
                MetalThursday::query()->publicadas()->select('id'),
                'p',
                'p.id',
                '=',
                's.metal_thursday_id',
            )
            ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
            ->whereIntegerInRaw('s.id', $identificadoresSeccoes)
            ->where('t.exige_detalhes', true)
            ->whereNull('s.deleted_at');
    }
}
