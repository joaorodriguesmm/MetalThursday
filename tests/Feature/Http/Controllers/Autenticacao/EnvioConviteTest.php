<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Autenticacao;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Convite;
use App\Models\Autenticacao\Utilizador;
use App\Notifications\NotificacaoConviteRegisto;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class EnvioConviteTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    #[Test]
    public function envia_convite_ao_destinatario_indicado(): void
    {
        Notification::fake();

        $superadministrador = $this->criarSuperAdministrador();

        $expiracao = now()->addDays(7)->startOfMinute();

        $resposta = $this->actingAs($superadministrador, 'sessao')
            ->post(route('convites.guardar'), [
                'nome_convidado' => 'Helena Metal',
                'email_destino' => 'helena@example.test',
                'expira_em' => $expiracao->format('Y-m-d\TH:i'),
            ])
            ->assertOk()
            ->assertViewHas('resultadoEnvioConvite', true)
            ->assertSeeText('O convite foi enviado para helena@example.test.');

        $ligacao = $resposta->viewData('ligacaoConvite');

        self::assertIsString($ligacao);

        Notification::assertSentOnDemand(
            NotificacaoConviteRegisto::class,
            static function (
                NotificacaoConviteRegisto $notificacao,
                array $canais,
                AnonymousNotifiable $destinatario,
            ) use (
                $ligacao,
                $expiracao,
            ): bool {
                $mensagem = $notificacao->toMail($destinatario);

                self::assertNotInstanceOf(
                    ShouldQueue::class,
                    $notificacao,
                );

                self::assertSame(['mail'], $canais);

                self::assertSame(
                    'helena@example.test',
                    $destinatario->routes['mail'],
                );

                self::assertSame(
                    'MetalThursday — Convite de registo',
                    $mensagem->subject,
                );

                self::assertSame(
                    'Olá Helena Metal!',
                    $mensagem->greeting,
                );

                self::assertSame(
                    'Aceitar convite',
                    $mensagem->actionText,
                );

                self::assertSame(
                    $ligacao,
                    $mensagem->actionUrl,
                );

                self::assertStringContainsString(
                    $expiracao->format('d/m/Y H:i'),
                    implode(' ', $mensagem->outroLines),
                );

                self::assertStringNotContainsString(
                    'Responsável administrativo reservado',
                    implode(' ', [
                        $mensagem->subject,
                        $mensagem->greeting,
                        ...$mensagem->introLines,
                        ...$mensagem->outroLines,
                    ]),
                );

                return true;
            },
        );

        $convite = Convite::query()->sole();

        self::assertSame(
            $superadministrador->id,
            $convite->criado_por_id,
        );

        $caminho = parse_url($ligacao, PHP_URL_PATH);

        self::assertIsString($caminho);
        self::assertTrue(
            $convite->correspondeAoCodigo(basename($caminho)),
        );
    }

    #[Test]
    public function nao_envia_convite_sem_destinatario(): void
    {
        Notification::fake();

        $resposta = $this->actingAs(
            $this->criarSuperAdministrador(),
            'sessao',
        )
            ->post(route('convites.guardar'), [
                'nome_convidado' => 'Convidado sem destinatário',
                'email_destino' => '',
            ])
            ->assertOk()
            ->assertDontSeeText('O convite foi enviado para')
            ->assertDontSeeText('Não foi possível confirmar o envio');

        self::assertNull(
            $resposta->viewData('resultadoEnvioConvite'),
        );

        Notification::assertNothingSent();

        $this->assertDatabaseCount('convites', 1);
    }

    #[Test]
    public function nao_regista_ligacao_original_no_mailer_de_registo(): void
    {
        Notification::fake();

        config(['mail.default' => 'registo']);

        $this->actingAs(
            $this->criarSuperAdministrador(),
            'sessao',
        )
            ->post(route('convites.guardar'), [
                'nome_convidado' => 'Destinatário de teste',
                'email_destino' => 'destinatario@example.test',
            ])
            ->assertOk()
            ->assertViewHas('resultadoEnvioConvite', false)
            ->assertSeeText('Não foi possível confirmar o envio');

        Notification::assertNothingSent();

        $this->assertDatabaseCount('convites', 1);
    }

    #[Test]
    public function preserva_convite_quando_envio_falha(): void
    {
        Log::spy();

        Event::listen(
            NotificationSending::class,
            static function (NotificationSending $evento): void {
                if ($evento->notification instanceof NotificacaoConviteRegisto) {
                    throw new RuntimeException(
                        'Informação técnica reservada do transporte.',
                    );
                }
            },
        );

        $resposta = $this->actingAs(
            $this->criarSuperAdministrador(),
            'sessao',
        )
            ->post(route('convites.guardar'), [
                'nome_convidado' => 'Convidado',
                'email_destino' => 'convidado@example.test',
            ])
            ->assertOk()
            ->assertViewHas('resultadoEnvioConvite', false)
            ->assertSeeText('Não foi possível confirmar o envio')
            ->assertDontSeeText(
                'Informação técnica reservada do transporte.',
            );

        $convite = Convite::query()->sole();

        self::assertTrue($convite->estaDisponivel());

        $ligacao = $resposta->viewData('ligacaoConvite');

        self::assertIsString($ligacao);

        $caminho = parse_url($ligacao, PHP_URL_PATH);

        self::assertIsString($caminho);

        self::assertTrue(
            $convite->correspondeAoCodigo(basename($caminho)),
        );

        Log::shouldHaveReceived('error')
            ->with(
                'Não foi possível enviar o convite de registo por e-mail.',
                [
                    'convite_id' => $convite->id,
                    'excecao' => RuntimeException::class,
                ],
            )
            ->once();
    }

    private function criarSuperAdministrador(): Utilizador
    {
        return Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create([
                'nome' => 'Responsável administrativo reservado',
            ]);
    }
}
