<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Autenticacao;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use App\Servicos\Chat\ServicoAcessoChat;
use App\Servicos\Chat\ServicoParticipantesConversas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ParticipacaoGeralVerificacaoEmailTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function primeira_verificacao_inicializa_leitura_com_a_ultima_sequencia(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->naoVerificado()->create();
        $geral = $this->geral();

        Mensagem::factory()->naConversa($geral, $autor, 4)->create([
            'versao' => 7,
            'editado_em' => now(),
        ]);

        $this->get($this->endereco($membro))
            ->assertRedirect(route('login'));

        self::assertTrue($membro->refresh()->hasVerifiedEmail());

        $estado = ParticipanteConversa::query()
            ->where('conversa_id', $geral->id)
            ->where('utilizador_id', $membro->id)
            ->sole();

        self::assertSame(4, $estado->ultima_sequencia_lida);
        self::assertFalse($estado->silenciada);
        self::assertNull($estado->arquivada_em);

        Mensagem::factory()->naConversa($geral, $autor, 8)->create();

        $this->get($this->endereco($membro))->assertRedirect(route('login'));

        self::assertSame(4, $estado->refresh()->ultima_sequencia_lida);
        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function nova_verificacao_preserva_leitura_e_preferencias_existentes(): void
    {
        $autor = Utilizador::factory()->create();
        $membro = Utilizador::factory()->naoVerificado()->create();
        $geral = $this->geral();

        Mensagem::factory()->naConversa($geral, $autor, 1)->create();

        $this->get($this->endereco($membro))->assertRedirect(route('login'));

        $estado = app(ServicoParticipantesConversas::class)->definirSilencio($membro->refresh(), $geral, true);

        Mensagem::factory()->naConversa($geral, $autor, 2)->create();

        DB::table('utilizadores')->where('id', $membro->id)->update([
            'email' => 'nova-verificacao-chat@example.invalid',
            'email_verified_at' => null,
        ]);

        $this->get($this->endereco($membro->refresh()))->assertRedirect(route('login'));

        self::assertTrue($membro->refresh()->hasVerifiedEmail());
        self::assertSame(1, $estado->refresh()->ultima_sequencia_lida);
        self::assertTrue($estado->silenciada);
        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function membro_suspenso_pode_verificar_email_mas_nao_acede_ao_chat(): void
    {
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $membro = Utilizador::factory()->naoVerificado()->suspensoPor($responsavel)->create();

        $this->get($this->endereco($membro))->assertRedirect(route('login'));

        self::assertTrue($membro->refresh()->hasVerifiedEmail());
        self::assertTrue($membro->estaSuspenso());
        self::assertFalse(app(ServicoAcessoChat::class)->podeAcederChat($membro));

        $this->assertDatabaseHas('participantes_conversas', [
            'conversa_id' => $this->geral()->id,
            'utilizador_id' => $membro->id,
            'ultima_sequencia_lida' => 0,
        ]);
    }

    #[Test]
    public function ligacao_invalida_nao_cria_participacao_nem_verifica_email(): void
    {
        $membro = Utilizador::factory()->naoVerificado()->create();

        $endereco = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
            'id' => $membro->id,
            'hash' => sha1('endereco-diferente@example.invalid'),
        ]);

        $this->get($endereco)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        self::assertFalse($membro->refresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function falha_na_inicializacao_reverte_a_verificacao(): void
    {
        $membro = Utilizador::factory()->naoVerificado()->create();

        $this->geral()->delete();

        $this->get($this->endereco($membro))->assertNotFound();

        self::assertFalse($membro->refresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }

    private function endereco(Utilizador $utilizador): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
            'id' => $utilizador->id,
            'hash' => sha1((string) $utilizador->getEmailForVerification()),
        ]);
    }
}
