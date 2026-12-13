<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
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

        // A música está guardada. A remoção termina antes do novo pedido
        // para guardar, que se encontra bloqueado na primeira publicação.
        $this->executarEstadosOpostos(
            $primeira,
            $segunda,
            $utilizador->id,
            $musica->id,
            true,
        );

        $this->assertDatabaseCount(self::TABELA, 1);

        $registoAntigo = $utilizador
            ->conteudosOuvirMaisTarde()
            ->sole();

        $processo = $this->criarProcesso(
            $primeira->id,
            $utilizador->id,
            $musica->id,
            true,
        );

        $servico = app(ServicoOuvirMaisTarde::class);

        // A remoção direta termina antes de o pedido concorrente
        // voltar a guardar a mesma identidade musical.
        $this->executarComOrigemBloqueada(
            $primeira,
            $processo,
            true,
            function () use (
                $servico,
                $registoAntigo,
                $utilizador,
            ): void {
                $servico->removerRegisto(
                    $registoAntigo->id,
                    $utilizador->id,
                );

                $this->assertDatabaseCount(self::TABELA, 0);
            },
        );

        $registoNovo = $utilizador
            ->conteudosOuvirMaisTarde()
            ->sole();

        self::assertNotSame(
            $registoAntigo->id,
            $registoNovo->id,
        );

        self::assertSame(
            $musica->id,
            $registoNovo->musica_id,
        );

        // Um pedido antigo de remoção não pode remover o novo registo.
        $servico->removerRegisto(
            $registoAntigo->id,
            $utilizador->id,
        );

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $registoNovo->id,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $servico->removerRegisto(
            $registoNovo->id,
            $utilizador->id,
        );

        $this->assertDatabaseCount(self::TABELA, 0);

        // Agora a música não está guardada. O pedido para guardar
        // termina antes do pedido concorrente para remover.
        $this->executarEstadosOpostos(
            $primeira,
            $segunda,
            $utilizador->id,
            $musica->id,
            false,
        );

        $this->assertDatabaseCount(self::TABELA, 0);

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('notificacoes', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);
    }

    /**
     * Executa operações opostas, controlando a sua ordem de conclusão.
     */
    private function executarEstadosOpostos(
        SeccaoMetalThursday $primeira,
        SeccaoMetalThursday $segunda,
        int $utilizador,
        int $musica,
        bool $guardarPorUltimo,
    ): void {
        $primeiroProcesso = $this->criarProcesso(
            $primeira->id,
            $utilizador,
            $musica,
            $guardarPorUltimo,
        );

        $segundoProcesso = $this->criarProcesso(
            $segunda->id,
            $utilizador,
            $musica,
            ! $guardarPorUltimo,
        );

        try {
            $this->executarComOrigemBloqueada(
                $primeira,
                $primeiroProcesso,
                $guardarPorUltimo,
                function () use (
                    $segundoProcesso,
                    $guardarPorUltimo,
                ): void {
                    $segundoProcesso->start();

                    $this->confirmarResultadoProcesso(
                        $segundoProcesso,
                        ! $guardarPorUltimo,
                    );
                },
            );
        } finally {
            if ($segundoProcesso->isRunning()) {
                $segundoProcesso->stop(1);
            }
        }
    }

    /**
     * Mantém um pedido bloqueado enquanto outra operação é executada.
     *
     * @param  callable(): void  $operacao
     */
    private function executarComOrigemBloqueada(
        SeccaoMetalThursday $seccao,
        Process $processo,
        bool|int $estadoEsperado,
        callable $operacao,
    ): void {
        try {
            DB::transaction(function () use (
                $seccao,
                $processo,
                $operacao,
            ): void {
                MetalThursday::query()
                    ->whereKey($seccao->metal_thursday_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $processo->start();

                $this->aguardarTentativasBloqueio([$processo]);

                $operacao();

                self::assertTrue(
                    $processo->isRunning(),
                    'O primeiro processo deveria continuar bloqueado.',
                );

                self::assertStringNotContainsString(
                    'RESULTADO:',
                    $processo->getOutput(),
                );
            });

            $this->confirmarResultadoProcesso(
                $processo,
                $estadoEsperado,
            );
        } finally {
            if ($processo->isRunning()) {
                $processo->stop(1);
            }
        }

        self::assertSame(0, DB::transactionLevel());
    }

    private function confirmarResultadoProcesso(
        Process $processo,
        bool|int $estadoEsperado,
    ): void {
        $codigo = $processo->wait();

        self::assertSame(
            0,
            $codigo,
            $processo->getOutput().
                PHP_EOL.
                $processo->getErrorOutput(),
        );

        self::assertStringContainsString(
            'RESULTADO:'.($estadoEsperado === 404 ? '404' : ($estadoEsperado ? '1' : '0')),
            $processo->getOutput(),
        );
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

    public function test_audicao_e_guardado_concorrentes_respeitam_ordem_e_preferencia(): void
    {
        self::assertSame(0, DB::transactionLevel());

        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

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

        self::assertTrue($primeiraPublicacao->estaPublicada());
        self::assertTrue($segundaPublicacao->estaPublicada());

        // O guardado termina primeiro e a audição remove-o.
        $this->executarAudicaoEGuardado(
            $primeira,
            $segunda,
            $utilizador->id,
            $musica->id,
            true,
        );

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 2);

        // Repõe o estado não ouvido sem recriar guardados.
        $processo = $this->criarProcesso(
            $primeira->id,
            $utilizador->id,
            $musica->id,
            false,
            true,
        );

        $processo->start();

        $this->confirmarResultadoProcesso($processo, false);

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount(self::TABELA, 0);

        // A audição termina primeiro e o novo guardado permanece.
        $this->executarAudicaoEGuardado(
            $primeira,
            $segunda,
            $utilizador->id,
            $musica->id,
            false,
        );

        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount(self::TABELA, 1);

        $antes = DB::table(self::TABELA)->sole();

        self::assertSame($utilizador->id, (int) $antes->utilizador_id);
        self::assertSame($musica->id, (int) $antes->musica_id);

        // Repetir uma audição não pode remover um novo guardado.
        $this->executarAudicaoEGuardado(
            $primeira,
            $segunda,
            $utilizador->id,
            $musica->id,
            true,
        );

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->sole(),
        );

        // Uma nova transição para ouvido respeita a preferência atual.
        $processo = $this->criarProcesso(
            $primeira->id,
            $utilizador->id,
            $musica->id,
            false,
            true,
        );

        $processo->start();

        $this->confirmarResultadoProcesso($processo, false);

        $utilizador->remover_guardados_ao_ouvir = false;
        $utilizador->saveOrFail();

        $this->executarAudicaoEGuardado(
            $primeira,
            $segunda,
            $utilizador->id,
            $musica->id,
            true,
        );

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->sole(),
        );

        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('notificacoes', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);
    }

    private function executarAudicaoEGuardado(
        SeccaoMetalThursday $origemAudicao,
        SeccaoMetalThursday $origemGuardado,
        int $utilizador,
        int $musica,
        bool $audicaoPorUltimo,
    ): void {
        $audicao = $this->criarProcesso(
            $origemAudicao->id,
            $utilizador,
            $musica,
            true,
            true,
        );

        $guardado = $this->criarProcesso(
            $origemGuardado->id,
            $utilizador,
            $musica,
            true,
        );

        $origemBloqueada = $audicaoPorUltimo
            ? $origemAudicao
            : $origemGuardado;

        $processoBloqueado = $audicaoPorUltimo
            ? $audicao
            : $guardado;

        $processoLivre = $audicaoPorUltimo
            ? $guardado
            : $audicao;

        try {
            $this->executarComOrigemBloqueada(
                $origemBloqueada,
                $processoBloqueado,
                true,
                function () use ($processoLivre): void {
                    $processoLivre->start();

                    $this->confirmarResultadoProcesso(
                        $processoLivre,
                        true,
                    );
                },
            );

            $ligacoes = [
                (int) DB::selectOne(
                    'SELECT CONNECTION_ID() AS identificador',
                )->identificador,
            ];

            foreach ([$audicao, $guardado] as $processo) {
                self::assertSame(
                    1,
                    preg_match(
                        '/^LIGACAO:(\d+)\r?$/m',
                        $processo->getOutput(),
                        $capturas,
                    ),
                );

                $ligacoes[] = (int) $capturas[1];
            }

            self::assertCount(3, array_unique($ligacoes));
        } finally {
            foreach ([$audicao, $guardado] as $processo) {
                if ($processo->isRunning()) {
                    $processo->stop(1);
                }
            }
        }

        self::assertSame(0, DB::transactionLevel());
    }

    public function test_audicoes_concorrentes_da_lista_pessoal(): void
    {
        self::assertSame(0, DB::transactionLevel());

        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-01-31'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        self::assertTrue($publicacao->estaPublicada());

        $servico = app(ServicoOuvirMaisTarde::class);

        foreach ([false, true] as $removerAutomaticamente) {
            $utilizador->remover_guardados_ao_ouvir = $removerAutomaticamente;
            $utilizador->saveOrFail();

            $servico->definirEstado(
                $seccao,
                $utilizador->id,
                true,
                'musica',
                $musica->id,
            );

            $guardado = $utilizador->conteudosOuvirMaisTarde()->sole();

            $processos = [];

            foreach (range(1, 2) as $tentativa) {
                $processos[] = $this->criarProcesso(
                    $seccao->id,
                    $utilizador->id,
                    $musica->id,
                    true,
                    registo: $guardado->id,
                );
            }

            try {
                DB::transaction(function () use (
                    $publicacao,
                    $processos,
                ): void {
                    MetalThursday::query()
                        ->whereKey($publicacao->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    foreach ($processos as $processo) {
                        $processo->start();
                    }

                    $this->aguardarTentativasBloqueio($processos);
                });

                $resultados = [];

                $ligacoes = [
                    (int) DB::selectOne(
                        'SELECT CONNECTION_ID() AS identificador',
                    )->identificador,
                ];

                foreach ($processos as $processo) {
                    self::assertSame(
                        0,
                        $processo->wait(),
                        $processo->getOutput().PHP_EOL.$processo->getErrorOutput(),
                    );

                    self::assertSame(
                        1,
                        preg_match(
                            '/^RESULTADO:(1|404)\r?$/m',
                            $processo->getOutput(),
                            $capturas,
                        ),
                    );

                    $resultados[] = (int) $capturas[1];

                    self::assertSame(
                        1,
                        preg_match(
                            '/^LIGACAO:(\d+)\r?$/m',
                            $processo->getOutput(),
                            $capturas,
                        ),
                    );

                    $ligacoes[] = (int) $capturas[1];
                }

                sort($resultados);

                self::assertSame(
                    $removerAutomaticamente ? [1, 404] : [1, 1],
                    $resultados,
                );

                self::assertCount(3, array_unique($ligacoes));
            } finally {
                foreach ($processos as $processo) {
                    if ($processo->isRunning()) {
                        $processo->stop(1);
                    }
                }
            }

            $this->assertDatabaseCount(
                self::TABELA,
                $removerAutomaticamente ? 0 : 1,
            );

            $this->assertDatabaseCount('audicoes', 2);

            self::assertSame(
                1,
                $seccao->audicoes()
                    ->where('utilizador_id', $utilizador->id)
                    ->count(),
            );

            self::assertSame(
                1,
                $publicacao->audicoes()
                    ->where('utilizador_id', $utilizador->id)
                    ->count(),
            );

            // Repõe as condições iniciais para o cenário seguinte.
            $servico->removerRegisto($guardado->id, $utilizador->id);
            $seccao->audicoes()->delete();
            $publicacao->audicoes()->delete();
        }

        // A remoção manual termina antes da audição bloqueada.
        $servico->definirEstado(
            $seccao,
            $utilizador->id,
            true,
            'musica',
            $musica->id,
        );

        $guardado = $utilizador->conteudosOuvirMaisTarde()->sole();

        $processo = $this->criarProcesso(
            $seccao->id,
            $utilizador->id,
            $musica->id,
            true,
            registo: $guardado->id,
        );

        $this->executarComOrigemBloqueada(
            $seccao,
            $processo,
            404,
            function () use (
                $servico,
                $guardado,
                $utilizador,
            ): void {
                $servico->removerRegisto(
                    $guardado->id,
                    $utilizador->id,
                );
            },
        );

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 0);

        // Um pedido antigo não pode afetar o novo guardado.
        $servico->definirEstado(
            $seccao,
            $utilizador->id,
            true,
            'musica',
            $musica->id,
        );

        $novoGuardado = $utilizador->conteudosOuvirMaisTarde()->sole();

        self::assertNotSame($guardado->id, $novoGuardado->id);

        $processo = $this->criarProcesso(
            $seccao->id,
            $utilizador->id,
            $musica->id,
            true,
            registo: $guardado->id,
        );

        $processo->start();

        $this->confirmarResultadoProcesso($processo, 404);

        $this->assertDatabaseCount('audicoes', 0);

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $novoGuardado->id,
        ]);

        // A preferência muda enquanto a audição aguarda pelo bloqueio.
        $processo = $this->criarProcesso(
            $seccao->id,
            $utilizador->id,
            $musica->id,
            true,
            registo: $novoGuardado->id,
        );

        $this->executarComOrigemBloqueada(
            $seccao,
            $processo,
            true,
            static function () use ($utilizador): void {
                $atual = Utilizador::query()
                    ->whereKey($utilizador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $atual->remover_guardados_ao_ouvir = false;
                $atual->saveOrFail();
            },
        );

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $novoGuardado->id,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('notificacoes', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);

        // A ativação concorrente da preferência remove o guardado.
        $seccao->audicoes()->delete();
        $publicacao->audicoes()->delete();

        $processo = $this->criarProcesso(
            $seccao->id,
            $utilizador->id,
            $musica->id,
            true,
            registo: $novoGuardado->id,
        );

        $this->executarComOrigemBloqueada(
            $seccao,
            $processo,
            true,
            static function () use ($utilizador): void {
                $atual = Utilizador::query()
                    ->whereKey($utilizador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $atual->remover_guardados_ao_ouvir = true;
                $atual->saveOrFail();
            },
        );

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 2);

        // Repõe as condições para testar alterações à origem.
        $seccao->audicoes()->delete();
        $publicacao->audicoes()->delete();

        $servico->definirEstado(
            $seccao,
            $utilizador->id,
            true,
            'musica',
            $musica->id,
        );

        $guardado = $utilizador->conteudosOuvirMaisTarde()->sole();

        $outraMusica = Musica::factory()->create();

        $processo = $this->criarProcesso(
            $seccao->id,
            $utilizador->id,
            $musica->id,
            true,
            registo: $guardado->id,
        );

        // A identidade musical muda antes de a audição prosseguir.
        $this->executarComOrigemBloqueada(
            $seccao,
            $processo,
            404,
            static function () use (
                $seccao,
                $outraMusica,
            ): void {
                self::assertSame(
                    1,
                    DB::table('seccoes_metal_thursday')
                        ->where('id', $seccao->id)
                        ->update([
                            'musica_id' => $outraMusica->id,
                            'titulo' => $outraMusica->titulo,
                        ]),
                );
            },
        );

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $guardado->id,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseHas('seccoes_metal_thursday', [
            'id' => $seccao->id,
            'musica_id' => $outraMusica->id,
        ]);

        // Restaura a identidade inicial.
        DB::table('seccoes_metal_thursday')
            ->where('id', $seccao->id)
            ->update([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        $seccao->refresh();

        $processo = $this->criarProcesso(
            $seccao->id,
            $utilizador->id,
            $musica->id,
            true,
            registo: $guardado->id,
        );

        // A publicação deixa de estar disponível durante o pedido.
        $this->executarComOrigemBloqueada(
            $seccao,
            $processo,
            404,
            static function () use ($publicacao): void {
                self::assertSame(
                    1,
                    DB::table('metal_thursdays')
                        ->where('id', $publicacao->id)
                        ->update(['deleted_at' => now()]),
                );
            },
        );

        $this->assertSoftDeleted('metal_thursdays', [
            'id' => $publicacao->id,
        ]);

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $guardado->id,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('notificacoes', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);

        self::assertSame(0, DB::transactionLevel());
    }

    public function test_avaliacoes_concorrentes_com_audicoes_e_guardados(): void
    {
        self::assertSame(0, DB::transactionLevel());

        $utilizador = Utilizador::factory()->create([
            'remover_guardados_ao_ouvir' => true,
        ]);

        $musica = Musica::factory()->create();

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

        self::assertTrue($primeiraPublicacao->estaPublicada());
        self::assertTrue($segundaPublicacao->estaPublicada());

        $this->actingAs($utilizador, 'sessao');

        $urlAvaliacao = route('avaliacoes.guardar', [
            'tipoAvaliavel' => 'seccao-metal-thursday',
            'identificadorAvaliavel' => $primeira->id,
        ]);

        $urlAudicao = route('audicoes.alternar', [
            'tipoAudivel' => 'seccao-metal-thursday',
            'identificadorAudivel' => $primeira->id,
        ]);

        $avaliar = function () use ($urlAvaliacao): void {
            $this->postJson($urlAvaliacao, [
                'pontuacao' => '8,5',
            ])->assertOk()
                ->assertJsonPath('audicao.marcado_como_ouvido', true);
        };

        $alternar = function (bool $estado) use ($urlAudicao): void {
            $this->postJson($urlAudicao, [
                'estado_desejado' => $estado,
            ])->assertOk()
                ->assertJsonPath('marcado_como_ouvido', $estado);
        };

        $guardar = static function () use (
            $segunda,
            $utilizador,
            $musica,
        ): void {
            self::assertTrue(
                app(ServicoOuvirMaisTarde::class)->definirEstado(
                    $segunda,
                    $utilizador->id,
                    true,
                    'musica',
                    $musica->id,
                ),
            );
        };

        $criarAvaliacao = fn (): Process => $this->criarProcesso(
            $primeira->id,
            $utilizador->id,
            $musica->id,
            true,
            avaliacao: true,
        );

        $guardar();

        $processos = [$criarAvaliacao(), $criarAvaliacao()];

        // Duas avaliações iguais aguardam pelo mesmo bloqueio.
        try {
            DB::transaction(function () use (
                $primeiraPublicacao,
                $processos,
            ): void {
                MetalThursday::query()
                    ->whereKey($primeiraPublicacao->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                foreach ($processos as $processo) {
                    $processo->start();
                }

                $this->aguardarTentativasBloqueio($processos);
            });

            $ligacoes = [
                (int) DB::selectOne(
                    'SELECT CONNECTION_ID() AS identificador',
                )->identificador,
            ];

            foreach ($processos as $processo) {
                $this->confirmarResultadoProcesso($processo, true);

                self::assertSame(
                    1,
                    preg_match(
                        '/^LIGACAO:(\d+)\r?$/m',
                        $processo->getOutput(),
                        $capturas,
                    ),
                );

                $ligacoes[] = (int) $capturas[1];
            }

            self::assertCount(3, array_unique($ligacoes));
        } finally {
            foreach ($processos as $processo) {
                if ($processo->isRunning()) {
                    $processo->stop(1);
                }
            }
        }

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('trabalhos_fila', 1);

        $avaliacaoAnterior = DB::table('avaliacoes')->sole();

        // A avaliação termina antes da desmarcação concorrente.
        $alternar(false);

        $desmarcacao = $this->criarProcesso(
            $primeira->id,
            $utilizador->id,
            $musica->id,
            false,
            true,
        );

        $this->executarComOrigemBloqueada(
            $primeira,
            $desmarcacao,
            false,
            $avaliar,
        );

        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount('avaliacoes', 1);

        // A desmarcação termina antes da avaliação concorrente.
        $alternar(true);

        $this->executarComOrigemBloqueada(
            $primeira,
            $criarAvaliacao(),
            true,
            static fn () => $alternar(false),
        );

        $this->assertDatabaseCount('audicoes', 2);

        // Guardar primeiro: a nova audição remove o guardado.
        $alternar(false);

        $this->executarComOrigemBloqueada(
            $primeira,
            $criarAvaliacao(),
            true,
            $guardar,
        );

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 2);

        // Avaliar primeiro: o guardado posterior permanece.
        $alternar(false);

        $processoGuardado = $this->criarProcesso(
            $segunda->id,
            $utilizador->id,
            $musica->id,
            true,
        );

        $this->executarComOrigemBloqueada(
            $segunda,
            $processoGuardado,
            true,
            $avaliar,
        );

        $this->assertDatabaseCount(self::TABELA, 1);
        $this->assertDatabaseCount('audicoes', 2);

        $guardadoAnterior = DB::table(self::TABELA)->sole();

        // Repetir a avaliação não remove o novo guardado.
        $avaliar();

        self::assertEquals(
            $guardadoAnterior,
            DB::table(self::TABELA)->sole(),
        );

        self::assertEquals(
            $avaliacaoAnterior,
            DB::table('avaliacoes')->sole(),
        );

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount('trabalhos_fila', 1);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);

        $urlEliminacao = route('avaliacoes.eliminar', [
            'tipoAvaliavel' => 'seccao-metal-thursday',
            'identificadorAvaliavel' => $primeira->id,
        ]);

        // Eliminar primeiro: a avaliação concorrente cria um novo registo.
        $this->executarComOrigemBloqueada(
            $primeira,
            $criarAvaliacao(),
            true,
            function () use ($urlEliminacao): void {
                $this->deleteJson($urlEliminacao)
                    ->assertOk()
                    ->assertJsonPath('pontuacao_utilizador', 0)
                    ->assertJsonPath('numero_avaliacoes', 0);
            },
        );

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseHas('avaliacoes', [
            'utilizador_id' => $utilizador->id,
            'tipo_avaliavel' => $primeira->getMorphClass(),
            'avaliavel_id' => $primeira->id,
            'pontuacao' => 8.5,
        ]);

        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount('trabalhos_fila', 2);

        self::assertEquals(
            $guardadoAnterior,
            DB::table(self::TABELA)->sole(),
        );

        // Avaliar primeiro: a eliminação concorrente remove a avaliação.
        $eliminacao = $this->criarProcesso(
            $primeira->id,
            $utilizador->id,
            $musica->id,
            false,
            avaliacao: true,
        );

        $this->executarComOrigemBloqueada(
            $primeira,
            $eliminacao,
            false,
            function () use ($urlAvaliacao): void {
                $this->postJson($urlAvaliacao, [
                    'pontuacao' => '9,5',
                ])->assertOk()
                    ->assertJsonPath('pontuacao_utilizador', 9.5)
                    ->assertJsonPath('numero_avaliacoes', 1);
            },
        );

        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('audicoes', 2);
        $this->assertDatabaseCount('trabalhos_fila', 3);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);

        self::assertEquals(
            $guardadoAnterior,
            DB::table(self::TABELA)->sole(),
        );

        self::assertSame(0, DB::transactionLevel());
    }

    private function criarProcesso(
        int $seccao,
        int $utilizador,
        int $musica,
        bool $guardar,
        bool $audicao = false,
        ?int $registo = null,
        bool $avaliacao = false,
    ): Process {
        return new Process(
            [
                PHP_BINARY,
                base_path('tests/Support/Processos/ExecutarOuvirMaisTarde.php'),
                (string) $seccao,
                (string) $utilizador,
                (string) $musica,
                $guardar ? '1' : '0',
                ...($registo !== null
                    ? ['lista', (string) $registo]
                    : ($avaliacao ? ['avaliacao'] : ($audicao ? ['audicao'] : []))),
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
