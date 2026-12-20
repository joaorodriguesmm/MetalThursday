<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Autenticacao;

use App\Models\Autenticacao\Utilizador;
use App\Notifications\NotificacaoRedefinicaoPalavraPasse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class EmissaoTokensRedefinicaoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function emite_token_com_bloqueio_e_envia_apos_transacao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $nivelInicial = DB::transactionLevel();
        $nivelEnvio = null;
        $bloqueioObtido = false;
        $tokenValido = false;

        DB::listen(static function (QueryExecuted $consulta) use (&$bloqueioObtido): void {
            $sql = mb_strtolower($consulta->sql);

            if (
                str_contains($sql, 'utilizadores')
                && str_contains($sql, 'for update')
            ) {
                $bloqueioObtido = true;
            }
        });

        Event::listen(
            NotificationSending::class,
            static function (NotificationSending $evento) use (
                $utilizador,
                &$nivelEnvio,
                &$tokenValido,
            ): ?bool {
                if (! $evento->notification instanceof NotificacaoRedefinicaoPalavraPasse) {
                    return null;
                }

                $nivelEnvio = DB::transactionLevel();

                $tokenValido = Password::broker()->tokenExists(
                    $utilizador,
                    $evento->notification->token,
                );

                return false;
            },
        );

        $this->post(route('autenticacao.enviar-ligacao-redefinicao'), [
            'email' => $utilizador->email,
        ])->assertRedirect(
            route('autenticacao.recuperar-palavra-passe'),
        )->assertSessionHasNoErrors();

        self::assertTrue($bloqueioObtido);
        self::assertTrue($tokenValido);
        self::assertSame($nivelInicial, $nivelEnvio);
    }

    #[Test]
    public function falha_de_envio_preserva_resposta_generica_e_permite_repetir(): void
    {
        $utilizador = Utilizador::factory()->create();

        Log::spy();

        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Credencial SMTP secreta'));

        $rota = route('autenticacao.enviar-ligacao-redefinicao');

        $this->post($rota, ['email' => $utilizador->email])
            ->assertRedirect(route('autenticacao.recuperar-palavra-passe'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('informacao');

        $mensagem = session('informacao');

        self::assertIsString($mensagem);
        self::assertStringNotContainsString('Credencial SMTP', $mensagem);

        Log::shouldHaveReceived('error')->once()->with(
            'Ocorreu um erro ao enviar a ligação de redefinição da palavra-passe.',
            ['excecao' => RuntimeException::class],
        );

        Notification::fake();

        $this->post($rota, ['email' => 'inexistente@example.test'])
            ->assertSessionHas('informacao', $mensagem);

        $this->post($rota, ['email' => $utilizador->email])
            ->assertSessionHas('informacao', $mensagem);

        Notification::assertNothingSent();

        $this->travel(61)->seconds();

        $this->post($rota, ['email' => $utilizador->email])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo(
            $utilizador,
            NotificacaoRedefinicaoPalavraPasse::class,
        );
    }
}
