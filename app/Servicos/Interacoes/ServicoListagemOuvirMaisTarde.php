<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Enumeracoes\ModoVisualizacaoLigacao;
use App\Enumeracoes\PlataformaLigacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\LigacaoSeccaoMetalThursday;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Musica\ServicoApresentacaoArtistas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * Consulta os conteúdos da lista pessoal de audição.
 *
 * Todas as consultas são limitadas ao proprietário da lista.
 * Os guardados indisponíveis permanecem acessíveis para remoção.
 *
 * @since 2.0.0
 */
final class ServicoListagemOuvirMaisTarde
{
    /**
     * @return Builder<ConteudoOuvirMaisTarde>
     */
    private function consultaDoUtilizador(
        int $identificadorUtilizador,
    ): Builder {
        if ($identificadorUtilizador < 1) {
            throw new InvalidArgumentException(
                'Identificador de utilizador inválido.',
            );
        }

        return ConteudoOuvirMaisTarde::query()
            ->where('utilizador_id', $identificadorUtilizador);
    }

    /**
     * Obtém os totais por tipo numa única consulta.
     *
     * @return array{todos: int, metal_thursday: int, lancamento: int, musica: int}
     */
    public function contarPorTipo(
        int $identificadorUtilizador,
    ): array {
        $totais = $this->consultaDoUtilizador(
            $identificadorUtilizador,
        )
            ->selectRaw(
                'COUNT(*) AS todos, '
                .'COUNT(metal_thursday_id) AS metal_thursday, '
                .'COUNT(lancamento_id) AS lancamento, '
                .'COUNT(musica_id) AS musica',
            )
            ->toBase()
            ->first();

        return [
            'todos' => (int) ($totais->todos ?? 0),
            'metal_thursday' => (int) ($totais->metal_thursday ?? 0),
            'lancamento' => (int) ($totais->lancamento ?? 0),
            'musica' => (int) ($totais->musica ?? 0),
        ];
    }

    /**
     * Resolve as origens disponíveis dos guardados pedidos.
     *
     * Não devolve origens de guardados pertencentes a terceiros.
     * Os guardados indisponíveis mantêm uma entrada no resultado.
     *
     * @param  list<int>  $identificadoresRegistos
     * @return array<int, array{
     *     tipo_origem: string,
     *     identificador_origem: int|null,
     *     total_origens: int
     * }>
     */
    public function obterOrigensDisponiveis(
        int $identificadorUtilizador,
        array $identificadoresRegistos,
    ): array {
        $consulta = $this->consultaDoUtilizador(
            $identificadorUtilizador,
        );

        if (count($identificadoresRegistos) > 50) {
            throw new InvalidArgumentException(
                'Demasiados guardados para resolver.',
            );
        }

        foreach ($identificadoresRegistos as $identificador) {
            if ($identificador < 1) {
                throw new InvalidArgumentException(
                    'Identificador de guardado inválido.',
                );
            }
        }

        if ($identificadoresRegistos === []) {
            return [];
        }

        $registos = $consulta
            ->whereIntegerInRaw('id', $identificadoresRegistos)
            ->get([
                'id',
                'metal_thursday_id',
                'lancamento_id',
                'musica_id',
            ]);

        $resultado = [];

        foreach ([
            'metal_thursday',
            'lancamento',
            'musica',
        ] as $tipo) {
            $identificadores = [];

            foreach ($registos as $registo) {
                $identificador = match ($tipo) {
                    'metal_thursday' => $registo->metal_thursday_id,
                    'lancamento' => $registo->lancamento_id,
                    'musica' => $registo->musica_id,
                };

                if ($identificador !== null) {
                    $identificadores[$registo->id] = $identificador;
                }
            }

            if ($identificadores === []) {
                continue;
            }

            $origens = $tipo === 'metal_thursday'
                ? $this->obterPublicacoesDisponiveis(
                    array_values($identificadores),
                )
                : $this->obterSeccoesDisponiveis(
                    $tipo,
                    array_values($identificadores),
                );

            foreach ($identificadores as $registo => $conteudo) {
                $resultado[$registo] = [
                    'tipo_origem' => $tipo === 'metal_thursday'
                        ? 'metal-thursday'
                        : 'seccao-metal-thursday',
                    'identificador_origem' => $origens[$conteudo]['identificador'] ?? null,
                    'total_origens' => $origens[$conteudo]['total'] ?? 0,
                ];
            }
        }

        return $resultado;
    }

