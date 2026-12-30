<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Exercita a criação privada com processos e ligações MariaDB distintos.
 *
 * DatabaseMigrations é necessário neste teste porque são alteradas as
 * conversas, excluídas da limpeza do trait BaseDadosConcorrencia.
 *
 * @since 2.0.0
 */
final class ConcorrenciaCriacaoConversasTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function criacao_concorrente_e_alteracao_de_privacidade_respeitam_bloqueios(): void
    {
        self::assertSame(0, DB::transactionLevel());

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $processos = [
            $this->criarProcesso($primeiro, $segundo),
            $this->criarProcesso($segundo, $primeiro),
        ];

        try {
            DB::transaction(function () use ($primeiro, $processos): void {
                Utilizador::query()->whereKey($primeiro->id)->lockForUpdate()->firstOrFail();

                foreach ($processos as $processo) {
                    $processo->start();
                }

                $this->aguardarTentativasBloqueio($processos);

                self::assertSame(0, Conversa::query()->where('tipo', TipoConversa::Privada)->count());
            });

            $identificadores = [];
            $ligacoes = [(int) DB::selectOne('SELECT CONNECTION_ID() AS identificador')->identificador];

            foreach ($processos as $processo) {
                $this->confirmarTermino($processo);

                self::assertSame(1, preg_match('/^CONVERSA:(\d+)\r?$/m', $processo->getOutput(), $capturas));
                $identificadores[] = (int) $capturas[1];

                self::assertSame(1, preg_match('/^LIGACAO:(\d+)\r?$/m', $processo->getOutput(), $capturas));
                $ligacoes[] = (int) $capturas[1];
            }

            self::assertCount(3, array_unique($ligacoes));
            self::assertSame($identificadores[0], $identificadores[1]);

            $conversa = Conversa::query()->where('tipo', TipoConversa::Privada)->sole();

            self::assertSame($identificadores[0], $conversa->id);
            self::assertSame($primeiro->id, $conversa->utilizador_inferior_id);
            self::assertSame($segundo->id, $conversa->utilizador_superior_id);
            self::assertSame(0, $conversa->ultima_versao);
            $this->assertDatabaseCount('conversas', 2);
            $this->assertDatabaseCount('participantes_conversas', 2);

            foreach ([$primeiro, $segundo] as $utilizador) {
                $this->assertDatabaseHas('participantes_conversas', [
                    'conversa_id' => $conversa->id,
                    'utilizador_id' => $utilizador->id,
                    'ultima_sequencia_lida' => 0,
                ]);
            }
        } finally {
            $this->pararProcessos($processos);
        }

        // A alteração da privacidade é confirmada enquanto a criação espera.
        $terceiro = Utilizador::factory()->create();
        $quarto = Utilizador::factory()->create();
        $processo = $this->criarProcesso($terceiro, $quarto);

        try {
            DB::transaction(function () use ($terceiro, $quarto, $processo): void {
                Utilizador::query()->whereKey($terceiro->id)->lockForUpdate()->firstOrFail();
                $processo->start();

                $this->aguardarTentativasBloqueio([$processo]);

                $destinatario = Utilizador::query()->whereKey($quarto->id)->lockForUpdate()->firstOrFail();
                $destinatario->permitir_mensagens_privadas = false;
                $destinatario->save();
            });

            $this->confirmarTermino($processo);

            self::assertSame(1, preg_match('/^HTTP:403\r?$/m', $processo->getOutput()));
            self::assertStringNotContainsString('CONVERSA:', $processo->getOutput());

            $this->assertDatabaseMissing('conversas', [
                'chave' => "privada:{$terceiro->id}:{$quarto->id}",
            ]);

            $this->assertDatabaseCount('conversas', 2);
            $this->assertDatabaseCount('participantes_conversas', 2);
            $this->assertDatabaseCount('mensagens', 0);
        } finally {
            $this->pararProcessos([$processo]);
        }
    }

    /**
     * @param  list<Process>  $processos
     */
    private function aguardarTentativasBloqueio(array $processos): void
    {
        $limite = hrtime(true) + 15_000_000_000;

        do {
            $preparados = 0;

            foreach ($processos as $processo) {
                if (! $processo->isRunning()) {
                    throw new RuntimeException(
                        'Processo terminou antes de libertar o bloqueio: '.
                        $processo->getOutput().
                        $processo->getErrorOutput(),
                    );
                }

                if (str_contains($processo->getOutput(), 'A_TENTAR_BLOQUEIO')) {
                    $preparados++;
                }
            }

            if ($preparados === count($processos)) {
                return;
            }

            usleep(20_000);
        } while (hrtime(true) < $limite);

        throw new RuntimeException('Os processos não chegaram à tentativa de bloqueio.');
    }

    private function confirmarTermino(Process $processo): void
    {
        self::assertSame(
            0,
            $processo->wait(),
            $processo->getOutput().$processo->getErrorOutput(),
        );
    }

    /**
     * @param  list<Process>  $processos
     */
    private function pararProcessos(array $processos): void
    {
        foreach ($processos as $processo) {
            if ($processo->isRunning()) {
                $processo->stop(1);
            }
        }
    }

    private function criarProcesso(
        Utilizador $autor,
        Utilizador $destinatario,
    ): Process {
        return new Process(
            [
                PHP_BINARY,
                base_path('tests/Support/Processos/ExecutarCriacaoConversaPrivada.php'),
                (string) $autor->id,
                (string) $destinatario->id,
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
