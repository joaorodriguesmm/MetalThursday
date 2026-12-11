<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Enumeracoes\EstadoAudicaoMetalThursday;
use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Audicao;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoAcessoInteracoes;
use App\Servicos\Interacoes\ServicoDisponibilidadeInteracoes;
use App\Servicos\Interacoes\ServicoParametrosListaOuvirMaisTarde;
use App\Servicos\Interacoes\ServicoResolucaoOuvirMaisTarde;
use App\Servicos\Interacoes\ServicoSincronizacaoAudicoes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere as audições associadas aos MetalThursdays e às respetivas secções.
 *
 * A alternância é executada numa transação que bloqueia a entidade audível,
 * garantindo que pedidos concorrentes para a mesma entidade são processados
 * sequencialmente.
 *
 * @phpstan-type EstadoAudicao array{
 *     tipo_audivel: string,
 *     identificador_audivel: int,
 *     marcado_como_ouvido: bool,
 *     numero_audicoes: int,
 *     conteudo_indicador_html: string
 * }
 *
 * @since 1.0.0
 */
final class ControladorAudicao extends Controller
{
    private const TENTATIVAS_TRANSACAO = 3;

    public function __construct(
        private readonly ServicoSincronizacaoAudicoes $servicoSincronizacaoAudicoes,
        private readonly ServicoAcessoInteracoes $servicoAcessoInteracoes,
        private readonly ServicoDisponibilidadeInteracoes $servicoDisponibilidadeInteracoes,
    ) {}

