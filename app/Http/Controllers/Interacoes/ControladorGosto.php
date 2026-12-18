<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacaoComentario;
use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\Gosto;
use App\Servicos\Interacoes\ServicoAcessoInteracoes;
use App\Servicos\Interacoes\ServicoDisponibilidadeInteracoes;
use App\Servicos\Notificacoes\NotificadorInteracoes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gere os gostos associados aos comentários.
 *
 * A alternância é executada numa transação e bloqueia o comentário, garantindo
 * que pedidos concorrentes para o mesmo comentário são processados
 * sequencialmente.
 *
 * @since 1.0.0
 */
final class ControladorGosto extends Controller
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
     * Ação utilizada na notificação de um novo gosto.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const ACAO_GOSTOU =
        'gostou';

    /**
     * Mensagem apresentada quando o gosto é adicionado.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const MENSAGEM_GOSTO_ADICIONADO =
        'Gosto adicionado.';

    /**
     * Mensagem apresentada quando o gosto é removido.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const MENSAGEM_GOSTO_REMOVIDO =
        'Gosto removido.';

    /**
     * Texto apresentado quando o comentário ainda não possui gostos.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const MENSAGEM_SEM_GOSTOS =
        'Ainda não há gostos.';

    /**
     * Cria o controlador.
     *
     * @param  NotificadorInteracoes  $notificadorInteracoes  Serviço de
     *                                                        notificações.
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
    ) {}

    /**
     * Define o estado do gosto do utilizador autenticado ou alterna-o
     * quando o pedido não inclui estado_desejado.
     *
     * O bloqueio do comentário serializa as operações e a restrição
     * única impede gostos duplicados por utilizador.
     *
     * A alteração e o enfileiramento de notificações pertencem à
     * mesma transação. Só a criação efetiva de um gosto notifica.
     * A contagem e o indicador são obtidos após libertar o bloqueio.
     *
     * @param  Request  $pedido  Pedido HTTP com estado_desejado opcional.
     * @param  Comentario  $comentario  Comentário alterado.
     * @return JsonResponse Estado atualizado do gosto.
     *
     * @throws AuthenticationException Quando não existe autenticação válida.
     *
     * @since 1.0.0
     */
    public function alternar(
        Request $pedido,
        Comentario $comentario,
    ): JsonResponse {
        $utilizador =
            $this->obterUtilizadorAutenticado();

        $identificadorUtilizador =
            $utilizador->id;

        $dadosValidados = $pedido->validate([
            'estado_desejado' => ['sometimes', 'required', 'boolean'],
            'reacao_desejada' => [
                'sometimes',
                'required',
                'string',
                'prohibits:estado_desejado',
                Rule::in([
                    ...array_column(TipoReacaoComentario::cases(), 'value'),
                    'nenhuma',
                ]),
            ],
        ]);

        $estadoDesejado = array_key_exists('estado_desejado', $dadosValidados)
            ? (bool) $dadosValidados['estado_desejado']
            : null;

        $reacaoDesejada = $dadosValidados['reacao_desejada'] ?? null;
        $pedidoReacao = is_string($reacaoDesejada);
        $tipoDesejado = is_string($reacaoDesejada)
            ? TipoReacaoComentario::tryFrom($reacaoDesejada)
            : null;

        /**
         * @var array{
         *     comentario: Comentario,
         *     adicionado: bool,
         *     tipo_reacao: TipoReacaoComentario|null
         * } $resultado
         */
        $resultado =
            DB::transaction(
                function () use (
                    $comentario,
                    $identificadorUtilizador,
                    $utilizador,
                    $estadoDesejado,
                    $pedidoReacao,
                    $tipoDesejado,
                ): array {
                    $comentarioBloqueado =
                        Comentario::query()
                            ->whereKey(
                                $comentario->getKey(),
                            )
                            ->lockForUpdate()
                            ->firstOrFail();

                    if (
                        $comentarioBloqueado
                            ->temConteudoEliminado()
                    ) {
                        abort(
                            Response::HTTP_GONE,
                        );
                    }

                    $this->servicoDisponibilidadeInteracoes
                        ->obterMetalThursdayPublicadaComBloqueio(
                            $comentarioBloqueado,
                        );

                    $this->servicoAcessoInteracoes
                        ->garantirAcessoAtivoComBloqueio(
                            $identificadorUtilizador,
                        );

                    $gosto =
                        $comentarioBloqueado
                            ->gostos()
                            ->where(
                                'utilizador_id',
                                $identificadorUtilizador,
                            )
                            ->first();

                    $tipoAtual = $gosto instanceof Gosto
                        ? $gosto->tipo_reacao
                        : null;

                    $tipoReacao = $pedidoReacao
                        ? $tipoDesejado
                        : (
                            ($estadoDesejado ?? ($tipoAtual === null))
                                ? ($tipoAtual ?? TipoReacaoComentario::Gosto)
                                : null
                        );

                    $adicionado = $tipoReacao !== null;

                    $gostoCriado = false;

                    if ($tipoReacao !== null && ! ($gosto instanceof Gosto)) {
                        $comentarioBloqueado
                            ->gostos()
                            ->create([
                                'utilizador_id' => $identificadorUtilizador,
                                'tipo_reacao' => $tipoReacao,
                            ]);

                        $gostoCriado = true;
                    } elseif ($gosto instanceof Gosto) {
                        if ($tipoReacao === null) {
                            $gosto->deleteOrFail();
                        } elseif ($tipoAtual !== $tipoReacao) {
                            $gosto->tipo_reacao = $tipoReacao;
                            $gosto->saveOrFail();
                        }
                    }

                    if ($gostoCriado && $tipoReacao?->ePositiva() === true) {
                        $this->notificadorInteracoes
                            ->notificarOutrosUtilizadores(
                                sujeito: $comentarioBloqueado,
                                causador: $utilizador,
                                acao: self::ACAO_GOSTOU,
                                enfileirarNaTransacao: true,
                            );
                    }

                    return [
                        'comentario' => $comentarioBloqueado,

                        'adicionado' => $adicionado,

                        'tipo_reacao' => $tipoReacao,
                    ];
                },
                self::TENTATIVAS_TRANSACAO,
            );

        $comentarioAtualizado =
            $resultado['comentario'];

        $adicionado =
            $resultado['adicionado'];

        if ($pedidoReacao) {
            $contagens = $this->obterContagensReacoes($comentarioAtualizado);

            $numeroPositivas = 0;

            foreach (TipoReacaoComentario::cases() as $tipo) {
                if ($tipo->ePositiva()) {
                    $numeroPositivas += $contagens[$tipo->value];
                }
            }

            return response()->json([
                'adicionado' => $adicionado,
                'tipo_reacao' => $resultado['tipo_reacao']?->value,
                'numero_reacoes' => array_sum($contagens),
                'numero_reacoes_positivas' => $numeroPositivas,
                'contagens_reacoes' => $contagens,
                'mensagem' => $adicionado ? 'Reação definida.' : 'Reação removida.',
            ]);
        }

        $dadosIndicador =
            $this->obterDadosIndicador(
                $comentarioAtualizado,
            );

        return response()->json([
            'adicionado' => $adicionado,

            'numero_gostos' => $dadosIndicador['numero_gostos'],

            'mensagem' => $adicionado
                ? self::MENSAGEM_GOSTO_ADICIONADO
                : self::MENSAGEM_GOSTO_REMOVIDO,

            'conteudo_indicador_html' => $dadosIndicador['conteudo_html'],
        ]);
    }

    /**
     * Obtém os utilizadores que gostaram do comentário.
     *
     * Um comentário cujo conteúdo foi eliminado mantém-se apenas como elemento
     * estrutural da conversa e deixa de disponibilizar as interações associadas
     * ao conteúdo original.
     *
     * @param  Comentario  $comentario  Comentário consultado.
     * @return JsonResponse Lista de utilizadores.
     *
     * @since 1.0.0
     */
    public function listarUtilizadores(
        Comentario $comentario,
    ): JsonResponse {
        if (
            $comentario
                ->temConteudoEliminado()
        ) {
            abort(
                Response::HTTP_GONE,
            );
        }

        $this->servicoDisponibilidadeInteracoes
            ->obterMetalThursdayPublicada(
                $comentario,
            );

        $dadosIndicador =
            $this->obterDadosIndicador(
                $comentario,
            );

        return response()->json([
            'nomes' => $dadosIndicador['nomes'],

            'utilizadores_por_reacao' => $dadosIndicador['utilizadores_por_reacao'],

            'conteudo_indicador_html' => $dadosIndicador['conteudo_html'],
        ]);
    }

    /**
     * Obtém os contadores numa única consulta, sem carregar utilizadores.
     *
     * @return array<string, int>
     */
    private function obterContagensReacoes(Comentario $comentario): array
    {
        $contagens = [];

        foreach (TipoReacaoComentario::cases() as $tipo) {
            $contagens[$tipo->value] = 0;
        }

        $registos = DB::table('gostos')
            ->where('comentario_id', $comentario->id)
            ->selectRaw('tipo_reacao, COUNT(*) AS quantidade')
            ->groupBy('tipo_reacao')
            ->pluck('quantidade', 'tipo_reacao');

        foreach ($registos as $tipo => $quantidade) {
            if (! is_string($tipo) || ! isset($contagens[$tipo]) || ! is_numeric($quantidade)) {
                throw new LogicException('Contagem de reações inválida.');
            }

            $contagens[$tipo] = (int) $quantidade;
        }

        return $contagens;
    }

    /**
     * Obtém os dados utilizados no indicador dos gostos.
     *
     * A mesma consulta fornece os nomes apresentados e o número total de
     * gostos. Os nomes são escapados antes de serem incluídos no fragmento
     * HTML devolvido ao cliente.
     *
     * @param  Comentario  $comentario  Comentário consultado.
     * @return array{
     *     nomes: list<string>,
     *     utilizadores_por_reacao: array<string, list<string>>,
     *     numero_gostos: int,
     *     conteudo_html: string
     * } Dados preparados.
     *
     * @throws LogicException Quando a consulta devolve um nome persistido com
     *                        um formato inválido.
     *
     * @since 2.0.0
     */
    private function obterDadosIndicador(
        Comentario $comentario,
    ): array {
        $nomesObtidos =
            $comentario
                ->gostos()
                ->join(
                    'utilizadores',
                    'utilizadores.id',
                    '=',
                    'gostos.utilizador_id',
                )
                ->orderBy(
                    'utilizadores.nome',
                )
                ->orderBy(
                    'utilizadores.id',
                )
                ->toBase()
                ->get([
                    'utilizadores.nome',
                    'gostos.tipo_reacao',
                ])
                ->all();

        $nomes = [];
        $utilizadoresPorReacao = [];

        foreach (TipoReacaoComentario::cases() as $tipo) {
            $utilizadoresPorReacao[$tipo->value] = [];
        }

        foreach ($nomesObtidos as $registo) {
            $nome = $registo->nome;
            $tipo = $registo->tipo_reacao;

            if (! is_string($tipo) || ! isset($utilizadoresPorReacao[$tipo])) {
                throw new LogicException('Tipo de reação persistido inválido.');
            }

            if (! is_string($nome)) {
                throw new LogicException(
                    'Foi encontrado um utilizador com um nome persistido inválido.',
                );
            }

            $nomeNormalizado =
                trim(
                    $nome,
                );

            if ($nomeNormalizado === '') {
                throw new LogicException(
                    'Foi encontrado um utilizador sem um nome persistido válido.',
                );
            }

            $nomes[] =
                $nomeNormalizado;

            $utilizadoresPorReacao[$tipo][] = $nomeNormalizado;
        }

        $nomesEscapados =
            array_map(
                static fn (
                    string $nome,
                ): string => e(
                    $nome,
                ),
                $nomes,
            );

        return [
            'nomes' => $nomes,

            'utilizadores_por_reacao' => $utilizadoresPorReacao,

            'numero_gostos' => count(
                $nomes,
            ),

            'conteudo_html' => $nomesEscapados === []
                ? self::MENSAGEM_SEM_GOSTOS
                : implode(
                    '<br>',
                    $nomesEscapados,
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
                'É necessário iniciar sessão para adicionar um gosto.',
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
