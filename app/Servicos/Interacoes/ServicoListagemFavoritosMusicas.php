<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Consulta os favoritos pessoais, independentemente do TOP 3 das edições.
 *
 * @since 2.0.0
 */
final class ServicoListagemFavoritosMusicas
{
    private const POR_PAGINA = 50;

    /**
     * Inclui edições ativas e edições históricas com publicações disponíveis.
     *
     * @return Collection<int, Edicao>
     */
    public function obterEdicoes(): Collection
    {
        return Edicao::query()
            ->withTrashed()
            ->where(static function (Builder $consulta): void {
                $consulta->whereNull('edicoes.deleted_at')
                    ->orWhereHas('metalThursdays', static fn (Builder $publicacoes): Builder => $publicacoes->publicadas());
            })
            ->orderByDesc('data_inicio')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * A paginação é feita sobre os registos pessoais, nunca sobre as ocorrências.
     *
     * @return LengthAwarePaginator<int, MusicaFavoritaUtilizador>
     */
    public function paginar(
        int $identificadorUtilizador,
        ?int $identificadorEdicao,
        int $pagina,
    ): LengthAwarePaginator {
        $consulta = MusicaFavoritaUtilizador::query()
            ->where('utilizador_id', $identificadorUtilizador)
            ->with('musica.artistas')
            ->orderByDesc('id');

        if ($identificadorEdicao !== null) {
            $consulta->whereIn(
                'musica_id',
                $this->consultaMusicasDaEdicao($identificadorEdicao),
            );
        }

        return $consulta->paginate(self::POR_PAGINA, ['*'], 'page', $pagina);
    }

    /**
     * Identifica as músicas disponíveis na edição pelas duas origens musicais.
     *
     * As mesmas condições de disponibilidade são aplicadas no carregamento
     * dos estados dos favoritos: publicação, secção, tipo e catálogo ativos.
     */
    private function consultaMusicasDaEdicao(int $identificadorEdicao): Consulta
    {
        $origens = DB::table('seccoes_metal_thursday as s')
            ->joinSub(
                MetalThursday::query()
                    ->publicadas()
                    ->where('edicao_id', $identificadorEdicao)
                    ->select('id'),
                'p',
                'p.id',
                '=',
                's.metal_thursday_id',
            )
            ->join('tipos_seccao as t', 't.id', '=', 's.tipo_seccao_id')
            ->where('t.exige_detalhes', true)
            ->whereNull('s.deleted_at');

        $individuais = (clone $origens)
            ->join('musicas as m', 'm.id', '=', 's.musica_id')
            ->where('t.identificador', 'musica')
            ->whereNull('m.deleted_at')
            ->select('m.id as musica_id');

        $faixas = (clone $origens)
            ->join('lancamentos as l', 'l.id', '=', 's.lancamento_id')
            ->join('faixas_lancamento as f', 'f.lancamento_id', '=', 'l.id')
            ->join('musicas as m', 'm.id', '=', 'f.musica_id')
            ->where('t.identificador', 'lancamento')
            ->whereNull('l.deleted_at')
            ->whereNull('m.deleted_at')
            ->select('m.id as musica_id');

        return DB::query()
            ->fromSub($individuais->union($faixas), 'origens')
            ->select('musica_id');
    }
}
