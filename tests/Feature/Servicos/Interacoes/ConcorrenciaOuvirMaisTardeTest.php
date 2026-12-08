<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Exercita operações concorrentes através de ligações MariaDB distintas.
 *
 * DatabaseMigrations permite criar dados confirmados e visíveis
 * pelos processos independentes.
 *
 * @since 2.0.0
 */
final class ConcorrenciaOuvirMaisTardeTest extends TestCase
{
    use DatabaseMigrations;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'mariadb',
            config('database.default'),
        );

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function guarda_e_remove_simultaneamente_a_mesma_musica(): void
    {
        self::assertSame(0, DB::transactionLevel());

        $utilizador = Utilizador::factory()->create();

        $musica = Musica::factory()->create([
            'titulo' => 'Orion',
        ]);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-01-31'),
            )
            ->create();

        $primeiraPublicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $segundaPublicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-15'))
            ->create();

        $primeira = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($primeiraPublicacao)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        $segunda = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($segundaPublicacao)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        self::assertNotSame(
            $primeira->metal_thursday_id,
            $segunda->metal_thursday_id,
        );

        self::assertTrue($primeiraPublicacao->estaPublicada());
        self::assertTrue($segundaPublicacao->estaPublicada());

        $this->assertDatabaseCount(self::TABELA, 0);

        foreach ([true, false, true] as $guardar) {
            $this->executarSimultaneamente(
                $primeira,
                $segunda,
                $utilizador->id,
                $musica->id,
                $guardar,
            );

            $this->assertDatabaseCount(
                self::TABELA,
                $guardar ? 1 : 0,
            );

            if ($guardar) {
                $this->assertDatabaseHas(self::TABELA, [
                    'utilizador_id' => $utilizador->id,
                    'musica_id' => $musica->id,
                    'metal_thursday_id' => null,
                    'lancamento_id' => null,
                ]);
            }
        }

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('notificacoes', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);
    }

    private function executarSimultaneamente(
        SeccaoMetalThursday $primeira,
        SeccaoMetalThursday $segunda,
        int $utilizador,
        int $musica,
        bool $guardar,
    ): void {
        $processos = [
            $this->criarProcesso(
                $primeira->id,
                $utilizador,
                $musica,
                $guardar,
            ),
            $this->criarProcesso(
                $segunda->id,
                $utilizador,
                $musica,
                $guardar,
            ),
        ];

        $ligacaoPrincipal = (int) DB::selectOne(
            'SELECT CONNECTION_ID() AS identificador',
        )->identificador;

        try {
            DB::transaction(function () use (
                $primeira,
                $segunda,
                $processos,
            ): void {
                $bloqueadas = MetalThursday::query()
                    ->whereIn('id', [
                        $primeira->metal_thursday_id,
                        $segunda->metal_thursday_id,
                    ])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                self::assertCount(2, $bloqueadas);

                foreach ($processos as $processo) {
                    $processo->start();
                }

                $this->aguardarTentativasBloqueio($processos);
            });

            $ligacoes = [$ligacaoPrincipal];

            foreach ($processos as $processo) {
                $codigo = $processo->wait();

                $saida = $processo->getOutput();

                self::assertSame(
                    0,
                    $codigo,
                    $saida.PHP_EOL.$processo->getErrorOutput(),
                );

                self::assertStringContainsString(
                    'RESULTADO:'.($guardar ? '1' : '0'),
                    $saida,
                );

                self::assertSame(
                    1,
                    preg_match(
                        '/^LIGACAO:(\d+)\r?$/m',
                        $saida,
                        $capturas,
                    ),
                );

                $ligacoes[] = (int) $capturas[1];
            }

            self::assertCount(
                3,
                array_unique($ligacoes),
            );

        } finally {
            foreach ($processos as $processo) {
                if ($processo->isRunning()) {
                    $processo->stop(1);
                }
            }
        }

        self::assertSame(0, DB::transactionLevel());
    }

    /**
     * @param  list<Process>  $processos
     */
    private function aguardarTentativasBloqueio(
        array $processos,
    ): void {
        $limite = hrtime(true) + 15_000_000_000;

        do {
            $preparados = 0;

            foreach ($processos as $processo) {
                if (! $processo->isRunning()) {
                    throw new RuntimeException(
                        'Processo terminou antes de libertar os bloqueios: '.
                        $processo->getOutput().
                        $processo->getErrorOutput(),
                    );
                }

                if (str_contains(
                    $processo->getOutput(),
                    'A_TENTAR_BLOQUEIO',
                )) {
                    $preparados++;
                }
            }

            if ($preparados === count($processos)) {
                return;
            }

            usleep(20_000);

        } while (hrtime(true) < $limite);

        throw new RuntimeException(
            'Os processos não chegaram à tentativa de bloqueio.',
        );
    }

    private function criarProcesso(
        int $seccao,
        int $utilizador,
        int $musica,
        bool $guardar,
    ): Process {
        return new Process(
            [
                PHP_BINARY,
                base_path('tests/Support/Processos/ExecutarOuvirMaisTarde.php'),
                (string) $seccao,
                (string) $utilizador,
                (string) $musica,
                $guardar ? '1' : '0',
            ],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'mariadb',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => '3306',
                'DB_DATABASE' => 'metalthursday_testes',
                'DB_USERNAME' => (string) config('database.connections.mariadb.username'),
                'DB_PASSWORD' => (string) config('database.connections.mariadb.password'),
                'DB_URL' => '',
                'DB_SOCKET' => '',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'MAIL_MAILER' => 'memoria',
                'BCRYPT_ROUNDS' => '4',
            ],
            null,
            45,
        );
    }
}
