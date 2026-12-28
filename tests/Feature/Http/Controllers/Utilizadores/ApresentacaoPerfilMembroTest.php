<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ApresentacaoPerfilMembroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_apresenta_perfil_proprio(): void
    {
        $membro = Utilizador::factory()->create();

        $resposta = $this->actingAs($membro, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertSee('O meu perfil');

        $xpath = $this->obterXPath($resposta);

        $ligacoes = $xpath->query(
            '//nav//a[@href="'.route('utilizadores.perfil', $membro).'" and @aria-current="page"]',
        );

        self::assertNotFalse($ligacoes);
        self::assertSame(2, $ligacoes->length);

        $botao = $xpath->query(
            '//a[@href="'.route('perfil.editar').'" and contains(concat(" ", normalize-space(@class), " "), " btn-primary ")]',
        );

        self::assertNotFalse($botao);
        self::assertSame(1, $botao->length);
    }

    public function test_perfil_alheio_nao_apresenta_botao_de_edicao(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $resposta = $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertSee('Perfil de membro');

        $xpath = $this->obterXPath($resposta);

        $ligacoes = $xpath->query(
            '//nav//a[@href="'.route('utilizadores.perfil', $visitante).'" and not(@aria-current)]',
        );

        self::assertNotFalse($ligacoes);
        self::assertSame(2, $ligacoes->length);

        $botao = $xpath->query(
            '//a[@href="'.route('perfil.editar').'" and contains(concat(" ", normalize-space(@class), " "), " btn-primary ")]',
        );

        self::assertNotFalse($botao);
        self::assertSame(0, $botao->length);
    }

    public function test_membro_nao_verificado_nao_tem_ligacao_para_perfil_proprio(): void
    {
        $membro = Utilizador::factory()
            ->naoVerificado()
            ->create();

        $this->actingAs($membro, 'sessao')
            ->get(route('perfil.editar'))
            ->assertOk()
            ->assertDontSee('O meu perfil');
    }

    public function test_apresenta_informacoes_publicadas_pelo_membro(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'biografia' => "Apreciador de música pesada.\nDesde muito jovem.",
            'localidade' => 'Mirandela',
            'membro_desde' => '2015-04-02',
            'generos_preferidos' => ['Heavy Metal', 'Thrash Metal'],
            'bandas_preferidas' => ['Iron Maiden', 'Testament'],
        ])->saveOrFail();

        $membro->ligacoes()->create([
            'titulo' => 'Perfil musical',
            'url' => 'https://example.com/membro',
            'ordem' => 1,
        ]);

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertSee('Apreciador de música pesada.')
            ->assertSee('Desde muito jovem.')
            ->assertSee('Mirandela')
            ->assertSee('Membro desde 02/04/2015')
            ->assertSee('Heavy Metal')
            ->assertSee('Thrash Metal')
            ->assertSee('Iron Maiden')
            ->assertSee('Testament')
            ->assertSee('Perfil musical')
            ->assertSeeHtml('href="https://example.com/membro"')
            ->assertDontSee($membro->email);
    }

    public function test_data_privada_nao_aparece_no_html_de_outro_membro(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => false,
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertDontSee('Data de nascimento')
            ->assertDontSee('09/07/1991')
            ->assertDontSee('1991-07-09');
    }

    public function test_proprio_membro_ve_data_privada_identificada(): void
    {
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => false,
        ])->saveOrFail();

        $this->actingAs($membro, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertSee('Data de nascimento')
            ->assertSee('09/07/1991')
            ->assertSee('Só tu podes ver esta informação.');
    }

    public function test_outro_membro_ve_data_partilhada(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => true,
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertSee('Data de nascimento')
            ->assertSee('09/07/1991')
            ->assertDontSee('Só tu podes ver esta informação.');
    }

    public function test_biografia_nao_permite_injecao_de_html(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $texto = '<script>alert("perfil")</script>';

        $membro->forceFill([
            'biografia' => $texto,
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertSee($texto)
            ->assertDontSeeHtml($texto);
    }

    private function obterXPath(TestResponse $resposta): DOMXPath
    {
        $documento = new DOMDocument;

        self::assertTrue(
            @$documento->loadHTML((string) $resposta->getContent()),
        );

        return new DOMXPath($documento);
    }
}