    /**
     * @param  list<int>  $identificadores
     * @return array<int, array{identificador: int, total: int}>
     */
    private function obterPublicacoesDisponiveis(
        array $identificadores,
    ): array {
        $resultado = [];

        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->whereIntegerInRaw('id', $identificadores)
            ->get(['id']);

        foreach ($publicacoes as $publicacao) {
            $resultado[$publicacao->id] = [
                'identificador' => $publicacao->id,
                'total' => 1,
            ];
        }

        return $resultado;
    }

    /**
     * @param  list<int>  $identificadores
     * @return array<int, array{identificador: int, total: int}>
     */
    private function obterSeccoesDisponiveis(
        string $tipo,
        array $identificadores,
    ): array {
        $campo = match ($tipo) {
            'lancamento' => 'lancamento_id',
            'musica' => 'musica_id',
            default => throw new InvalidArgumentException(
                'Tipo de conteúdo musical inválido.',
            ),
        };

        $origens = $this->consultaSeccoesDisponiveis($tipo)
            ->whereIntegerInRaw($campo, $identificadores)
            ->selectRaw(
                $campo.' AS conteudo_id, '
                .'MIN(id) AS origem_id, '
                .'COUNT(*) AS total_origens',
            )
            ->groupBy($campo)
            ->toBase()
            ->get();

        $resultado = [];

        foreach ($origens as $origem) {
            $resultado[(int) $origem->conteudo_id] = [
                'identificador' => (int) $origem->origem_id,
                'total' => (int) $origem->total_origens,
            ];
        }

        return $resultado;
    }

    /**
     * @return Builder<SeccaoMetalThursday>
     */
    private function consultaSeccoesDisponiveis(
        string $tipo,
    ): Builder {
        $tabela = match ($tipo) {
            'lancamento' => 'lancamentos',
            'musica' => 'musicas',
            default => throw new InvalidArgumentException(
                'Tipo de conteúdo musical inválido.',
            ),
        };

        return SeccaoMetalThursday::query()
            ->whereHas(
                'metalThursday',
                static fn (Builder $consulta): Builder => $consulta
                    ->publicadas()
                    ->whereNull('metal_thursdays.deleted_at'),
            )
            ->whereHas(
                'tipoSeccao',
                static fn (Builder $consulta): Builder => $consulta
                    ->where('identificador', $tipo)
                    ->where('exige_detalhes', true),
            )
            ->whereHas(
                $tipo,
                static fn (Builder $consulta): Builder => $consulta
                    ->whereNull($tabela.'.deleted_at'),
            );
    }

    /**
     * @param  list<int>  $identificadores
     * @return array<int, SeccaoMetalThursday>
     */
    private function obterSeccoesReferencia(
        string $tipo,
        array $identificadores,
        int $identificadorUtilizador,
    ): array {
        if ($identificadores === []) {
            return [];
        }

        $resultado = [];

        $seccoes = $this->consultaSeccoesDisponiveis($tipo)
            ->whereIntegerInRaw('id', $identificadores)
            ->with(['ligacoes', 'artista'])
            ->withExists([
                'audicoes as ouvido_pessoal' => static fn (Builder $consulta): Builder => $consulta
                    ->where('utilizador_id', $identificadorUtilizador),
            ])
            ->get();

        foreach ($seccoes as $seccao) {
            $resultado[$seccao->id] = $seccao;
        }

        return $resultado;
    }

