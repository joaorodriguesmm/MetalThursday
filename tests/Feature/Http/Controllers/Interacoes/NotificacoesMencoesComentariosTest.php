<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\MetalThursday\MetalThursday;
use App\Notifications\NotificacaoInteracaoUtilizador;
use App\Notifications\NotificacaoMencaoUtilizador;
use App\Servicos\Notificacoes\NotificadorMencoes;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class NotificacoesMencoesComentariosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function mencao_prioritaria_e_aviso_normal_para_destinatario_distinto(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $dono = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($dono)->create();
        $dados = $this->dados($alvo);
        $dados['chave_submissao'] = (string) Str::uuid();
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), $dados)->assertCreated();
        $this->postJson($this->url($publicacao), $dados)->assertCreated();
        Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 1);
        Notification::assertSentToTimes($dono, NotificacaoInteracaoUtilizador::class, 1);
        Notification::assertNotSentTo($alvo, NotificacaoInteracaoUtilizador::class);
        $this->assertDatabaseCount('comentarios', 1);
    }

    #[Test]
    public function resposta_com_mencao_ao_autor_nao_duplica_aviso(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($alvo)->create();
        $pai = $publicacao->comentarios()->create([
            'utilizador_id' => $alvo->id, 'conteudo' => 'Comentário inicial', 'comentario_pai_id' => null,
        ]);
        $this->actingAs($autor, 'sessao')->postJson(route('comentarios.respostas.guardar', $pai), $this->dados($alvo))->assertCreated();
        Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 1);
        Notification::assertNotSentTo($alvo, NotificacaoInteracaoUtilizador::class);
    }

    #[Test]
    public function edicao_notifica_nova_mencao_uma_vez_mesmo_apos_reposicao(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), ['conteudo' => 'Inicial'])->assertCreated();
        $comentario = Comentario::query()->sole();
        $url = route('comentarios.atualizar', $comentario);
        $this->patchJson($url, $this->dados($alvo))->assertOk();
        $this->patchJson($url, ['conteudo' => 'Inicial', 'mencoes' => []])->assertOk();
        $this->patchJson($url, $this->dados($alvo))->assertOk();
        Notification::assertSentToTimes($alvo, NotificacaoMencaoUtilizador::class, 1);
        self::assertNotNull(MencaoComentario::query()->sole()->notificada_em);
    }

    #[Test]
    public function falha_no_despacho_reverte_comentario_mencao_e_submissao(): void
    {
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($alvo)->create();
        $despachante = Mockery::mock(Dispatcher::class);
        $despachante->shouldReceive('send')->once()->andThrow(new RuntimeException('Falha intencional.'));
        $this->app->instance(NotificadorMencoes::class, new NotificadorMencoes($despachante));
        $dados = $this->dados($alvo);
        $dados['chave_submissao'] = (string) Str::uuid();
        $this->actingAs($autor, 'sessao')->postJson($this->url($publicacao), $dados)->assertStatus(500);
        $this->assertDatabaseCount('comentarios', 0);
        $this->assertDatabaseCount('mencoes_comentarios', 0);
        $this->assertDatabaseCount('submissoes_comentarios', 0);
        $this->assertDatabaseCount('trabalhos_fila', 0);
    }

    /** @return array{conteudo: string, mencoes: list<array{utilizador_id: int, inicio: int, comprimento: int}>} */
    private function dados(Utilizador $alvo): array
    {
        return ['conteudo' => '@Álvaro', 'mencoes' => [['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 7]]];
    }

    private function url(MetalThursday $publicacao): string
    {
        return route('comentarios.guardar', ['tipoComentavel' => 'metal-thursday', 'identificadorComentavel' => $publicacao->id]);
    }
}
