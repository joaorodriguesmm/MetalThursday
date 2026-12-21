<?php

declare(strict_types=1);

namespace App\View\Components\MetalThursday;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Enumeracoes\Interacoes\TipoReacao;
use App\Enumeracoes\ModoVisualizacaoLigacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\LigacaoSeccaoMetalThursday;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use App\Servicos\MetalThursday\ServicoProgressoAudicao;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use LogicException;

/**
 * Prepara um cartão completo de uma MetalThursday.
 *
 * O componente exige que as relações necessárias tenham sido previamente
 * carregadas pelo controlador, impedindo consultas implícitas durante a
 * apresentação do cartão e das respetivas secções.
 *
 * @phpstan-type DadosInteracoes array{
 *     pontuacaoUtilizador: float,
 *     textoAvaliacao: string,
 *     ouvido: bool,
 *     textoAudicao: string,
 *     quantidadeComentarios: int,
 *     quantidadeAudicoes: int,
 *     quantidadeAvaliacoes: int,
 *     mediaAvaliacoes: string,
 *     descricaoAudicoes: HtmlString,
 *     descricaoAvaliacoes: HtmlString
 * }
 * @phpstan-type AvaliacaoInteracoesListagem array{
 *     nome: string|null,
 *     pontuacao: float
 * }
 * @phpstan-type DadosInteracoesListagem array{
 *     pontuacaoUtilizador: float,
 *     ouvido: bool,
 *     quantidadeAudicoes: int,
 *     quantidadeAvaliacoes: int,
 *     mediaAvaliacoes: float,
 *     audicoes: list<string|null>,
 *     avaliacoes: list<AvaliacaoInteracoesListagem>
 * }
 * @phpstan-type MapaInteracoesListagem array{
 *     metal-thursday: array<int, DadosInteracoesListagem>,
 *     seccao-metal-thursday: array<int, DadosInteracoesListagem>
 * }
 * @phpstan-type SeccaoPreparada array{
 *     modelo: SeccaoMetalThursday,
 *     identificador: int,
 *     tipoInteracao: string,
 *     tipoSeccao: string,
 *     contaProgressoAudicao: bool,
 *     temDetalhes: bool,
 *     titulo: string|null,
 *     descricao: string|null,
 *     tituloApresentacao: string,
 *     nomeAvaliavel: string,
 *     ligacoes: Collection<int, LigacaoSeccaoMetalThursday>,
 *     temLigacoes: bool,
 *     faixas: list<array{identificador: int, musicaId: int, posicao: string|null, titulo: string}>,
 *     identificadorComentarios: string,
 *     interacoes: DadosInteracoes|null
 * }
 *
 * @since 1.0.0
 */
final class CartaoVistaCompleta extends Component
{
    /**
     * Pontuação mínima representada na interface.
     *
     * @var float
     *
     * @since 2.0.0
     */
    private const PONTUACAO_MINIMA = 0.0;

    /**
     * Pontuação máxima representada na interface.
     *
     * @var float
     *
     * @since 2.0.0
     */
    private const PONTUACAO_MAXIMA = 10.0;

    /**
     * MetalThursday apresentada.
     *
     * @since 2.0.0
     */
    public readonly MetalThursday $registoMetalThursday;

    /**
     * Identificador da MetalThursday.
     *
     * @since 2.0.0
     */
    public readonly int $identificadorMetalThursday;

    /**
     * Tipo público da MetalThursday nas rotas de interação.
     *
     * @since 2.0.0
     */
    public readonly string $tipoInteracaoMetalThursday;

    /**
     * Título completo da MetalThursday.
     *
     * @since 2.0.0
     */
    public readonly string $tituloMetalThursday;

    /**
     * Nome do autor.
     *
     * @since 2.0.0
     */
    public readonly string $nomeAutor;

    /**
     * Nome do próximo utilizador nomeado.
     *
     * @since 2.0.0
     */
    public readonly string $nomeProximoNomeado;

    /**
     * Indica se as secções de comentários são carregadas sob pedido.
     *
     * @since 2.0.0
     */
    public readonly bool $carregarComentariosAssincronamente;

    /**
     * Indica se as interações sociais podem ser apresentadas.
     *
     * @since 2.0.0
     */
    public readonly bool $interacoesDisponiveis;

    /**
     * Dados leves das interações utilizados apenas pela listagem.
     *
     * A página de detalhes mantém o percurso baseado nas relações Eloquent
     * completas quando este mapa não é fornecido.
     *
     * @var MapaInteracoesListagem|null
     *
     * @since 2.0.0
     */
    private readonly ?array $interacoesListagem;

    /**
     * Dados das interações da MetalThursday.
     *
     * @var DadosInteracoes|array{}
     *
     * @since 2.0.0
     */
    public readonly array $interacoesMetalThursday;

    /**
     * Secções preparadas para apresentação.
     *
     * @var list<SeccaoPreparada>
     *
     * @since 2.0.0
     */
    public readonly array $seccoesPreparadas;

