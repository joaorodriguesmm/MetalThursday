<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class FormularioPreferenciasPrivacidadeTest extends TestCase
{
    use RefreshDatabase;

    private const CAMPOS = [
        'partilhar_data_nascimento',
        'partilhar_estatisticas_pessoais',
        'partilhar_musicas_favoritas',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_apresenta_preferencias_desativadas_por_predefinicao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->get(route('perfil.editar', [
                'separador' => 'privacidade',
            ]));

        $this->validarFormulario(
            $resposta,
            array_fill_keys(self::CAMPOS, false),
        );
    }

    public function test_apresenta_preferencias_guardadas(): void
    {
        $utilizador = Utilizador::factory()->create();

        $preferencias = [
            'partilhar_data_nascimento' => true,
            'partilhar_estatisticas_pessoais' => false,
            'partilhar_musicas_favoritas' => true,
        ];

        $utilizador->forceFill($preferencias)->saveOrFail();

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->get(route('perfil.editar', [
                'separador' => 'privacidade',
            ]));

        $this->validarFormulario($resposta, $preferencias);
    }

    public function test_nao_recupera_dados_de_outros_formularios(): void
    {
        $utilizador = Utilizador::factory()->create();

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->withSession([
                '_old_input' => array_fill_keys(self::CAMPOS, '1'),
            ])
            ->get(route('perfil.editar', [
                'separador' => 'privacidade',
            ]));

        $this->validarFormulario(
            $resposta,
            array_fill_keys(self::CAMPOS, false),
        );
    }

    public function test_nao_apresenta_privacidade_a_membro_nao_verificado(): void
    {
        $utilizador = Utilizador::factory()
            ->naoVerificado()
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('perfil.editar', [
                'separador' => 'privacidade',
            ]))
            ->assertOk()
            ->assertDontSeeHtml('id="separador-privacidade"')
            ->assertDontSeeHtml('id="painel-privacidade"')
            ->assertDontSeeHtml('id="formulario-preferencias-privacidade"');
    }

    /**
     * @param  array<string, bool>  $preferencias
     */
    private function validarFormulario(
        TestResponse $resposta,
        array $preferencias,
    ): void {
        $resposta->assertOk();

        $documento = new DOMDocument;

        self::assertTrue(
            @$documento->loadHTML((string) $resposta->getContent()),
        );

        $xpath = new DOMXPath($documento);

        $formulario = '//form[@id="formulario-preferencias-privacidade"]';

        $formularios = $xpath->query($formulario);

        self::assertNotFalse($formularios);
        self::assertSame(1, $formularios->length);

        $interruptores = $xpath->query(
            $formulario.'//input[@type="checkbox" and @role="switch"]',
        );

        self::assertNotFalse($interruptores);
        self::assertSame(3, $interruptores->length);

        foreach ($preferencias as $campo => $estado) {
            $seletor = $formulario.'//input[@type="checkbox" and @name="'.$campo.'"]';

            $campos = $xpath->query($seletor);

            self::assertNotFalse($campos);
            self::assertSame(1, $campos->length);

            $elemento = $campos->item(0);

            self::assertInstanceOf(\DOMElement::class, $elemento);

            self::assertSame(
                $estado,
                $elemento->hasAttribute('checked'),
            );

            $ocultos = $xpath->query(
                $formulario.'//input[@type="hidden" and @name="'.$campo.'" and @value="0"]',
            );

            self::assertNotFalse($ocultos);
            self::assertSame(1, $ocultos->length);

            $identificador = str_replace('_', '-', $campo);

            $etiquetas = $xpath->query(
                $formulario.'//label[@for="'.$identificador.'"]',
            );

            self::assertNotFalse($etiquetas);
            self::assertSame(1, $etiquetas->length);

            self::assertSame(
                $identificador.'-descricao',
                $elemento->getAttribute('aria-describedby'),
            );
        }
    }
}
