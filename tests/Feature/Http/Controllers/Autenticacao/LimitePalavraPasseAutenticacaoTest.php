<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Autenticacao;

use App\Excecoes\Autenticacao\PalavraPasseAtualIncorreta;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Autenticacao\ServicoAtualizacaoPalavraPasse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LimitePalavraPasseAutenticacaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejeita_autenticacao_com_palavra_passe_truncavel(): void
    {
        $palavraPasse = 'Aa1#'.str_repeat('a', 68);

        $utilizador = Utilizador::factory()->create([
            'password' => $palavraPasse,
        ]);

        $this->post(route('autenticacao.iniciar'), [
            'email' => $utilizador->email,
            'palavra_passe' => $palavraPasse.'X',
        ])->assertSessionHasErrors('palavra_passe');

        $this->assertGuest('sessao');

        $this->post(route('autenticacao.iniciar'), [
            'email' => $utilizador->email,
            'palavra_passe' => $palavraPasse,
        ])->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($utilizador, 'sessao');
    }

    public function test_servico_rejeita_palavra_passe_atual_truncavel(): void
    {
        $palavraPasse = 'Aa1#'.str_repeat('é', 34);

        $utilizador = Utilizador::factory()->create([
            'password' => $palavraPasse,
        ]);

        $this->expectException(PalavraPasseAtualIncorreta::class);

        (new ServicoAtualizacaoPalavraPasse)->atualizar(
            utilizador: $utilizador,
            palavraPasseAtual: $palavraPasse.'X',
            novaPalavraPasse: 'NovaPalavraPasse#2026',
        );
    }
}