    /**
     * Progresso individual de audição das secções musicais.
     *
     * @var array{total: int, ouvidas: int, percentagem: int}|null
     */
    public readonly ?array $progressoAudicao;

    /**
     * Identificador do contentor dos comentários da MetalThursday.
     *
     * @since 2.0.0
     */
    public readonly string $identificadorComentariosMetalThursday;

    /**
     * Nome utilizado no formulário de avaliação da MetalThursday.
     *
     * @since 2.0.0
     */
    public readonly string $nomeAvaliavelMetalThursday;

    /**
     * Cria uma nova instância do componente.
     *
     * @param  array<string, array<int, array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: bool
     * }>>  $estadosOuvirMaisTarde
     * @param  array<string, array<int, array{
     *     tipoReacaoAtual: TipoReacao|null,
     *     contagensReacoes: array<string, int>
     * }>>  $dadosReacoesConteudos
     * @param  array<int, array<int, bool>>  $estadosFavoritosMusicas  Estados por secção e música.
     * @param  MetalThursday  $registoMetalThursday  MetalThursday apresentada.
     * @param  MapaInteracoesListagem|null  $interacoesListagem  Dados leves
     *                                                           exclusivos da
     *                                                           listagem.
     *
     * @throws LogicException Quando o modelo não está persistido ou uma
     *                        relação obrigatória não está carregada.
     *
     * @since 1.0.0
     */
    public function __construct(
        MetalThursday $registoMetalThursday,
        bool $carregarComentariosAssincronamente = false,
        ?array $interacoesListagem = null,
        public readonly array $estadosOuvirMaisTarde = [],
        public readonly array $dadosReacoesConteudos = [],
        public readonly array $estadosFavoritosMusicas = [],
    ) {
        $this->registoMetalThursday =
            $registoMetalThursday;

        $this->carregarComentariosAssincronamente =
            $carregarComentariosAssincronamente;

        $this->interacoesListagem =
            $interacoesListagem;

        $this->interacoesDisponiveis =
            $registoMetalThursday->estaPublicada();

        $this->identificadorMetalThursday =
            $this->obterIdentificador(
                $registoMetalThursday,
                'MetalThursday',
            );

        $this->tipoInteracaoMetalThursday =
            TipoEntidadeInteracao::deModelo(
                $registoMetalThursday,
            )->value;

        $edicao =
            $this->obterEdicao(
                $registoMetalThursday,
            );

        $autor =
            $this->obterUtilizadorRelacionado(
                $registoMetalThursday,
                'autor',
            );

        $proximoNomeado =
            $this->obterUtilizadorRelacionado(
                $registoMetalThursday,
                'proximoNomeado',
            );

        $this->nomeAutor =
            $this->normalizarTexto(
                $autor?->nome,
            )
            ?? 'Utilizador removido';

        $this->nomeProximoNomeado =
            $this->normalizarTexto(
                $proximoNomeado?->nome,
            )
            ?? 'Não definido';

        $this->tituloMetalThursday =
            $this->criarTituloMetalThursday(
                $registoMetalThursday,
                $edicao,
            );

        $this->interacoesMetalThursday =
            $this->interacoesDisponiveis
            ? $this->prepararInteracoes(
                $registoMetalThursday,
                'Ninguém marcou esta MetalThursday como ouvida.',
                'Esta MetalThursday ainda não tem avaliações.',
                'Avaliar MetalThursday',
                'Ouvida',
                'Marcar como ouvida',
            )
            : [];

        $this->identificadorComentariosMetalThursday =
            "comentarios-metal-thursday-{$this->identificadorMetalThursday}";

        $this->nomeAvaliavelMetalThursday =
            "MetalThursday de {$this->nomeAutor}";

        $seccoes =
            $this->obterColecaoCarregada(
                $registoMetalThursday,
                'seccoes',
            );

        if (
            $this->interacoesDisponiveis
            && ! $this->carregarComentariosAssincronamente
        ) {
            $this->obterColecaoCarregada(
                $registoMetalThursday,
                'comentarios',
            );
        }

        $this->seccoesPreparadas =
            $this->prepararSeccoes(
                $seccoes,
            );

        $this->progressoAudicao =
            $this->calcularProgressoAudicao();
    }

    /**
     * Calcula o progresso sem consultar novamente a base de dados.
     *
     * @return array{total: int, ouvidas: int, percentagem: int}|null
     */
    private function calcularProgressoAudicao(): ?array
    {
        if (
            ! $this->interacoesDisponiveis
            || ! (Auth::guard('sessao')->user() instanceof Utilizador)
        ) {
            return null;
        }

        $seccoes = [];

        foreach ($this->seccoesPreparadas as $seccao) {
            if (! $seccao['contaProgressoAudicao']) {
                continue;
            }

            $seccoes[] = [
                'tipo' => $seccao['tipoSeccao'],
                'ouvido' => $seccao['interacoes']['ouvido'] ?? false,
            ];
        }

        return (new ServicoProgressoAudicao)->calcular($seccoes);
    }

