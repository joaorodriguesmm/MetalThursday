<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Notificacoes;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoMencaoUtilizador;
use App\Notifications\NotificacaoMetalThursdayCriada;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use App\Servicos\MetalThursday\ServicoNotificacaoPublicacaoMetalThursday;
use App\Servicos\Notificacoes\NotificadorMencoesPublicacao;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class NotificadorMencoesPublicacaoTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function aviso_de_mencao_substitui_publicacao_sem_perder_preferencia_email(): void
    {
        Notification::fake();
        $this->seed(PermissaoEmailSeeder::class);
        [$autor, $alvo, $publicacao] = $this->contexto();
        $outro = Utilizador::factory()->create();
        $permissao = PermissaoEmail::query()->where('identificador', IdentificadorPermissaoEmail::NovasPublicacoes->value)->sole();
        $alvo->permissoesEmail()->attach($permissao->id);
        $this->criarMencao($publicacao, $autor, $alvo, 1);
        $this->criarMencao($publicacao, $autor, $alvo, 2);

        $servico = app(ServicoNotificacaoPublicacaoMetalThursday::class);
        self::assertTrue($servico->processar($publicacao));
        self::assertFalse($servico->processar($publicacao));
        Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 2);
        Notification::assertNotSentTo($alvo, NotificacaoMetalThursdayCriada::class);
        Notification::assertSentToTimes($outro, NotificacaoMetalThursdayCriada::class, 1);
        $avisos = Notification::sent($alvo, NotificacaoMencaoUtilizador::class);
        self::assertSame(1, $avisos->filter(fn (NotificacaoMencaoUtilizador $aviso): bool => in_array('mail', $aviso->via($alvo->fresh()), true))->count());
        self::assertSame(2, MencaoSeccao::query()->whereNotNull('notificada_em')->count());
        self::assertNotNull($publicacao->refresh()->publicacao_notificada_em);
        $alvo->permissoesEmail()->detach($permissao->id);
        foreach ($avisos as $aviso) {
            self::assertFalse($aviso->shouldSend($alvo, 'mail'));
            self::assertTrue($aviso->shouldSend($alvo, 'database'));
        }
    }

    #[Test]
    public function publicacao_futura_aguarda_data_e_ignora_mencao_removida(): void
    {
        Notification::fake();
        [$autor, $alvo, $publicacao] = $this->contexto();
        $seccaoRemovida = $this->criarMencao($publicacao, $autor, $alvo, 1);
        $this->criarMencao($publicacao, $autor, $alvo, 2);
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($seccaoRemovida, $autor, []));
        $servico = app(ServicoNotificacaoPublicacaoMetalThursday::class);
        $this->travelTo($publicacao->data->copy()->subDay());
        try {
            self::assertFalse($servico->processar($publicacao));
            Notification::assertNothingSent();
            self::assertSame(0, MencaoSeccao::query()->whereNotNull('notificada_em')->count());
        } finally {
            $this->travelBack();
        }
        self::assertTrue($servico->processar($publicacao));
        Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 1);
        self::assertNull(MencaoSeccao::query()->where('seccao_metal_thursday_id', $seccaoRemovida->id)->sole()->notificada_em);
    }

    #[Test]
    public function despacho_de_edicao_respeita_causadores_e_nao_utiliza_preferencia_de_publicacao(): void
    {
        Notification::fake();
        $this->seed(PermissaoEmailSeeder::class);
        [$autor, $alvo, $publicacao] = $this->contexto();
        $editor = Utilizador::factory()->create(['nome' => 'Editor']);
        $permissao = PermissaoEmail::query()->where('identificador', IdentificadorPermissaoEmail::NovasPublicacoes->value)->sole();
        $alvo->permissoesEmail()->attach($permissao->id);
        $this->criarMencao($publicacao, $autor, $alvo, 1);
        $this->criarMencao($publicacao, $editor, $alvo, 2);
        $notificador = app(NotificadorMencoesPublicacao::class);
        self::assertSame([$alvo->id], DB::transaction(fn () => $notificador->notificarPendentes($publicacao)));
        self::assertSame([], DB::transaction(fn () => $notificador->notificarPendentes($publicacao)));
        $avisos = Notification::sent($alvo, NotificacaoMencaoUtilizador::class);
        self::assertCount(2, $avisos);
        self::assertSame([$autor->id, $editor->id], $avisos->map(fn (NotificacaoMencaoUtilizador $aviso): int => $aviso->toArray($alvo)['identificador_causador'])->all());
        foreach ($avisos as $aviso) {
            self::assertSame(['database'], $aviso->via($alvo->fresh()));
        }
    }

    /** @return array{Utilizador, Utilizador, MetalThursday} */
    private function contexto(): array
    {
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $alvo = Utilizador::factory()->create(['nome' => 'Nome']);
        $this->actingAs($autor, 'sessao');
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        return [$autor, $alvo, $publicacao];
    }

    private function criarMencao(MetalThursday $publicacao, Utilizador $causador, Utilizador $alvo, int $ordem): SeccaoMetalThursday
    {
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->naOrdem($ordem)->create(['descricao' => '@Nome']);
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($seccao, $causador, [
            ['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 5],
        ]));

        return $seccao;
    }
}