    /**
     * Marca como ouvido um conteúdo da lista pessoal.
     *
     * Não alterna o estado nem aceita um endereço de redirecionamento
     * fornecido pelo cliente.
     */
    public function marcarGuardado(
        Request $pedido,
        string $identificadorRegisto,
        string $tipoAudivel,
        string $identificadorAudivel,
    ): RedirectResponse {
        $identificador = filter_var(
            $identificadorRegisto,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if (! is_int($identificador)) {
            throw new NotFoundHttpException;
        }

        $this->executarAudicao(
            $pedido,
            $tipoAudivel,
            $identificadorAudivel,
            $identificador,
        );

        $parametros = ServicoParametrosListaOuvirMaisTarde::preservar($pedido);

        return to_route('ouvir-mais-tarde.indice', $parametros)
            ->with('sucesso', 'Conteúdo marcado como ouvido.')
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Confirma a identidade e a propriedade do guardado numa transação.
     */
    private function garantirGuardadoCorrespondente(
        MetalThursday|Lancamento|Musica $conteudo,
        int $identificadorRegisto,
        int $identificadorUtilizador,
    ): void {
        $campo = match (true) {
            $conteudo instanceof MetalThursday => 'metal_thursday_id',
            $conteudo instanceof Lancamento => 'lancamento_id',
            $conteudo instanceof Musica => 'musica_id',
        };

        ConteudoOuvirMaisTarde::query()
            ->whereKey($identificadorRegisto)
            ->where('utilizador_id', $identificadorUtilizador)
            ->where($campo, $conteudo->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Altera e sincroniza as audições dentro da mesma transação.
     *
     * A publicação é bloqueada antes das secções e da validação
     * transacional do acesso do utilizador.
     *
     * @throws AuthenticationException
     * @throws NotFoundHttpException
     */
    public function alternar(
        Request $pedido,
        string $tipoAudivel,
        string $identificadorAudivel,
    ): JsonResponse {
        $resultado = $this->executarAudicao(
            $pedido,
            $tipoAudivel,
            $identificadorAudivel,
        );

        if ($resultado === null) {
            throw new LogicException('Resultado de audicao indisponivel.');
        }

        $audivelAtualizado =
            $resultado['audivel'];

        $estado = $resultado['estado'];

        $marcadoComoOuvido = $estado['marcado_como_ouvido'];

        return response()->json([
            'marcado_como_ouvido' => $marcadoComoOuvido,

            'numero_audicoes' => $estado['numero_audicoes'],

            'conteudo_indicador_html' => $estado['conteudo_indicador_html'],

            'audicoes_sincronizadas' => $resultado['audicoes_sincronizadas'],

            'guardados_sincronizados' => $resultado['guardados_sincronizados'],

            'estado_audicao_publicacao' => $resultado['estado_publicacao']->value,

            'mensagem' => match (true) {
                $audivelAtualizado instanceof SeccaoMetalThursday
                    && $marcadoComoOuvido => 'Secção marcada como ouvida.',

                $audivelAtualizado instanceof SeccaoMetalThursday => 'Secção marcada como não ouvida.',

                $marcadoComoOuvido => 'MetalThursday marcada como ouvida.',

                default => 'MetalThursday marcada como não ouvida.',
            },
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array{
     *     audivel: MetalThursday|SeccaoMetalThursday,
     *     estado: EstadoAudicao,
     *     audicoes_sincronizadas: list<EstadoAudicao>,
     *     guardados_sincronizados: list<array{
     *         tipo_conteudo: string,
     *         identificador_conteudo: int,
     *         guardado_para_ouvir_mais_tarde: false
     *     }>,
     *     estado_publicacao: EstadoAudicaoMetalThursday
     * }|null
     */
    private function executarAudicao(
        Request $pedido,
        string $tipoAudivel,
        string $identificadorAudivel,
        ?int $identificadorRegisto = null,
    ): ?array {
        $utilizador =
            $this->obterUtilizadorAutenticado();

        $identificadorUtilizador =
            $utilizador->id;

        $dadosValidados = $pedido->validate([
            'estado_desejado' => ['sometimes', 'required', 'boolean'],
        ]);

        $estadoDesejado = $identificadorRegisto !== null
            ? true
            : (array_key_exists('estado_desejado', $dadosValidados)
                ? (bool) $dadosValidados['estado_desejado']
                : null);

        $identificador = filter_var(
            $identificadorAudivel,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if (! is_int($identificador)) {
            throw new NotFoundHttpException;
        }

        $audivel =
            $this->resolverAudivel(
                $tipoAudivel,
                $identificador,
            );

        $resultado =
            DB::transaction(
                function () use (
                    $audivel,
                    $identificadorUtilizador,
                    $estadoDesejado,
                    $identificadorRegisto,
                ): ?array {
                    $publicacaoBloqueada = $this->servicoDisponibilidadeInteracoes
                        ->obterMetalThursdayPublicadaComBloqueio($audivel);

                    $audivelBloqueado = $this->bloquearAudivel($audivel);

                    if (
                        $audivelBloqueado instanceof SeccaoMetalThursday
                        && $audivelBloqueado->metal_thursday_id !== $publicacaoBloqueada->id
                    ) {
                        throw new NotFoundHttpException;
                    }

                    $conteudoGuardado = $identificadorRegisto !== null
                        ? app(ServicoResolucaoOuvirMaisTarde::class)
                            ->resolverComBloqueio($audivelBloqueado)
                        : null;

                    $this->servicoAcessoInteracoes
                        ->garantirAcessoAtivoComBloqueio($identificadorUtilizador);

                    if (
                        $identificadorRegisto !== null
                        && $conteudoGuardado !== null
                    ) {
                        $this->garantirGuardadoCorrespondente(
                            $conteudoGuardado,
                            $identificadorRegisto,
                            $identificadorUtilizador,
                        );
                    }

                    $resultadoAudicao = $this->servicoSincronizacaoAudicoes
                        ->alternarComResultado(
                            $publicacaoBloqueada,
                            $audivelBloqueado,
                            $identificadorUtilizador,
                            $estadoDesejado,
                        );

                    if ($identificadorRegisto !== null) {
                        if (! $resultadoAudicao['marcado_como_ouvido']) {
                            throw new LogicException('Estado de audicao inconsistente.');
                        }

                        return null;
                    }

                    $dadosSincronizados = $this->obterEstadosSincronizados(
                        $publicacaoBloqueada,
                        $audivelBloqueado,
                        $identificadorUtilizador,
                    );

                    $estados = $dadosSincronizados['estados'];

                    $tipo = $audivelBloqueado instanceof MetalThursday
                        ? TipoEntidadeInteracao::MetalThursday->value
                        : TipoEntidadeInteracao::SeccaoMetalThursday->value;

                    $estado = $estados[$tipo.':'.$audivelBloqueado->id];

                    if ($estado['marcado_como_ouvido'] !== $resultadoAudicao['marcado_como_ouvido']) {
                        throw new LogicException('Estado de audição inconsistente.');
                    }

                    return [
                        'audivel' => $audivelBloqueado,
                        'estado' => $estado,
                        'audicoes_sincronizadas' => array_values($estados),
                        'guardados_sincronizados' => $resultadoAudicao['guardados_sincronizados'],
                        'estado_publicacao' => $dadosSincronizados['estado_publicacao'],
                    ];
                },
                self::TENTATIVAS_TRANSACAO,
            );

        return $resultado;
    }

    /**
     * Resolve a entidade que recebe a audição.
     *
     * Apenas os tipos definidos na enumeração das entidades de interação podem
     * ser resolvidos.
     *
     * @param  string  $tipo  Slug recebido através da rota.
     * @param  int  $identificador  Identificador recebido através da rota.
     * @return MetalThursday|SeccaoMetalThursday Entidade encontrada.
     *
     * @throws NotFoundHttpException Quando o tipo ou identificador não são
     *                               válidos.
     *
     * @since 2.0.0
     */
    private function resolverAudivel(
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
     * Bloqueia a entidade durante a alteração da audição.
     *
     * @param  MetalThursday|SeccaoMetalThursday  $audivel  Entidade original.
     * @return MetalThursday|SeccaoMetalThursday Entidade bloqueada.
     *
     * @since 2.0.0
     */
    private function bloquearAudivel(
        MetalThursday|SeccaoMetalThursday $audivel,
    ): MetalThursday|SeccaoMetalThursday {
        if ($audivel instanceof MetalThursday) {
            return MetalThursday::query()
                ->whereKey(
                    $audivel->getKey(),
                )
                ->lockForUpdate()
                ->firstOrFail();
        }

        return SeccaoMetalThursday::query()
            ->whereKey(
                $audivel->getKey(),
            )
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Obtém os estados de audição enquanto a publicação permanece bloqueada.
     *
     * As audições são consultadas em lote, por tipo, com leituras atuais.
     * Os nomes são obtidos separadamente para evitar bloquear utilizadores
     * que não são responsáveis pelo pedido.
     *
     * @return array{
     *     estados: array<string, EstadoAudicao>,
     *     estado_publicacao: EstadoAudicaoMetalThursday
     * }
     */
    private function obterEstadosSincronizados(
        MetalThursday $publicacao,
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
    ): array {
        $seccoesMusicais = $this->servicoSincronizacaoAudicoes
            ->obterSeccoesMusicais($publicacao);

        $seccoes = $seccoesMusicais;

        // Mantém a resposta da entidade acionada nos pedidos antigos
        // relativos a secções excluídas do progresso.
        if (
            $audivel instanceof SeccaoMetalThursday
            && ! in_array($audivel->id, $seccoes, true)
        ) {
            $seccoes[] = $audivel->id;
            sort($seccoes, SORT_NUMERIC);
        }

        $tipoGlobal = $publicacao->getMorphClass();
        $tipoSeccao = (new SeccaoMetalThursday)->getMorphClass();

        $grupos = [
            $tipoGlobal => [$publicacao->id],
            $tipoSeccao => $seccoes,
        ];

        $registos = [];
        $identificadoresUtilizadores = [];

        foreach ($grupos as $tipo => $identificadores) {
            if ($identificadores === []) {
                continue;
            }

            $audicoes = Audicao::query()
                ->where('tipo_audivel', $tipo)
                ->whereIn('audivel_id', $identificadores)
                ->orderBy('audivel_id')
                ->orderBy('utilizador_id')
                ->lockForUpdate()
                ->get(['audivel_id', 'utilizador_id']);

            foreach ($audicoes as $audicao) {
                if ($audicao->utilizador_id < 1) {
                    throw new LogicException('Identificador de utilizador inválido.');
                }

                $registos[$tipo][$audicao->audivel_id][] = $audicao->utilizador_id;
                $identificadoresUtilizadores[$audicao->utilizador_id] = true;
            }
        }

        $nomes = DB::table('utilizadores')
            ->whereIn('id', array_keys($identificadoresUtilizadores))
            ->pluck('nome', 'id');

        $estados = [];

        foreach ($grupos as $tipo => $identificadores) {
            $global = $tipo === $tipoGlobal;
            $slug = $global
                ? TipoEntidadeInteracao::MetalThursday->value
                : TipoEntidadeInteracao::SeccaoMetalThursday->value;

            foreach ($identificadores as $identificador) {
                $ouvintes = $registos[$tipo][$identificador] ?? [];
                $utilizadores = [];

                foreach ($ouvintes as $ouvinte) {
                    $nome = $nomes->get($ouvinte);

                    if (! is_string($nome) || trim($nome) === '') {
                        throw new LogicException(
                            'Foi encontrada uma audição associada a um utilizador sem nome válido.',
                        );
                    }

                    $utilizadores[] = [
                        'identificador' => $ouvinte,
                        'nome' => trim($nome),
                    ];
                }

                usort(
                    $utilizadores,
                    static fn (array $primeiro, array $segundo): int => strnatcasecmp($primeiro['nome'], $segundo['nome'])
                        ?: $primeiro['identificador'] <=> $segundo['identificador'],
                );

                $conteudo = $utilizadores === []
                    ? ($global
                        ? 'Ninguém marcou esta MetalThursday como ouvida.'
                        : 'Ninguém marcou esta secção como ouvida.')
                    : implode('<br>', array_map(
                        static fn (array $utilizador): string => e($utilizador['nome']),
                        $utilizadores,
                    ));

                $estados[$slug.':'.$identificador] = [
                    'tipo_audivel' => $slug,
                    'identificador_audivel' => $identificador,
                    'marcado_como_ouvido' => in_array($identificadorUtilizador, $ouvintes, true),
                    'numero_audicoes' => count($ouvintes),
                    'conteudo_indicador_html' => $conteudo,
                ];
            }
        }

        $totalMusicais = count($seccoesMusicais);
        $numeroOuvidas = 0;

        foreach ($seccoesMusicais as $identificador) {
            if (in_array(
                $identificadorUtilizador,
                $registos[$tipoSeccao][$identificador] ?? [],
                true,
            )) {
                $numeroOuvidas++;
            }
        }

        $audicaoGlobal = in_array(
            $identificadorUtilizador,
            $registos[$tipoGlobal][$publicacao->id] ?? [],
            true,
        );

        $estadoPublicacao = match (true) {
            $totalMusicais === 0 => $audicaoGlobal
                ? EstadoAudicaoMetalThursday::Ouvidas
                : EstadoAudicaoMetalThursday::PorOuvir,

            $numeroOuvidas === 0 => EstadoAudicaoMetalThursday::PorOuvir,

            $numeroOuvidas === $totalMusicais => EstadoAudicaoMetalThursday::Ouvidas,

            default => EstadoAudicaoMetalThursday::Parcial,
        };

        return [
            'estados' => $estados,
            'estado_publicacao' => $estadoPublicacao,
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
                'É necessário iniciar sessão para registar uma audição.',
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