    /**
     * Obtém a vista do componente.
     *
     * @return View Vista do cartão completo.
     *
     * @since 1.0.0
     */
    public function render(): View
    {
        return view(
            'components.metal-thursday.cartao-vista-completa',
        );
    }

    /**
     * Prepara as secções da MetalThursday.
     *
     * @param  Collection<int, Model>  $seccoes  Secções carregadas.
     * @return list<SeccaoPreparada> Secções preparadas.
     *
     * @throws LogicException Quando uma secção ou relação possui um tipo
     *                        inesperado.
     *
     * @since 2.0.0
     */
    private function prepararSeccoes(
        Collection $seccoes,
    ): array {
        $seccoesPreparadas = [];

        foreach ($seccoes as $seccao) {
            if (! $seccao instanceof SeccaoMetalThursday) {
                throw new LogicException(
                    'A relação "seccoes" contém um modelo inesperado.',
                );
            }

            $identificador =
                $this->obterIdentificador(
                    $seccao,
                    'secção',
                );

            $tipoSeccao =
                $this->obterTipoSeccao(
                    $seccao,
                );

            $titulo =
                $this->normalizarTexto(
                    $seccao->titulo,
                );

            $descricao =
                $this->normalizarTexto(
                    $seccao->descricao,
                );

            $nomeArtista =
                $this->obterNomeArtista(
                    $seccao,
                );

            $temDetalhes =
                (bool) $tipoSeccao->exige_detalhes;

            $ligacoes =
                $this->obterColecaoCarregada(
                    $seccao,
                    'ligacoes',
                );

            foreach ($ligacoes as $ligacao) {
                if (! $ligacao instanceof LigacaoSeccaoMetalThursday) {
                    throw new LogicException(
                        'A relação "ligacoes" contém um modelo inesperado.',
                    );
                }
            }

            /** @var Collection<int, LigacaoSeccaoMetalThursday> $ligacoes */
            $utilizadorVisualizacao = Auth::guard('sessao')->user();

            if ($utilizadorVisualizacao instanceof Utilizador) {
                $ligacoes = $ligacoes->filter(
                    static fn (LigacaoSeccaoMetalThursday $ligacao): bool => $utilizadorVisualizacao->modoVisualizacaoLigacao(
                        $ligacao->plataforma,
                    ) !== ModoVisualizacaoLigacao::Ocultar,
                );
            }

            if (
                $this->interacoesDisponiveis
                && ! $this->carregarComentariosAssincronamente
            ) {
                $this->obterColecaoCarregada(
                    $seccao,
                    'comentarios',
                );
            }

            $interacoes =
                $temDetalhes
                && $this->interacoesDisponiveis
                ? $this->prepararInteracoes(
                    $seccao,
                    'Ninguém marcou esta secção como ouvida.',
                    'Esta secção ainda não tem avaliações.',
                    'Avaliar',
                    'Ouvido',
                    'Marcar como ouvido',
                )
                : null;

            $seccoesPreparadas[] = [
                'modelo' => $seccao,

                'identificador' => $identificador,

                'tipoInteracao' => TipoEntidadeInteracao::deModelo(
                    $seccao,
                )->value,

                'tipoSeccao' => $tipoSeccao->identificador,

                'contaProgressoAudicao' => $interacoes !== null
                    && ! $seccao->trashed()
                    && ServicoProgressoAudicao::tipoContaParaProgresso(
                        $tipoSeccao->identificador,
                    ),

                'temDetalhes' => $temDetalhes,

                'titulo' => $titulo,

                'descricao' => $descricao,

                'tituloApresentacao' => $this->criarTituloSeccao(
                    $seccao,
                    $nomeArtista,
                    $titulo,
                ),

                'nomeAvaliavel' => $titulo !== null
                    ? "{$nomeArtista} — {$titulo}"
                    : $nomeArtista,

                'ligacoes' => $ligacoes,

                'temLigacoes' => $ligacoes->isNotEmpty(),

                'faixas' => $temDetalhes && $tipoSeccao->identificador === 'lancamento'
                    ? $this->prepararFaixas($seccao)
                    : [],

                'identificadorComentarios' => "comentarios-seccao-{$identificador}",

                'interacoes' => $interacoes,
            ];
        }

        return $seccoesPreparadas;
    }

