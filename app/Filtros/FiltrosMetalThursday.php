<?php

declare(strict_types=1);

namespace App\Filtros;

use App\Enumeracoes\DirecaoOrdenacao;
use App\Enumeracoes\EstadoAudicaoMetalThursday;
use App\Enumeracoes\OrdenacaoMetalThursday;
use App\Enumeracoes\RespostaBinaria;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Genero;
use App\Servicos\MetalThursday\ServicoProgressoAudicao;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Aplica filtros e ordenações às consultas de MetalThursdays e secções.
 *
 * Suporta exclusivamente consultas dos modelos `MetalThursday` e
 * `SeccaoMetalThursday`.
 *
 * @since 1.0.0
 */
final class FiltrosMetalThursday
{
    /**
     * Nome público do parâmetro utilizado pela pesquisa textual.
     *
     * @var string
     *
     * @since 2.0.0
     */
    public const PARAMETRO_PESQUISA =
        'pesquisa';

    /**
     * Carácter utilizado para escapar os metacaracteres do operador LIKE.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const CARACTERE_ESCAPE_PESQUISA =
        '!';

    /**
     * Mapa dos parâmetros de filtro para os respetivos métodos.
     *
     * A lista impede que parâmetros arbitrários do pedido possam invocar
     * métodos internos da classe.
     *
     * @var array<string, non-empty-string>
     *
     * @since 2.0.0
     */
    private const MAPA_FILTROS = [
        'filtro_autor' => 'filtrarPorAutor',
        'filtro_artista' => 'filtrarPorArtista',
        'filtro_autoria_utilizador' => 'filtrarPorAutoriaDoUtilizador',
        'filtro_data_ate' => 'filtrarPorDataAte',
        'filtro_data_desde' => 'filtrarPorDataDesde',
        'filtro_data' => 'filtrarPorData',
        'filtro_edicao' => 'filtrarPorEdicao',
        'filtro_nomeacao' => 'filtrarPorNomeacaoDoUtilizador',
        'filtro_genero' => 'filtrarPorGenero',
        'filtro_avaliacao' => 'filtrarPorAvaliacaoDoUtilizador',
        'filtro_audicao' => 'filtrarPorAudicaoDoUtilizador',
        'filtro_estado_audicao' => 'filtrarPorEstadoAudicao',
        'filtro_guardados' => 'filtrarPorGuardados',
        'filtro_conteudos_guardados' => 'filtrarPorConteudosGuardados',
    ];

    /**
     * Modelos que podem ser filtrados por esta classe.
     *
     * @var array<int, class-string<Model>>
     *
     * @since 2.0.0
     */
    private const MODELOS_SUPORTADOS = [
        MetalThursday::class,
        SeccaoMetalThursday::class,
    ];

    /**
     * Alias do agregado médio carregado pelas consultas da listagem.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const COLUNA_CLASSIFICACAO_MEDIA =
        'avaliacoes_avg_pontuacao';

    /**
     * Alias da classificação atribuída pelo utilizador autenticado.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const COLUNA_CLASSIFICACAO_UTILIZADOR =
        'classificacao_utilizador';

    /**
     * Alias da data da MetalThursday associada a uma secção.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const COLUNA_DATA_METAL_THURSDAY =
        'data_metal_thursday';

    /**
     * Pedido HTTP que contém os parâmetros dos filtros e da ordenação.
     *
     * @since 1.0.0
     */
    private readonly Request $pedido;

    private ?EstadoAudicaoMetalThursday $estadoAudicaoAplicado = null;

    private ?RespostaBinaria $guardadosAplicado = null;

    private ?RespostaBinaria $conteudosGuardadosAplicado = null;

    private bool $generoAplicado = false;

    /**
     * Construtor de consultas ao qual são aplicados os filtros.
     *
     * @var Builder<covariant Model>
     *
     * @since 1.0.0
     */
    private Builder $construtor;

    /**
     * Nome completo da classe do modelo associado à consulta.
     *
     * @var class-string<Model>
     *
     * @since 1.0.0
     */
    private string $classeModelo;

    /**
     * Cria o serviço de filtragem.
     *
     * @param  Request  $pedido  Pedido HTTP.
     *
     * @since 1.0.0
     */
    public function __construct(
        Request $pedido,
    ) {
        $this->pedido = $pedido;
    }

    /**
     * Aplica a pesquisa textual, os filtros e a ordenação à consulta.
     *
     * @param  Builder<covariant Model>  $construtor  Construtor da consulta.
     * @return Builder<covariant Model> Consulta com pesquisa, filtros e
     *                                  ordenação aplicados.
     *
     * @since 1.0.0
     */
    public function aplicar(
        Builder $construtor,
    ): Builder {
        $this->construtor =
            $construtor;

        $this->classeModelo = $construtor
            ->getModel()::class;

        $this->estadoAudicaoAplicado = null;
        $this->guardadosAplicado = null;
        $this->conteudosGuardadosAplicado = null;
        $this->generoAplicado = false;

        $this->garantirModeloSuportado();
        $this->aplicarPesquisaTextual();
        $this->aplicarFiltros();
        $this->aplicarOrdenacao();

        return $this->construtor;
    }

    /**
     * Devolve o estado efetivamente aplicado à última consulta.
     */
    public function obterEstadoAudicaoAplicado(): ?EstadoAudicaoMetalThursday
    {
        return $this->estadoAudicaoAplicado;
    }

