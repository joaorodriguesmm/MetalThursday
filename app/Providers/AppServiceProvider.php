<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comum\Ligacao;
use App\Models\Musica\Artista;
use App\Regras\Autenticacao\RequisitosPalavraPasse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use LogicException;

/**
 * Regista e configura os serviços gerais da aplicação.
 *
 * O nome desta classe permanece em inglês por corresponder ao provider geral
 * convencional do Laravel.
 *
 * @since 1.0.0
 */
final class AppServiceProvider extends ServiceProvider
{
    /**
     * Alias polimórfico persistido para os utilizadores.
     *
     * @since 2.0.0
     */
    private const ALIAS_POLIMORFICO_UTILIZADOR =
        'utilizador';

    /**
     * Alias polimórfico persistido para os artistas.
     *
     * @since 2.0.0
     */
    private const ALIAS_POLIMORFICO_ARTISTA =
        'artista';

    /**
     * Inicia os serviços e as configurações gerais da aplicação.
     *
     * @since 1.0.0
     */
    public function boot(): void
    {
        $this->garantirAmbienteTestesSeguro();

        $this->configurarModelosEloquent();
        $this->configurarMapaPolimorfico();
        $this->configurarRelacoesDinamicas();
        $this->configurarRequisitosPalavraPasse();
        $this->configurarLimitadoresIntegracoes();
        $this->configurarLimitadoresInteracoes();
        $this->configurarLimitadoresChat();
        $this->configurarPaginacao();
    }

    /**
     * Ativa as verificações estritas dos modelos fora de produção.
     *
     * @since 2.0.0
     */
    private function configurarModelosEloquent(): void
    {
        Model::shouldBeStrict(
            ! $this->app->environment(
                'production',
            ),
        );
    }

    /**
     * Configura os aliases obrigatórios das relações polimórficas.
     *
     * @since 2.0.0
     */
    private function configurarMapaPolimorfico(): void
    {
        Relation::enforceMorphMap([
            ...TipoEntidadeInteracao::obterMapaPolimorfico(),

            self::ALIAS_POLIMORFICO_UTILIZADOR => Utilizador::class,
            self::ALIAS_POLIMORFICO_ARTISTA => Artista::class,
        ]);
    }

    /**
     * Acrescenta ao utilizador a relação genérica de ligações.
     *
     * A relação é registada dinamicamente para não acoplar a primeira fase da
     * infraestrutura de ligações à interface do perfil de utilizador. Quando
     * essa interface for implementada, a relação poderá passar para o próprio
     * modelo sem alterar o contrato persistido.
     *
     * @since 2.0.0
     */
    private function configurarRelacoesDinamicas(): void
    {
        Utilizador::resolveRelationUsing(
            'ligacoes',
            static fn (
                Utilizador $utilizador,
            ) => $utilizador
                ->morphMany(
                    Ligacao::class,
                    'ligavel',
                    'tipo_ligavel',
                    'ligavel_id',
                )
                ->orderBy(
                    'ordem',
                )
                ->orderBy(
                    'id',
                ),
        );
    }

    /**
     * Configura os requisitos predefinidos das palavras-passe.
     *
     * @since 2.0.0
     */
    private function configurarRequisitosPalavraPasse(): void
    {
        Password::defaults(
            static fn (): Password => RequisitosPalavraPasse::regra(),
        );
    }

    /**
     * Configura os limites HTTP das integrações externas por utilizador.
     *
     * Estes limites protegem os endpoints internos contra rajadas de um único
     * utilizador. Os limites próprios dos fornecedores continuam a ser
     * coordenados separadamente por LimitadorPedidosExternos.
     *
     * @since 2.0.0
     */
    private function configurarLimitadoresIntegracoes(): void
    {

        RateLimiter::for(
            'integracao-discogs',
            static fn (Request $pedido): Limit => Limit::perMinute(
                max(
                    1,
                    self::obterLimitePedidosHttp(
                        'integracoes.limites_pedidos_http.discogs_por_minuto',
                        20,
                    ),
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'discogs',
                    $pedido,
                ),
            ),
        );

        RateLimiter::for(
            'integracao-artistas',
            static fn (Request $pedido): Limit => Limit::perMinute(
                max(
                    1,
                    self::obterLimitePedidosHttp(
                        'integracoes.limites_pedidos_http.artistas_por_minuto',
                        12,
                    ),
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'artistas',
                    $pedido,
                ),
            ),
        );
    }

