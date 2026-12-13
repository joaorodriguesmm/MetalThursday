<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interacoes\GuardarAvaliacaoRequest;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Avaliacao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoAcessoInteracoes;
use App\Servicos\Interacoes\ServicoDisponibilidadeInteracoes;
use App\Servicos\Interacoes\ServicoEstadosAudicao;
use App\Servicos\Interacoes\ServicoSincronizacaoAudicoes;
use App\Servicos\Notificacoes\NotificadorInteracoes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere as avaliações atribuídas a MetalThursdays e respetivas secções.
 *
 * A criação e a atualização das avaliações são executadas dentro de uma
 * transação que bloqueia a entidade avaliada, garantindo uma única avaliação
 * por utilizador e entidade mesmo perante pedidos concorrentes.
 *
 * @since 1.0.0
 */
final class ControladorAvaliacao extends Controller
{
    /**
     * Número máximo de tentativas perante conflitos transitórios.
     *
     * @var int
     *
     * @since 2.0.0
     */
    private const TENTATIVAS_TRANSACAO =
        3;

    /**
     * Ação utilizada nas notificações de avaliações.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const ACAO_AVALIOU =
        'avaliou';

    /**
     * Conteúdo apresentado quando ainda não existem avaliações.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const MENSAGEM_SEM_AVALIACOES =
        'Ainda sem avaliações.';

    /**
     * Cria o controlador.
     *
     * @param  NotificadorInteracoes  $notificadorInteracoes  Serviço responsável
     *                                                        pelas notificações.
     * @param  ServicoDisponibilidadeInteracoes  $servicoDisponibilidadeInteracoes  Serviço responsável
     *                                                                              pela disponibilidade
     *                                                                              temporal.
     *
     * @since 2.0.0
     */
    public function __construct(
        private readonly NotificadorInteracoes $notificadorInteracoes,
        private readonly ServicoAcessoInteracoes $servicoAcessoInteracoes,
        private readonly ServicoDisponibilidadeInteracoes $servicoDisponibilidadeInteracoes,
        private readonly ServicoSincronizacaoAudicoes $servicoSincronizacaoAudicoes,
        private readonly ServicoEstadosAudicao $servicoEstadosAudicao,
    ) {}

