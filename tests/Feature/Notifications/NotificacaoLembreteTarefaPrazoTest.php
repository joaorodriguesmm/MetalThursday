<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Notifications\NotificacaoLembreteTarefaMetalThursday;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NotificacaoLembreteTarefaPrazoTest extends TestCase
{
    use RefreshDatabase;

    public function test_entrega_apenas_no_dia_previsto(): void
    {
        app(PermissaoEmailSeeder::class)->run();

        $destinatario = Utilizador::factory()->create();
        $reserva = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-10-22'))
            ->comResponsavel($destinatario)
            ->create();

        $permissao = PermissaoEmail::query()
            ->where('identificador', IdentificadorPermissaoEmail::LembreteDiarioTarefas->value)
            ->sole();

        $destinatario->permissoesEmail()->attach($permissao->getKey());

        $notificacao = new NotificacaoLembreteTarefaMetalThursday($reserva);

        $this->travelTo(CarbonImmutable::parse('2026-10-21 23:59:59'));

        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
        self::assertFalse($notificacao->shouldSend($destinatario, 'mail'));

        $this->travelTo(CarbonImmutable::parse('2026-10-22 23:59:59'));

        self::assertTrue($notificacao->shouldSend($destinatario, 'database'));
        self::assertTrue($notificacao->shouldSend($destinatario, 'mail'));

        $this->travelTo(CarbonImmutable::parse('2026-10-23 00:00:00'));

        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
        self::assertFalse($notificacao->shouldSend($destinatario, 'mail'));

        $reserva->updateOrFail([
            'data' => CarbonImmutable::parse('2026-10-29'),
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-10-22 12:00:00'));

        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));

        $this->travelTo(CarbonImmutable::parse('2026-10-29 12:00:00'));

        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));

        $novaNotificacao = new NotificacaoLembreteTarefaMetalThursday($reserva);

        self::assertTrue($novaNotificacao->shouldSend($destinatario, 'database'));
    }
}