    /**
     * Limita em conjunto os pedidos de escrita de interações por utilizador.
     *
     * A configuração é consultada no momento do pedido, permitindo ajustar
     * o limite durante os testes sem reinicializar a aplicação.
     *
     * @since 2.0.0
     */
    private function configurarLimitadoresInteracoes(): void
    {
        RateLimiter::for(
            'interacoes-escrita',
            static fn (Request $pedido): Limit => Limit::perMinute(
                max(
                    1,
                    self::obterLimitePedidosHttp(
                        'interacoes.limites_pedidos_http.escritas_por_minuto',
                        30,
                    ),
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'interacoes-escrita',
                    $pedido,
                ),
            ),
        );

        RateLimiter::for(
            'mencoes-utilizadores',
            static fn (Request $pedido): Limit => Limit::perMinute(
                self::obterLimitePedidosHttp(
                    'interacoes.limites_pedidos_http.pesquisas_mencoes_por_minuto',
                    60,
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'mencoes-utilizadores',
                    $pedido,
                ),
            ),
        );
    }

    /**
     * Limita consultas, envios e alterações do estado do chat separadamente, por membro.
     */
    private function configurarLimitadoresChat(): void
    {
        RateLimiter::for(
            'chat-leitura',
            static fn (Request $pedido): Limit => Limit::perMinute(
                self::obterLimitePedidosHttp(
                    'chat.limites_pedidos_http.leituras_por_minuto',
                    120,
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'chat-leitura',
                    $pedido,
                ),
            ),
        );

        RateLimiter::for(
            'chat-escrita',
            static fn (Request $pedido): Limit => Limit::perMinute(
                self::obterLimitePedidosHttp(
                    'chat.limites_pedidos_http.escritas_por_minuto',
                    30,
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'chat-escrita',
                    $pedido,
                ),
            ),
        );

        RateLimiter::for(
            'chat-estado',
            static fn (Request $pedido): Limit => Limit::perMinute(
                self::obterLimitePedidosHttp(
                    'chat.limites_pedidos_http.estado_por_minuto',
                    60,
                ),
            )->by(
                self::obterChaveLimitadorIntegracao(
                    'chat-estado',
                    $pedido,
                ),
            ),
        );
    }

    /**
     * Obtém um limite HTTP configurado no momento do pedido.
     *
     * A leitura tardia preserva alterações de configuração efetuadas após o
     * arranque da aplicação, nomeadamente durante testes.
     *
     * @since 2.0.0
     */
    private static function obterLimitePedidosHttp(
        string $chave,
        int $predefinido,
    ): int {
        $limite =
            config(
                $chave,
                $predefinido,
            );

        if (! is_int($limite)) {
            throw new LogicException(
                'O limite HTTP configurado para a integração não é válido.',
            );
        }

        return max(
            1,
            $limite,
        );
    }

    /**
     * Obtém a chave de segmentação de um limitador de integração.
     *
     * @since 2.0.0
     */
    private static function obterChaveLimitadorIntegracao(
        string $integracao,
        Request $pedido,
    ): string {
        $identificadorUtilizador =
            $pedido
                ->user(
                    'sessao',
                )
                ?->getAuthIdentifier();

        if (
            is_int($identificadorUtilizador)
            || is_string($identificadorUtilizador)
        ) {
            return $integracao
                .':utilizador:'
                .$identificadorUtilizador;
        }

        return $integracao
            .':ip:'
            .$pedido->ip();
    }

    /**
     * Configura as vistas de paginação para Bootstrap 5.
     *
     * @since 2.0.0
     */
    private function configurarPaginacao(): void
    {
        Paginator::useBootstrapFive();
    }

    /**
     * Impede operações de testes fora da base de dados exclusiva.
     */
    private function garantirAmbienteTestesSeguro(): void
    {
        if (! $this->app->environment('testing')
            && getenv('APP_ENV') !== 'testing'
        ) {
            return;
        }

        if ($this->app->configurationIsCached()
            || ! $this->app->environment('testing')
            || config('app.env') !== 'testing'
            || config('database.default') !== 'mariadb'
            || config('database.connections.mariadb.database') !== 'metalthursday_testes'
            || config('database.connections.mariadb.host') !== '127.0.0.1'
            || ! in_array(config('database.connections.mariadb.port'), [3306, '3306'], true)
            || ! in_array(config('database.connections.mariadb.url'), [null, ''], true)
            || ! in_array(config('database.connections.mariadb.unix_socket'), [null, ''], true)
        ) {
            throw new LogicException(
                'Ambiente de testes inseguro. A operação foi cancelada.',
            );
        }
    }
}