    /**
     * Devolve o filtro de guardados efetivamente aplicado.
     */
    public function obterGuardadosAplicado(): ?RespostaBinaria
    {
        return $this->guardadosAplicado;
    }

    /**
     * Devolve o filtro de conteúdos guardados efetivamente aplicado.
     */
    public function obterConteudosGuardadosAplicado(): ?RespostaBinaria
    {
        return $this->conteudosGuardadosAplicado;
    }

    /**
     * Prepara a consulta dos atrasos elegíveis para a vista completa.
     *
     * Uma reserva não representa conteúdo publicado e, por isso, não
     * participa em pesquisas ou filtros relativos ao conteúdo e às
     * interações sociais.
     *
     * @return Builder<ReservaMetalThursday>|null
     *
     * @since 2.0.0
     */
    public function obterConsultaAtrasos(
        int $identificadorUtilizador,
    ): ?Builder {
        $ordenacao = OrdenacaoMetalThursday::tentarCriar(
            $this->pedido->query('ordenar_por'),
        ) ?? OrdenacaoMetalThursday::Data;

        if (
            $ordenacao !== OrdenacaoMetalThursday::Data
            || $this->normalizarPesquisa(
                $this->pedido->query(self::PARAMETRO_PESQUISA),
            ) !== null
        ) {
            return null;
        }

        // O género só exclui atrasos se tiver sido aplicado à
        // consulta das publicações pelo método aplicar().
        if (
            $this->converterParaIdentificador(
                $this->pedido->query('filtro_artista'),
            ) !== null
            || $this->generoAplicado
        ) {
            return null;
        }

        foreach ([
            'filtro_nomeacao',
            'filtro_avaliacao',
            'filtro_guardados',
            'filtro_conteudos_guardados',
        ] as $parametro) {
            if ($this->converterParaBooleano(
                $this->pedido->query($parametro),
            ) !== null) {
                return null;
            }
        }

        $estadoAudicao = EstadoAudicaoMetalThursday::tentarCriar(
            $this->pedido->query('filtro_estado_audicao'),
        );

        if (
            $estadoAudicao !== null
            && $estadoAudicao !== EstadoAudicaoMetalThursday::Todas
        ) {
            return null;
        }

        $fusoHorario = config('app.timezone');

        if (! is_string($fusoHorario)) {
            throw new \LogicException(
                'O fuso horário da aplicação não é válido.',
            );
        }

        $hoje = CarbonImmutable::today($fusoHorario);

        $consulta = ReservaMetalThursday::query()
            ->whereNull('metal_thursday_id')
            ->where('data', '<', $hoje->toDateString())
            ->whereNotExists(
                MetalThursday::query()
                    ->selectRaw('1')
                    ->whereColumn(
                        'metal_thursdays.data',
                        'reservas_metal_thursday.data',
                    )
                    ->publicadas($hoje)
                    ->toBase(),
            );

        $autor = $this->converterParaIdentificador(
            $this->pedido->query('filtro_autor'),
        );

        if ($autor !== null) {
            $consulta->where('responsavel_id', $autor);
        }

        $autoria = $this->converterParaBooleano(
            $this->pedido->query('filtro_autoria_utilizador'),
        );

        if ($autoria === true) {
            $consulta->where(
                'responsavel_id',
                $identificadorUtilizador,
            );
        } elseif ($autoria === false) {
            $consulta->where(
                static function (Builder $grupo) use (
                    $identificadorUtilizador,
                ): void {
                    $grupo->whereNull('responsavel_id')
                        ->orWhere(
                            'responsavel_id',
                            '!=',
                            $identificadorUtilizador,
                        );
                },
            );
        }

        foreach ([
            'filtro_data' => '=',
            'filtro_data_desde' => '>=',
            'filtro_data_ate' => '<=',
        ] as $parametro => $operador) {
            $data = $this->converterParaData(
                $this->pedido->query($parametro),
            );

            if ($data !== null) {
                $consulta->where(
                    'data',
                    $operador,
                    $data->toDateString(),
                );
            }
        }

        $edicao = $this->converterParaIdentificador(
            $this->pedido->query('filtro_edicao'),
        );

        if ($edicao !== null) {
            $consulta->whereExists(
                Edicao::query()
                    ->selectRaw('1')
                    ->whereKey($edicao)
                    ->whereColumn(
                        'edicoes.data_inicio',
                        '<=',
                        'reservas_metal_thursday.data',
                    )
                    ->where(
                        static function (Builder $grupo): void {
                            $grupo->whereNull('edicoes.data_fim')
                                ->orWhereColumn(
                                    'edicoes.data_fim',
                                    '>=',
                                    'reservas_metal_thursday.data',
                                );
                        },
                    )
                    ->toBase(),
            );
        }

        return $consulta;
    }

