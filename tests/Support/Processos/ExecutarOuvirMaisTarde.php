<?php

declare(strict_types=1);

use App\Http\Controllers\Interacoes\ControladorAudicao;
use App\Http\Controllers\Interacoes\ControladorAvaliacao;
use App\Http\Requests\Interacoes\GuardarAvaliacaoRequest;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoAcessoInteracoes;
use App\Servicos\Interacoes\ServicoDisponibilidadeInteracoes;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use App\Servicos\Interacoes\ServicoSincronizacaoAudicoes;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

try {
    if (
        PHP_SAPI !== 'cli'
        || ! in_array(count($argv), [5, 6, 7], true)
        || (count($argv) === 6 && ! in_array($argv[5], ['audicao', 'avaliacao'], true))
        || (count($argv) === 7 && (
            $argv[5] !== 'lista'
            || filter_var(
                $argv[6],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            ) === false
        ))
        || ! in_array($argv[4], ['0', '1'], true)
    ) {
        throw new RuntimeException('Argumentos inválidos.');
    }

    $raiz = dirname(__DIR__, 3);

    require $raiz.'/vendor/autoload.php';

    if (is_file($raiz.'/bootstrap/cache/config.php')) {
        throw new RuntimeException('Configuração em cache.');
    }

    $app = require $raiz.'/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    if (
        ! $app->environment('testing')
        || config('database.default') !== 'mariadb'
        || DB::selectOne('SELECT DATABASE() AS nome')->nome !== 'metalthursday_testes'
        || config('queue.default') !== 'sync'
        || config('mail.default') !== 'memoria'
        || config('cache.default') !== 'array'
        || config('session.driver') !== 'array'
    ) {
        throw new RuntimeException('Ambiente de testes incorreto.');
    }

    $identificadorSeccao = (int) $argv[1];
    $identificadorUtilizador = (int) $argv[2];
    $identificadorMusica = (int) $argv[3];
    $guardar = $argv[4] === '1';

    $origem = SeccaoMetalThursday::query()
        ->findOrFail($identificadorSeccao);

    $ligacao = DB::selectOne(
        'SELECT CONNECTION_ID() AS identificador',
    );

    fwrite(
        STDOUT,
        'LIGACAO:'.$ligacao->identificador.PHP_EOL,
    );

    fflush(STDOUT);

    $sinalEmitido = false;

    DB::connection()->beforeExecuting(
        static function (string $sql) use (&$sinalEmitido): void {
            $sql = strtolower($sql);

            if (
                ! $sinalEmitido
                && str_contains($sql, 'metal_thursdays')
                && str_contains($sql, 'for update')
            ) {
                $sinalEmitido = true;

                fwrite(STDOUT, "A_TENTAR_BLOQUEIO\n");
                fflush(STDOUT);
            }
        },
    );

    if (($argv[5] ?? null) === 'lista') {
        Auth::guard('sessao')->setUser(
            Utilizador::query()->findOrFail($identificadorUtilizador),
        );

        try {
            $resposta = app(ControladorAudicao::class)->marcarGuardado(
                Request::create('/ouvir-mais-tarde', 'POST'),
                $argv[6],
                'seccao-metal-thursday',
                (string) $identificadorSeccao,
            );

            if ($resposta->getStatusCode() !== 302) {
                throw new RuntimeException('Resposta inesperada da lista pessoal.');
            }

            $estado = true;
        } catch (ModelNotFoundException|NotFoundHttpException) {
            fwrite(STDOUT, "RESULTADO:404\n");
            fflush(STDOUT);
            exit(0);
        }
    } elseif (($argv[5] ?? null) === 'avaliacao' && ! $guardar) {
        Auth::guard('sessao')->setUser(
            Utilizador::query()->findOrFail($identificadorUtilizador),
        );

        $resposta = app(ControladorAvaliacao::class)->eliminar(
            'seccao-metal-thursday',
            $identificadorSeccao,
        );

        $dados = $resposta->getData(true);

        if (
            $resposta->getStatusCode() !== 200
            || ($dados['pontuacao_utilizador'] ?? null) !== 0
            || ($dados['numero_avaliacoes'] ?? null) !== 0
            || ($dados['conteudo_indicador_html'] ?? null) !== 'Ainda sem avaliações.'
        ) {
            throw new RuntimeException('Resposta inesperada da eliminacao.');
        }

        $estado = false;
    } elseif (($argv[5] ?? null) === 'avaliacao') {
        Auth::guard('sessao')->setUser(
            Utilizador::query()->findOrFail($identificadorUtilizador),
        );

        $pedido = GuardarAvaliacaoRequest::create(
            '/avaliacoes',
            'POST',
            ['pontuacao' => '8,5'],
        );

        $pedido->setContainer($app);
        $pedido->setRedirector($app->make('redirect'));
        $pedido->setUserResolver(
            static fn (?string $guard = null) => Auth::guard($guard)->user(),
        );

        $pedido->validateResolved();

        $resposta = app(ControladorAvaliacao::class)->guardar(
            $pedido,
            'seccao-metal-thursday',
            $identificadorSeccao,
        );

        $dados = $resposta->getData(true);

        if (
            $resposta->getStatusCode() !== 200
            || ($dados['audicao']['marcado_como_ouvido'] ?? null) !== true
        ) {
            throw new RuntimeException('Resposta inesperada da avaliacao.');
        }

        $estado = true;
    } elseif (($argv[5] ?? null) === 'audicao') {
        $estado = DB::transaction(static function () use (
            $origem,
            $identificadorUtilizador,
            $identificadorMusica,
            $guardar,
        ): bool {
            $publicacao = app(ServicoDisponibilidadeInteracoes::class)
                ->obterMetalThursdayPublicadaComBloqueio($origem);

            $seccao = SeccaoMetalThursday::query()
                ->whereKey($origem->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $seccao->metal_thursday_id !== $publicacao->id
                || $seccao->musica_id !== $identificadorMusica
            ) {
                throw new RuntimeException('Identidade musical alterada.');
            }

            app(ServicoAcessoInteracoes::class)
                ->garantirAcessoAtivoComBloqueio($identificadorUtilizador);

            return app(ServicoSincronizacaoAudicoes::class)
                ->alternar(
                    $publicacao,
                    $seccao,
                    $identificadorUtilizador,
                    $guardar,
                );
        }, 3);
    } else {
        $estado = app(ServicoOuvirMaisTarde::class)
            ->definirEstado(
                $origem,
                $identificadorUtilizador,
                $guardar,
                'musica',
                $identificadorMusica,
            );
    }

    fwrite(
        STDOUT,
        'RESULTADO:'.($estado ? '1' : '0').PHP_EOL,
    );

    fflush(STDOUT);

    exit(0);

} catch (Throwable $erro) {
    fwrite(
        STDERR,
        get_class($erro).': '.$erro->getMessage().PHP_EOL,
    );

    exit(1);
}
