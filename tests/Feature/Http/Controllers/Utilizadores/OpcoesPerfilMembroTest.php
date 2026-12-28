<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\Musica\Artista;
use App\Models\Musica\Genero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OpcoesPerfilMembroTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function apresenta_apenas_as_preferencias_do_proprio_membro(): void
    {
        $membro = Utilizador::factory()->create();
        $outroMembro = Utilizador::factory()->create();

        Genero::factory()->comNome('Thrash Metal')->create();
        Artista::factory()->comNome('Slayer')->create();

        $membro->generos_preferidos = ['Doom Metal', 'Género independente'];
        $membro->bandas_preferidas = ['Katatonia', 'Banda independente'];
        $membro->saveOrFail();

        $outroMembro->generos_preferidos = ['Thrash Metal'];
        $outroMembro->bandas_preferidas = ['Slayer'];
        $outroMembro->saveOrFail();

        $membro->ligacoes()->create([
            'titulo' => 'Perfil musical',
            'url' => 'https://example.com/perfil',
            'ordem' => 1,
        ]);

        $outroMembro->ligacoes()->create([
            'titulo' => 'Outra ligação',
            'url' => 'https://example.com/outra',
            'ordem' => 1,
        ]);

        $resposta = $this
            ->actingAs($membro, 'sessao')
            ->get(route('perfil.editar'));

        $resposta->assertOk()
            ->assertViewIs('utilizadores.perfil.editar')
            ->assertViewHas('dadosPerfilMembro');

        $dados = $resposta->viewData('dadosPerfilMembro');

        self::assertIsArray($dados);

        self::assertSame(
            ['Doom Metal', 'Género independente'],
            $dados['generos'],
        );

        self::assertSame(
            ['Katatonia', 'Banda independente'],
            $dados['bandas'],
        );

        self::assertSame([
            [
                'titulo' => 'Perfil musical',
                'url' => 'https://example.com/perfil',
            ],
        ], $dados['ligacoes']);
    }

    #[Test]
    public function apresenta_preferencias_vazias_quando_nao_existem(): void
    {
        $membro = Utilizador::factory()->create();

        Genero::factory()->create();
        Artista::factory()->create();

        $resposta = $this
            ->actingAs($membro, 'sessao')
            ->get(route('perfil.editar'));

        $resposta->assertOk();

        $dados = $resposta->viewData('dadosPerfilMembro');

        self::assertIsArray($dados);

        self::assertSame([], $dados['generos']);
        self::assertSame([], $dados['bandas']);
        self::assertSame([], $dados['ligacoes']);
    }

    #[Test]
    public function nao_disponibiliza_dados_a_membro_nao_verificado(): void
    {
        $membro = Utilizador::factory()->naoVerificado()->create();

        Genero::factory()->create();
        Artista::factory()->create();

        $this
            ->actingAs($membro, 'sessao')
            ->get(route('perfil.editar'))
            ->assertOk()
            ->assertViewHas(
                'dadosPerfilMembro',
                static fn (mixed $dados): bool => $dados === null,
            );
    }
}
