<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FormularioPerfilMembroTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function apresenta_os_dados_guardados_do_proprio_membro(): void
    {
        $membro = Utilizador::factory()->create();
        $outroMembro = Utilizador::factory()->create();

        $outroMembro->generos_preferidos = ['Género de outro membro'];
        $outroMembro->bandas_preferidas = ['Banda de outro membro'];
        $outroMembro->saveOrFail();

        $outroMembro->ligacoes()->create([
            'titulo' => 'Ligação de outro membro',
            'url' => 'https://example.com/outro-membro',
            'ordem' => 1,
        ]);

        $this->actingAs($membro, 'sessao')
            ->patch(route('perfil.membro.atualizar'), $this->dadosValidos([
                'biografia' => 'Apreciador de música pesada.',
                'localidade' => 'Lisboa',
                'data_nascimento' => '1990-05-15',
                'generos' => ['Death Metal', 'Doom Metal'],
                'bandas' => ['Opeth', 'Katatonia'],
                'ligacoes' => [
                    [
                        'titulo' => 'Perfil musical',
                        'url' => 'https://example.com/perfil',
                    ],
                ],
            ]))
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasNoErrors();

        $resposta = $this->obterPerfilAposSubmissao($membro);

        $resposta->assertOk()
            ->assertDontSee('Ligação de outro membro')
            ->assertDontSee('Género de outro membro')
            ->assertDontSee('Banda de outro membro');

        $xpath = $this->obterXPath($resposta);

        self::assertSame(
            'Apreciador de música pesada.',
            $xpath->evaluate('string(//*[@id="biografia-membro"])'),
        );

        self::assertSame(
            'Lisboa',
            $xpath->evaluate('string(//*[@id="localidade-membro"]/@value)'),
        );

        self::assertSame(
            '1990-05-15',
            $xpath->evaluate('string(//input[@name="data_nascimento"]/@value)'),
        );

        self::assertSame(
            ['Death Metal', 'Doom Metal'],
            $this->obterPreferencias($xpath, 'generos'),
        );

        self::assertSame(
            ['Opeth', 'Katatonia'],
            $this->obterPreferencias($xpath, 'bandas'),
        );

        self::assertSame(
            'Perfil musical',
            $xpath->evaluate('string(//input[@name="ligacoes[0][titulo]"]/@value)'),
        );

        self::assertSame(
            'https://example.com/perfil',
            $xpath->evaluate('string(//input[@name="ligacoes[0][url]"]/@value)'),
        );

        foreach (['generos', 'bandas', 'ligacoes'] as $campo) {
            self::assertSame(
                1.0,
                $xpath->evaluate(
                    'count(//form[@id="formulario-perfil-membro"]//input[@type="hidden"][@name="'.$campo.'"][@value=""])',
                ),
            );
        }

        self::assertSame(
            0.0,
            $xpath->evaluate(
                'count(//form[@id="formulario-perfil-membro"]//select)',
            ),
        );
    }

    #[Test]
    public function recupera_os_valores_introduzidos_apos_erro_de_validacao(): void
    {
        $membro = Utilizador::factory()->create();

        $membro->biografia = 'Biografia guardada';
        $membro->localidade = 'Lisboa';
        $membro->data_nascimento = '1990-05-15';
        $membro->generos_preferidos = ['Doom Metal'];
        $membro->bandas_preferidas = ['Katatonia'];
        $membro->saveOrFail();

        $localidade = str_repeat('A', 101);

        $this->actingAs($membro, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.membro.atualizar'), $this->dadosValidos([
                'biografia' => 'Biografia introduzida',
                'localidade' => $localidade,
                'data_nascimento' => '1995-10-25',
                'generos' => ['Black Metal'],
                'bandas' => ['Amorphis'],
                'ligacoes' => [
                    [
                        'titulo' => 'Nova ligação',
                        'url' => 'https://example.com/nova',
                    ],
                ],
            ]))
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrorsIn('perfilMembro', ['localidade']);

        $resposta = $this->obterPerfilAposSubmissao($membro);
        $resposta->assertOk();

        $xpath = $this->obterXPath($resposta);

        self::assertSame(
            'Biografia introduzida',
            $xpath->evaluate('string(//*[@id="biografia-membro"])'),
        );

        self::assertSame(
            $localidade,
            $xpath->evaluate('string(//*[@id="localidade-membro"]/@value)'),
        );

        self::assertSame(
            '1995-10-25',
            $xpath->evaluate('string(//input[@name="data_nascimento"]/@value)'),
        );

        self::assertSame(
            ['Black Metal'],
            $this->obterPreferencias($xpath, 'generos'),
        );

        self::assertSame(
            ['Amorphis'],
            $this->obterPreferencias($xpath, 'bandas'),
        );

        self::assertSame(
            'Nova ligação',
            $xpath->evaluate('string(//input[@name="ligacoes[0][titulo]"]/@value)'),
        );

        self::assertSame(
            'https://example.com/nova',
            $xpath->evaluate('string(//input[@name="ligacoes[0][url]"]/@value)'),
        );

        $membro->refresh();

        self::assertSame('Biografia guardada', $membro->biografia);
        self::assertSame('Lisboa', $membro->localidade);
        self::assertSame('1990-05-15', $membro->data_nascimento?->toDateString());
        self::assertSame(['Doom Metal'], $membro->generos_preferidos);
        self::assertSame(['Katatonia'], $membro->bandas_preferidas);
    }

    #[Test]
    public function preserva_a_intencao_de_limpar_preferencias_apos_erro(): void
    {
        $membro = Utilizador::factory()->create();

        $membro->data_nascimento = '1990-05-15';
        $membro->generos_preferidos = ['Doom Metal'];
        $membro->bandas_preferidas = ['Katatonia'];
        $membro->saveOrFail();

        $membro->ligacoes()->create([
            'titulo' => 'Ligação guardada',
            'url' => 'https://example.com/guardada',
            'ordem' => 1,
        ]);

        $this->actingAs($membro, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.membro.atualizar'), $this->dadosValidos([
                'biografia' => '',
                'localidade' => str_repeat('A', 101),
                'data_nascimento' => '',
                'generos' => '',
                'bandas' => '',
                'ligacoes' => '',
            ]))
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrorsIn('perfilMembro', ['localidade']);

        $resposta = $this->obterPerfilAposSubmissao($membro);
        $resposta->assertOk();

        $xpath = $this->obterXPath($resposta);

        self::assertSame(
            '',
            $xpath->evaluate('string(//input[@name="data_nascimento"]/@value)'),
        );

        self::assertSame([], $this->obterPreferencias($xpath, 'generos'));
        self::assertSame([], $this->obterPreferencias($xpath, 'bandas'));

        self::assertSame(
            0.0,
            $xpath->evaluate(
                'count(//*[@data-lista-ligacoes]/*[@data-ligacao])',
            ),
        );

        $membro->refresh();

        self::assertSame('1990-05-15', $membro->data_nascimento?->toDateString());
        self::assertSame(['Doom Metal'], $membro->generos_preferidos);
        self::assertSame(['Katatonia'], $membro->bandas_preferidas);
        self::assertSame(1, $membro->ligacoes()->count());
    }

    #[Test]
    public function apresenta_conteudo_invalido_de_forma_segura(): void
    {
        $membro = Utilizador::factory()->create();

        $conteudo = '</textarea><script>alert("teste")</script>';

        $this->actingAs($membro, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.membro.atualizar'), $this->dadosValidos([
                'biografia' => $conteudo,
                'bandas' => ['<script>alert("banda")</script>'],
            ]))
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrorsIn('perfilMembro', [
                'biografia',
                'bandas.0',
            ]);

        $resposta = $this->obterPerfilAposSubmissao($membro);

        $resposta->assertOk()
            ->assertDontSee('<script>alert("teste")</script>', false)
            ->assertDontSee('<script>alert("banda")</script>', false);

        $xpath = $this->obterXPath($resposta);

        self::assertSame(
            $conteudo,
            $xpath->evaluate('string(//*[@id="biografia-membro"])'),
        );

        self::assertNull($membro->refresh()->biografia);
        self::assertNull($membro->bandas_preferidas);
    }

    #[Test]
    public function apresenta_o_formulario_apos_receber_estruturas_invalidas(): void
    {
        $membro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.membro.atualizar'), [
                'biografia' => ['texto'],
                'localidade' => ['localidade'],
                'data_nascimento' => ['1990-05-15'],
                'generos' => [['género']],
                'bandas' => [['banda']],
                'ligacoes' => [
                    [
                        'titulo' => ['titulo'],
                        'url' => ['url'],
                    ],
                ],
            ])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrorsIn('perfilMembro', [
                'biografia',
                'localidade',
                'data_nascimento',
                'generos.0',
                'bandas.0',
                'ligacoes.0.titulo',
                'ligacoes.0.url',
            ]);

        $this->obterPerfilAposSubmissao($membro)
            ->assertOk()
            ->assertSee('Verifica as informações introduzidas.');
    }

    #[Test]
    public function nao_apresenta_o_formulario_a_membro_nao_verificado(): void
    {
        $membro = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($membro, 'sessao')
            ->get(route('perfil.editar'))
            ->assertOk()
            ->assertDontSee('id="formulario-perfil-membro"', false);
    }

    /** @return list<string> */
    private function obterPreferencias(
        DOMXPath $xpath,
        string $campo,
    ): array {
        $elementos = $xpath->query(
            '//*[@data-lista-preferencias]//input[@name="'.$campo.'[]"]',
        );

        self::assertNotFalse($elementos);

        $valores = [];

        foreach ($elementos as $elemento) {
            $valores[] = (string) $elemento->attributes?->getNamedItem('value')?->nodeValue;
        }

        return $valores;
    }

    private function obterPerfilAposSubmissao(
        Utilizador $membro,
    ): TestResponse {
        $nomeCookie = config('session.cookie');

        self::assertIsString($nomeCookie);

        $identificadorSessao = session()->getId();

        return $this
            ->actingAs($membro->refresh(), 'sessao')
            ->withCookie($nomeCookie, $identificadorSessao)
            ->get(route('perfil.editar'));
    }

    private function obterXPath(TestResponse $resposta): DOMXPath
    {
        $html = $resposta->getContent();

        self::assertIsString($html);

        $documento = new DOMDocument;

        self::assertTrue(
            $documento->loadHTML(
                $html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            ),
        );

        return new DOMXPath($documento);
    }

    /**
     * @param  array<string, mixed>  $substituicoes
     * @return array<string, mixed>
     */
    private function dadosValidos(array $substituicoes = []): array
    {
        return [
            'biografia' => null,
            'localidade' => null,
            'data_nascimento' => null,
            'generos' => [],
            'bandas' => [],
            'ligacoes' => [],
            ...$substituicoes,
        ];
    }
}
