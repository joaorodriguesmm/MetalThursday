<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorMencoesChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function mencoes_gerais_nao_dependem_da_preferencia_privada(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create(['nome' => 'Utilizador Teste']);
        $membro->permitir_mensagens_privadas = false;
        $membro->save();
        Utilizador::factory()->naoVerificado()->create(['nome' => 'Utilizador Pendente']);
        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.conversas.mencoes', ['conversa' => $geral, 'pesquisa' => 'Utilizador']))
            ->assertOk()
            ->assertExactJson(['utilizadores' => [['id' => $membro->id, 'nome' => $membro->nome]]]);
    }

    #[Test]
    public function pesquisa_privada_restringe_ao_interlocutor_e_oculta_conversa_de_terceiros(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $membro)->create();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.conversas.mencoes', $privada))
            ->assertOk()
            ->assertExactJson(['utilizadores' => [['id' => $membro->id, 'nome' => $membro->nome]]]);

        $this->flushSession();
        $this->actingAs($terceiro, 'sessao')
            ->getJson(route('chat.conversas.mencoes', $privada))
            ->assertNotFound();
    }

    #[Test]
    public function persiste_mencao_unicode_e_preserva_idempotencia(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create(['nome' => 'João Teste']);
        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();
        $texto = '🎵 @'.$membro->nome;

        $mencoes = [[
            'utilizador_id' => $membro->id,
            'inicio' => 2,
            'comprimento' => mb_strlen('@'.$membro->nome),
        ]];

        $dados = ['conteudo' => $texto, 'chave_submissao' => Str::uuid()->toString(), 'mencoes' => $mencoes];

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $geral), $dados)
            ->assertCreated()
            ->assertJsonPath('mensagem.mencoes', $mencoes);

        $this->postJson(route('chat.mensagens.enviar', $geral), $dados)
            ->assertOk()
            ->assertJsonPath('submissao_repetida', true);

        $this->postJson(route('chat.mensagens.enviar', $geral), [...$dados, 'mencoes' => []])
            ->assertConflict();

        $this->getJson(route('chat.mensagens.historico', $geral))
            ->assertOk()
            ->assertJsonPath('mensagens.0.mencoes', $mencoes);

        $this->assertDatabaseCount('mensagens', 1);
    }

    #[Test]
    public function rejeita_mencoes_forjadas_e_exteriores_a_conversa_privada(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $membro)->create();

        $this->actingAs($autor, 'sessao')
            ->postJson(route('chat.mensagens.enviar', $privada), [
                'conteudo' => '@'.$terceiro->nome,
                'chave_submissao' => Str::uuid()->toString(),
                'mencoes' => [['utilizador_id' => $terceiro->id, 'inicio' => 0, 'comprimento' => mb_strlen('@'.$terceiro->nome)]],
            ])->assertUnprocessable();

        $this->postJson(route('chat.mensagens.enviar', $privada), [
            'conteudo' => '@'.$terceiro->nome,
            'chave_submissao' => Str::uuid()->toString(),
            'mencoes' => [['utilizador_id' => $membro->id, 'inicio' => 0, 'comprimento' => mb_strlen('@'.$terceiro->nome)]],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('mensagens', 0);
    }
}
