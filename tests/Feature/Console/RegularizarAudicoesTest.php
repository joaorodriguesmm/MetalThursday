<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class RegularizarAudicoesTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $musica;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->seed(TipoSeccaoSeeder::class);

        $this->utilizador = Utilizador::factory()->create();
        $this->publicacao = MetalThursday::factory()->create();

        $this->musica = $this->criarMusica($this->publicacao);
    }

    public function test_producao_rejeita_aplicacao_fora_do_modo_de_manutencao(): void
    {
        $this->publicacao->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $antes = DB::table('audicoes')
            ->orderBy('id')->get()->toArray();

        $ambiente = $this->app->environment();

        self::assertFalse(
            $this->app->isDownForMaintenance(),
        );

        $this->app->instance('env', 'production');

        try {
            $this->artisan('audicoes:regularizar', [
                '--aplicar' => true,
            ])
                ->expectsOutput(
                    'A aplicação deve estar em modo de manutenção.',
                )
                ->assertFailed();

            $this->artisan('audicoes:regularizar')
                ->expectsOutput('Modo: simulação')
                ->expectsOutput('Audições individuais: 1')
                ->assertSuccessful();
        } finally {
            $this->app->instance('env', $ambiente);
        }

        self::assertEquals(
            $antes,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    public function test_simula_por_predefinicao_sem_alterar_registos(): void
    {
        $this->musica->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $antes = DB::table('audicoes')->get()->toArray();

        $this->artisan('audicoes:regularizar')
            ->expectsOutput('Modo: simulação')
            ->expectsOutput('Publicações analisadas: 1')
            ->expectsOutput('Audições globais: 1')
            ->expectsOutput('Audições individuais: 0')
            ->expectsOutput('Simulação concluída. Nenhuma audição alterada.')
            ->assertSuccessful();

        self::assertEquals(
            $antes,
            DB::table('audicoes')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    public function test_aplica_regularizacao_e_permite_repeticao(): void
    {
        $this->publicacao->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $antes = $this->publicacao->audicoes()
            ->firstOrFail()->getAttributes();

        $this->artisan('audicoes:regularizar', [
            '--aplicar' => true,
        ])
            ->expectsOutput('Modo: aplicação')
            ->expectsOutput('Audições globais: 0')
            ->expectsOutput('Audições individuais: 1')
            ->expectsOutput('Regularização concluída.')
            ->assertSuccessful();

        $this->assertDatabaseCount('audicoes', 2);

        $this->assertDatabaseHas('audicoes', [
            'utilizador_id' => $this->utilizador->id,
            'tipo_audivel' => $this->musica->getMorphClass(),
            'audivel_id' => $this->musica->id,
        ]);

        self::assertSame(
            $antes,
            $this->publicacao->audicoes()
                ->firstOrFail()->getAttributes(),
        );

        $registos = DB::table('audicoes')
            ->orderBy('id')->get()->toArray();

        $this->artisan('audicoes:regularizar', [
            '--aplicar' => true,
        ])
            ->expectsOutput('Audições globais: 0')
            ->expectsOutput('Audições individuais: 0')
            ->assertSuccessful();

        self::assertEquals(
            $registos,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    public function test_ignora_publicacoes_preparadas_e_eliminadas(): void
    {
        $dataFutura = CarbonImmutable::now(
            config('app.timezone'),
        )->addWeek();

        $edicao = Edicao::factory()
            ->comPeriodo(
                $dataFutura->startOfMonth(),
                $dataFutura->endOfMonth(),
            )
            ->create();

        $preparada = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData($dataFutura)
            ->create();

        $this->criarMusica($preparada);

        $preparada->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $this->publicacao->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $this->publicacao->deleteOrFail();

        $antes = DB::table('audicoes')
            ->orderBy('id')->get()->toArray();

        $this->artisan('audicoes:regularizar', [
            '--aplicar' => true,
        ])
            ->expectsOutput('Publicações analisadas: 0')
            ->expectsOutput('Audições globais: 0')
            ->expectsOutput('Audições individuais: 0')
            ->assertSuccessful();

        self::assertEquals(
            $antes,
            DB::table('audicoes')->orderBy('id')->get()->toArray(),
        );

        Notification::assertNothingSent();
    }

    private function criarMusica(
        MetalThursday $publicacao,
    ): SeccaoMetalThursday {
        $tipo = TipoSeccao::query()
            ->where('identificador', 'musica')
            ->firstOrFail();

        return SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->paraMetalThursday($publicacao)
            ->doTipo($tipo)
            ->naOrdem(1)
            ->create();
    }
}
