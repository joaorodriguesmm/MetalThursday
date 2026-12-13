<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Database\Seeders\TipoSeccaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class SincronizacaoAudicoesHttpTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $utilizador;

    private MetalThursday $publicacao;

    private SeccaoMetalThursday $musica;

    private SeccaoMetalThursday $lancamento;

    private SeccaoMetalThursday $texto;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->seed(TipoSeccaoSeeder::class);

        $this->utilizador = Utilizador::factory()->create();
        $this->publicacao = MetalThursday::factory()->create();

        $this->musica = $this->criarSeccao('musica', 1);
        $this->lancamento = $this->criarSeccao('lancamento', 2);
        $this->texto = $this->criarSeccao('texto', 3);

        $this->actingAs($this->utilizador, 'sessao');
    }

    public function test_marcacao_global_sincroniza_seccoes_e_e_idempotente(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->alternar($this->publicacao, true)
                ->assertOk()
                ->assertJsonPath('marcado_como_ouvido', true)
                ->assertJsonPath('numero_audicoes', 1);
        }

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->musica, true);
        $this->afirmarEstado($this->lancamento, true);
        $this->afirmarEstado($this->texto, false);

        $this->assertDatabaseCount('audicoes', 3);

        for ($i = 0; $i < 2; $i++) {
            $this->alternar($this->publicacao, false)
                ->assertOk()
                ->assertJsonPath('marcado_como_ouvido', false)
                ->assertJsonPath('numero_audicoes', 0);
        }

        $this->assertDatabaseCount('audicoes', 0);

        Notification::assertNothingSent();
    }

    public function test_audicoes_individuais_sincronizam_estado_global(): void
    {
        $this->alternar($this->musica, true)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true);

        $this->afirmarEstado($this->publicacao, false);

        $this->alternar($this->lancamento, true)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true);

        $this->afirmarEstado($this->publicacao, true);

        $this->alternar($this->musica, false)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', false)
            ->assertJsonPath('numero_audicoes', 0);

        $this->afirmarEstado($this->publicacao, false);
        $this->afirmarEstado($this->musica, false);
        $this->afirmarEstado($this->lancamento, true);

        $this->assertDatabaseCount('audicoes', 1);

        Notification::assertNothingSent();
    }

    public function test_pedidos_legados_sem_estado_desejado_sincronizam_audicoes(): void
    {
        $this->alternar($this->publicacao)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true);

        $this->assertDatabaseCount('audicoes', 3);

        $this->alternar($this->musica)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', false);

        $this->afirmarEstado($this->publicacao, false);
        $this->afirmarEstado($this->lancamento, true);

        $this->alternar($this->musica)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true);

        $this->afirmarEstado($this->publicacao, true);

        $this->alternar($this->publicacao)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', false);

        $this->assertDatabaseCount('audicoes', 0);

        Notification::assertNothingSent();
    }

    public function test_consultas_de_leitura_das_audicoes_nao_crescem_por_seccao(): void
    {
        $primeiroTotal = $this->contarConsultasAudicoes(3);

        for ($ordem = 4; $ordem <= 9; $ordem++) {
            $this->criarSeccao('musica', $ordem);
        }

        $segundoTotal = $this->contarConsultasAudicoes(9);

        self::assertGreaterThan(0, $primeiroTotal);
        self::assertSame($primeiroTotal, $segundoTotal);

        $this->assertDatabaseCount('audicoes', 9);

        Notification::assertNothingSent();
    }

    private function contarConsultasAudicoes(int $totalEstados): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->alternar($this->publicacao, true)
                ->assertOk()
                ->assertJsonCount(
                    $totalEstados,
                    'audicoes_sincronizadas',
                );

            $consultas = DB::getQueryLog();

            return count(array_filter(
                $consultas,
                static fn (array $consulta): bool => preg_match('/^\s*select\b/i', $consulta['query']) === 1
                    && str_contains(
                        strtolower($consulta['query']),
                        'audicoes',
                    ),
            ));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_resposta_global_inclui_estados_e_indicadores_sem_misturar_entidades(): void
    {
        $this->utilizador->forceFill(['nome' => 'Ana'])->saveOrFail();
        $outro = Utilizador::factory()->create(['nome' => 'Bruno <teste>']);

        $this->musica->audicoes()->create(['utilizador_id' => $outro->id]);
        $this->texto->audicoes()->create(['utilizador_id' => $outro->id]);

        $outra = MetalThursday::factory()->create();
        $outra->audicoes()->create(['utilizador_id' => $outro->id]);

        $this->alternar($this->publicacao, true)
            ->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true)
            ->assertJsonPath('numero_audicoes', 1)
            ->assertJsonPath('conteudo_indicador_html', 'Ana')
            ->assertJsonPath('audicoes_sincronizadas', [
                $this->estadoEsperado($this->publicacao, true, 1, 'Ana'),
                $this->estadoEsperado($this->musica, true, 2, 'Ana<br>Bruno &lt;teste&gt;'),
                $this->estadoEsperado($this->lancamento, true, 1, 'Ana'),
            ]);

        $this->alternar($this->publicacao, false)
            ->assertOk()
            ->assertJsonPath('audicoes_sincronizadas', [
                $this->estadoEsperado($this->publicacao, false, 0, 'Ninguém marcou esta MetalThursday como ouvida.'),
                $this->estadoEsperado($this->musica, false, 1, 'Bruno &lt;teste&gt;'),
                $this->estadoEsperado($this->lancamento, false, 0, 'Ninguém marcou esta secção como ouvida.'),
            ]);

        Notification::assertNothingSent();
    }

    public function test_resposta_individual_atualiza_global_e_preserva_restantes_estados(): void
    {
        $nome = e($this->utilizador->nome);

        $this->alternar($this->musica, true)
            ->assertOk()
            ->assertJsonPath('audicoes_sincronizadas', [
                $this->estadoEsperado($this->publicacao, false, 0, 'Ninguém marcou esta MetalThursday como ouvida.'),
                $this->estadoEsperado($this->musica, true, 1, $nome),
                $this->estadoEsperado($this->lancamento, false, 0, 'Ninguém marcou esta secção como ouvida.'),
            ]);

        $this->alternar($this->lancamento, true)
            ->assertOk()
            ->assertJsonPath('audicoes_sincronizadas', [
                $this->estadoEsperado($this->publicacao, true, 1, $nome),
                $this->estadoEsperado($this->musica, true, 1, $nome),
                $this->estadoEsperado($this->lancamento, true, 1, $nome),
            ]);

        $this->alternar($this->musica, false)
            ->assertOk()
            ->assertJsonPath('audicoes_sincronizadas', [
                $this->estadoEsperado($this->publicacao, false, 0, 'Ninguém marcou esta MetalThursday como ouvida.'),
                $this->estadoEsperado($this->musica, false, 0, 'Ninguém marcou esta secção como ouvida.'),
                $this->estadoEsperado($this->lancamento, true, 1, $nome),
            ]);
    }

    public function test_resposta_exclui_seccoes_eliminadas_e_rejeita_texto(): void
    {
        $this->musica->deleteOrFail();
        $this->lancamento->deleteOrFail();

        $nome = e($this->utilizador->nome);

        $this->alternar($this->publicacao, true)
            ->assertOk()
            ->assertJsonPath('audicoes_sincronizadas', [
                $this->estadoEsperado($this->publicacao, true, 1, $nome),
            ]);

        $this->alternar($this->texto, true)
            ->assertNotFound();

        $this->alternar($this->texto)
            ->assertNotFound();

        $this->afirmarEstado($this->texto, false);
        $this->afirmarEstado($this->publicacao, true);

        $this->assertDatabaseCount('audicoes', 1);
    }

    /**
     * @return array{tipo_audivel: string, identificador_audivel: int, marcado_como_ouvido: bool, numero_audicoes: int, conteudo_indicador_html: string}
     */
    private function estadoEsperado(
        MetalThursday|SeccaoMetalThursday $audivel,
        bool $ouvido,
        int $quantidade,
        string $conteudo,
    ): array {
        return [
            'tipo_audivel' => $audivel instanceof MetalThursday
                ? TipoEntidadeInteracao::MetalThursday->value
                : TipoEntidadeInteracao::SeccaoMetalThursday->value,
            'identificador_audivel' => $audivel->id,
            'marcado_como_ouvido' => $ouvido,
            'numero_audicoes' => $quantidade,
            'conteudo_indicador_html' => $conteudo,
        ];
    }

    public function test_resposta_confirma_as_transicoes_do_estado_da_publicacao(): void
    {
        $this->alternar($this->musica, true)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'parcial');

        $this->alternar($this->lancamento, true)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'ouvidas');

        $this->alternar($this->musica, false)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'parcial');

        $this->alternar($this->publicacao, false)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'por_ouvir');

        $this->alternar($this->publicacao, true)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'ouvidas');
    }

    public function test_estado_de_publicacao_textual_depende_da_audicao_global(): void
    {
        $this->musica->deleteOrFail();
        $this->lancamento->deleteOrFail();

        $this->alternar($this->texto, true)
            ->assertNotFound();

        $this->afirmarEstado($this->texto, false);

        $this->alternar($this->publicacao, false)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'por_ouvir');

        $this->alternar($this->publicacao, true)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'ouvidas');

        $this->alternar($this->texto, false)
            ->assertNotFound();

        $this->afirmarEstado($this->publicacao, true);
        $this->afirmarEstado($this->texto, false);

        $this->alternar($this->publicacao, false)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'por_ouvir');
    }

    public function test_estado_ignora_audicoes_alheias_e_seccoes_eliminadas(): void
    {
        $outro = Utilizador::factory()->create();

        $this->musica->audicoes()->create([
            'utilizador_id' => $outro->id,
        ]);

        $eliminada = $this->criarSeccao('musica', 4);

        $eliminada->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $eliminada->deleteOrFail();

        $this->alternar($this->texto, true)
            ->assertNotFound();

        $this->afirmarEstado($this->texto, false);

        $this->texto->audicoes()->create([
            'utilizador_id' => $this->utilizador->id,
        ]);

        $this->alternar($this->publicacao, false)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'por_ouvir');

        $this->alternar($this->lancamento, true)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'parcial');

        $this->alternar($this->musica, true)
            ->assertOk()
            ->assertJsonPath('estado_audicao_publicacao', 'ouvidas');

        $this->afirmarEstado($this->texto, true);
    }

    private function criarSeccao(
        string $identificador,
        int $ordem,
    ): SeccaoMetalThursday {
        $tipo = TipoSeccao::query()
            ->where('identificador', $identificador)
            ->firstOrFail();

        $factory = SeccaoMetalThursday::factory();

        if ($tipo->exige_detalhes) {
            $factory = $factory->comDetalhes();
        }

        return $factory
            ->paraMetalThursday($this->publicacao)
            ->doTipo($tipo)
            ->naOrdem($ordem)
            ->create();
    }

    private function alternar(
        MetalThursday|SeccaoMetalThursday $audivel,
        ?bool $estado = null,
    ): TestResponse {
        $tipo = $audivel instanceof MetalThursday
            ? TipoEntidadeInteracao::MetalThursday
            : TipoEntidadeInteracao::SeccaoMetalThursday;

        return $this->postJson(
            route('audicoes.alternar', [
                'tipoAudivel' => $tipo->value,
                'identificadorAudivel' => $audivel->id,
            ]),
            $estado === null ? [] : ['estado_desejado' => $estado],
        );
    }

    private function afirmarEstado(
        MetalThursday|SeccaoMetalThursday $audivel,
        bool $estado,
    ): void {
        self::assertSame(
            $estado,
            $audivel->audicoes()
                ->where('utilizador_id', $this->utilizador->id)
                ->exists(),
        );
    }
}
