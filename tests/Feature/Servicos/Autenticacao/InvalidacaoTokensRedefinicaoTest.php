<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Autenticacao;

use App\Models\Autenticacao\Utilizador;
use App\Servicos\Autenticacao\ServicoAtualizacaoPalavraPasse;
use App\Servicos\Utilizadores\ServicoAtualizacaoPerfil;
use Database\Factories\Autenticacao\UtilizadorFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InvalidacaoTokensRedefinicaoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function alterar_email_invalida_tokens_dos_dois_enderecos(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $emailAnterior = $utilizador->email;
        $emailNovo = $outro->email;

        Password::createToken($utilizador);
        Password::createToken($outro);

        DB::table('utilizadores')
            ->where('id', $outro->getKey())
            ->update(['email' => 'outro@example.test']);

        $outro->refresh();

        $tokenIndependente = Password::createToken($outro);

        app(ServicoAtualizacaoPerfil::class)->atualizar(
            $utilizador,
            $utilizador->nome,
            $emailNovo,
            null,
            null,
            UtilizadorFactory::PALAVRA_PASSE_PREDEFINIDA,
        );

        self::assertSame($emailNovo, $utilizador->refresh()->email);

        $this->assertDatabaseMissing(
            'tokens_redefinicao_palavra_passe',
            ['email' => $emailAnterior],
        );

        $this->assertDatabaseMissing(
            'tokens_redefinicao_palavra_passe',
            ['email' => $emailNovo],
        );

        self::assertTrue(
            Password::broker()->tokenExists($outro, $tokenIndependente),
        );
    }

    #[Test]
    public function alterar_palavra_passe_invalida_tokens_anteriores(): void
    {
        $utilizador = Utilizador::factory()->create();

        $token = Password::createToken($utilizador);

        $novaPalavraPasse = 'NovaPalavraPasse#2026';

        app(ServicoAtualizacaoPalavraPasse::class)->atualizar(
            $utilizador,
            UtilizadorFactory::PALAVRA_PASSE_PREDEFINIDA,
            $novaPalavraPasse,
        );

        self::assertFalse(
            Password::broker()->tokenExists($utilizador, $token),
        );

        $this->post(route('autenticacao.atualizar-palavra-passe'), [
            'email' => $utilizador->email,
            'codigo_redefinicao' => $token,
            'palavra_passe' => 'OutraPalavraPasse#2026',
            'confirmacao_palavra_passe' => 'OutraPalavraPasse#2026',
        ])->assertSessionHasErrors('ligacao_redefinicao');

        self::assertTrue(
            Hash::check($novaPalavraPasse, $utilizador->refresh()->password),
        );
    }

    #[Test]
    public function atualizar_nome_preserva_token_de_recuperacao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $token = Password::createToken($utilizador);

        app(ServicoAtualizacaoPerfil::class)->atualizar(
            $utilizador,
            'Nome Atualizado',
            $utilizador->email,
        );

        self::assertSame('Nome Atualizado', $utilizador->refresh()->nome);

        self::assertTrue(
            Password::broker()->tokenExists($utilizador, $token),
        );
    }

    #[Test]
    public function token_consumido_nao_pode_ser_reutilizado(): void
    {
        $utilizador = Utilizador::factory()->create();

        $token = Password::createToken($utilizador);

        $dados = [
            'email' => $utilizador->email,
            'codigo_redefinicao' => $token,
            'palavra_passe' => 'NovaPalavraPasse#2026',
            'confirmacao_palavra_passe' => 'NovaPalavraPasse#2026',
        ];

        $this->post(
            route('autenticacao.atualizar-palavra-passe'),
            $dados,
        )->assertRedirect(route('login'));

        $dados['palavra_passe'] = 'OutraPalavraPasse#2026';
        $dados['confirmacao_palavra_passe'] = 'OutraPalavraPasse#2026';

        $this->post(
            route('autenticacao.atualizar-palavra-passe'),
            $dados,
        )->assertSessionHasErrors('ligacao_redefinicao');

        self::assertTrue(
            Hash::check('NovaPalavraPasse#2026', $utilizador->refresh()->password),
        );
    }
}