    /**
     * @return list<array{url: string, etiqueta: string}>
     */
    private function prepararLigacoes(
        SeccaoMetalThursday $seccao,
        Utilizador $utilizador,
    ): array {
        $resultado = [];

        foreach ($seccao->ligacoes as $ligacao) {
            if ($utilizador->modoVisualizacaoLigacao(
                $ligacao->plataforma,
            ) === ModoVisualizacaoLigacao::Ocultar) {
                continue;
            }

            try {
                $validacao = new LigacaoSeccaoMetalThursday;
                $validacao->url = $ligacao->url;
            } catch (InvalidArgumentException) {
                continue;
            }

            $etiqueta = trim($ligacao->etiqueta ?? '');

            $resultado[] = [
                'url' => $validacao->url,
                'etiqueta' => $ligacao->plataforma === PlataformaLigacao::Outro
                    ? ($etiqueta !== '' ? $etiqueta : 'Ligação externa')
                    : $ligacao->plataforma->nomeLigacao($validacao->url),
            ];
        }

        return $resultado;
    }

    /**
     * Prepara exclusivamente os metadados dos guardados do proprietário.
     *
     * Os conteúdos indisponíveis não expõem metadados nem origens privadas.
     *
     * @param  list<int>  $identificadoresRegistos
     * @return array<int, array{
     *     tipo: string,
     *     titulo: string,
     *     artistas: list<string>,
     *     artistas_apresentacao: list<array{nome: string, identificador: int|null}>,
     *     ano: int|null,
     *     guardado_em: string|null,
     *     metal_thursday_id: int|null,
     *     data_publicacao: string|null,
     *     titulo_publicacao: string|null,
     *     ouvido: bool|null,
     *     ligacoes: list<array{url: string, etiqueta: string}>,
     *     disponivel: bool,
     *     tipo_origem: string,
     *     identificador_origem: int|null,
     *     total_origens: int
     * }>
     */
    public function obterDadosApresentacao(
        int $identificadorUtilizador,
        array $identificadoresRegistos,
    ): array {
        $origens = $this->obterOrigensDisponiveis(
            $identificadorUtilizador,
            $identificadoresRegistos,
        );

        if ($origens === []) {
            return [];
        }

        $registos = $this->consultaDoUtilizador(
            $identificadorUtilizador,
        )
            ->whereIntegerInRaw('id', array_keys($origens))
            ->get();

        $idsPublicacoes = [];
        $idsLancamentos = [];
        $idsMusicas = [];
        $idsSeccoesLancamentos = [];
        $idsSeccoesMusicas = [];

        foreach ($registos as $registo) {
            $identificadorOrigem = $origens[$registo->id]['identificador_origem'];

            if ($identificadorOrigem === null) {
                continue;
            }

            if ($registo->metal_thursday_id !== null) {
                $idsPublicacoes[] = $registo->metal_thursday_id;
            } elseif ($registo->lancamento_id !== null) {
                $idsLancamentos[] = $registo->lancamento_id;
                $idsSeccoesLancamentos[] = $identificadorOrigem;
            } elseif ($registo->musica_id !== null) {
                $idsMusicas[] = $registo->musica_id;
                $idsSeccoesMusicas[] = $identificadorOrigem;
            }
        }

        $seccoes = $this->obterSeccoesReferencia(
            'lancamento',
            $idsSeccoesLancamentos,
            $identificadorUtilizador,
        ) + $this->obterSeccoesReferencia(
            'musica',
            $idsSeccoesMusicas,
            $identificadorUtilizador,
        );

        foreach ($seccoes as $seccao) {
            $idsPublicacoes[] = $seccao->metal_thursday_id;
        }

        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->whereIntegerInRaw('id', $idsPublicacoes)
            ->with('edicao')
            ->withExists([
                'audicoes as ouvido_pessoal' => static fn (Builder $consulta): Builder => $consulta
                    ->where('utilizador_id', $identificadorUtilizador),
            ])
            ->get();

        MetalThursday::carregarNumerosSemanaNaEdicao($publicacoes);

        $publicacoes = $publicacoes->keyBy('id');

        $lancamentos = Lancamento::query()
            ->whereIntegerInRaw('id', $idsLancamentos)
            ->with('artistas')
            ->get()
            ->keyBy('id');

        $musicas = Musica::query()
            ->whereIntegerInRaw('id', $idsMusicas)
            ->with('artistas')
            ->get()
            ->keyBy('id');

        $resultado = [];

        $utilizador = Utilizador::query()->findOrFail(
            $identificadorUtilizador,
        );

        $origensAtuais = $this->obterOrigensDisponiveis(
            $identificadorUtilizador,
            array_keys($origens),
        );

        foreach ($registos as $registo) {
            $origem = $origens[$registo->id];
            $origemAtual = $origensAtuais[$registo->id] ?? null;

            if ($origemAtual === null) {
                continue;
            }

            $tipo = match (true) {
                $registo->metal_thursday_id !== null => 'metal_thursday',
                $registo->lancamento_id !== null => 'lancamento',
                default => 'musica',
            };

            $conteudo = match ($tipo) {
                'metal_thursday' => $publicacoes->get(
                    $registo->metal_thursday_id,
                ),
                'lancamento' => $lancamentos->get(
                    $registo->lancamento_id,
                ),
                default => $musicas->get(
                    $registo->musica_id,
                ),
            };

            $identificadorOrigem = $origem['identificador_origem'];

            $seccao = $tipo !== 'metal_thursday'
                && $identificadorOrigem !== null
                ? ($seccoes[$identificadorOrigem] ?? null)
                : null;

            $publicacao = $tipo === 'metal_thursday'
                ? $publicacoes->get($registo->metal_thursday_id)
                : ($seccao !== null
                    ? $publicacoes->get($seccao->metal_thursday_id)
                    : null);

            $identidadeValida = match ($tipo) {
                'metal_thursday' => $publicacao !== null
                    && $publicacao->id === $identificadorOrigem,
                'lancamento' => $seccao !== null
                    && $seccao->lancamento_id === $registo->lancamento_id,
                default => $seccao !== null
                    && $seccao->musica_id === $registo->musica_id,
            };

            $disponivel = $conteudo !== null
                && $publicacao !== null
                && $identificadorOrigem !== null
                && $identidadeValida
                && $origemAtual['identificador_origem'] === $identificadorOrigem;

            $dataPublicacao = $publicacao?->data;

            $titulo = 'Conteúdo indisponível';
            $artistas = [];
            $artistasApresentacao = [];
            $ano = null;
            $tituloPublicacao = null;

            if ($disponivel && $publicacao !== null) {
                $tituloPublicacao = $publicacao->edicao->nome
                    ?? 'MetalThursday';

                if ($publicacao->numero_semana_na_edicao !== null) {
                    $tituloPublicacao .= ' — Semana '
                        .$publicacao->numero_semana_na_edicao;
                }

                if ($dataPublicacao instanceof \DateTimeInterface) {
                    $tituloPublicacao .= ' ('
                        .$dataPublicacao->format('d/m/Y').')';
                }
            }

            if ($disponivel) {
                if ($conteudo instanceof MetalThursday) {
                    $titulo = filled($conteudo->nome)
                        ? $conteudo->nome
                        : 'MetalThursday';
                } elseif (
                    $conteudo instanceof Lancamento
                    || $conteudo instanceof Musica
                ) {
                    $titulo = $conteudo->titulo;

                    $artistasApresentacao = ServicoApresentacaoArtistas::preparar($conteudo->artistas);
                    $artistas = array_column($artistasApresentacao, 'nome');

                    $artistas = array_values(array_unique($artistas));

                    sort($artistas, SORT_STRING);

                    $artistaReferencia = $seccao?->artista;
                    $nomeArtista = $artistaReferencia?->nome;

                    if ($artistas === [] && $artistaReferencia !== null && filled($nomeArtista)) {
                        $artistas[] = $nomeArtista;
                        $artistasApresentacao = ServicoApresentacaoArtistas::preparar([$artistaReferencia]);
                    }

                    $ano = $seccao?->ano;

                    if ($ano === null && $conteudo instanceof Lancamento) {
                        $ano = $conteudo->ano_original;
                    }
                }
            }

            $resultado[$registo->id] = [
                'tipo' => $tipo,
                'titulo' => $titulo,
                'artistas' => $artistas,
                'artistas_apresentacao' => $artistasApresentacao,
                'ano' => $ano,
                'guardado_em' => $registo->created_at?->toIso8601String(),
                'metal_thursday_id' => $disponivel
                    ? $publicacao?->id
                    : null,
                'data_publicacao' => $disponivel && $dataPublicacao instanceof \DateTimeInterface
                    ? $dataPublicacao->format('Y-m-d')
                    : null,
                'titulo_publicacao' => $tituloPublicacao,
                'ouvido' => $disponivel
                    ? (bool) ($seccao ?? $publicacao)?->getAttribute('ouvido_pessoal')
                    : null,
                'ligacoes' => $disponivel && $seccao !== null
                    ? $this->prepararLigacoes($seccao, $utilizador)
                    : [],
                'disponivel' => $disponivel,
                'tipo_origem' => $origem['tipo_origem'],
                'identificador_origem' => $disponivel
                    ? $origem['identificador_origem']
                    : null,
                'total_origens' => $disponivel
                    ? $origemAtual['total_origens']
                    : 0,
            ];
        }

        return $resultado;
    }

