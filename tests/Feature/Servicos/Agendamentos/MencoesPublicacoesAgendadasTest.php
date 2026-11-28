<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Agendamentos;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoMencaoUtilizador;
use App\Notifications\NotificacaoMetalThursdayCriada;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class MencoesPublicacoesAgendadasTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function tarefa_agendada_despacha_mencoes_apenas_na_data_e_sem_duplicar(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-08-26 23:59:00', 'Europe/Lisbon'));
        try {
            [$edicao, $autor, $nomeado, $alvo, $outro] = $this->contexto();
            $hoje = $this->criarPublicacao($edicao, $autor, $nomeado, '2026-08-27');
            $futura = $this->criarPublicacao($edicao, $autor, $nomeado, '2026-09-03');
            $ativa = $this->criarMencao($hoje, $autor, $alvo, 1);
            $removida = $this->criarMencao($hoje, $autor, $alvo, 2);
            $pendente = $this->criarMencao($futura, $autor, $alvo, 1);
            DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($removida, $autor, []));

            $tarefa = $this->obterTarefa();
            self::assertFalse($tarefa->isDue($this->app));
            // Mesmo uma execução antecipada não pode publicar conteúdo futuro.
            $tarefa->run($this->app);
            Notification::assertNothingSent();
            self::assertNull($hoje->refresh()->publicacao_notificada_em);
            self::assertNull($this->mencao($ativa)->notificada_em);

            $this->travelTo(CarbonImmutable::parse('2026-08-27 00:00:00', 'Europe/Lisbon'));
            self::assertTrue($tarefa->isDue($this->app));
            $tarefa->run($this->app);
            Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 1);
            Notification::assertNotSentTo($alvo, NotificacaoMetalThursdayCriada::class);
            Notification::assertSentToTimes($outro, NotificacaoMetalThursdayCriada::class, 1);
            self::assertNotNull($this->mencao($ativa)->notificada_em);
            self::assertNull($this->mencao($removida)->notificada_em);
            self::assertNull($this->mencao($pendente)->notificada_em);
            self::assertNotNull($hoje->refresh()->publicacao_notificada_em);
            self::assertNull($futura->refresh()->publicacao_notificada_em);

            $tarefa->run($this->app);
            Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 1);
            Notification::assertSentToTimes($outro, NotificacaoMetalThursdayCriada::class, 1);

            $this->travelTo(CarbonImmutable::parse('2026-09-03 00:00:00', 'Europe/Lisbon'));
            self::assertTrue($tarefa->isDue($this->app));
            $tarefa->run($this->app);
            Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 2);
            Notification::assertSentToTimes($outro, NotificacaoMetalThursdayCriada::class, 2);
            self::assertNotNull($this->mencao($pendente)->notificada_em);
            self::assertNotNull($futura->refresh()->publicacao_notificada_em);
        } finally {
            $this->travelBack();
        }
    }

    #[Test]
    public function falha_apos_enfileirar_mencao_reverte_publicacao_e_permite_recuperacao(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-27 00:00:00', 'Europe/Lisbon'));
        try {
            [$edicao, $autor, $nomeado, $alvo] = $this->contexto();
            $primeira = $this->criarPublicacao($edicao, $autor, $nomeado, '2026-08-20');
            $segunda = $this->criarPublicacao($edicao, $autor, $nomeado, '2026-08-27');
            $mencaoPrimeira = $this->criarMencao($primeira, $autor, $alvo, 1);
            $mencaoSegunda = $this->criarMencao($segunda, $autor, $alvo, 1);
            $this->assertDatabaseCount('trabalhos_fila', 0);

            $tarefa = $this->obterTarefa();
            $tentativas = 0;
            Event::listen(JobQueueing::class, static function (JobQueueing $evento) use (&$tentativas): void {
                if ($evento->connectionName === 'database' && ++$tentativas === 2) {
                    throw new RuntimeException('Falha intencional no aviso geral após a menção.');
                }
            });

            try {
                $tarefa->run($this->app);
            } finally {
                Event::forget(JobQueueing::class);
            }

            self::assertSame(4, $tentativas);
            self::assertNull($primeira->refresh()->publicacao_notificada_em);
            self::assertNull($this->mencao($mencaoPrimeira)->notificada_em);
            self::assertNotNull($segunda->refresh()->publicacao_notificada_em);
            self::assertNotNull($this->mencao($mencaoSegunda)->notificada_em);
            $this->assertDatabaseCount('trabalhos_fila', 2);
            self::assertSame(1, $this->contarTrabalhosMencao());

            $tarefa->run($this->app);
            self::assertNotNull($primeira->refresh()->publicacao_notificada_em);
            self::assertNotNull($this->mencao($mencaoPrimeira)->notificada_em);
            $this->assertDatabaseCount('trabalhos_fila', 4);
            self::assertSame(2, $this->contarTrabalhosMencao());

            $tarefa->run($this->app);
            $this->assertDatabaseCount('trabalhos_fila', 4);
        } finally {
            $this->travelBack();
        }
    }

    private function obterTarefa(): CallbackEvent
    {
        $tarefas = array_values(array_filter(
            app(Schedule::class)->events(),
            static fn ($evento): bool => $evento->description === 'publicacoes-metal-thursday:notificar',
        ));
        self::assertCount(1, $tarefas);
        self::assertInstanceOf(CallbackEvent::class, $tarefas[0]);

        return $tarefas[0];
    }

    /** @return array{Edicao, Utilizador, Utilizador, Utilizador, Utilizador} */
    private function contexto(): array
    {
        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-08-01'),
            CarbonImmutable::parse('2026-09-30'),
        )->create();
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $nomeado = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Nome']);
        $outro = Utilizador::factory()->create();

        return [$edicao, $autor, $nomeado, $alvo, $outro];
    }

    private function criarPublicacao(Edicao $edicao, Utilizador $autor, Utilizador $nomeado, string $data): MetalThursday
    {
        return MetalThursday::factory()->comData(CarbonImmutable::parse($data))
            ->comEdicao($edicao)->comAutor($autor)->comProximoNomeado($nomeado)
            ->create(['criado_por_id' => $autor->id]);
    }

    private function criarMencao(MetalThursday $publicacao, Utilizador $autor, Utilizador $alvo, int $ordem): SeccaoMetalThursday
    {
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->naOrdem($ordem)->create(['descricao' => '@Nome']);
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($seccao, $autor, [
            ['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 5],
        ]));

        return $seccao;
    }

    private function mencao(SeccaoMetalThursday $seccao): MencaoSeccao
    {
        return MencaoSeccao::query()->where('seccao_metal_thursday_id', $seccao->id)->sole();
    }

    private function contarTrabalhosMencao(): int
    {
        return DB::table('trabalhos_fila')->where('payload', 'like', '%NotificacaoMencaoUtilizador%')->count();
    }
}