    /**
     * Aplica a pesquisa textual à consulta atual.
     *
     * Na vista completa, uma MetalThursday corresponde quando o termo existe
     * no respetivo nome ou numa das suas secções. Na vista simplificada, a
     * correspondência é feita diretamente sobre a secção e sobre o nome da
     * MetalThursday relacionada.
     *
     * @since 2.0.0
     */
    private function aplicarPesquisaTextual(): void
    {
        $pesquisa = $this->normalizarPesquisa(
            $this->pedido->query(
                self::PARAMETRO_PESQUISA,
            ),
        );

        if ($pesquisa === null) {
            return;
        }

        $padrao = $this->criarPadraoPesquisa(
            $pesquisa,
        );

        if ($this->eConsultaDeMetalThursdays()) {
            $this->construtor->where(
                function (
                    Builder $construtor,
                ) use (
                    $padrao,
                ): void {
                    $this->adicionarCorrespondenciaPesquisa(
                        $construtor,
                        $construtor
                            ->getModel()
                            ->qualifyColumn(
                                'nome',
                            ),
                        $padrao,
                    );

                    $construtor->orWhereHas(
                        'seccoes',
                        function (
                            Builder $construtorSeccoes,
                        ) use (
                            $padrao,
                        ): void {
                            $this->aplicarPesquisaNaSeccao(
                                $construtorSeccoes,
                                $padrao,
                            );
                        },
                    );
                },
            );

            return;
        }

        $this->construtor->where(
            function (
                Builder $construtor,
            ) use (
                $padrao,
            ): void {
                $this->aplicarPesquisaNaSeccao(
                    $construtor,
                    $padrao,
                );

                $construtor->orWhereHas(
                    'metalThursday',
                    function (
                        Builder $construtorMetalThursday,
                    ) use (
                        $padrao,
                    ): void {
                        $this->adicionarCorrespondenciaPesquisa(
                            $construtorMetalThursday,
                            $construtorMetalThursday
                                ->getModel()
                                ->qualifyColumn(
                                    'nome',
                                ),
                            $padrao,
                        );
                    },
                );
            },
        );
    }

    /**
     * Aplica as correspondências textuais disponíveis numa secção.
     *
     * O agrupamento explícito impede que os operadores OR interfiram com as
     * restrições introduzidas pelas relações Eloquent ou pelos global scopes.
     *
     * @param  Builder<covariant Model>  $construtor  Consulta das secções.
     * @param  string  $padrao  Padrão LIKE preparado.
     *
     * @since 2.0.0
     */
    private function aplicarPesquisaNaSeccao(
        Builder $construtor,
        string $padrao,
    ): void {
        $construtor->where(
            function (
                Builder $construtorPesquisa,
            ) use (
                $padrao,
            ): void {
                $modelo =
                    $construtorPesquisa->getModel();

                $this->adicionarCorrespondenciaPesquisa(
                    $construtorPesquisa,
                    $modelo->qualifyColumn(
                        'titulo',
                    ),
                    $padrao,
                );

                $this->adicionarCorrespondenciaPesquisa(
                    $construtorPesquisa,
                    $modelo->qualifyColumn(
                        'descricao',
                    ),
                    $padrao,
                    true,
                );

                $construtorPesquisa->orWhereHas(
                    'artista',
                    function (
                        Builder $construtorArtista,
                    ) use (
                        $padrao,
                    ): void {
                        $this->adicionarCorrespondenciaPesquisa(
                            $construtorArtista,
                            $construtorArtista
                                ->getModel()
                                ->qualifyColumn(
                                    'nome',
                                ),
                            $padrao,
                        );
                    },
                );
            },
        );
    }

    /**
     * Adiciona uma correspondência LIKE utilizando parâmetros vinculados.
     *
     * O nome da coluna é sempre obtido internamente através dos modelos
     * suportados. O valor pesquisado nunca é interpolado diretamente no SQL.
     *
     * @param  Builder<covariant Model>  $construtor  Consulta modificada.
     * @param  string  $coluna  Coluna qualificada.
     * @param  string  $padrao  Padrão LIKE preparado.
     * @param  bool  $usarOu  Indica se deve ser utilizado OR.
     *
     * @since 2.0.0
     */
    private function adicionarCorrespondenciaPesquisa(
        Builder $construtor,
        string $coluna,
        string $padrao,
        bool $usarOu = false,
    ): void {
        $expressao = match ($coluna) {
            'metal_thursdays.nome' => "metal_thursdays.nome LIKE ? ESCAPE '!'",

            'seccoes_metal_thursday.titulo' => "seccoes_metal_thursday.titulo LIKE ? ESCAPE '!'",

            'seccoes_metal_thursday.descricao' => "seccoes_metal_thursday.descricao LIKE ? ESCAPE '!'",

            'artistas.nome' => "artistas.nome LIKE ? ESCAPE '!'",

            default => throw new InvalidArgumentException(
                'A coluna indicada não suporta pesquisa textual.',
            ),
        };

        if ($usarOu) {
            $construtor->orWhereRaw(
                $expressao,
                [
                    $padrao,
                ],
            );

            return;
        }

        $construtor->whereRaw(
            $expressao,
            [
                $padrao,
            ],
        );
    }

    /**
     * Normaliza o termo recebido para pesquisa.
     *
     * Valores estruturados, texto UTF-8 inválido e pesquisas vazias são
     * ignorados. Espaços consecutivos são reduzidos a um único espaço.
     *
     * @param  mixed  $valor  Valor recebido no pedido.
     * @return string|null Pesquisa normalizada ou nulo.
     *
     * @since 2.0.0
     */
    private function normalizarPesquisa(
        mixed $valor,
    ): ?string {
        if (
            ! is_string($valor)
            || preg_match(
                '//u',
                $valor,
            ) !== 1
        ) {
            return null;
        }

        $valor = trim(
            $valor,
        );

        if ($valor === '') {
            return null;
        }

        $valorNormalizado = preg_replace(
            '/\s+/u',
            ' ',
            $valor,
        );

        if (! is_string($valorNormalizado)) {
            return null;
        }

        $valorNormalizado = trim(
            $valorNormalizado,
        );

        return $valorNormalizado !== ''
            ? $valorNormalizado
            : null;
    }

