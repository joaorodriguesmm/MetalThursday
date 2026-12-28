<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Musica;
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
    /**
     * Inclui edições ativas e edições históricas com publicações disponíveis.
     *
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
     *
     * @return LengthAwarePaginator<int, MusicaFavoritaUtilizador>
     */
    public function paginar(
        int $identificadorUtilizador,
        ?int $identificadorEdicao,
        int $pagina,
        ?string $pesquisa = null,
        int $porPagina = 10,
        string $ordenarPor = 'data',
        string $ordem = 'desc',
        bool $apenasDisponiveis = false,
        string $nomePagina = 'page',
    ): LengthAwarePaginator {
        $ordem = $ordem === 'asc' ? 'asc' : 'desc';

        $consulta = MusicaFavoritaUtilizador::query()
            ->where('utilizador_id', $identificadorUtilizador)
            ->with('musica.artistas');

        if ($identificadorEdicao !== null || $apenasDisponiveis) {
            $consulta->whereIn(
                'musica_id',
                $this->consultaOrigens($identificadorEdicao)->select('musica_id'),
            );
        }

        if ($pesquisa !== null) {
            $termo = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $pesquisa).'%';

            $consulta->whereHas('musica', static function (Builder $musicas) use ($termo): void {
                $musicas->where(static function (Builder $campos) use ($termo): void {
                    $campos->whereRaw("titulo LIKE ? ESCAPE '!'", [$termo])
                        ->orWhereHas('artistas', static fn (Builder $artistas): Builder => $artistas
                            ->whereRaw("artistas.nome LIKE ? ESCAPE '!'", [$termo]));
                });
            });
        }

        if ($ordenarPor === 'titulo') {
            $consulta->select('musicas_favoritas_utilizadores.*')
                ->selectSub(
                    Musica::query()->select('titulo')->whereColumn('musicas.id', 'musicas_favoritas_utilizadores.musica_id'),
                    'titulo_musica',
                )
                ->orderByRaw('titulo_musica IS NULL')
                ->orderBy('titulo_musica', $ordem);
        } else {
            $consulta->orderBy('created_at', $ordem);
        }

        return $consulta->orderBy('id', $ordem)->paginate($porPagina, ['*'], $nomePagina, $pagina);
    }

    /**
     * Carrega em lote a ocorrência publicada mais recente de cada música.
     *
     *
     * @param  list<int>  $identificadores
     * @return array<int, array{metal_thursday_id: int, seccao_id: int, faixa_id: int|null, data: string, lancamento: ?string}>
     */
    public function obterOrigens(array $identificadores, ?int $identificadorEdicao): array
    {
        if ($identificadores === []) {
            return [];
        }

        $registos = $this->consultaOrigens($identificadorEdicao, $identificadores)
            ->orderByDesc('data')
            ->orderByDesc('metal_thursday_id')
            ->orderBy('seccao_id')
            ->orderBy('faixa_id')
            ->get();

        $resultado = [];

        foreach ($registos as $registo) {
            $identificador = (int) $registo->musica_id;

            $resultado[$identificador] ??= [
                'metal_thursday_id' => (int) $registo->metal_thursday_id,
                'seccao_id' => (int) $registo->seccao_id,
                'faixa_id' => $registo->faixa_id === null ? null : (int) $registo->faixa_id,
                'data' => (string) $registo->data,
                'lancamento' => $registo->lancamento === null ? null : (string) $registo->lancamento,
            ];
        }

        return $resultado;
    }

    /**
     * Identifica as músicas disponíveis na edição pelas duas origens musicais.
     *
     * As mesmas condições de disponibilidade são aplicadas no carregamento
     * dos estados dos favoritos: publicação, secção, tipo e catálogo ativos.
     *
     * @param  list<int>|null  $identificadores
     */
    private function consultaOrigens(?int $identificadorEdicao, ?array $identificadores = null): Consulta
    {
        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->select(['id', 'data']);

        if ($identificadorEdicao !== null) {
            $publicacoes->where('edicao_id', $identificadorEdicao);
        }

        $origens = DB::table('seccoes_metal_thursday as s')
            ->joinSub(
                $publicacoes,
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
            ->select('m.id as musica_id', 's.id as seccao_id', 'p.id as metal_thursday_id', 'p.data')
            ->selectRaw('NULL as lancamento, NULL as faixa_id');

        $faixas = (clone $origens)
            ->join('lancamentos as l', 'l.id', '=', 's.lancamento_id')
            ->join('faixas_lancamento as f', 'f.lancamento_id', '=', 'l.id')
            ->join('musicas as m', 'm.id', '=', 'f.musica_id')
            ->where('t.identificador', 'lancamento')
            ->whereNull('l.deleted_at')
            ->whereNull('m.deleted_at')
            ->select('m.id as musica_id', 's.id as seccao_id', 'p.id as metal_thursday_id', 'p.data', 'l.titulo as lancamento', 'f.id as faixa_id');

        if ($identificadores !== null) {
            $individuais->whereIntegerInRaw('m.id', $identificadores);
            $faixas->whereIntegerInRaw('m.id', $identificadores);
        }

        return DB::query()
            ->fromSub($individuais->union($faixas), 'origens');
    }
}
