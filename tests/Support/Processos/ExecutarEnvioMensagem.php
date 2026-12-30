<?php

declare(strict_types=1);

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoMensagens;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

try {
    if (
        PHP_SAPI !== 'cli'
        || count($argv) !== 5
        || getenv('APP_ENV') !== 'testing'
        || getenv('DB_CONNECTION') !== 'mariadb'
        || getenv('DB_HOST') !== '127.0.0.1'
        || getenv('DB_PORT') !== '3306'
        || getenv('DB_DATABASE') !== 'metalthursday_testes'
        || ! in_array(getenv('DB_URL'), ['', false], true)
        || ! in_array(getenv('DB_SOCKET'), ['', false], true)
        || filter_var($argv[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        || filter_var($argv[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $argv[3]) !== 1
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
    $conversa = Conversa::query()->findOrFail((int) $argv[2]);

    fwrite(STDOUT, 'LIGACAO:'.DB::selectOne('SELECT CONNECTION_ID() AS identificador')->identificador.PHP_EOL);
    fflush(STDOUT);

    try {
        $resultado = app(ServicoMensagens::class)->enviar($autor, $conversa, $argv[4], $argv[3]);

        $mensagem = $resultado['mensagem'];

        fwrite(STDOUT, sprintf(
            "MENSAGEM:%d:%d:%d:%d\n",
            $mensagem->id,
            $mensagem->sequencia,
            $mensagem->versao,
            (int) $resultado['novo'],
        ));
    } catch (HttpExceptionInterface $erro) {
        fwrite(STDOUT, 'HTTP:'.$erro->getStatusCode().PHP_EOL);
    }

    fflush(STDOUT);
    exit(0);
} catch (Throwable $erro) {
    fwrite(STDERR, get_class($erro).': '.$erro->getMessage().PHP_EOL);

    exit(1);
}