    /**
     * Cria o padrão utilizado pelo operador LIKE.
     *
     * O próprio carácter de escape é tratado antes de `%` e `_`, impedindo
     * que valores fornecidos pelo utilizador alterem a semântica da pesquisa.
     *
     * @param  string  $pesquisa  Pesquisa normalizada.
     * @return string Padrão para correspondência parcial.
     *
     * @since 2.0.0
     */
    private function criarPadraoPesquisa(
        string $pesquisa,
    ): string {
        $caractereEscape =
            self::CARACTERE_ESCAPE_PESQUISA;

        $pesquisaEscapada = str_replace(
            [
                $caractereEscape,
                '%',
                '_',
            ],
            [
                $caractereEscape.$caractereEscape,
                $caractereEscape.'%',
                $caractereEscape.'_',
            ],
            $pesquisa,
        );

        return '%'.$pesquisaEscapada.'%';
    }

    /**
     * Aplica os filtros explicitamente permitidos.
     *
     * @since 2.0.0
     */
    private function aplicarFiltros(): void
    {
        foreach (
            self::MAPA_FILTROS as $parametro => $metodo
        ) {
            $valor = $this->pedido->query(
                $parametro,
            );

            if (! $this->valorPodeSerAplicado($valor)) {
                continue;
            }

            $this->{$metodo}(
                $valor,
            );
        }
    }

    /**
     * Aplica a ordenação pedida à consulta.
     *
     * São utilizadas a data e a direção descendente quando os valores
     * recebidos não são reconhecidos.
     *
     * @since 1.0.0
     */
    private function aplicarOrdenacao(): void
    {
        $ordenacao =
            OrdenacaoMetalThursday::tentarCriar(
                $this->pedido->query(
                    'ordenar_por',
                ),
            )
            ?? OrdenacaoMetalThursday::Data;

        $direcao =
            DirecaoOrdenacao::tentarCriar(
                $this->pedido->query(
                    'direcao_ordenacao',
                ),
            )
            ?? DirecaoOrdenacao::Descendente;

        match ($ordenacao) {
            OrdenacaoMetalThursday::Classificacao => $this->ordenarPorClassificacaoMedia(
                $direcao,
            ),

            OrdenacaoMetalThursday::MinhaClassificacao => $this->ordenarPorClassificacaoDoUtilizador(
                $direcao,
            ),

            OrdenacaoMetalThursday::Data => $this->ordenarPorData(
                $direcao,
            ),
        };
    }

    /**
     * Ordena a consulta pela classificação média.
     *
     * Os registos sem classificação são apresentados no fim.
     *
     * @param  DirecaoOrdenacao  $direcao  Direção pretendida.
     *
     * @since 2.0.0
     */
    private function ordenarPorClassificacaoMedia(
        DirecaoOrdenacao $direcao,
    ): void {
        $this->construtor
            ->orderByRaw(
                sprintf(
                    'CASE WHEN %s IS NULL THEN 1 ELSE 0 END ASC',
                    self::COLUNA_CLASSIFICACAO_MEDIA,
                ),
            )
            ->orderBy(
                self::COLUNA_CLASSIFICACAO_MEDIA,
                $direcao->paraSql(),
            );

        $this->adicionarCriterioDesempate(
            $direcao,
        );
    }

    /**
     * Ordena pela classificação atribuída pelo utilizador autenticado.
     *
     * Quando não existe utilizador autenticado, é utilizada a data.
     *
     * @param  DirecaoOrdenacao  $direcao  Direção pretendida.
     *
     * @since 1.0.0
     */
    private function ordenarPorClassificacaoDoUtilizador(
        DirecaoOrdenacao $direcao,
    ): void {
        $identificadorUtilizador =
            $this->obterIdentificadorUtilizador();

        if ($identificadorUtilizador === null) {
            $this->ordenarPorData(
                $direcao,
            );

            return;
        }

        $modelo = $this
            ->construtor
            ->getModel();

        $subconsulta = DB::table(
            'avaliacoes',
        )
            ->select(
                'pontuacao',
            )
            ->whereColumn(
                'avaliavel_id',
                $modelo->getQualifiedKeyName(),
            )
            ->where(
                'tipo_avaliavel',
                $modelo->getMorphClass(),
            )
            ->where(
                'utilizador_id',
                $identificadorUtilizador,
            )
            ->limit(1);

        $this->construtor
            ->addSelect([
                self::COLUNA_CLASSIFICACAO_UTILIZADOR => $subconsulta,
            ])
            ->orderByRaw(
                sprintf(
                    'CASE WHEN %s IS NULL THEN 1 ELSE 0 END ASC',
                    self::COLUNA_CLASSIFICACAO_UTILIZADOR,
                ),
            )
            ->orderBy(
                self::COLUNA_CLASSIFICACAO_UTILIZADOR,
                $direcao->paraSql(),
            );

        $this->adicionarCriterioDesempate(
            $direcao,
        );
    }

