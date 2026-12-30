<?php

declare(strict_types=1);

use App\Models\Autenticacao\Utilizador;
use App\Servicos\Chat\ServicoConversas;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

try {
    if (
        PHP_SAPI !== 'cli'
        || count($argv) !== 3
        || getenv('APP_ENV') !== 'testing'
        || getenv('DB_CONNECTION') !== 'mariadb'
        || getenv('DB_HOST') !== '127.0.0.1'
        || getenv('DB_PORT') !== '3306'
        || getenv('DB_DATABASE') !== 'metalthursday_testes'
        || ! in_array(getenv('DB_URL'), ['', false], true)
        || ! in_array(getenv('DB_SOCKET'), ['', false], true)
        || filter_var($argv[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        || filter_var($argv[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
    ) {
        throw new RuntimeException('Argumentos ou ambiente de testes inválidos.');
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

    $autor = Utilizador::query()->findOrFail((int) $argv[1]);
    $destinatario = Utilizador::query()->findOrFail((int) $argv[2]);

    fwrite(STDOUT, 'LIGACAO:'.DB::selectOne('SELECT CONNECTION_ID() AS identificador')->identificador.PHP_EOL);
    fflush(STDOUT);

    $sinalEmitido = false;

    DB::connection()->beforeExecuting(
        static function (string $sql) use (&$sinalEmitido): void {
            $sql = strtolower($sql);

            if (
                ! $sinalEmitido
                && str_contains($sql, 'utilizadores')
                && str_contains($sql, 'for update')
            ) {
                $sinalEmitido = true;

                fwrite(STDOUT, "A_TENTAR_BLOQUEIO\n");
                fflush(STDOUT);
            }
        },
    );

    try {
        $conversa = app(ServicoConversas::class)->obterOuCriarPrivada($autor, $destinatario);

        fwrite(STDOUT, 'CONVERSA:'.$conversa->id.PHP_EOL);
    } catch (HttpExceptionInterface $erro) {
        fwrite(STDOUT, 'HTTP:'.$erro->getStatusCode().PHP_EOL);
    }

    fflush(STDOUT);
    exit(0);
} catch (Throwable $erro) {
    fwrite(STDERR, get_class($erro).': '.$erro->getMessage().PHP_EOL);

    exit(1);
}