    /**
     * Preserva a ordem e as músicas históricas sem consultas adicionais.
     *
     * @return list<array{identificador: int, musicaId: int, posicao: string|null, titulo: string}>
     */
    private function prepararFaixas(SeccaoMetalThursday $seccao): array
    {
        if ($seccao->lancamento_id === null) {
            return [];
        }

        if (! $seccao->relationLoaded('lancamento')) {
            throw new LogicException('A relação "lancamento" não está carregada.');
        }

        $lancamento = $seccao->lancamento;

        if ($lancamento === null) {
            return [];
        }

        if (! $lancamento->relationLoaded('faixas')) {
            throw new LogicException('A relação "faixas" não está carregada.');
        }

        $faixas = [];

        foreach ($lancamento->faixas as $faixa) {
            if (! $faixa->relationLoaded('musica')) {
                throw new LogicException('A relação "musica" não está carregada.');
            }

            $musica = $faixa->getRelation('musica');

            if (! $musica instanceof Musica) {
                continue;
            }

            $titulo = $this->normalizarTexto($musica->titulo);

            if ($titulo === null) {
                continue;
            }

            $faixas[] = [
                'identificador' => $faixa->id,
                'musicaId' => $musica->id,
                'posicao' => $this->normalizarTexto($faixa->posicao)
                    ?? ($faixa->ordem === null ? null : (string) $faixa->ordem),
                'titulo' => $titulo,
            ];
        }

        return $faixas;
    }

    /**
     * Prepara os dados das interações de uma entidade.
     *
     * @param  MetalThursday|SeccaoMetalThursday  $modelo  Entidade preparada.
     * @param  string  $mensagemSemAudicoes  Mensagem sem audições.
     * @param  string  $mensagemSemAvaliacoes  Mensagem sem avaliações.
     * @param  string  $textoSemAvaliacao  Texto do botão sem avaliação.
     * @param  string  $textoOuvido  Texto quando está ouvido.
     * @param  string  $textoNaoOuvido  Texto quando não está ouvido.
     * @return DadosInteracoes Dados das interações.
     *
     * @since 2.0.0
     */
    private function prepararInteracoes(
        MetalThursday|SeccaoMetalThursday $modelo,
        string $mensagemSemAudicoes,
        string $mensagemSemAvaliacoes,
        string $textoSemAvaliacao,
        string $textoOuvido,
        string $textoNaoOuvido,
    ): array {
        $dadosInteracoesListagem =
            $this->obterInteracoesListagem(
                $modelo,
            );

        if ($dadosInteracoesListagem !== null) {
            return $this->prepararInteracoesListagem(
                $modelo,
                $dadosInteracoesListagem,
                $mensagemSemAudicoes,
                $mensagemSemAvaliacoes,
                $textoSemAvaliacao,
                $textoOuvido,
                $textoNaoOuvido,
            );
        }

        $audicoes =
            $this->obterColecaoCarregada(
                $modelo,
                'audicoes',
            );

        $avaliacoes =
            $this->obterColecaoCarregada(
                $modelo,
                'avaliacoes',
            );

        $pontuacaoUtilizador =
            $this->normalizarDecimal(
                $modelo->getAttribute(
                    'pontuacao_utilizador_autenticado',
                ),
            );

        $ouvido =
            (bool) $modelo->getAttribute(
                'ouvido_pelo_utilizador_autenticado',
            );

        $quantidadeComentarios =
            $this->obterContagem(
                $modelo,
                'comentarios_count',
                'comentarios',
            );

        $quantidadeAudicoes =
            $this->obterContagem(
                $modelo,
                'audicoes_count',
                'audicoes',
            );

        $quantidadeAvaliacoes =
            $this->obterContagem(
                $modelo,
                'avaliacoes_count',
                'avaliacoes',
            );

        $mediaAvaliacoes =
            $this->normalizarDecimal(
                $this->obterMediaAvaliacoes(
                    $modelo,
                    $avaliacoes,
                ),
            );

        return [
            'pontuacaoUtilizador' => $pontuacaoUtilizador,

            'textoAvaliacao' => $pontuacaoUtilizador > 0
                ? 'A tua avaliação: '
                .$this->formatarPontuacao(
                    $pontuacaoUtilizador,
                )
                : $textoSemAvaliacao,

            'ouvido' => $ouvido,

            'textoAudicao' => $ouvido
                ? $textoOuvido
                : $textoNaoOuvido,

            'quantidadeComentarios' => $quantidadeComentarios,

            'quantidadeAudicoes' => $quantidadeAudicoes,

            'quantidadeAvaliacoes' => $quantidadeAvaliacoes,

            'mediaAvaliacoes' => $this->formatarPontuacao(
                $mediaAvaliacoes,
            ),

            'descricaoAudicoes' => $this->criarDescricaoAudicoes(
                $audicoes,
                $mensagemSemAudicoes,
            ),

            'descricaoAvaliacoes' => $this->criarDescricaoAvaliacoes(
                $avaliacoes,
                $mensagemSemAvaliacoes,
            ),
        ];
    }

