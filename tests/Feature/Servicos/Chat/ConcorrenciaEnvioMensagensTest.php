<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Servicos\Chat\ServicoAcessoChat;
use App\Servicos\Chat\ServicoHistoricoMensagens;
use App\Servicos\Chat\ServicoMensagens;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Valida o envio em processos reais, com ligações MariaDB independentes.
 *
 * DatabaseMigrations isola também as alterações à conversa Geral,
 * que o trait BaseDadosConcorrencia mantém entre testes.
 *
 * @since 2.0.0
 */
final class ConcorrenciaEnvioMensagensTest extends TestCase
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
    public function envios_e_consultas_concorrentes_preservam_integridade_e_privacidade(): void
    {
        self::assertSame(0, DB::transactionLevel());

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $geral = Conversa::query()->where('chave', 'geral')->sole();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();

        $this->confirmarEnviosDistintos($primeiro, $segundo, $geral, $privada);
        $this->confirmarSubmissoesRepetidas($primeiro, $geral);
        $this->confirmarConflitoEntreConversas($primeiro, $geral, $privada);
        $this->confirmarAlteracaoDePrivacidade($primeiro, $segundo, $privada);

        $this->assertDatabaseCount('mensagens', 6);

        foreach ([$geral, $privada] as $conversa) {
            $sequencias = Mensagem::query()
                ->where('conversa_id', $conversa->id)
                ->orderBy('sequencia')
                ->pluck('sequencia')
                ->all();

            self::assertSame(range(1, count($sequencias)), $sequencias);
            self::assertSame(count($sequencias), $conversa->refresh()->ultima_versao);
            self::assertNotNull($conversa->ultima_atividade_em);
        }

        $this->confirmarConsultaPartilhadaEEnvio($primeiro, $geral);
        $this->confirmarConsultaAposEnvioBloqueante($primeiro, $geral);
    }

    private function confirmarConsultaPartilhadaEEnvio(Utilizador $autor, Conversa $geral): void
    {
        $leitor = Utilizador::factory()->create();
        $versaoAnterior = $geral->refresh()->ultima_versao;
        $ligacaoPrincipal = (int) DB::selectOne('SELECT CONNECTION_ID() AS identificador')->identificador;

        $consulta = $this->criarProcessoPhp(
            'ExecutarConsultaHistoricoMensagens.php',
            [(string) $leitor->id, (string) $geral->id],
        );

        $envio = $this->criarProcesso($autor, $geral, Str::uuid()->toString(), 'Mensagem depois da consulta.');

        try {
            $ligacaoConsulta = DB::transaction(function () use ($leitor, $geral, $consulta, $envio, $versaoAnterior): int {
                $atual = app(ServicoAcessoChat::class)->bloquearConversaConsultavel($leitor, $geral, partilhado: true);
                self::assertSame($versaoAnterior, $atual->ultima_versao);

                // O mesmo leitor pode consultar enquanto a transação principal
                // mantém bloqueios partilhados sobre o membro e a conversa.
                $consulta->start();
                self::assertSame(0, $consulta->wait(), $consulta->getOutput().$consulta->getErrorOutput());
                $resultado = $consulta->getOutput();

                self::assertSame(1, preg_match('/^LIGACAO:(\d+)\r?$/m', $resultado, $capturasLigacao));
                self::assertSame(1, preg_match('/^HISTORICO:(\d+):([0-9,]+)\r?$/m', $resultado, $capturasPagina));
                self::assertSame($versaoAnterior, (int) $capturasPagina[1]);
                self::assertSame(range(1, $versaoAnterior), array_map('intval', explode(',', $capturasPagina[2])));

                // Um envio exige o bloqueio exclusivo da mesma conversa.
                $envio->start();
                $this->aguardarConsultasBloqueadas([$envio], 'conversas');
                self::assertSame($versaoAnterior, Mensagem::query()->where('conversa_id', $geral->id)->count());

                return (int) $capturasLigacao[1];
            });

            self::assertSame(0, $envio->wait(), $envio->getOutput().$envio->getErrorOutput());
            $resultadoEnvio = $this->resultadoMensagem($envio->getOutput());

            self::assertSame(1, preg_match('/^LIGACAO:(\d+)\r?$/m', $envio->getOutput(), $capturasLigacao));
            self::assertCount(3, array_unique([$ligacaoPrincipal, $ligacaoConsulta, (int) $capturasLigacao[1]]));
            self::assertTrue($resultadoEnvio['novo']);
            self::assertSame($versaoAnterior + 1, $resultadoEnvio['versao']);

            $alteracoes = app(ServicoHistoricoMensagens::class)->sincronizar($leitor, $geral, $versaoAnterior);

            self::assertCount(1, $alteracoes['mensagens']);
            self::assertSame($resultadoEnvio['id'], $alteracoes['mensagens'][0]->id);
            self::assertSame($versaoAnterior + 1, $alteracoes['proxima_versao']);
            self::assertSame($versaoAnterior + 1, $alteracoes['versao_conversa']);
            self::assertFalse($alteracoes['tem_mais']);
            $this->assertDatabaseCount('mensagens', 7);
            $this->assertDatabaseMissing('participantes_conversas', [
                'conversa_id' => $geral->id,
                'utilizador_id' => $leitor->id,
            ]);
        } finally {
            foreach ([$consulta, $envio] as $processo) {
                if ($processo->isRunning()) {
                    $processo->stop(1);
                }
            }
        }
    }

    private function confirmarConsultaAposEnvioBloqueante(Utilizador $autor, Conversa $geral): void
    {
        $leitor = Utilizador::factory()->create();
        $versaoAnterior = $geral->refresh()->ultima_versao;
        $consulta = $this->criarProcessoPhp(
            'ExecutarConsultaHistoricoMensagens.php',
            [(string) $leitor->id, (string) $geral->id],
        );

        try {
            DB::transaction(function () use ($autor, $geral, $consulta): void {
                Utilizador::query()->whereKey($autor->id)->lockForUpdate()->firstOrFail();
                Conversa::query()->whereKey($geral->id)->lockForUpdate()->firstOrFail();

                $consulta->start();
                $this->aguardarConsultasBloqueadas([$consulta], 'conversas', 'lock in share mode');

                $resultado = app(ServicoMensagens::class)->enviar(
                    $autor,
                    $geral,
                    'Envio antes de concluir a consulta.',
                    Str::uuid()->toString(),
                );
                self::assertTrue($resultado['novo']);
            });

            self::assertSame(0, $consulta->wait(), $consulta->getOutput().$consulta->getErrorOutput());
            self::assertSame(1, preg_match('/^HISTORICO:(\d+):([0-9,]+)\r?$/m', $consulta->getOutput(), $capturas));

            self::assertSame($versaoAnterior + 1, (int) $capturas[1]);
            self::assertSame(range(1, $versaoAnterior + 1), array_map('intval', explode(',', $capturas[2])));

            $alteracoes = app(ServicoHistoricoMensagens::class)->sincronizar($leitor, $geral, $versaoAnterior + 1);
            self::assertSame([], $alteracoes['mensagens']);
            self::assertSame($versaoAnterior + 1, $alteracoes['proxima_versao']);
            $this->assertDatabaseCount('mensagens', 8);
        } finally {
            if ($consulta->isRunning()) {
                $consulta->stop(1);
            }
        }
    }

    private function confirmarEnviosDistintos(
        Utilizador $primeiro,
        Utilizador $segundo,
        Conversa $geral,
        Conversa $privada,
    ): void {
        $chave = Str::uuid()->toString();

        $resultados = $this->executarConcorrentes(
            [
                $this->criarProcesso($primeiro, $geral, $chave, 'Primeira mensagem.'),
                $this->criarProcesso($segundo, $geral, $chave, 'Segunda mensagem.'),
            ],
            'conversas',
            static function () use ($geral): void {
                Conversa::query()->whereKey($geral->id)->lockForUpdate()->firstOrFail();
            },
        );

        $this->confirmarDuasMensagensNovas($resultados);

        $resultados = $this->executarConcorrentes(
            [
                $this->criarProcesso($primeiro, $privada, Str::uuid()->toString(), 'Mensagem privada.'),
                $this->criarProcesso($segundo, $privada, Str::uuid()->toString(), 'Resposta privada.'),
            ],
            'utilizadores',
            static function () use ($primeiro): void {
                Utilizador::query()->whereKey($primeiro->id)->lockForUpdate()->firstOrFail();
            },
        );

        $this->confirmarDuasMensagensNovas($resultados);

        self::assertSame(2, $geral->refresh()->ultima_versao);
        self::assertSame(2, $privada->refresh()->ultima_versao);
        $this->assertDatabaseCount('mensagens', 4);
    }

    private function confirmarSubmissoesRepetidas(Utilizador $autor, Conversa $geral): void
    {
        $chave = Str::uuid()->toString();

        $resultados = $this->executarConcorrentes(
            [
                $this->criarProcesso($autor, $geral, $chave, 'Pedido idempotente.'),
                $this->criarProcesso($autor, $geral, $chave, 'Pedido idempotente.'),
            ],
            'utilizadores',
            static function () use ($autor): void {
                Utilizador::query()->whereKey($autor->id)->lockForUpdate()->firstOrFail();
            },
        );

        $primeiro = $this->resultadoMensagem($resultados[0]);
        $segundo = $this->resultadoMensagem($resultados[1]);

        self::assertSame($primeiro['id'], $segundo['id']);
        self::assertSame(3, $primeiro['sequencia']);
        self::assertSame(3, $segundo['sequencia']);
        self::assertSame(3, $primeiro['versao']);
        self::assertSame(3, $segundo['versao']);
        self::assertNotSame($primeiro['novo'], $segundo['novo']);
        self::assertSame(3, $geral->refresh()->ultima_versao);
        self::assertSame(1, Mensagem::query()->where('utilizador_id', $autor->id)->where('chave_submissao', $chave)->count());
        $this->assertDatabaseCount('mensagens', 5);
    }

    private function confirmarConflitoEntreConversas(
        Utilizador $autor,
        Conversa $geral,
        Conversa $privada,
    ): void {
        $chave = Str::uuid()->toString();

        $resultados = $this->executarConcorrentes(
            [
                $this->criarProcesso($autor, $geral, $chave, 'Conflito na Geral.'),
                $this->criarProcesso($autor, $privada, $chave, 'Conflito na privada.'),
            ],
            'utilizadores',
            static function () use ($autor): void {
                Utilizador::query()->whereKey($autor->id)->lockForUpdate()->firstOrFail();
            },
        );

        $primeiroRejeitado = preg_match('/^HTTP:409\r?$/m', $resultados[0]) === 1;
        $segundoRejeitado = preg_match('/^HTTP:409\r?$/m', $resultados[1]) === 1;

        self::assertNotSame($primeiroRejeitado, $segundoRejeitado);

        $resultado = $this->resultadoMensagem($resultados[$primeiroRejeitado ? 1 : 0]);
        $mensagem = Mensagem::query()->where('utilizador_id', $autor->id)->where('chave_submissao', $chave)->sole();

        self::assertTrue($resultado['novo']);
        self::assertSame($mensagem->id, $resultado['id']);
        self::assertSame($primeiroRejeitado ? $privada->id : $geral->id, $mensagem->conversa_id);
        self::assertSame($primeiroRejeitado ? 3 : 4, $mensagem->sequencia);
        self::assertSame($primeiroRejeitado ? 3 : 4, $geral->refresh()->ultima_versao);
        self::assertSame($primeiroRejeitado ? 3 : 2, $privada->refresh()->ultima_versao);
        $this->assertDatabaseCount('mensagens', 6);
    }

    private function confirmarAlteracaoDePrivacidade(
        Utilizador $autor,
        Utilizador $destinatario,
        Conversa $privada,
    ): void {
        $versao = $privada->refresh()->ultima_versao;
        $atividade = $privada->ultima_atividade_em;
        $chave = Str::uuid()->toString();

        $resultados = $this->executarConcorrentes(
            [$this->criarProcesso($autor, $privada, $chave, 'Envio que deve ser rejeitado.')],
            'utilizadores',
            static function () use ($autor): void {
                Utilizador::query()->whereKey($autor->id)->lockForUpdate()->firstOrFail();
            },
            static function () use ($destinatario): void {
                $atual = Utilizador::query()->whereKey($destinatario->id)->lockForUpdate()->firstOrFail();
                $atual->permitir_mensagens_privadas = false;
                $atual->save();
            },
        );

        self::assertSame(1, preg_match('/^HTTP:403\r?$/m', $resultados[0]));
        self::assertStringNotContainsString('MENSAGEM:', $resultados[0]);
        self::assertSame($versao, $privada->refresh()->ultima_versao);
        self::assertEquals($atividade, $privada->ultima_atividade_em);
        $this->assertDatabaseMissing('mensagens', ['chave_submissao' => $chave]);
    }

    /**
     * @param  list<string>  $resultados
     */
    private function confirmarDuasMensagensNovas(array $resultados): void
    {
        $primeiro = $this->resultadoMensagem($resultados[0]);
        $segundo = $this->resultadoMensagem($resultados[1]);

        self::assertTrue($primeiro['novo']);
        self::assertTrue($segundo['novo']);
        self::assertNotSame($primeiro['id'], $segundo['id']);

        $sequencias = [$primeiro['sequencia'], $segundo['sequencia']];
        sort($sequencias);

        self::assertSame([1, 2], $sequencias);
        self::assertSame($primeiro['sequencia'], $primeiro['versao']);
        self::assertSame($segundo['sequencia'], $segundo['versao']);
    }

    /**
     * @return array{id: int, sequencia: int, versao: int, novo: bool}
     */
    private function resultadoMensagem(string $resultado): array
    {
        self::assertSame(1, preg_match('/^MENSAGEM:(\d+):(\d+):(\d+):([01])\r?$/m', $resultado, $capturas), $resultado);

        return [
            'id' => (int) $capturas[1],
            'sequencia' => (int) $capturas[2],
            'versao' => (int) $capturas[3],
            'novo' => $capturas[4] === '1',
        ];
    }

    /**
     * @param  list<Process>  $processos
     * @return list<string>
     */
    private function executarConcorrentes(
        array $processos,
        string $tabela,
        Closure $bloquear,
        ?Closure $alterar = null,
    ): array {
        try {
            DB::transaction(function () use ($processos, $tabela, $bloquear, $alterar): void {
                $bloquear();

                foreach ($processos as $processo) {
                    $processo->start();
                }

                $this->aguardarConsultasBloqueadas($processos, $tabela);

                if ($alterar !== null) {
                    $alterar();
                }
            });

            $resultados = [];
            $ligacoes = [(int) DB::selectOne('SELECT CONNECTION_ID() AS identificador')->identificador];

            foreach ($processos as $processo) {
                self::assertSame(0, $processo->wait(), $processo->getOutput().$processo->getErrorOutput());
                $resultado = $processo->getOutput();
                self::assertSame(1, preg_match('/^LIGACAO:(\d+)\r?$/m', $resultado, $capturas));
                $ligacoes[] = (int) $capturas[1];
                $resultados[] = $resultado;
            }

            self::assertCount(count($processos) + 1, array_unique($ligacoes));

            return $resultados;
        } finally {
            foreach ($processos as $processo) {
                if ($processo->isRunning()) {
                    $processo->stop(1);
                }
            }
        }
    }

    /**
     * Confirma que as consultas estão efetivamente em execução enquanto
     * a transação principal mantém o respetivo bloqueio.
     *
     * @param  list<Process>  $processos
     */
    private function aguardarConsultasBloqueadas(
        array $processos,
        string $tabela,
        string $clausula = 'for update',
    ): void {
        $limite = hrtime(true) + 15_000_000_000;

        do {
            $identificadores = [];

            foreach ($processos as $processo) {
                if (! $processo->isRunning()) {
                    throw new RuntimeException(
                        'Processo terminou antes de libertar o bloqueio: '.
                        $processo->getOutput().
                        $processo->getErrorOutput(),
                    );
                }

                if (preg_match('/^LIGACAO:(\d+)\r?$/m', $processo->getOutput(), $capturas) === 1) {
                    $identificadores[] = (int) $capturas[1];
                }
            }

            if (count($identificadores) === count($processos)) {
                $bloqueadas = [];

                foreach (DB::select('SHOW FULL PROCESSLIST') as $ligacao) {
                    $identificador = (int) $ligacao->Id;
                    $consulta = strtolower((string) $ligacao->Info);

                    if (
                        in_array($identificador, $identificadores, true)
                        && str_contains($consulta, $tabela)
                        && str_contains($consulta, $clausula)
                    ) {
                        $bloqueadas[] = $identificador;
                    }
                }

                if (count($bloqueadas) === count($processos)) {
                    return;
                }
            }

            usleep(20_000);
        } while (hrtime(true) < $limite);

        throw new RuntimeException('Os processos não chegaram às consultas bloqueadas.');
    }

    private function criarProcesso(
        Utilizador $autor,
        Conversa $conversa,
        string $chave,
        string $conteudo,
    ): Process {
        return $this->criarProcessoPhp(
            'ExecutarEnvioMensagem.php',
            [(string) $autor->id, (string) $conversa->id, $chave, $conteudo],
        );
    }

    /**
     * @param  list<string>  $argumentos
     */
    private function criarProcessoPhp(string $ficheiro, array $argumentos): Process
    {
        return new Process(
            [PHP_BINARY, base_path('tests/Support/Processos/'.$ficheiro), ...$argumentos],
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
