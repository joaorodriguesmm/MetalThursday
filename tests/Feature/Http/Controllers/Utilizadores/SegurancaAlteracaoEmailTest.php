<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Servicos\Utilizadores\ServicoAtualizacaoPerfil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class SegurancaAlteracaoEmailTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[TestWith([null])]
    #[TestWith(['PalavraPasseIncorreta#2026'])]
    public function nao_altera_email_sem_confirmacao_valida(
        ?string $palavraPasse,
    ): void {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $emailOriginal = $utilizador->email;
        $nomeOriginal = $utilizador->nome;

        $dados = [
            'nome' => 'Nome indevidamente alterado',
            'email' => 'novo@example.test',
        ];

        if ($palavraPasse !== null) {
            $dados['palavra_passe_atual'] = $palavraPasse;
        }

        $this->actingAs($utilizador, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.atualizar'), $dados)
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrors(
                ['palavra_passe_atual'],
                null,
                'perfil',
            )
            ->assertSessionMissing('_old_input.palavra_passe_atual');

        $this->assertAuthenticatedAs($utilizador, 'sessao');

        $utilizador->refresh();

        self::assertSame($emailOriginal, $utilizador->email);
        self::assertSame($nomeOriginal, $utilizador->nome);
        self::assertTrue($utilizador->hasVerifiedEmail());

        Notification::assertNothingSent();
    }

    #[Test]
    public function rejeita_palavra_passe_desatualizada_dentro_da_transacao(): void
    {
        $utilizador = Utilizador::factory()->create([
            'password' => Hash::make('PalavraPasseAnterior#2026'),
        ]);

        $emailOriginal = $utilizador->email;

        DB::table('utilizadores')
            ->where('id', $utilizador->id)
            ->update([
                'password' => Hash::make('PalavraPasseNova#2026'),
            ]);

        try {
            app(ServicoAtualizacaoPerfil::class)->atualizar(
                utilizador: $utilizador,
                nome: $utilizador->nome,
                email: 'novo@example.test',
                palavraPasseAtual: 'PalavraPasseAnterior#2026',
            );

            self::fail('A palavra-passe anterior não deve ser aceite.');
        } catch (ValidationException $excecao) {
            self::assertArrayHasKey(
                'palavra_passe_atual',
                $excecao->errors(),
            );
        }

        self::assertSame(
            $emailOriginal,
            $utilizador->refresh()->email,
        );
    }
}