    /**
     * Apresenta as ocorrências disponíveis de um guardado pessoal.
     *
     * @return LengthAwarePaginator<int, SeccaoMetalThursday>
     */
    public function paginarOcorrencias(
        int $identificadorUtilizador,
        int $identificadorRegisto,
        int $pagina = 1,
    ): LengthAwarePaginator {
        if ($identificadorRegisto < 1 || $pagina < 1) {
            throw new InvalidArgumentException(
                'Identificador ou página inválidos.',
            );
        }

        return $this->consultaOcorrencias(
            $identificadorUtilizador,
            $identificadorRegisto,
        )->paginate(20, ['*'], 'page', $pagina);
    }

    /**
     * Revalida em lote as ocorrências da página antes da apresentação.
     *
     * @param  LengthAwarePaginator<int, SeccaoMetalThursday>  $ocorrencias
     */
    public function revalidarOcorrencias(
        int $identificadorUtilizador,
        int $identificadorRegisto,
        LengthAwarePaginator $ocorrencias,
    ): void {
        $identificadores = [];

        foreach ($ocorrencias as $seccao) {
            $identificadores[] = $seccao->id;
        }

        if ($identificadores === []) {
            return;
        }

        $ocorrencias->setCollection(
            $this->consultaOcorrencias(
                $identificadorUtilizador,
                $identificadorRegisto,
            )
                ->whereIntegerInRaw('id', $identificadores)
                ->get(),
        );
    }

