<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorPrivacidadeChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function preferencia_e_bloqueio_sao_individuais_e_preservam_historico(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.privacidade.consultar'))
            ->assertOk()
            ->assertExactJson(['permitir_mensagens_privadas' => true, 'bloqueados' => []]);

        $this->patchJson(route('chat.privacidade.definir'), ['permitir_mensagens_privadas' => false])
            ->assertOk()
            ->assertJsonPath('permitir_mensagens_privadas', false);

        $dados = ['conteudo' => 'Teste', 'chave_submissao' => Str::uuid()->toString()];
        $this->postJson(route('chat.mensagens.enviar', $privada), $dados)->assertForbidden();
        $this->getJson(route('chat.mensagens.historico', $privada))->assertOk();

        $this->patchJson(route('chat.privacidade.definir'), ['permitir_mensagens_privadas' => true])->assertOk();
        $this->patchJson(route('chat.bloqueios.definir', $outro), ['bloqueado' => true])
            ->assertOk()
            ->assertJsonPath('bloqueados.0.id', $outro->id);
        $this->patchJson(route('chat.bloqueios.definir', $outro), ['bloqueado' => true])->assertOk();
        $this->assertDatabaseCount('bloqueios_utilizadores', 1);

        $this->flushSession();
        $this->actingAs($outro, 'sessao')
            ->getJson(route('chat.privacidade.consultar'))
            ->assertExactJson(['permitir_mensagens_privadas' => true, 'bloqueados' => []]);

        $this->postJson(route('chat.mensagens.enviar', $privada), $dados)->assertForbidden();
        $this->patchJson(route('chat.bloqueios.definir', $autor), ['bloqueado' => false])->assertOk();
        $this->assertDatabaseCount('bloqueios_utilizadores', 1);

        $this->flushSession();
        $this->actingAs($autor, 'sessao')
            ->patchJson(route('chat.bloqueios.definir', $outro), ['bloqueado' => false])
            ->assertOk()
            ->assertJsonCount(0, 'bloqueados');

        $this->postJson(route('chat.mensagens.enviar', $privada), $dados)->assertCreated();
        $this->assertDatabaseCount('bloqueios_utilizadores', 0);
    }

    #[Test]
    public function nao_e_possivel_alterar_privacidade_sem_sessao_ou_bloquear_o_proprio(): void
    {
        $autor = Utilizador::factory()->create();

        $this->getJson(route('chat.privacidade.consultar'))->assertUnauthorized();
        $this->actingAs($autor, 'sessao')
            ->patchJson(route('chat.bloqueios.definir', $autor), ['bloqueado' => true])
            ->assertUnprocessable();
        $this->assertDatabaseCount('bloqueios_utilizadores', 0);
    }
}
