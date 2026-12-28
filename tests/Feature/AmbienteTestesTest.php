<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Confirma que os testes utilizam um ambiente e uma base de dados isolados.
 *
 * @since 2.0.0
 */
final class AmbienteTestesTest extends TestCase
{
    /**
     * Confirma o ambiente, a ligação e a base de dados utilizados nos testes.
     *
     * @since 2.0.0
     */
    #[Test]
    public function utiliza_o_ambiente_e_a_base_de_dados_exclusivos_dos_testes(): void
    {
        self::assertSame(
            'testing',
            app()->environment(),
            'A aplicação não está a executar no ambiente de testes.',
        );

        self::assertSame(
            'mariadb',
            config('database.default'),
            'Os testes não estão a utilizar a ligação MariaDB configurada.',
        );

        self::assertSame(
            'metalthursday_testes',
            config('database.connections.mariadb.database'),
            'A ligação MariaDB não está configurada para a base de dados de testes.',
        );

        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
            'A ligação ativa não utiliza a base de dados isolada dos testes.',
        );
    }

    #[Test]
    #[DataProvider('configuracoesInseguras')]
    public function rejeita_configuracao_insegura_antes_das_operacoes_de_testes(
        string $chave,
        mixed $valor,
    ): void {
        config([$chave => $valor]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'Ambiente de testes inseguro. A operação foi cancelada.',
        );

        (new AppServiceProvider($this->app))->boot();
    }

    public static function configuracoesInseguras(): array
    {
        return [
            'base de dados de desenvolvimento' => ['database.connections.mariadb.database', 'metalthursday_desenvolvimento'],
            'base de dados de arquivo' => ['database.connections.mariadb.database', 'metalthursday_arquivo_backup_producao'],
            'base de dados de produção' => ['database.connections.mariadb.database', 'metalthursday_producao'],
            'ligação inesperada' => ['database.default', 'sqlite'],
            'servidor remoto' => ['database.connections.mariadb.host', '192.0.2.1'],
            'porta inesperada' => ['database.connections.mariadb.port', 3307],
            'URL de ligação' => ['database.connections.mariadb.url', 'mysql://localhost/metalthursday_desenvolvimento'],
            'socket inesperado' => ['database.connections.mariadb.unix_socket', '/socket'],
            'ambiente inconsistente' => ['app.env', 'production'],
        ];
    }
}