    /**
     * Obtém os dados leves de uma entidade quando o cartão pertence à
     * listagem.
     *
     * @param  MetalThursday|SeccaoMetalThursday  $modelo  Entidade preparada.
     * @return DadosInteracoesListagem|null Dados leves ou nulo nos detalhes.
     *
     * @throws LogicException Quando o mapa da listagem não contém a entidade.
     *
     * @since 2.0.0
     */
    private function obterInteracoesListagem(
        MetalThursday|SeccaoMetalThursday $modelo,
    ): ?array {
        if ($this->interacoesListagem === null) {
            return null;
        }

        $tipo =
            $modelo instanceof MetalThursday
                ? TipoEntidadeInteracao::MetalThursday->value
                : TipoEntidadeInteracao::SeccaoMetalThursday->value;

        $identificador =
            $this->obterIdentificador(
                $modelo,
                'entidade de interação',
            );

        $dados =
            $this->interacoesListagem[
                $tipo
            ][
                $identificador
            ]
            ?? null;

        if ($dados === null) {
            throw new LogicException(
                'Os dados leves das interações não contêm a entidade apresentada.',
            );
        }

        return $dados;
    }

    /**
     * Prepara as interações a partir dos dados planos da listagem.
     *
     * @param  MetalThursday|SeccaoMetalThursday  $modelo  Entidade preparada.
     * @param  DadosInteracoesListagem  $dados  Dados leves da entidade.
     * @param  string  $mensagemSemAudicoes  Mensagem sem audições.
     * @param  string  $mensagemSemAvaliacoes  Mensagem sem avaliações.
     * @param  string  $textoSemAvaliacao  Texto do botão sem avaliação.
     * @param  string  $textoOuvido  Texto quando está ouvido.
     * @param  string  $textoNaoOuvido  Texto quando não está ouvido.
     * @return DadosInteracoes Dados preparados.
     *
     * @since 2.0.0
     */
    private function prepararInteracoesListagem(
        MetalThursday|SeccaoMetalThursday $modelo,
        array $dados,
        string $mensagemSemAudicoes,
        string $mensagemSemAvaliacoes,
        string $textoSemAvaliacao,
        string $textoOuvido,
        string $textoNaoOuvido,
    ): array {
        $pontuacaoUtilizador =
            $dados['pontuacaoUtilizador'];

        $ouvido =
            $dados['ouvido'];

        return [
            'pontuacaoUtilizador' => $pontuacaoUtilizador,

            'textoAvaliacao' => $pontuacaoUtilizador > 0
                    ? 'A tua avaliação: '
                        .$this->formatarPontuacao(
                            $pontuacaoUtilizador,
                        )
                    : $textoSemAvaliacao,

            'ouvido' => $ouvido,

            'textoAudicao' => $ouvido
                    ? $textoOuvido
                    : $textoNaoOuvido,

            'quantidadeComentarios' => $this->obterContagem(
                $modelo,
                'comentarios_count',
                'comentarios',
            ),

            'quantidadeAudicoes' => $dados['quantidadeAudicoes'],

            'quantidadeAvaliacoes' => $dados['quantidadeAvaliacoes'],

            'mediaAvaliacoes' => $this->formatarPontuacao(
                $dados['mediaAvaliacoes'],
            ),

            'descricaoAudicoes' => $this->criarDescricaoAudicoesListagem(
                $dados['audicoes'],
                $mensagemSemAudicoes,
            ),

            'descricaoAvaliacoes' => $this->criarDescricaoAvaliacoesListagem(
                $dados['avaliacoes'],
                $mensagemSemAvaliacoes,
            ),
        ];
    }

    /**
     * Cria o indicador das audições a partir dos nomes planos da listagem.
     *
     * @param  list<string|null>  $audicoes  Nomes dos utilizadores.
     * @param  string  $mensagemVazia  Mensagem apresentada sem audições.
     * @return HtmlString Descrição segura.
     *
     * @since 2.0.0
     */
    private function criarDescricaoAudicoesListagem(
        array $audicoes,
        string $mensagemVazia,
    ): HtmlString {
        $linhas = [];

        foreach ($audicoes as $nome) {
            $linhas[] =
                e(
                    $this->normalizarTexto(
                        $nome,
                    )
                        ?? 'Utilizador removido',
                );
        }

        return new HtmlString(
            $linhas !== []
                ? implode(
                    '<br>',
                    $linhas,
                )
                : e(
                    $mensagemVazia,
                ),
        );
    }

    /**
     * Cria o indicador das avaliações a partir dos dados planos da listagem.
     *
     * @param  list<AvaliacaoInteracoesListagem>  $avaliacoes  Avaliações.
     * @param  string  $mensagemVazia  Mensagem apresentada sem avaliações.
     * @return HtmlString Descrição segura.
     *
     * @since 2.0.0
     */
    private function criarDescricaoAvaliacoesListagem(
        array $avaliacoes,
        string $mensagemVazia,
    ): HtmlString {
        $linhas = [];

        foreach ($avaliacoes as $avaliacao) {
            $nome =
                $this->normalizarTexto(
                    $avaliacao['nome'],
                )
                ?? 'Utilizador removido';

            $linhas[] =
                e(
                    $nome,
                )
                .': '
                .e(
                    $this->formatarPontuacao(
                        $avaliacao['pontuacao'],
                    ),
                );
        }

        return new HtmlString(
            $linhas !== []
                ? implode(
                    '<br>',
                    $linhas,
                )
                : e(
                    $mensagemVazia,
                ),
        );
    }