    /**
     * Ordena a consulta pela data da MetalThursday.
     *
     * Nas consultas de secções, a data é obtida através de uma subconsulta à
     * MetalThursday relacionada.
     *
     * @param  DirecaoOrdenacao  $direcao  Direção pretendida.
     *
     * @since 1.0.0
     */
    private function ordenarPorData(
        DirecaoOrdenacao $direcao,
    ): void {
        if ($this->eConsultaDeMetalThursdays()) {
            $this->construtor->orderBy(
                $this
                    ->construtor
                    ->getModel()
                    ->qualifyColumn('data'),
                $direcao->paraSql(),
            );

            $this->adicionarCriterioDesempate(
                $direcao,
            );

            return;
        }

        $subconsulta = DB::table(
            'metal_thursdays',
        )
            ->select(
                'data',
            )
            ->whereColumn(
                'metal_thursdays.id',
                'seccoes_metal_thursday.metal_thursday_id',
            )
            ->limit(1);

        $this->construtor
            ->addSelect([
                self::COLUNA_DATA_METAL_THURSDAY => $subconsulta,
            ])
            ->orderBy(
                self::COLUNA_DATA_METAL_THURSDAY,
                $direcao->paraSql(),
            );

        $this->adicionarCriterioDesempate(
            $direcao,
        );
    }

    /**
     * Adiciona o identificador como critério de desempate.
     *
     * @param  DirecaoOrdenacao  $direcao  Direção pretendida.
     *
     * @since 2.0.0
     */
    private function adicionarCriterioDesempate(
        DirecaoOrdenacao $direcao,
    ): void {
        $this->construtor->orderBy(
            $this
                ->construtor
                ->getModel()
                ->getQualifiedKeyName(),
            $direcao->paraSql(),
        );
    }

    /**
     * Filtra os registos por autor.
     *
     * @param  mixed  $valor  Identificador recebido.
     *
     * @since 1.0.0
     */
    private function filtrarPorAutor(
        mixed $valor,
    ): void {
        $identificadorAutor =
            $this->converterParaIdentificador(
                $valor,
            );

        if ($identificadorAutor === null) {
            return;
        }

        $this->aplicarRestricaoNaMetalThursday(
            static fn (
                Builder $construtor,
            ): Builder => $construtor->where(
                'autor_id',
                $identificadorAutor,
            ),
        );
    }

    /**
     * Filtra os registos por artista.
     *
     * @param  mixed  $valor  Identificador recebido.
     *
     * @since 1.0.0
     */
    private function filtrarPorArtista(
        mixed $valor,
    ): void {
        $identificadorArtista =
            $this->converterParaIdentificador(
                $valor,
            );

        if ($identificadorArtista === null) {
            return;
        }

        if ($this->eConsultaDeMetalThursdays()) {
            $this->construtor->whereHas(
                'seccoes',
                static fn (
                    Builder $construtor,
                ): Builder => $construtor->where(
                    'artista_id',
                    $identificadorArtista,
                ),
            );

            return;
        }

        $this->construtor->where(
            'artista_id',
            $identificadorArtista,
        );
    }

    /**
     * Filtra pela autoria do utilizador autenticado.
     *
     * @param  mixed  $valor  Resposta binária recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorAutoriaDoUtilizador(
        mixed $valor,
    ): void {
        $deveCoincidir =
            $this->converterParaBooleano(
                $valor,
            );

        $identificadorUtilizador =
            $this->obterIdentificadorUtilizador();

        if (
            $deveCoincidir === null
            || $identificadorUtilizador === null
        ) {
            return;
        }

        $this->aplicarCorrespondenciaNaMetalThursday(
            'autor_id',
            $identificadorUtilizador,
            $deveCoincidir,
        );
    }

    /**
     * Filtra por data anterior ou igual à data recebida.
     *
     * @param  mixed  $valor  Data recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorDataAte(
        mixed $valor,
    ): void {
        $data = $this->converterParaData(
            $valor,
        );

        if ($data === null) {
            return;
        }

        $this->aplicarRestricaoNaMetalThursday(
            static fn (
                Builder $construtor,
            ): Builder => $construtor->where(
                'data',
                '<=',
                $data->toDateString(),
            ),
        );
    }

    /**
     * Filtra por data posterior ou igual à data recebida.
     *
     * @param  mixed  $valor  Data recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorDataDesde(
        mixed $valor,
    ): void {
        $data = $this->converterParaData(
            $valor,
        );

        if ($data === null) {
            return;
        }

        $this->aplicarRestricaoNaMetalThursday(
            static fn (
                Builder $construtor,
            ): Builder => $construtor->where(
                'data',
                '>=',
                $data->toDateString(),
            ),
        );
    }

    /**
     * Filtra por uma data exata.
     *
     * @param  mixed  $valor  Data recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorData(
        mixed $valor,
    ): void {
        $data = $this->converterParaData(
            $valor,
        );

        if ($data === null) {
            return;
        }

        $this->aplicarRestricaoNaMetalThursday(
            static fn (
                Builder $construtor,
            ): Builder => $construtor->where(
                'data',
                $data->toDateString(),
            ),
        );
    }

    /**
     * Filtra os registos por edição.
     *
     * @param  mixed  $valor  Identificador recebido.
     *
     * @since 1.0.0
     */
    private function filtrarPorEdicao(
        mixed $valor,
    ): void {
        $identificadorEdicao =
            $this->converterParaIdentificador(
                $valor,
            );

        if ($identificadorEdicao === null) {
            return;
        }

        $this->aplicarRestricaoNaMetalThursday(
            static fn (
                Builder $construtor,
            ): Builder => $construtor->where(
                'edicao_id',
                $identificadorEdicao,
            ),
        );
    }

