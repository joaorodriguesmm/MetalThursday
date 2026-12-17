<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EdicaoLigacoesComentariosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function edicao_devolve_ligacoes_com_posicoes_unicode(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->getKey(),
            'conteudo' => 'Comentário original.',
            'comentario_pai_id' => null,
        ]);

        $texto = "🤘 Ouve https://example.com/album.\nVisita www.example.org";

        $resposta = $this->actingAs($autor, 'sessao')
            ->patchJson(route('comentarios.atualizar', $comentario), [
                'conteudo' => $texto,
            ]);

        $resposta->assertOk()
            ->assertJsonPath('comentario.conteudo', $texto)
            ->assertJsonPath('comentario.mencoes', [])
            ->assertJsonPath('comentario.ligacoes', [
                [
                    'inicio' => 7,
                    'comprimento' => 25,
                    'url' => 'https://example.com/album',
                ],
                [
                    'inicio' => 41,
                    'comprimento' => 15,
                    'url' => 'https://www.example.org',
                ],
            ]);

        self::assertSame($texto, $comentario->fresh()->conteudo);
    }

    #[Test]
    public function edicao_substitui_metadados_das_ligacoes_anteriores(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->getKey(),
            'conteudo' => 'https://example.net/antigo',
            'comentario_pai_id' => null,
        ]);

        $texto = 'https://example.com/novo';

        $this->actingAs($autor, 'sessao')
            ->patchJson(route('comentarios.atualizar', $comentario), [
                'conteudo' => $texto,
            ])
            ->assertOk()
            ->assertJsonPath('comentario.conteudo', $texto)
            ->assertJsonPath('comentario.ligacoes', [
                [
                    'inicio' => 0,
                    'comprimento' => 24,
                    'url' => $texto,
                ],
            ]);

        self::assertSame($texto, $comentario->fresh()->conteudo);
    }

    #[Test]
    public function edicao_sem_ligacoes_devolve_lista_vazia(): void
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->getKey(),
            'conteudo' => 'https://example.com/album',
            'comentario_pai_id' => null,
        ]);

        $texto = 'javascript:alert(1) ftp://example.com nome@www.example.com';

        $this->actingAs($autor, 'sessao')
            ->patchJson(route('comentarios.atualizar', $comentario), [
                'conteudo' => $texto,
            ])
            ->assertOk()
            ->assertJsonPath('comentario.conteudo', $texto)
            ->assertJsonPath('comentario.ligacoes', []);

        self::assertSame($texto, $comentario->fresh()->conteudo);
    }
}