    /**
     * Cria o título completo da MetalThursday.
     *
     * @param  MetalThursday  $metalThursday  MetalThursday apresentada.
     * @param  Edicao|null  $edicao  Edição relacionada.
     * @return string Título preparado.
     *
     * @throws LogicException Quando a data possui um tipo inesperado.
     *
     * @since 2.0.0
     */
    private function criarTituloMetalThursday(
        MetalThursday $metalThursday,
        ?Edicao $edicao,
    ): string {
        $partes = [
            $this->normalizarTexto(
                $edicao?->nome,
            )
                ?? 'Edição indisponível',
        ];

        $numeroSemana =
            $this->normalizarInteiroPositivo(
                $metalThursday->getAttribute(
                    'numero_semana_na_edicao',
                ),
            );

        if ($numeroSemana !== null) {
            $partes[] =
                "Semana {$numeroSemana}";
        }

        $nome =
            $this->normalizarTexto(
                $metalThursday->nome,
            );

        if ($nome !== null) {
            $partes[] =
                $nome;
        }

        $titulo =
            implode(
                ' — ',
                $partes,
            );

        $data =
            $metalThursday->data;

        if ($data === null) {
            return $titulo;
        }

        if (! $data instanceof CarbonInterface) {
            throw new LogicException(
                'A data da MetalThursday possui um tipo inesperado.',
            );
        }

        return sprintf(
            '%s (%s)',
            $titulo,
            $data->format(
                'd/m/Y',
            ),
        );
    }

    /**
     * Cria o título de apresentação de uma secção.
     *
     * @param  SeccaoMetalThursday  $seccao  Secção apresentada.
     * @param  string  $nomeArtista  Nome do artista.
     * @param  string|null  $titulo  Título opcional.
     * @return string Título preparado.
     *
     * @since 2.0.0
     */
    private function criarTituloSeccao(
        SeccaoMetalThursday $seccao,
        string $nomeArtista,
        ?string $titulo,
    ): string {
        $tituloApresentacao =
            $titulo !== null
            ? "{$nomeArtista} — {$titulo}"
            : $nomeArtista;

        $ano =
            $this->normalizarInteiroPositivo(
                $seccao->ano,
            );

        return $ano !== null
            ? "{$tituloApresentacao} ({$ano})"
            : $tituloApresentacao;
    }

    /**
     * Cria a descrição das audições.
     *
     * @param  Collection<int, Model>  $audicoes  Audições carregadas.
     * @param  string  $mensagemVazia  Mensagem apresentada sem audições.
     * @return HtmlString Descrição segura.
     *
     * @since 2.0.0
     */
    private function criarDescricaoAudicoes(
        Collection $audicoes,
        string $mensagemVazia,
    ): HtmlString {
        $linhas = [];

        foreach ($audicoes as $audicao) {
            $utilizador =
                $this->obterUtilizadorRelacionado(
                    $audicao,
                    'utilizador',
                );

            $linhas[] =
                e(
                    $this->normalizarTexto(
                        $utilizador?->nome,
                    )
                        ?? 'Utilizador removido',
                );
        }

        return new HtmlString(
            $linhas !== []
                ? implode(
                    '<br>',
                    $linhas,
                )
                : e(
                    $mensagemVazia,
                ),
        );
    }

    /**
     * Cria a descrição das avaliações.
     *
     * @param  Collection<int, Model>  $avaliacoes  Avaliações carregadas.
     * @param  string  $mensagemVazia  Mensagem apresentada sem avaliações.
     * @return HtmlString Descrição segura.
     *
     * @since 2.0.0
     */
    private function criarDescricaoAvaliacoes(
        Collection $avaliacoes,
        string $mensagemVazia,
    ): HtmlString {
        $linhas = [];

        foreach ($avaliacoes as $avaliacao) {
            $utilizador =
                $this->obterUtilizadorRelacionado(
                    $avaliacao,
                    'utilizador',
                );

            $nome =
                $this->normalizarTexto(
                    $utilizador?->nome,
                )
                ?? 'Utilizador removido';

            $pontuacao =
                $this->normalizarDecimal(
                    $avaliacao->getAttribute(
                        'pontuacao',
                    ),
                );

            $linhas[] =
                e(
                    $nome,
                )
                .': '
                .e(
                    $this->formatarPontuacao(
                        $pontuacao,
                    ),
                );
        }

        return new HtmlString(
            $linhas !== []
                ? implode(
                    '<br>',
                    $linhas,
                )
                : e(
                    $mensagemVazia,
                ),
        );
    }