    /**
     * Filtra pela nomeação do utilizador autenticado.
     *
     * @param  mixed  $valor  Resposta binária recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorNomeacaoDoUtilizador(
        mixed $valor,
    ): void {
        $deveCoincidir =
            $this->converterParaBooleano(
                $valor,
            );

        $identificadorUtilizador =
            $this->obterIdentificadorUtilizador();

        if (
            $deveCoincidir === null
            || $identificadorUtilizador === null
        ) {
            return;
        }

        $this->aplicarCorrespondenciaNaMetalThursday(
            'proximo_nomeado_id',
            $identificadorUtilizador,
            $deveCoincidir,
        );
    }

    /**
     * Filtra por género, incluindo os respetivos descendentes.
     *
     * @param  mixed  $valor  Identificador recebido.
     *
     * @since 1.0.0
     */
    private function filtrarPorGenero(
        mixed $valor,
    ): void {
        $identificadorGenero =
            $this->converterParaIdentificador(
                $valor,
            );

        if ($identificadorGenero === null) {
            return;
        }

        $genero = Genero::query()->find(
            $identificadorGenero,
        );

        if ($genero === null) {
            return;
        }

        $this->generoAplicado = true;

        $identificadoresGeneros =
            $genero
                ->obterIdentificadoresComDescendentes();

        if ($this->eConsultaDeMetalThursdays()) {
            $identificadorArtista =
                $this->converterParaIdentificador(
                    $this->pedido->query('filtro_artista'),
                );

            if ($identificadorArtista !== null) {
                $this->construtor->whereHas(
                    'seccoes',
                    static fn (
                        Builder $consulta,
                    ): Builder => $consulta
                        ->where(
                            'artista_id',
                            $identificadorArtista,
                        )
                        ->whereHas(
                            'artista.generos',
                            static fn (
                                Builder $consultaGeneros,
                            ): Builder => $consultaGeneros->whereKey(
                                $identificadoresGeneros,
                            ),
                        ),
                );

                return;
            }

            $this->construtor->whereHas(
                'seccoes.artista.generos',
                static fn (
                    Builder $construtor,
                ): Builder => $construtor->whereKey(
                    $identificadoresGeneros,
                ),
            );

            return;
        }

        $this->construtor->whereHas(
            'artista.generos',
            static fn (
                Builder $construtor,
            ): Builder => $construtor->whereKey(
                $identificadoresGeneros,
            ),
        );
    }

    /**
     * Filtra pela existência de avaliação do utilizador autenticado.
     *
     * @param  mixed  $valor  Resposta binária recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorAvaliacaoDoUtilizador(
        mixed $valor,
    ): void {
        $deveExistir =
            $this->converterParaBooleano(
                $valor,
            );

        $identificadorUtilizador =
            $this->obterIdentificadorUtilizador();

        if (
            $deveExistir === null
            || $identificadorUtilizador === null
        ) {
            return;
        }

        $restricao = static fn (
            Builder $construtor,
        ): Builder => $construtor->where(
            'utilizador_id',
            $identificadorUtilizador,
        );

        if ($deveExistir) {
            $this->construtor->whereHas(
                'avaliacoes',
                $restricao,
            );

            return;
        }

        $this->construtor->whereDoesntHave(
            'avaliacoes',
            $restricao,
        );
    }

    /**
     * Filtra pela existência de audição do utilizador autenticado.
     *
     * @param  mixed  $valor  Resposta binária recebida.
     *
     * @since 1.0.0
     */
    private function filtrarPorAudicaoDoUtilizador(
        mixed $valor,
    ): void {
        if ($this->eConsultaDeMetalThursdays()) {
            return;
        }

        $deveExistir =
            $this->converterParaBooleano(
                $valor,
            );

        $identificadorUtilizador =
            $this->obterIdentificadorUtilizador();

        if (
            $deveExistir === null
            || $identificadorUtilizador === null
        ) {
            return;
        }

        $restricao = static fn (
            Builder $construtor,
        ): Builder => $construtor->where(
            'utilizador_id',
            $identificadorUtilizador,
        );

        if ($deveExistir) {
            $this->construtor->whereHas(
                'audicoes',
                $restricao,
            );

            return;
        }

        $this->construtor->whereDoesntHave(
            'audicoes',
            $restricao,
        );
    }

