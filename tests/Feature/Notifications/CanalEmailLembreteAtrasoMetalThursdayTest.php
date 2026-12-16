<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Notifications\Canais\CanalEmailLembreteAtrasoMetalThursday;
use App\Notifications\NotificacaoLembreteAtrasoMetalThursday;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Testa a deduplicação persistente das entregas de lembretes.
 *
 * @since 2.0.0
 */
final class CanalEmailLembreteAtrasoMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $responsavel;

    private ReservaMetalThursday $reserva;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-12-14 08:05:00',
                'Europe/Lisbon',
            ),
        );

        app(PermissaoEmailSeeder::class)->run();

        $this->responsavel = Utilizador::factory()->create();

        $permissao = PermissaoEmail::query()
            ->where(
                'identificador',
                IdentificadorPermissaoEmail::LembreteDiarioAtrasos->value,
            )
            ->sole();

        $this->responsavel->permissoesEmail()->attach(
            $permissao->getKey(),
        );

        $this->responsavel->unsetRelation('permissoesEmail');

        $this->reserva = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-12-10'))
            ->comResponsavel($this->responsavel)
            ->create();
    }

    #[Test]
    public function falha_no_transporte_permite_nova_tentativa(): void
    {
        $transporte = Mockery::mock(MailChannel::class);

        $transporte->shouldReceive('send')
            ->once()
            ->andThrow(
                new RuntimeException('Falha simulada no transporte.'),
            );

        $canal = new CanalEmailLembreteAtrasoMetalThursday(
            $transporte,
        );

        try {
            $canal->send(
                $this->responsavel,
                $this->criarNotificacao(),
            );

            self::fail('A falha deveria ser propagada.');
        } catch (RuntimeException $excecao) {
            self::assertSame(
                'Falha simulada no transporte.',
                $excecao->getMessage(),
            );
        }

        $this->assertDatabaseMissing(
            'entregas_lembretes_atrasos',
            ['utilizador_id' => $this->responsavel->getKey()],
        );

        $this->confirmarEntregaBemSucedida();
    }

    #[Test]
    public function ausencia_de_confirmacao_nao_regista_entrega(): void
    {
        $transporte = Mockery::mock(MailChannel::class);

        $transporte->shouldReceive('send')
            ->once()
            ->andReturnNull();

        $canal = new CanalEmailLembreteAtrasoMetalThursday(
            $transporte,
        );

        self::assertNull(
            $canal->send(
                $this->responsavel,
                $this->criarNotificacao(),
            ),
        );

        $this->assertDatabaseMissing(
            'entregas_lembretes_atrasos',
            [
                'utilizador_id' => $this->responsavel->getKey(),
                'data_ultima_entrega' => '2026-12-14',
            ],
        );

        $this->confirmarEntregaBemSucedida();
    }

    #[Test]
    public function trabalhos_repetidos_na_fila_nao_duplicam_email(): void
    {
        $fila = 'teste-lembretes-atrasos';
        $envios = 0;

        Event::listen(
            MessageSent::class,
            static function (MessageSent $evento) use (&$envios): void {
                if ($evento->message->getSubject() ===
                    'Lembrete: tens uma MetalThursday em atraso') {
                    $envios++;
                }
            },
        );

        for ($indice = 0; $indice < 2; $indice++) {
            Notification::send(
                $this->responsavel,
                $this->criarNotificacao()
                    ->onConnection('database')
                    ->onQueue($fila)
                    ->beforeCommit(),
            );
        }

        self::assertSame(
            2,
            DB::table('trabalhos_fila')
                ->where('queue', $fila)
                ->count(),
        );

        self::assertSame(0, $envios);

        for ($indice = 0; $indice < 2; $indice++) {
            $trabalho = Queue::connection('database')->pop($fila);

            self::assertInstanceOf(Job::class, $trabalho);

            $trabalho->fire();
        }

        self::assertSame(1, $envios);

        self::assertSame(
            0,
            DB::table('trabalhos_fila')
                ->where('queue', $fila)
                ->count(),
        );

        $this->confirmarRegistoEntrega();
    }

    private function confirmarEntregaBemSucedida(): void
    {
        $canal = app(CanalEmailLembreteAtrasoMetalThursday::class);

        self::assertInstanceOf(
            SentMessage::class,
            $canal->send(
                $this->responsavel,
                $this->criarNotificacao(),
            ),
        );

        self::assertNull(
            $canal->send(
                $this->responsavel,
                $this->criarNotificacao(),
            ),
        );

        $this->confirmarRegistoEntrega();
    }

    private function confirmarRegistoEntrega(): void
    {
        $this->assertDatabaseHas(
            'entregas_lembretes_atrasos',
            [
                'utilizador_id' => $this->responsavel->getKey(),
                'data_ultima_entrega' => '2026-12-14',
            ],
        );
    }

    private function criarNotificacao(): NotificacaoLembreteAtrasoMetalThursday
    {
        return new NotificacaoLembreteAtrasoMetalThursday(
            $this->reserva,
            CarbonImmutable::parse('2026-12-14'),
        );
    }
}