    /**
     * @return Builder<SeccaoMetalThursday>
     */
    private function consultaOcorrencias(
        int $identificadorUtilizador,
        int $identificadorRegisto,
    ): Builder {
        $registo = $this->consultaDoUtilizador($identificadorUtilizador)
            ->whereKey($identificadorRegisto)
            ->firstOrFail();

        if ($registo->lancamento_id !== null) {
            $tipo = 'lancamento';
            $campo = 'lancamento_id';
            $identificador = $registo->lancamento_id;
        } elseif ($registo->musica_id !== null) {
            $tipo = 'musica';
            $campo = 'musica_id';
            $identificador = $registo->musica_id;
        } else {
            abort(404);
        }

        return $this->consultaSeccoesDisponiveis($tipo)
            ->where($campo, $identificador)
            ->with('metalThursday')
            ->withExists([
                'audicoes as ouvido_pessoal' => static fn (Builder $consulta): Builder => $consulta
                    ->where('utilizador_id', $identificadorUtilizador),
            ])
            ->orderBy('id');
    }

    /**
     * @return Builder<Lancamento>
     */
    private function consultaLancamentosDisponiveis(): Builder
    {
        return Lancamento::query()->whereExists(
            $this->consultaSeccoesDisponiveis('lancamento')
                ->whereColumn(
                    'seccoes_metal_thursday.lancamento_id',
                    'lancamentos.id',
                )
                ->selectRaw('1')
                ->toBase(),
        );
    }