    /**
     * Filtra pelo progresso de audição da publicação completa.
     *
     * As secções musicais ativas determinam o progresso.
     * Sem secções musicais, prevalece a marcação global manual.
     */
    private function filtrarPorEstadoAudicao(mixed $valor): void
    {
        if (! $this->eConsultaDeMetalThursdays()) {
            return;
        }

        $estado = EstadoAudicaoMetalThursday::tentarCriar($valor);
        $identificadorUtilizador = $this->obterIdentificadorUtilizador();

        if ($estado === null
            || $estado === EstadoAudicaoMetalThursday::Todas
            || $identificadorUtilizador === null) {
            return;
        }

        $this->estadoAudicaoAplicado = $estado;

        $audicaoUtilizador = static fn (Builder $consulta): Builder => $consulta->where('utilizador_id', $identificadorUtilizador);

        $musicais = static fn (Builder $consulta): Builder => $consulta->whereHas(
            'tipoSeccao',
            static fn (Builder $tipo): Builder => $tipo
                ->whereIn(
                    'identificador',
                    ServicoProgressoAudicao::TIPOS_MUSICAIS,
                )
                ->where('exige_detalhes', true),
        );

        $ouvidas = static fn (Builder $consulta): Builder => $musicais($consulta)->whereHas(
            'audicoes',
            $audicaoUtilizador,
        );

        $porOuvir = static fn (Builder $consulta): Builder => $musicais($consulta)->whereDoesntHave(
            'audicoes',
            $audicaoUtilizador,
        );

        $this->aplicarRestricaoNaMetalThursday(
            static function (Builder $consulta) use (
                $estado,
                $musicais,
                $ouvidas,
                $porOuvir,
                $audicaoUtilizador,
            ): Builder {
                return match ($estado) {

                    EstadoAudicaoMetalThursday::PorOuvir => $consulta
                        ->whereDoesntHave('seccoes', $ouvidas)
                        ->where(
                            static fn (Builder $grupo): Builder => $grupo
                                ->whereHas('seccoes', $musicais)
                                ->orWhereDoesntHave('audicoes', $audicaoUtilizador),
                        ),

                    EstadoAudicaoMetalThursday::Parcial => $consulta
                        ->whereHas('seccoes', $ouvidas)
                        ->whereHas('seccoes', $porOuvir),

                    EstadoAudicaoMetalThursday::Ouvidas => $consulta
                        ->whereDoesntHave('seccoes', $porOuvir)
                        ->where(
                            static fn (Builder $grupo): Builder => $grupo
                                ->whereHas('seccoes', $musicais)
                                ->orWhereHas('audicoes', $audicaoUtilizador),
                        ),
                };
            },
        );
    }

    /**
     * Filtra os conteúdos diretamente guardados pelo utilizador.
     */
    private function filtrarPorGuardados(mixed $valor): void
    {
        $deveExistir = $this->converterParaBooleano($valor);
        $utilizador = $this->obterIdentificadorUtilizador();

        if ($deveExistir === null || $utilizador === null) {
            return;
        }

        $this->guardadosAplicado = RespostaBinaria::deBooleano($deveExistir);

        if ($this->eConsultaDeMetalThursdays()) {
            $this->restringirPorGuardado(
                $this->construtor,
                'metal_thursday_id',
                'metal_thursdays.id',
                $utilizador,
                $deveExistir,
            );

            return;
        }

        $this->restringirSeccoesPorGuardado(
            $this->construtor,
            $utilizador,
            $deveExistir,
        );
    }

    /**
     * Filtra publicações que contenham conteúdos musicais guardados.
     */
    private function filtrarPorConteudosGuardados(mixed $valor): void
    {
        if (! $this->eConsultaDeMetalThursdays()) {
            return;
        }

        $deveExistir = $this->converterParaBooleano($valor);
        $utilizador = $this->obterIdentificadorUtilizador();

        if ($deveExistir === null || $utilizador === null) {
            return;
        }

        $this->conteudosGuardadosAplicado = RespostaBinaria::deBooleano($deveExistir);

        $restricao = fn (Builder $consulta): Builder => $this
            ->restringirSeccoesPorGuardado(
                $consulta,
                $utilizador,
                true,
            );

        if ($deveExistir) {
            $this->construtor->whereHas('seccoes', $restricao);

            return;
        }

        $this->construtor->whereDoesntHave('seccoes', $restricao);
    }

    /**
     * Restringe a consulta aos conteúdos musicais disponíveis.
     *
     * @param  Builder<covariant Model>  $consulta
     * @return Builder<covariant Model>
     */
    private function restringirSeccoesPorGuardado(
        Builder $consulta,
        int $utilizador,
        bool $deveExistir,
    ): Builder {
        return $consulta->where(function (Builder $grupo) use (
            $utilizador,
            $deveExistir,
        ): void {
            foreach ([
                'lancamento' => 'lancamentos',
                'musica' => 'musicas',
            ] as $tipo => $tabela) {
                $grupo->orWhere(function (Builder $ramo) use (
                    $tipo,
                    $tabela,
                    $utilizador,
                    $deveExistir,
                ): void {
                    $ramo
                        ->whereHas(
                            'tipoSeccao',
                            static fn (Builder $consultaTipo): Builder => $consultaTipo
                                ->where('identificador', $tipo)
                                ->where('exige_detalhes', true),
                        )
                        ->whereHas(
                            $tipo,
                            static fn (Builder $conteudo): Builder => $conteudo
                                ->whereNull($tabela.'.deleted_at'),
                        );

                    $this->restringirPorGuardado(
                        $ramo,
                        $tipo.'_id',
                        'seccoes_metal_thursday.'.$tipo.'_id',
                        $utilizador,
                        $deveExistir,
                    );
                });
            }
        });
    }

