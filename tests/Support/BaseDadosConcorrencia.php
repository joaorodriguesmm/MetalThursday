<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * Isola testes de concorrência que não alteram a conversa Geral.
 *
 * Mantém os dados confirmados visíveis às ligações independentes e
 * preserva o esquema e os dados de referência entre testes.
 *
 * @since 2.0.0
 */
trait BaseDadosConcorrencia
{
    use DatabaseTruncation {
        truncateDatabaseTables as private prepararBaseDados;
    }

    /** @var list<string> */
    protected array $exceptTables = ['conversas'];

    protected function beforeTruncatingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
        self::assertSame(0, DB::transactionLevel());
    }

    /**
     * Preserva a conversa Geral e remove os dados confirmados antes
     * de devolver a base de dados aos restantes testes.
     */
    protected function truncateDatabaseTables(): void
    {
        $this->prepararBaseDados();

        RefreshDatabaseState::$migrated = false;

        $referencia = $this->validarBaseDadosLimpa();

        RefreshDatabaseState::$migrated = true;

        $this->beforeApplicationDestroyed(function () use ($referencia): void {
            RefreshDatabaseState::$migrated = false;

            $this->beforeTruncatingDatabase();

            self::assertSame(
                $referencia,
                (array) DB::table('conversas')->sole(),
            );

            $this->truncateTablesForAllConnections();

            self::assertSame($referencia, $this->validarBaseDadosLimpa());

            RefreshDatabaseState::$migrated = true;
        });
    }

    /**
     * Limita a listagem de tabelas ao esquema exclusivo dos testes.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getAllTablesForConnection(ConnectionInterface $connection, ?string $name): array
    {
        $tabelas = $connection->getSchemaBuilder()->getTables('metalthursday_testes');

        foreach ($tabelas as $tabela) {
            self::assertSame('metalthursday_testes', $tabela['schema']);
        }

        return $tabelas;
    }

    /**
     * Confirma que não há dados residuais, além das migrações e da
     * conversa Geral criada pela estrutura de dados.
     *
     * @return array<string, mixed>
     */
    private function validarBaseDadosLimpa(): array
    {
        self::assertSame(0, DB::transactionLevel());

        $referencia = (array) DB::table('conversas')->sole();

        self::assertSame('geral', $referencia['chave']);
        self::assertSame('coletiva', $referencia['tipo']);
        self::assertSame(0, (int) $referencia['ultima_versao']);

        foreach ($this->getAllTablesForConnection(DB::connection(), null) as $tabela) {
            $nome = $tabela['name'];

            if (in_array($nome, ['migracoes', 'conversas'], true)) {
                continue;
            }

            self::assertSame(0, DB::table($nome)->count(), 'Dados residuais em '.$nome);
        }

        return $referencia;
    }
}