    /**
     * @return Builder<Musica>
     */
    private function consultaMusicasDisponiveis(): Builder
    {
        return Musica::query()->whereExists(
            $this->consultaSeccoesDisponiveis('musica')
                ->whereColumn(
                    'seccoes_metal_thursday.musica_id',
                    'musicas.id',
                )
                ->selectRaw('1')
                ->toBase(),
        );
    }

    /**
     * @param  Builder<ConteudoOuvirMaisTarde>  $consulta
     */
    private function aplicarPesquisa(
        Builder $consulta,
        ?string $pesquisa,
    ): void {
        if ($pesquisa === null) {
            return;
        }

        if (! mb_check_encoding($pesquisa, 'UTF-8')) {
            throw new InvalidArgumentException(
                'Pesquisa com codificação inválida.',
            );
        }

        $pesquisa = trim($pesquisa);

        if ($pesquisa === '') {
            return;
        }

        if (mb_strlen($pesquisa) > 100) {
            throw new InvalidArgumentException(
                'Pesquisa demasiado extensa.',
            );
        }

        $padrao = '%'.strtr($pesquisa, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_',
        ]).'%';

        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->whereRaw(
                "COALESCE(NULLIF(TRIM(nome), ''), 'MetalThursday') LIKE ? ESCAPE '!'",
                [$padrao],
            )
            ->select('id');

        $correspondenciaMusical = function (
            Builder $grupo,
        ) use ($padrao): void {
            $tipo = $grupo->getModel() instanceof Lancamento
                ? 'lancamento'
                : 'musica';

            $campo = $tipo === 'lancamento'
                ? 'lancamento_id'
                : 'musica_id';

            $tabela = $tipo === 'lancamento'
                ? 'lancamentos'
                : 'musicas';

            $grupo
                ->whereRaw(
                    "titulo LIKE ? ESCAPE '!'",
                    [$padrao],
                )
                ->orWhereHas(
                    'artistas',
                    static fn (Builder $artista): Builder => $artista->whereRaw(
                        "artistas.nome LIKE ? ESCAPE '!'",
                        [$padrao],
                    ),
                )
                ->orWhereExists(
                    $this->consultaSeccoesDisponiveis($tipo)
                        ->whereColumn(
                            'seccoes_metal_thursday.'.$campo,
                            $tabela.'.id',
                        )
                        ->whereHas(
                            'artista',
                            static fn (Builder $artista): Builder => $artista
                                ->whereRaw(
                                    "artistas.nome LIKE ? ESCAPE '!'",
                                    [$padrao],
                                ),
                        )
                        ->selectRaw('1')
                        ->toBase(),
                );
        };

        $lancamentos = $this->consultaLancamentosDisponiveis()
            ->where($correspondenciaMusical)
            ->select('id');

        $musicas = $this->consultaMusicasDisponiveis()
            ->where($correspondenciaMusical)
            ->select('id');

