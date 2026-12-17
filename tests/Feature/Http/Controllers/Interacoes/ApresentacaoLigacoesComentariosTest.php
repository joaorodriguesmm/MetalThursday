<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApresentacaoLigacoesComentariosTest extends TestCase
{
    use RefreshDatabase;

    private const CONTEUDO = '🤘 Ouve https://example.com/album. Visita www.example.org/?a=1&b=2';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function apresenta_ligacoes_em_comentarios_ja_persistidos(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->getKey(),
            'conteudo' => self::CONTEUDO,
            'comentario_pai_id' => null,
        ]);

        $resposta = $this->actingAs($autor, 'sessao')
            ->getJson(route('comentarios.indice', [
                'tipoComentavel' => TipoEntidadeInteracao::MetalThursday->value,
                'identificadorComentavel' => $publicacao->getKey(),
            ]));

        $resposta->assertOk()->assertJsonPath('numero_comentarios', 1);

        self::assertSame(self::CONTEUDO, $comentario->fresh()->conteudo);

        $this->confirmarLigacoes($resposta->json('comentarios_html'));
    }

    #[Test]
    public function publicacao_apresenta_ligacoes_sem_alterar_conteudo_original(): void
    {
        Notification::fake();

        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $resposta = $this->actingAs($autor, 'sessao')
            ->postJson(route('comentarios.guardar', [
                'tipoComentavel' => TipoEntidadeInteracao::MetalThursday->value,
                'identificadorComentavel' => $publicacao->getKey(),
            ]), [
                'conteudo' => self::CONTEUDO,
            ]);

        $resposta->assertCreated()
            ->assertJsonPath('comentario.conteudo', self::CONTEUDO);

        self::assertSame(
            self::CONTEUDO,
            $publicacao->comentarios()->sole()->conteudo,
        );

        $this->confirmarLigacoes($resposta->json('comentario_html'));
    }

    #[Test]
    public function apresenta_ligacoes_na_publicacao_e_consulta_de_respostas(): void
    {
        Notification::fake();

        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentarioPai = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->getKey(),
            'conteudo' => 'Comentário principal.',
            'comentario_pai_id' => null,
        ]);

        $publicacaoResposta = $this->actingAs($autor, 'sessao')
            ->postJson(route('comentarios.respostas.guardar', $comentarioPai), [
                'conteudo' => self::CONTEUDO,
            ]);

        $publicacaoResposta->assertCreated()
            ->assertJsonPath('comentario.conteudo', self::CONTEUDO);

        $consulta = $this->getJson(
            route('comentarios.respostas.indice', $comentarioPai),
        );

        $consulta->assertOk()->assertJsonPath('numero_respostas', 1);

        $this->confirmarLigacoes($publicacaoResposta->json('comentario_html'));
        $this->confirmarLigacoes($consulta->json('respostas.0.comentario_html'));
    }

    #[Test]
    public function edicao_persistida_apresenta_ligacoes_atualizadas(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->getKey(),
            'conteudo' => 'https://example.net/antigo',
            'comentario_pai_id' => null,
        ]);

        $this->actingAs($autor, 'sessao')
            ->patchJson(route('comentarios.atualizar', $comentario), [
                'conteudo' => self::CONTEUDO,
            ])
            ->assertOk()
            ->assertJsonPath('comentario.conteudo', self::CONTEUDO);

        self::assertSame(self::CONTEUDO, $comentario->fresh()->conteudo);

        $consulta = $this->getJson(route('comentarios.indice', [
            'tipoComentavel' => TipoEntidadeInteracao::MetalThursday->value,
            'identificadorComentavel' => $publicacao->getKey(),
        ]));

        $consulta->assertOk();

        $html = $consulta->json('comentarios_html');

        self::assertIsString($html);
        self::assertStringNotContainsString('https://example.net/antigo', $html);

        $this->confirmarLigacoes($html);
    }

    #[Test]
    public function descricoes_das_seccoes_nao_reconhecem_ligacoes(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        $textoSimples = 'Visita https://example.com/seccao-simples';
        $textoMusical = 'Visita https://example.com/seccao-musical';

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)
            ->create(['descricao' => $textoSimples]);

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)
            ->comDetalhes()
            ->naOrdem(2)
            ->create(['descricao' => $textoMusical]);

        $this->actingAs($autor, 'sessao');

        foreach ([
            route('inicio', ['vista' => 'completa']),
            route('metal-thursday.detalhes', $publicacao),
        ] as $endereco) {
            $this->get($endereco)
                ->assertOk()
                ->assertSee($textoSimples)
                ->assertSee($textoMusical)
                ->assertDontSeeHtml('href="https://example.com/seccao-simples"')
                ->assertDontSeeHtml('href="https://example.com/seccao-musical"');
        }
    }

    private function confirmarLigacoes(mixed $html): void
    {
        self::assertIsString($html);

        self::assertSame(
            2,
            substr_count($html, 'class="ligacao-comentario"'),
        );

        self::assertStringContainsString(
            'href="https://example.com/album"',
            $html,
        );

        self::assertStringContainsString(
            '>https://example.com/album</a>.',
            $html,
        );

        self::assertStringContainsString(
            'href="https://www.example.org/?a=1&amp;b=2"',
            $html,
        );

        self::assertStringContainsString(
            '>www.example.org/?a=1&amp;b=2</a>',
            $html,
        );

        self::assertSame(
            2,
            substr_count($html, 'target="_blank" rel="noopener noreferrer ugc"'),
        );
    }
}
