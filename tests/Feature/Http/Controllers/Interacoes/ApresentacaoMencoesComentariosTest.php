<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApresentacaoMencoesComentariosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function apresenta_apenas_mencoes_persistidas_na_criacao_listagem_e_respostas(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->create();
        $parametros = ['tipoComentavel' => 'metal-thursday', 'identificadorComentavel' => $publicacao->id];
        $dados = [
            'conteudo' => "🤘 @Álvaro e @Álvaro.\n<script>alert(1)</script>",
            'mencoes' => [['utilizador_id' => $destinatario->id, 'inicio' => 2, 'comprimento' => 7]],
        ];
        $endereco = route('utilizadores.perfil', $destinatario, false);
        $destaque = 'target="_blank" rel="noopener noreferrer" aria-label="@Álvaro (abre num novo separador)" href="'.$endereco.'" data-mencao-utilizador="'.$destinatario->id.'">@Álvaro</a> e @Álvaro.';
        $this->actingAs($autor, 'sessao');
        $html = $this->postJson(route('comentarios.guardar', $parametros), $dados)
            ->assertCreated()->json('comentario_html');
        self::assertIsString($html);
        self::assertStringContainsString($destaque, $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);

        $html = $this->getJson(route('comentarios.indice', $parametros))->assertOk()->json('comentarios_html');
        self::assertIsString($html);
        self::assertStringContainsString($destaque, $html);
        $pai = Comentario::query()->sole();
        $html = $this->postJson(route('comentarios.respostas.guardar', $pai), $dados)
            ->assertCreated()->json('comentario_html');
        self::assertIsString($html);
        self::assertStringContainsString($destaque, $html);
        $html = $this->getJson(route('comentarios.respostas.indice', $pai))
            ->assertOk()->json('respostas.0.comentario_html');
        self::assertIsString($html);
        self::assertStringContainsString($destaque, $html);
    }

    #[Test]
    public function remocao_explicita_mantem_o_texto_sem_destaque(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->create();
        $parametros = ['tipoComentavel' => 'metal-thursday', 'identificadorComentavel' => $publicacao->id];
        $this->actingAs($autor, 'sessao')->postJson(route('comentarios.guardar', $parametros), [
            'conteudo' => '@Álvaro',
            'mencoes' => [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]],
        ])->assertCreated();
        $comentario = Comentario::query()->sole();
        $this->patchJson(route('comentarios.atualizar', $comentario), [
            'conteudo' => '@Álvaro', 'mencoes' => [],
        ])->assertOk()->assertJsonPath('comentario.mencoes', []);
        $html = $this->getJson(route('comentarios.indice', $parametros))->assertOk()->json('comentarios_html');
        self::assertIsString($html);
        self::assertStringContainsString('@Álvaro', $html);
        self::assertStringNotContainsString('data-mencao-utilizador=', $html);
    }

    #[Test]
    public function preserva_rotulo_antigo_e_atualiza_disponibilidade_do_perfil_na_edicao(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->create();
        $parametros = ['tipoComentavel' => 'metal-thursday', 'identificadorComentavel' => $publicacao->id];
        $mencoes = [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]];
        $endereco = route('utilizadores.perfil', $destinatario, false);
        $this->actingAs($autor, 'sessao')->postJson(route('comentarios.guardar', $parametros), [
            'conteudo' => '@Álvaro', 'mencoes' => $mencoes,
        ])->assertCreated()->assertJsonPath('comentario.perfis_mencionados.'.$destinatario->id, $endereco);
        $comentario = Comentario::query()->sole();

        DB::table('utilizadores')->where('id', $destinatario->id)->update(['nome' => 'Nome Atual']);
        $html = $this->getJson(route('comentarios.indice', $parametros))->assertOk()->json('comentarios_html');
        self::assertIsString($html);
        self::assertStringContainsString('target="_blank" rel="noopener noreferrer" aria-label="@Álvaro (abre num novo separador)" href="'.$endereco.'" data-mencao-utilizador="'.$destinatario->id.'">@Álvaro</a>', $html);
        $this->patchJson(route('comentarios.atualizar', $comentario), ['conteudo' => '@Álvaro'])
            ->assertOk()->assertJsonPath('comentario.perfis_mencionados.'.$destinatario->id, $endereco);

        DB::table('utilizadores')->where('id', $destinatario->id)->update(['email_verified_at' => null]);
        $this->patchJson(route('comentarios.atualizar', $comentario), ['conteudo' => '@Álvaro'])
            ->assertOk()->assertJsonPath('comentario.mencoes', $mencoes)->assertJsonPath('comentario.perfis_mencionados', []);
        $html = $this->getJson(route('comentarios.indice', $parametros))->assertOk()->json('comentarios_html');
        self::assertIsString($html);
        self::assertStringContainsString('data-mencao-utilizador="'.$destinatario->id.'">@Álvaro</span>', $html);
        self::assertStringNotContainsString('href="'.$endereco.'" data-mencao-utilizador=', $html);
    }
}
