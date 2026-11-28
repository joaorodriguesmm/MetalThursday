<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Confirma a preservação das seleções provisórias de menções nos rascunhos.
 *
 * @since 2.0.0
 */
final class MencoesRascunhoMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function guarda_e_recupera_mencoes_provisorias_sem_publicar(): void
    {
        Notification::fake();
        [$responsavel, $reserva, $destinatario] = $this->contexto();
        $mencoes = [['utilizador_id' => $destinatario->id, 'inicio' => 2, 'comprimento' => 7]];

        $this->actingAs($responsavel, 'sessao')->post($this->rota($reserva), [
            'seccoes' => [['descricao' => "  🤘 @Álvaro\r\n", 'mencoes' => json_encode($mencoes, JSON_THROW_ON_ERROR)]],
        ])->assertRedirect(route('metal-thursday.reservas.preparar', $reserva))
            ->assertSessionHas('sucesso');

        $rascunho = RascunhoMetalThursday::query()->firstOrFail();
        self::assertSame('🤘 @Álvaro', $rascunho->dados['seccoes'][0]['descricao']);
        self::assertSame($mencoes, $rascunho->dados['seccoes'][0]['mencoes']);
        $this->get(route('metal-thursday.reservas.preparar', $reserva))->assertOk()
            ->assertViewHas('seccoesFormulario', static fn (array $seccoes): bool => $seccoes[0]['mencoes'] === $mencoes);

        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 0);
        $this->assertDatabaseCount('mencoes_comentarios', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function normaliza_numeros_de_formulario_e_permite_remocao_explicita(): void
    {
        [$responsavel, $reserva, $destinatario] = $this->contexto();
        $url = $this->rota($reserva);
        $this->actingAs($responsavel, 'sessao')->post($url, [
            'seccoes' => [['descricao' => '@Álvaro', 'mencoes' => [
                ['utilizador_id' => (string) $destinatario->id, 'inicio' => '0', 'comprimento' => '7'],
            ]]],
        ])->assertSessionHas('sucesso');
        self::assertSame(
            [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]],
            RascunhoMetalThursday::query()->firstOrFail()->dados['seccoes'][0]['mencoes'],
        );

        $this->post($url, ['seccoes' => [['descricao' => 'Sem menções.', 'mencoes' => '[]']]])
            ->assertSessionHas('sucesso');
        self::assertSame([], RascunhoMetalThursday::query()->firstOrFail()->dados['seccoes'][0]['mencoes']);
    }

    #[Test]
    public function rejeita_dados_malformados_sem_substituir_rascunho(): void
    {
        [$responsavel, $reserva, $destinatario] = $this->contexto();
        $url = $this->rota($reserva);
        $mencao = ['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7];
        $this->actingAs($responsavel, 'sessao')->post($url, [
            'seccoes' => [['descricao' => '@Álvaro', 'mencoes' => [$mencao]]],
        ])->assertSessionHas('sucesso');
        $originais = RascunhoMetalThursday::query()->firstOrFail()->dados;

        $invalidos = [
            ['{', 'seccoes.0.mencoes'],
            ['{}', 'seccoes.0.mencoes'],
            [null, 'seccoes.0.mencoes'],
            [array_fill(0, 51, $mencao), 'seccoes.0.mencoes'],
            [[array_replace($mencao, ['inicio' => -1])], 'seccoes.0.mencoes.0.inicio'],
            [[array_replace($mencao, ['inicio' => 1.5])], 'seccoes.0.mencoes.0.inicio'],
            [[array_replace($mencao, ['utilizador_id' => '99999999999999999999999'])], 'seccoes.0.mencoes.0.utilizador_id'],
            [[array_replace($mencao, ['campo_desconhecido' => true])], 'seccoes.0.mencoes.0'],
        ];

        foreach ($invalidos as [$valor, $campo]) {
            $this->postJson($url, ['seccoes' => [['descricao' => 'Alteração', 'mencoes' => $valor]]])
                ->assertUnprocessable()->assertJsonValidationErrors($campo);
            self::assertSame($originais, RascunhoMetalThursday::query()->firstOrFail()->dados);
        }
    }

    #[Test]
    public function mantem_compatibilidade_de_rascunhos_sem_mencoes(): void
    {
        [$responsavel, $reserva] = $this->contexto();
        $this->actingAs($responsavel, 'sessao')->post($this->rota($reserva), [
            'seccoes' => [['descricao' => 'Texto anterior.']],
        ])->assertSessionHas('sucesso');
        self::assertArrayNotHasKey('mencoes', RascunhoMetalThursday::query()->firstOrFail()->dados['seccoes'][0]);
    }

    /** @return array{Utilizador, ReservaMetalThursday, Utilizador} */
    private function contexto(): array
    {
        $responsavel = Utilizador::factory()->create();
        $reserva = ReservaMetalThursday::factory()->comResponsavel($responsavel)->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);

        return [$responsavel, $reserva, $destinatario];
    }

    private function rota(ReservaMetalThursday $reserva): string
    {
        return route('metal-thursday.reservas.rascunho.guardar', $reserva);
    }
}