        $consulta->where(
            static function (Builder $grupo) use (
                $publicacoes,
                $lancamentos,
                $musicas,
            ): void {
                $grupo
                    ->whereIn('metal_thursday_id', $publicacoes)
                    ->orWhereIn('lancamento_id', $lancamentos)
                    ->orWhereIn('musica_id', $musicas);
            },
        );
    }

    /**
     * @param  Builder<ConteudoOuvirMaisTarde>  $consulta
     */
    private function aplicarOrdenacao(
        Builder $consulta,
        string $ordenacao,
    ): void {
        if (! in_array($ordenacao, [
            'recentes',
            'antigos',
            'alfabetica_asc',
            'alfabetica_desc',
        ], true)) {
            throw new InvalidArgumentException(
                'Ordenação inválida.',
            );
        }

        if (in_array($ordenacao, ['recentes', 'antigos'], true)) {
            $direcao = $ordenacao === 'recentes' ? 'desc' : 'asc';

            $consulta
                ->orderBy('created_at', $direcao)
                ->orderBy('id', $direcao);

            return;
        }

        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->whereColumn(
                'metal_thursdays.id',
                'conteudos_ouvir_mais_tarde.metal_thursday_id',
            )
            ->selectRaw(
                "COALESCE(NULLIF(TRIM(nome), ''), 'MetalThursday')",
            );

        $lancamentos = $this->consultaLancamentosDisponiveis()
            ->whereColumn(
                'lancamentos.id',
                'conteudos_ouvir_mais_tarde.lancamento_id',
            )
            ->select('titulo');

        $musicas = $this->consultaMusicasDisponiveis()
            ->whereColumn(
                'musicas.id',
                'conteudos_ouvir_mais_tarde.musica_id',
            )
            ->select('titulo');

        $consulta
            ->select('conteudos_ouvir_mais_tarde.*')
            ->selectSub($publicacoes, 'titulo_publicacao')
            ->selectSub($lancamentos, 'titulo_lancamento')
            ->selectSub($musicas, 'titulo_musica')
            ->orderByRaw(
                'COALESCE(titulo_publicacao, titulo_lancamento, titulo_musica) IS NULL',
            );

        if ($ordenacao === 'alfabetica_asc') {
            $consulta->orderByRaw(
                'COALESCE(titulo_publicacao, titulo_lancamento, titulo_musica) ASC',
            );
        } else {
            $consulta->orderByRaw(
                'COALESCE(titulo_publicacao, titulo_lancamento, titulo_musica) DESC',
            );
        }

        $consulta->orderByDesc('id');
    }

    /**
     * Obtém uma página da lista pessoal com ordenação determinística.
     *
     * @return LengthAwarePaginator<int, ConteudoOuvirMaisTarde>
     */
    public function paginar(
        int $identificadorUtilizador,
        string $tipo = 'todos',
        int $pagina = 1,
        int $porPagina = 20,
        string $ordenacao = 'recentes',
        ?string $pesquisa = null,
    ): LengthAwarePaginator {
        if ($pagina < 1 || $porPagina < 1 || $porPagina > 50) {
            throw new InvalidArgumentException(
                'Parâmetros de paginação inválidos.',
            );
        }

        $campo = match ($tipo) {
            'todos' => null,
            'metal_thursday' => 'metal_thursday_id',
            'lancamento' => 'lancamento_id',
            'musica' => 'musica_id',
            default => throw new InvalidArgumentException(
                'Tipo de conteúdo inválido.',
            ),
        };

        $consulta = $this->consultaDoUtilizador(
            $identificadorUtilizador,
        );

        if ($campo !== null) {
            $consulta->whereNotNull($campo);
        }

        $this->aplicarPesquisa($consulta, $pesquisa);
        $this->aplicarOrdenacao($consulta, $ordenacao);

        return $consulta->paginate(
            $porPagina,
            ['*'],
            'page',
            $pagina,
        );
    }
}