    /**
     * Verifica a existência de um guardado pela sua identidade canónica.
     *
     * @param  Builder<covariant Model>  $consulta
     * @return Builder<covariant Model>
     */
    private function restringirPorGuardado(
        Builder $consulta,
        string $campo,
        string $coluna,
        int $utilizador,
        bool $deveExistir,
    ): Builder {
        $guardados = DB::table('conteudos_ouvir_mais_tarde')
            ->selectRaw('1')
            ->where('utilizador_id', $utilizador)
            ->whereColumn(
                'conteudos_ouvir_mais_tarde.'.$campo,
                $coluna,
            );

        return $deveExistir
            ? $consulta->whereExists($guardados)
            : $consulta->whereNotExists($guardados);
    }

    /**
     * Aplica uma restrição à MetalThursday.
     *
     * Nas consultas de secções, a restrição é aplicada através da relação
     * `metalThursday`.
     *
     * @param  Closure(Builder<covariant Model>): Builder<covariant Model>  $restricao  Restrição.
     *
     * @since 2.0.0
     */
    private function aplicarRestricaoNaMetalThursday(
        Closure $restricao,
    ): void {
        if ($this->eConsultaDeMetalThursdays()) {
            $restricao(
                $this->construtor,
            );

            return;
        }

        $this->construtor->whereHas(
            'metalThursday',
            $restricao,
        );
    }

    /**
     * Aplica correspondência ou não correspondência a uma coluna.
     *
     * Quando não deve existir correspondência, os valores nulos também são
     * incluídos.
     *
     * @param  string  $coluna  Nome da coluna.
     * @param  int  $identificador  Identificador a comparar.
     * @param  bool  $deveCoincidir  Estado da correspondência.
     *
     * @since 2.0.0
     */
    private function aplicarCorrespondenciaNaMetalThursday(
        string $coluna,
        int $identificador,
        bool $deveCoincidir,
    ): void {
        $this->aplicarRestricaoNaMetalThursday(
            static function (
                Builder $construtor,
            ) use (
                $coluna,
                $identificador,
                $deveCoincidir,
            ): Builder {
                if ($deveCoincidir) {
                    return $construtor->where(
                        $coluna,
                        $identificador,
                    );
                }

                return $construtor->where(
                    static function (
                        Builder $construtor,
                    ) use (
                        $coluna,
                        $identificador,
                    ): void {
                        $construtor
                            ->whereNull(
                                $coluna,
                            )
                            ->orWhere(
                                $coluna,
                                '!=',
                                $identificador,
                            );
                    },
                );
            },
        );
    }

    /**
     * Converte um valor num identificador inteiro positivo.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return int|null Identificador válido ou nulo.
     *
     * @since 2.0.0
     */
    private function converterParaIdentificador(
        mixed $valor,
    ): ?int {
        $identificador = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ],
        );

        return $identificador === false
            ? null
            : (int) $identificador;
    }

    /**
     * Converte uma resposta binária num valor booleano.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return bool|null Valor convertido ou nulo.
     *
     * @since 2.0.0
     */
    private function converterParaBooleano(
        mixed $valor,
    ): ?bool {
        return RespostaBinaria::tentarCriar(
            $valor,
        )?->paraBooleano();
    }

    /**
     * Converte uma data no formato AAAA-MM-DD.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return CarbonImmutable|null Data válida ou nula.
     *
     * @since 2.0.0
     */
    private function converterParaData(
        mixed $valor,
    ): ?CarbonImmutable {
        if (! is_string($valor)) {
            return null;
        }

        $valorNormalizado = trim(
            $valor,
        );

        if ($valorNormalizado === '') {
            return null;
        }

        try {
            $data = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $valorNormalizado,
            );
        } catch (Throwable) {
            return null;
        }

        if (
            $data === null
            || $data->format('Y-m-d')
            !== $valorNormalizado
        ) {
            return null;
        }

        return $data;
    }

    /**
     * Obtém o identificador do utilizador autenticado.
     *
     * @return int|null Identificador ou nulo.
     *
     * @since 2.0.0
     */
    private function obterIdentificadorUtilizador(): ?int
    {
        $identificador = $this
            ->pedido
            ->user(
                'sessao',
            )
            ?->getAuthIdentifier();

        if (! is_numeric($identificador)) {
            return null;
        }

        $identificadorNormalizado =
            (int) $identificador;

        return $identificadorNormalizado > 0
            ? $identificadorNormalizado
            : null;
    }

    /**
     * Determina se o valor pode ser utilizado como filtro.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return bool Verdadeiro quando o valor pode ser processado.
     *
     * @since 2.0.0
     */
    private function valorPodeSerAplicado(
        mixed $valor,
    ): bool {
        if (
            $valor === null
            || is_array($valor)
            || is_object($valor)
        ) {
            return false;
        }

        return ! is_string($valor)
            || trim($valor) !== '';
    }

    /**
     * Confirma que a consulta utiliza um modelo suportado.
     *
     * @throws InvalidArgumentException Quando o modelo não é suportado.
     *
     * @since 2.0.0
     */
    private function garantirModeloSuportado(): void
    {
        if (
            in_array(
                $this->classeModelo,
                self::MODELOS_SUPORTADOS,
                true,
            )
        ) {
            return;
        }

        throw new InvalidArgumentException(
            sprintf(
                'O modelo %s não é suportado por %s.',
                $this->classeModelo,
                self::class,
            ),
        );
    }

    /**
     * Determina se a consulta utiliza o modelo MetalThursday.
     *
     * @return bool Estado da verificação.
     *
     * @since 2.0.0
     */
    private function eConsultaDeMetalThursdays(): bool
    {
        return $this->classeModelo
            === MetalThursday::class;
    }
}
