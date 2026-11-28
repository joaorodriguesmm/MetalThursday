<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MencoesFormularioComentariosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function aceita_mencoes_json_dentro_de_formulario_e_rejeita_json_invalido(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $publicacao = MetalThursday::factory()->create();
        $url = route('comentarios.guardar', [
            'tipoComentavel' => TipoEntidadeInteracao::MetalThursday->value,
            'identificadorComentavel' => $publicacao->id,
        ]);
        $mencoes = [['utilizador_id' => $destinatario->id, 'inicio' => 2, 'comprimento' => 5]];
        $this->actingAs($autor, 'sessao')->post($url, [
            'conteudo' => '  🤘 @Nome  ',
            'mencoes' => json_encode($mencoes, JSON_THROW_ON_ERROR),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('comentario.mencoes', $mencoes);
        $this->post($url, ['conteudo' => '@Nome', 'mencoes' => '[invalido'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('mencoes');
        $this->assertDatabaseCount('comentarios', 1);
        $this->assertDatabaseCount('mencoes_comentarios', 1);
    }
}