    /**
     * Obtém a edição previamente carregada.
     *
     * @param  MetalThursday  $metalThursday  MetalThursday consultada.
     * @return Edicao|null Edição relacionada.
     *
     * @throws LogicException Quando a relação possui um tipo inesperado.
     *
     * @since 2.0.0
     */
    private function obterEdicao(
        MetalThursday $metalThursday,
    ): ?Edicao {
        if (! $metalThursday->relationLoaded('edicao')) {
            throw new LogicException(
                'A relação "edicao" deve estar carregada.',
            );
        }

        $edicao =
            $metalThursday->getRelation(
                'edicao',
            );

        if (
            $edicao !== null
            && ! $edicao instanceof Edicao
        ) {
            throw new LogicException(
                'A relação "edicao" possui um tipo inesperado.',
            );
        }

        return $edicao;
    }

    /**
     * Obtém o tipo de secção previamente carregado.
     *
     * @param  SeccaoMetalThursday  $seccao  Secção consultada.
     * @return TipoSeccao Tipo de secção.
     *
     * @throws LogicException Quando a relação não está carregada ou é inválida.
     *
     * @since 2.0.0
     */
    private function obterTipoSeccao(
        SeccaoMetalThursday $seccao,
    ): TipoSeccao {
        if (! $seccao->relationLoaded('tipoSeccao')) {
            throw new LogicException(
                'A relação "tipoSeccao" deve estar carregada.',
            );
        }

        $tipoSeccao =
            $seccao->getRelation(
                'tipoSeccao',
            );

        if (! $tipoSeccao instanceof TipoSeccao) {
            throw new LogicException(
                'A relação "tipoSeccao" possui um tipo inesperado.',
            );
        }

        return $tipoSeccao;
    }

    /**
     * Obtém o nome do artista utilizado na apresentação da secção.
     *
     * As MetalThursdays publicadas recebem o nome através de um atributo
     * escalar para evitar hidratar o modelo Artista. O percurso das
     * MetalThursdays ainda preparadas mantém a relação como fallback.
     *
     * @param  SeccaoMetalThursday  $seccao  Secção consultada.
     * @return string Nome preparado para apresentação.
     *
     * @since 2.0.0
     */
    private function obterNomeArtista(
        SeccaoMetalThursday $seccao,
    ): string {
        $atributos =
            $seccao->getAttributes();

        if (
            array_key_exists(
                'nome_artista_apresentacao',
                $atributos,
            )
        ) {
            return $this->normalizarTexto(
                $atributos['nome_artista_apresentacao'],
            )
                ?? 'Artista indisponível';
        }

        $artista =
            $this->obterArtista(
                $seccao,
            );

        return $this->normalizarTexto(
            $artista?->nome,
        )
            ?? 'Artista indisponível';
    }

    /**
     * Obtém o artista previamente carregado.
     *
     * @param  SeccaoMetalThursday  $seccao  Secção consultada.
     * @return Artista|null Artista relacionado.
     *
     * @throws LogicException Quando a relação possui um tipo inesperado.
     *
     * @since 2.0.0
     */
    private function obterArtista(
        SeccaoMetalThursday $seccao,
    ): ?Artista {
        if (! $seccao->relationLoaded('artista')) {
            throw new LogicException(
                'A relação "artista" deve estar carregada.',
            );
        }

        $artista =
            $seccao->getRelation(
                'artista',
            );

        if (
            $artista !== null
            && ! $artista instanceof Artista
        ) {
            throw new LogicException(
                'A relação "artista" possui um tipo inesperado.',
            );
        }

        return $artista;
    }

    /**
     * Obtém um utilizador através de uma relação carregada.
     *
     * @param  Model  $modelo  Modelo consultado.
     * @param  string  $relacao  Nome da relação.
     * @return Utilizador|null Utilizador relacionado.
     *
     * @throws LogicException Quando a relação não está carregada ou possui
     *                        um tipo inesperado.
     *
     * @since 2.0.0
     */
    private function obterUtilizadorRelacionado(
        Model $modelo,
        string $relacao,
    ): ?Utilizador {
        if (! $modelo->relationLoaded($relacao)) {
            throw new LogicException(
                sprintf(
                    'A relação "%s" deve estar carregada.',
                    $relacao,
                ),
            );
        }

        $utilizador =
            $modelo->getRelation(
                $relacao,
            );

        if (
            $utilizador !== null
            && ! $utilizador instanceof Utilizador
        ) {
            throw new LogicException(
                sprintf(
                    'A relação "%s" possui um tipo inesperado.',
                    $relacao,
                ),
            );
        }

        return $utilizador;
    }

    /**
     * Obtém uma coleção relacionada previamente carregada.
     *
     * @param  Model  $modelo  Modelo consultado.
     * @param  string  $relacao  Nome da relação.
     * @return Collection<int, Model> Coleção relacionada.
     *
     * @throws LogicException Quando a relação não está carregada ou não
     *                        contém uma coleção Eloquent.
     *
     * @since 2.0.0
     */
    private function obterColecaoCarregada(
        Model $modelo,
        string $relacao,
    ): Collection {
        if (! $modelo->relationLoaded($relacao)) {
            throw new LogicException(
                sprintf(
                    'A relação "%s" deve estar carregada.',
                    $relacao,
                ),
            );
        }

        $colecao =
            $modelo->getRelation(
                $relacao,
            );

        if (! $colecao instanceof Collection) {
            throw new LogicException(
                sprintf(
                    'A relação "%s" possui um tipo inesperado.',
                    $relacao,
                ),
            );
        }

        return $colecao;
    }

