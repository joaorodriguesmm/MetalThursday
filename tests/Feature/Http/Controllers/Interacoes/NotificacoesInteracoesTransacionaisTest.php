<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoInteracaoUtilizador;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use Illuminate\Contracts\Notifications\Dispatcher as DespachanteNotificacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class NotificacoesInteracoesTransacionaisTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Obtém a quantidade atual de trabalhos na fila.
     *
     * @phpstan-impure
     */
    private function contarTrabalhosFila(): int
    {
        return DB::table('jobs')->count();
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function tiposConteudos(): array
    {
        return [
            'MetalThursday' => [false],
            'Secção musical' => [true],
        ];
    }

    #[Test]
    #[DataProvider('tiposConteudos')]
    public function reacoes_aos_conteudos_respeitam_notificacoes(
        bool $usarSeccao,
    ): void {
        $this->prepararFilaTemporaria();

        $autor = Utilizador::factory()->create();
        $causador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        $alvo = $usarSeccao
            ? SeccaoMetalThursday::factory()
                ->paraMetalThursday($publicacao)->comDetalhes()->create()
            : $publicacao;

        $url = route('reacoes-conteudos.definir', [
            'tipoReagivel' => TipoEntidadeInteracao::deModelo($alvo)->value,
            'identificadorReagivel' => $alvo->id,
        ]);

        $antes = $this->contarTrabalhosFila();

        $this->actingAs($causador, 'sessao')
            ->postJson($url, ['reacao_desejada' => 'nao_gosto'])
            ->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 1);

        $this->postJson($url, ['reacao_desejada' => 'metal'])->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 1);

        $this->postJson($url, ['reacao_desejada' => 'nenhuma'])->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 1);

        $this->postJson($url, ['reacao_desejada' => 'metal'])->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 2);

        $notificacao = new NotificacaoInteracaoUtilizador(
            $alvo, $causador, 'gostou',
        );

        self::assertSame([$autor->id], $notificacao->obterDestinatariosPessoais());
        self::assertSame('Nova reação', $notificacao->toArray($autor)['titulo']);
        self::assertTrue($notificacao->shouldSend($autor, 'database'));
        self::assertFalse($notificacao->shouldSend($causador, 'database'));

        $this->postJson($url, ['reacao_desejada' => 'metal'])->assertOk();
        $this->postJson($url, ['reacao_desejada' => 'adoro'])->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 2);
        self::assertTrue($notificacao->shouldSend($autor, 'database'));

        $this->postJson($url, ['reacao_desejada' => 'nao_gosto'])->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 2);
        self::assertTrue($notificacao->shouldSend($autor, 'database'));

        $this->postJson($url, ['reacao_desejada' => 'nenhuma'])->assertOk();
        self::assertFalse($notificacao->shouldSend($autor, 'database'));

        $this->postJson($url, ['reacao_desejada' => 'gosto'])->assertOk();
        $this->assertDatabaseCount('jobs', $antes + 3);
        self::assertFalse($notificacao->shouldSend($autor, 'database'));

        $novaNotificacao = new NotificacaoInteracaoUtilizador(
            $alvo, $causador, 'gostou',
        );

        self::assertTrue($novaNotificacao->shouldSend($autor, 'database'));

        $this->actingAs($autor, 'sessao')
            ->postJson($url, ['reacao_desejada' => 'metal'])
            ->assertOk();

        $this->assertDatabaseCount('jobs', $antes + 3);

        if ($alvo instanceof SeccaoMetalThursday) {
            $alvo->tipoSeccao()->update(['exige_detalhes' => false]);

            self::assertFalse($novaNotificacao->shouldSend($autor, 'database'));
            self::assertFalse($novaNotificacao->shouldSend($autor, 'mail'));
        }
    }

    #[Test]
    public function falha_no_despacho_reverte_reacao_ao_conteudo(): void
    {
        $autor = Utilizador::factory()->create();
        $causador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        $this->simularFalhaNoDespacho();

        $this->actingAs($causador, 'sessao')
            ->postJson(route('reacoes-conteudos.definir', [
                'tipoReagivel' => 'metal-thursday',
                'identificadorReagivel' => $publicacao->id,
            ]), ['reacao_desejada' => 'metal'])
            ->assertInternalServerError();

        $this->assertDatabaseMissing('reacoes_conteudos', [
            'metal_thursday_id' => $publicacao->id,
            'utilizador_id' => $causador->id,
        ]);
    }

    /**
     * Indica se existe uma tabela jobs temporária nesta ligação de testes.
     */
    private bool $filaTemporariaCriada = false;

    /**
     * Cria uma tabela jobs isolada, sem executar DDL permanente nem
     * confirmar implicitamente a transação aberta pelo RefreshDatabase.
     */
    private function prepararFilaTemporaria(): void
    {
        if (
            ! app()->environment('testing')
            || DB::getDefaultConnection() !== 'mariadb'
            || DB::connection()->getDatabaseName() !== 'metalthursday_testes'
        ) {
            throw new RuntimeException(
                'A fila temporária só pode ser criada na base de dados MariaDB de testes.',
            );
        }

        DB::statement(<<<'SQL'
CREATE TEMPORARY TABLE `jobs` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `queue` varchar(255) NOT NULL,
    `payload` longtext NOT NULL,
    `attempts` tinyint unsigned NOT NULL,
    `reserved_at` int unsigned DEFAULT NULL,
    `available_at` int unsigned NOT NULL,
    `created_at` int unsigned NOT NULL,
    PRIMARY KEY (`id`),
    KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB
SQL);

        $this->filaTemporariaCriada = true;

        config()->set(
            'queue.connections.database.connection',
            DB::getDefaultConnection(),
        );

        config()->set('queue.connections.database.table', 'jobs');
    }

    /**
     * A tabela temporária não é removida pelo rollback do RefreshDatabase.
     */
    protected function tearDown(): void
    {
        try {
            if ($this->filaTemporariaCriada) {
                DB::statement('DROP TEMPORARY TABLE IF EXISTS `jobs`');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function simularFalhaNoDespacho(): void
    {
        config()->set(
            'queue.connections.database.connection',
            DB::getDefaultConnection(),
        );

        $despachante = $this->createMock(DespachanteNotificacoes::class);

        $despachante
            ->expects($this->once())
            ->method('send')
            ->willThrowException(
                new RuntimeException('Falha simulada B24-25.'),
            );

        $this->app->instance(
            DespachanteNotificacoes::class,
            $despachante,
        );
    }

    #[Test]
    public function falha_no_despacho_reverte_adicao_de_gosto(): void
    {
        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $alvo = MetalThursday::factory()->create();

        $comentario = $alvo->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário para testar gostos.',
            'comentario_pai_id' => null,
        ]);

        $this->simularFalhaNoDespacho();

        $this->actingAs($utilizador, 'sessao')
            ->postJson(route('gostos.alternar', $comentario))
            ->assertInternalServerError();

        $this->assertDatabaseMissing('gostos', [
            'comentario_id' => $comentario->id,
            'utilizador_id' => $utilizador->id,
        ]);
    }

    #[Test]
    public function falha_no_despacho_reverte_nova_avaliacao(): void
    {
        Utilizador::factory()->create();

        $utilizador = Utilizador::factory()->create([
            'remover_guardados_ao_ouvir' => true,
        ]);

        $alvo = MetalThursday::factory()->create();

        self::assertTrue(
            app(ServicoOuvirMaisTarde::class)->definirEstado(
                $alvo,
                $utilizador->id,
                true,
                'metal_thursday',
                $alvo->id,
            ),
        );

        $guardadoAnterior = DB::table('conteudos_ouvir_mais_tarde')->sole();

        $this->simularFalhaNoDespacho();

        $this->actingAs($utilizador, 'sessao')
            ->postJson(
                route('avaliacoes.guardar', [
                    'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,
                    'identificadorAvaliavel' => $alvo->id,
                ]),
                ['pontuacao' => '8,5'],
            )
            ->assertInternalServerError();

        $this->assertDatabaseMissing('avaliacoes', [
            'utilizador_id' => $utilizador->id,
            'tipo_avaliavel' => $alvo->getMorphClass(),
            'avaliavel_id' => $alvo->id,
        ]);

        $this->assertDatabaseCount('audicoes', 0);

        self::assertEquals(
            $guardadoAnterior,
            DB::table('conteudos_ouvir_mais_tarde')->sole(),
        );
    }

    #[Test]
    public function nova_audicao_nao_depende_do_despacho_de_notificacoes(): void
    {
        $utilizador = Utilizador::factory()->create();
        $alvo = MetalThursday::factory()->create();

        $despachante = Mockery::mock(DespachanteNotificacoes::class);
        $despachante->shouldNotReceive('send');
        $this->app->instance(DespachanteNotificacoes::class, $despachante);

        $this->actingAs($utilizador, 'sessao')
            ->postJson(
                route('audicoes.alternar', [
                    'tipoAudivel' => TipoEntidadeInteracao::MetalThursday->value,
                    'identificadorAudivel' => $alvo->id,
                ]),
            )
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true);

        $this->assertDatabaseHas('audicoes', [
            'utilizador_id' => $utilizador->id,
            'tipo_audivel' => $alvo->getMorphClass(),
            'audivel_id' => $alvo->id,
        ]);
    }

    /**
     * Se a notificação falhar ao alterar uma avaliação existente,
     * a pontuação anterior deve permanecer intacta.
     */
    #[Test]
    public function falha_no_despacho_preserva_pontuacao_anterior(): void
    {
        Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $alvo = MetalThursday::factory()->create();

        $alvo->avaliacoes()->create([
            'utilizador_id' => $utilizador->id,
            'pontuacao' => 4.0,
        ]);

        $this->simularFalhaNoDespacho();

        $this->actingAs($utilizador, 'sessao')
            ->postJson(
                route('avaliacoes.guardar', [
                    'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,
                    'identificadorAvaliavel' => $alvo->id,
                ]),
                ['pontuacao' => '8,5'],
            )
            ->assertInternalServerError();

        $this->assertDatabaseHas('avaliacoes', [
            'utilizador_id' => $utilizador->id,
            'tipo_avaliavel' => $alvo->getMorphClass(),
            'avaliavel_id' => $alvo->id,
            'pontuacao' => 4.0,
        ]);

        $this->assertDatabaseCount('avaliacoes', 1);
        $this->assertDatabaseCount('audicoes', 0);
    }

    #[Test]
    public function gosto_adicionado_enfileira_e_remocao_nao_enfileira(): void
    {
        $this->prepararFilaTemporaria();

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $alvo = MetalThursday::factory()->create();
        $comentario = $alvo->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário para verificar a fila de gostos.',
            'comentario_pai_id' => null,
        ]);

        $url = route('gostos.alternar', $comentario);
        // Apenas o autor do comentário recebe o gosto.
        $numeroDestinatarios = 1;
        $antes = $this->contarTrabalhosFila();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($url)
            ->assertOk()
            ->assertJsonPath('adicionado', true);

        $depoisDaAdicao = $this->contarTrabalhosFila();
        self::assertSame($antes + $numeroDestinatarios, $depoisDaAdicao);

        $this->postJson($url)
            ->assertOk()
            ->assertJsonPath('adicionado', false);

        $this->assertDatabaseCount('jobs', $depoisDaAdicao);
    }

    #[Test]
    public function avaliacao_enfileira_apenas_quando_pontuacao_muda(): void
    {
        $this->prepararFilaTemporaria();

        Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $alvo = MetalThursday::factory()->create();
        $url = route('avaliacoes.guardar', [
            'tipoAvaliavel' => TipoEntidadeInteracao::MetalThursday->value,
            'identificadorAvaliavel' => $alvo->id,
        ]);
        // Apenas o autor da publicação recebe a avaliação.
        $numeroDestinatarios = 1;
        $antes = $this->contarTrabalhosFila();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($url, ['pontuacao' => '8,5'])
            ->assertOk();

        $depoisDaCriacao = $this->contarTrabalhosFila();
        self::assertSame($antes + $numeroDestinatarios, $depoisDaCriacao);

        $this->postJson($url, ['pontuacao' => '8,5'])
            ->assertOk()
            ->assertJsonPath('audicao.audicao_adicionada', false);

        $this->assertDatabaseCount('jobs', $depoisDaCriacao);

        $this->postJson(route('audicoes.alternar', [
            'tipoAudivel' => TipoEntidadeInteracao::MetalThursday->value,
            'identificadorAudivel' => $alvo->id,
        ]), [
            'estado_desejado' => false,
        ])->assertOk()->assertJsonPath('marcado_como_ouvido', false);

        $this->postJson($url, ['pontuacao' => '8,5'])
            ->assertOk()
            ->assertJsonPath('avaliacao_alterada', false)
            ->assertJsonPath('audicao.audicao_adicionada', true);

        $this->assertDatabaseCount('jobs', $depoisDaCriacao);

        $this->postJson($url, ['pontuacao' => '9,0'])->assertOk();
        $this->assertDatabaseCount('jobs', $depoisDaCriacao + $numeroDestinatarios);
    }

    #[Test]
    public function audicao_adicionada_enfileira_e_remocao_nao_enfileira(): void
    {
        $this->prepararFilaTemporaria();

        Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $alvo = MetalThursday::factory()->create();
        $url = route('audicoes.alternar', [
            'tipoAudivel' => TipoEntidadeInteracao::MetalThursday->value,
            'identificadorAudivel' => $alvo->id,
        ]);
        // Uma audição não enfileira notificações.
        $numeroDestinatarios = 0;
        $antes = $this->contarTrabalhosFila();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($url)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true);

        $depoisDaAdicao = $this->contarTrabalhosFila();
        self::assertSame($antes + $numeroDestinatarios, $depoisDaAdicao);

        $this->postJson($url)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', false);

        $this->assertDatabaseCount('jobs', $depoisDaAdicao);
    }
}