    /**
     * Cria ou atualiza a avaliação do utilizador autenticado.
     *
     * A entidade avaliada é bloqueada durante a transação. Uma avaliação
     * existente apenas é persistida quando a pontuação foi efetivamente
     * alterada.
     *
     * O enfileiramento da notificação integra a transação e só acontece
     * quando ocorreu uma criação ou alteração efetiva.
     *
     * A avaliação, a sincronização das audições, a remoção automática dos
     * guardados e a preparação dos indicadores integram a mesma transação.
     *
     * @param  GuardarAvaliacaoRequest  $pedido  Pedido validado.
     * @param  string  $tipoAvaliavel  Tipo da entidade avaliada.
     * @param  int  $identificadorAvaliavel  Identificador da entidade.
     * @return JsonResponse Estado atualizado das avaliações.
     *
     * @throws AuthenticationException Quando não existe autenticação válida.
     * @throws NotFoundHttpException Quando o tipo ou o identificador não são
     *                               válidos.
     *
     * @since 1.0.0
     */
    public function guardar(
        GuardarAvaliacaoRequest $pedido,
        string $tipoAvaliavel,
        int $identificadorAvaliavel,
    ): JsonResponse {
        $utilizador =
            $this->obterUtilizadorAutenticado();

        $identificadorUtilizador =
            $utilizador->id;

        $pontuacao =
            $pedido->obterPontuacao();

        $avaliavel =
            $this->resolverAvaliavel(
                $tipoAvaliavel,
                $identificadorAvaliavel,
            );

        $resultado =
            DB::transaction(
                function () use (
                    $avaliavel,
                    $identificadorUtilizador,
                    $pontuacao,
                    $utilizador,
                ): array {
                    $publicacaoBloqueada = $this->servicoDisponibilidadeInteracoes
                        ->obterMetalThursdayPublicadaComBloqueio(
                            $avaliavel,
                        );

                    $avaliavelBloqueado =
                        $this->bloquearAvaliavel(
                            $avaliavel,
                        );

                    if (
                        $avaliavelBloqueado instanceof SeccaoMetalThursday
                        && $avaliavelBloqueado->metal_thursday_id !== $publicacaoBloqueada->id
                    ) {
                        throw new NotFoundHttpException;
                    }

                    $this->servicoDisponibilidadeInteracoes
                        ->garantirSuporteAvaliacaoEAudicao($avaliavelBloqueado);

                    $this->servicoAcessoInteracoes
                        ->garantirAcessoAtivoComBloqueio(
                            $identificadorUtilizador,
                        );

                    $avaliacao =
                        $avaliavelBloqueado
                            ->avaliacoes()
                            ->where(
                                'utilizador_id',
                                $identificadorUtilizador,
                            )
                            ->first();

                    $avaliacaoCriada = $avaliacao === null;

                    $avaliacaoAlterada =
                        false;

                    if ($avaliacao instanceof Avaliacao) {
                        $pontuacaoAtual =
                            round(
                                $avaliacao->pontuacao,
                                1,
                            );

                        if ($pontuacaoAtual !== $pontuacao) {
                            $avaliacao->updateOrFail([
                                'pontuacao' => $pontuacao,
                            ]);

                            $avaliacaoAlterada =
                                true;
                        }
                    } else {
                        $avaliavelBloqueado
                            ->avaliacoes()
                            ->create([
                                'utilizador_id' => $identificadorUtilizador,

                                'pontuacao' => $pontuacao,
                            ]);

                        $avaliacaoAlterada =
                            true;
                    }

                    $resultadoAudicao = $this->servicoSincronizacaoAudicoes
                        ->marcarAposAvaliacao(
                            $publicacaoBloqueada,
                            $avaliavelBloqueado,
                            $identificadorUtilizador,
                        );

                    $audicao = null;

                    if ($resultadoAudicao !== null) {
                        $dadosSincronizados = $this->servicoEstadosAudicao
                            ->obterEstadosSincronizados(
                                $publicacaoBloqueada,
                                $avaliavelBloqueado,
                                $identificadorUtilizador,
                            );

                        $tipo = $avaliavelBloqueado instanceof MetalThursday
                            ? TipoEntidadeInteracao::MetalThursday->value
                            : TipoEntidadeInteracao::SeccaoMetalThursday->value;

                        $estado = $dadosSincronizados['estados'][$tipo.':'.$avaliavelBloqueado->id]
                            ?? throw new LogicException('Estado de audição indisponível.');

                        if (
                            ! $estado['marcado_como_ouvido']
                            || ! $resultadoAudicao['marcado_como_ouvido']
                        ) {
                            throw new LogicException('Estado de audição inconsistente.');
                        }

                        $audicao = [
                            ...$estado,
                            'audicao_adicionada' => $resultadoAudicao['audicao_adicionada'],
                            'audicoes_sincronizadas' => array_values($dadosSincronizados['estados']),
                            'guardados_sincronizados' => $resultadoAudicao['guardados_sincronizados'],
                            'estado_audicao_publicacao' => $dadosSincronizados['estado_publicacao']->value,
                        ];
                    }

                    if ($avaliacaoAlterada) {
                        $this->notificadorInteracoes
                            ->notificarOutrosUtilizadores(
                                sujeito: $avaliavelBloqueado,
                                causador: $utilizador,
                                acao: self::ACAO_AVALIOU,
                                enfileirarNaTransacao: true,
                            );
                    }

                    $dadosIndicador = $this->obterDadosIndicador($avaliavelBloqueado);

                    $audicaoAdicionada = $resultadoAudicao['audicao_adicionada'] ?? false;

                    $mensagem = match (true) {
                        $avaliacaoCriada && $audicaoAdicionada => 'Avaliação guardada e conteúdo marcado como ouvido.',
                        $avaliacaoAlterada && $audicaoAdicionada => 'Avaliação atualizada e conteúdo marcado como ouvido.',
                        $audicaoAdicionada => 'Conteúdo marcado como ouvido.',
                        $avaliacaoCriada => 'Avaliação guardada com sucesso.',
                        $avaliacaoAlterada => 'Avaliação atualizada com sucesso.',
                        default => 'Avaliação guardada com sucesso.',
                    };

                    return [
                        'media_avaliacoes' => round($dadosIndicador['media_avaliacoes'], 1),
                        'numero_avaliacoes' => $dadosIndicador['numero_avaliacoes'],
                        'pontuacao_utilizador' => $pontuacao,
                        'conteudo_indicador_html' => $dadosIndicador['conteudo_html'],
                        'avaliacao_alterada' => $avaliacaoAlterada,
                        'audicao' => $audicao,
                        'mensagem' => $mensagem,
                    ];
                },
                self::TENTATIVAS_TRANSACAO,
            );

        return response()->json($resultado)
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Elimina a avaliação do utilizador autenticado.
     *
     * A entidade avaliada é bloqueada durante a transação para serializar a
     * remoção com eventuais criações ou atualizações concorrentes.
     *
     * A operação é idempotente: quando o utilizador já não possui avaliação,
     * é devolvido o estado atual sem provocar erro.
     *
     * A remoção de uma avaliação não gera uma nova notificação de interação.
     * Os indicadores são preparados antes de libertar o bloqueio da publicação.
     *
     * @param  string  $tipoAvaliavel  Tipo da entidade avaliada.
     * @param  int  $identificadorAvaliavel  Identificador da entidade.
     * @return JsonResponse Estado atualizado das avaliações.
     *
     * @throws AuthenticationException Quando não existe autenticação válida.
     * @throws NotFoundHttpException Quando o tipo ou o identificador não são
     *                               válidos.
     *
     * @since 2.0.0
     */
    public function eliminar(
        string $tipoAvaliavel,
        int $identificadorAvaliavel,
    ): JsonResponse {
        $utilizador =
            $this->obterUtilizadorAutenticado();

        $identificadorUtilizador =
            $utilizador->id;

        $avaliavel =
            $this->resolverAvaliavel(
                $tipoAvaliavel,
                $identificadorAvaliavel,
            );

        $dadosIndicador =
            DB::transaction(
                function () use (
                    $avaliavel,
                    $identificadorUtilizador,
                ): array {
                    $publicacaoBloqueada = $this->servicoDisponibilidadeInteracoes
                        ->obterMetalThursdayPublicadaComBloqueio(
                            $avaliavel,
                        );

                    $avaliavelBloqueado =
                        $this->bloquearAvaliavel(
                            $avaliavel,
                        );

                    if (
                        $avaliavelBloqueado instanceof SeccaoMetalThursday
                        && $avaliavelBloqueado->metal_thursday_id !== $publicacaoBloqueada->id
                    ) {
                        throw new NotFoundHttpException;
                    }

                    $this->servicoDisponibilidadeInteracoes
                        ->garantirSuporteAvaliacaoEAudicao($avaliavelBloqueado);

                    $this->servicoAcessoInteracoes
                        ->garantirAcessoAtivoComBloqueio(
                            $identificadorUtilizador,
                        );

                    $avaliacao =
                        $avaliavelBloqueado
                            ->avaliacoes()
                            ->where(
                                'utilizador_id',
                                $identificadorUtilizador,
                            )
                            ->first();

                    if ($avaliacao instanceof Avaliacao) {
                        $avaliacao->deleteOrFail();
                    }

                    return $this->obterDadosIndicador($avaliavelBloqueado);
                },
                self::TENTATIVAS_TRANSACAO,
            );

        return response()->json([
            'mensagem' => 'Avaliação limpa com sucesso.',

            'media_avaliacoes' => round(
                $dadosIndicador['media_avaliacoes'],
                1,
            ),

            'numero_avaliacoes' => $dadosIndicador['numero_avaliacoes'],

            'pontuacao_utilizador' => 0.0,

            'conteudo_indicador_html' => $dadosIndicador['conteudo_html'],
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Resolve a entidade que recebe a avaliação.
     *
     * Apenas os tipos definidos na enumeração das entidades de interação podem
     * ser resolvidos.
     *
     * @param  string  $tipo  Slug recebido através da rota.
     * @param  int  $identificador  Identificador recebido através da rota.
     * @return MetalThursday|SeccaoMetalThursday Entidade encontrada.
     *
     * @throws NotFoundHttpException Quando o tipo ou o identificador não são
     *                               válidos.
     *
     * @since 2.0.0
     */
    private function resolverAvaliavel(
        string $tipo,
        int $identificador,
    ): MetalThursday|SeccaoMetalThursday {
        if ($identificador < 1) {
            throw new NotFoundHttpException;
        }

        $tipoEntidade =
            TipoEntidadeInteracao::deSlug(
                $tipo,
            );

        if ($tipoEntidade === null) {
            throw new NotFoundHttpException;
        }

        $classeModelo =
            $tipoEntidade->obterClasseModelo();

        return $classeModelo::query()
            ->findOrFail(
                $identificador,
            );
    }

    /**
     * Bloqueia a entidade durante a atualização da avaliação.
     *
     * @param  MetalThursday|SeccaoMetalThursday  $avaliavel  Entidade original.
     * @return MetalThursday|SeccaoMetalThursday Entidade bloqueada.
     *
     * @since 2.0.0
     */
    private function bloquearAvaliavel(
        MetalThursday|SeccaoMetalThursday $avaliavel,
    ): MetalThursday|SeccaoMetalThursday {
        if ($avaliavel instanceof MetalThursday) {
            return MetalThursday::query()
                ->whereKey(
                    $avaliavel->getKey(),
                )
                ->lockForUpdate()
                ->firstOrFail();
        }

        return SeccaoMetalThursday::query()
            ->whereKey(
                $avaliavel->getKey(),
            )
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Obtém a média, a contagem e o indicador das avaliações.
     *
     * Uma única consulta obtém as pontuações e os nomes necessários. A média e
     * o número total são calculados em memória a partir desses mesmos registos,
     * evitando uma consulta agregada separada.
     *
     * Os nomes são validados e escapados antes de serem incluídos no fragmento
     * HTML devolvido ao cliente.
     *
     * @param  MetalThursday|SeccaoMetalThursday  $avaliavel  Entidade
     *                                                        consultada.
     * @return array{
     *     media_avaliacoes: float,
     *     numero_avaliacoes: int,
     *     conteudo_html: string
     * } Dados preparados.
     *
     * @throws LogicException Quando uma avaliação possui dados persistidos
     *                        inválidos.
     *
     * @since 2.0.0
     */
    private function obterDadosIndicador(
        MetalThursday|SeccaoMetalThursday $avaliavel,
    ): array {
        $modeloAvaliacao =
            new Avaliacao;

        $tabelaAvaliacoes =
            $modeloAvaliacao->getTable();

        $avaliacoes =
            DB::table(
                $tabelaAvaliacoes,
            )
                ->join(
                    'utilizadores',
                    'utilizadores.id',
                    '=',
                    $tabelaAvaliacoes.'.utilizador_id',
                )
                ->where(
                    $tabelaAvaliacoes.'.avaliavel_id',
                    $avaliavel->getKey(),
                )
                ->where(
                    $tabelaAvaliacoes.'.tipo_avaliavel',
                    $avaliavel->getMorphClass(),
                )
                ->orderByDesc(
                    $tabelaAvaliacoes.'.pontuacao',
                )
                ->orderBy(
                    $tabelaAvaliacoes.'.id',
                )
                ->get([
                    $tabelaAvaliacoes.'.pontuacao',

                    'utilizadores.nome',
                ]);

        if ($avaliacoes->isEmpty()) {
            return [
                'media_avaliacoes' => 0.0,

                'numero_avaliacoes' => 0,

                'conteudo_html' => self::MENSAGEM_SEM_AVALIACOES,
            ];
        }

        $somaPontuacoes =
            0.0;

        $linhas = [];

        foreach ($avaliacoes as $avaliacao) {
            $pontuacao =
                $avaliacao->pontuacao
                ?? null;

            if (
                ! is_int($pontuacao)
                && ! is_float($pontuacao)
                && ! is_string($pontuacao)
            ) {
                throw new LogicException(
                    'Foi encontrada uma avaliação com uma pontuação persistida inválida.',
                );
            }

            if (! is_numeric($pontuacao)) {
                throw new LogicException(
                    'Foi encontrada uma avaliação com uma pontuação persistida inválida.',
                );
            }

            $pontuacaoNormalizada =
                (float) $pontuacao;

            if (! is_finite($pontuacaoNormalizada)) {
                throw new LogicException(
                    'Foi encontrada uma avaliação com uma pontuação persistida inválida.',
                );
            }

            $nome =
                $avaliacao->nome
                ?? null;

            if (! is_string($nome)) {
                throw new LogicException(
                    'Foi encontrada uma avaliação sem um utilizador válido.',
                );
            }

            $nomeNormalizado =
                trim(
                    $nome,
                );

            if ($nomeNormalizado === '') {
                throw new LogicException(
                    'Foi encontrada uma avaliação associada a um utilizador sem nome válido.',
                );
            }

            $somaPontuacoes +=
                $pontuacaoNormalizada;

            $linhas[] =
                sprintf(
                    '%s: %s',
                    e(
                        $nomeNormalizado,
                    ),
                    number_format(
                        $pontuacaoNormalizada,
                        1,
                        ',',
                        '',
                    ),
                );
        }

        $numeroAvaliacoes =
            count(
                $linhas,
            );

        return [
            'media_avaliacoes' => $somaPontuacoes / $numeroAvaliacoes,

            'numero_avaliacoes' => $numeroAvaliacoes,

            'conteudo_html' => implode(
                '<br>',
                $linhas,
            ),
        ];
    }

    /**
     * Obtém o utilizador autenticado através do guard da aplicação.
     *
     * @return Utilizador Utilizador autenticado e persistido.
     *
     * @throws AuthenticationException Quando não existe autenticação válida.
     *
     * @since 2.0.0
     */
    private function obterUtilizadorAutenticado(): Utilizador
    {
        $utilizador =
            Auth::guard(
                'sessao',
            )->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException(
                'É necessário iniciar sessão para avaliar.',
            );
        }

        $identificador =
            $utilizador->getKey();

        if (
            ! is_numeric($identificador)
            || (int) $identificador < 1
        ) {
            throw new AuthenticationException(
                'Não foi possível identificar o utilizador autenticado.',
            );
        }

        return $utilizador;
    }
}