    /**
     * Obtém uma contagem carregada ou calcula-a em memória.
     *
     * @param  Model  $modelo  Modelo consultado.
     * @param  string  $atributoContagem  Atributo da contagem.
     * @param  string  $relacao  Relação correspondente.
     * @return int Contagem normalizada.
     *
     * @since 2.0.0
     */
    private function obterContagem(
        Model $modelo,
        string $atributoContagem,
        string $relacao,
    ): int {
        $atributos =
            $modelo->getAttributes();

        $valor =
            $atributos[$atributoContagem]
            ?? null;

        $contagem =
            $this->normalizarInteiroNaoNegativo(
                $valor,
            );

        if ($contagem !== null) {
            return $contagem;
        }

        return $this
            ->obterColecaoCarregada(
                $modelo,
                $relacao,
            )
            ->count();
    }

    /**
     * Obtém a média das avaliações.
     *
     * @param  Model  $modelo  Modelo consultado.
     * @param  Collection<int, Model>  $avaliacoes  Avaliações carregadas.
     * @return float Média normalizada.
     *
     * @since 2.0.0
     */
    private function obterMediaAvaliacoes(
        Model $modelo,
        Collection $avaliacoes,
    ): float {
        $atributos =
            $modelo->getAttributes();

        $mediaCarregada =
            $atributos['avaliacoes_avg_pontuacao']
            ?? null;

        if (is_numeric($mediaCarregada)) {
            return (float) $mediaCarregada;
        }

        $media =
            $avaliacoes->avg(
                'pontuacao',
            );

        return is_numeric($media)
            ? (float) $media
            : 0.0;
    }

    /**
     * Obtém o identificador persistido de um modelo.
     *
     * @param  Model  $modelo  Modelo consultado.
     * @param  string  $descricao  Descrição usada no erro.
     * @return int Identificador.
     *
     * @throws LogicException Quando o modelo não está persistido.
     *
     * @since 2.0.0
     */
    private function obterIdentificador(
        Model $modelo,
        string $descricao,
    ): int {
        $identificador =
            $this->normalizarInteiroPositivo(
                $modelo->getKey(),
            );

        if (
            ! $modelo->exists
            || $identificador === null
        ) {
            throw new LogicException(
                sprintf(
                    'A %s deve estar persistida e possuir um identificador válido.',
                    $descricao,
                ),
            );
        }

        return $identificador;
    }

    /**
     * Normaliza um texto opcional.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return string|null Texto normalizado.
     *
     * @since 2.0.0
     */
    private function normalizarTexto(
        mixed $valor,
    ): ?string {
        if (! is_string($valor)) {
            return null;
        }

        $texto =
            trim(
                $valor,
            );

        return $texto !== ''
            ? $texto
            : null;
    }

    /**
     * Normaliza um número inteiro positivo.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return int|null Número normalizado.
     *
     * @since 2.0.0
     */
    private function normalizarInteiroPositivo(
        mixed $valor,
    ): ?int {
        $inteiro =
            filter_var(
                $valor,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                    ],
                ],
            );

        return $inteiro !== false
            ? $inteiro
            : null;
    }

    /**
     * Normaliza um número inteiro não negativo.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return int|null Número normalizado.
     *
     * @since 2.0.0
     */
    private function normalizarInteiroNaoNegativo(
        mixed $valor,
    ): ?int {
        $inteiro =
            filter_var(
                $valor,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 0,
                    ],
                ],
            );

        return $inteiro !== false
            ? $inteiro
            : null;
    }

    /**
     * Normaliza um número decimal.
     *
     * @param  mixed  $valor  Valor recebido.
     * @return float Número normalizado.
     *
     * @since 2.0.0
     */
    private function normalizarDecimal(
        mixed $valor,
    ): float {
        if (! is_numeric($valor)) {
            return self::PONTUACAO_MINIMA;
        }

        $pontuacao =
            (float) $valor;

        if (! is_finite($pontuacao)) {
            return self::PONTUACAO_MINIMA;
        }

        return min(
            self::PONTUACAO_MAXIMA,
            max(
                self::PONTUACAO_MINIMA,
                $pontuacao,
            ),
        );
    }

    /**
     * Formata uma pontuação.
     *
     * @param  float  $pontuacao  Pontuação recebida.
     * @return string Pontuação formatada.
     *
     * @since 2.0.0
     */
    private function formatarPontuacao(
        float $pontuacao,
    ): string {
        return number_format(
            min(
                self::PONTUACAO_MAXIMA,
                max(
                    self::PONTUACAO_MINIMA,
                    $pontuacao,
                ),
            ),
            1,
            ',',
            ' ',
        );
    }
}
