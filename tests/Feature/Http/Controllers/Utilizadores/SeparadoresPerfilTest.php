<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SeparadoresPerfilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    #[Test]
    #[DataProvider('separadores')]
    public function apresenta_o_separador_pretendido(
        array $parametros,
        string $esperado,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $resposta = $this
            ->actingAs($utilizador, 'sessao')
            ->get(route('perfil.editar', $parametros));

        $this->validarSeparador($resposta, $esperado);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function separadores(): array
    {
        return [
            'predefinido' => [[], 'perfil'],
            'perfil' => [['separador' => 'perfil'], 'perfil'],
            'informacoes pessoais' => [['separador' => 'informacoes-pessoais'], 'informacoes-pessoais'],
            'preferencias' => [['separador' => 'preferencias'], 'preferencias'],
            'privacidade' => [['separador' => 'privacidade'], 'privacidade'],
            'notificacoes' => [['separador' => 'notificacoes'], 'notificacoes'],
            'seguranca' => [['separador' => 'seguranca'], 'seguranca'],
            'inexistente' => [['separador' => 'inexistente'], 'perfil'],
            'valor invalido' => [['separador' => ['seguranca']], 'perfil'],
        ];
    }

    #[Test]
    #[DataProvider('separadoresAposGravacao')]
    public function preserva_o_separador_apos_guardar(
        string $separador,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $resposta = $this
            ->actingAs($utilizador, 'sessao')
            ->withSession(['separador_perfil' => $separador])
            ->get(route('perfil.editar'));

        $this->validarSeparador($resposta, $separador);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function separadoresAposGravacao(): array
    {
        return [
            'informacoes pessoais' => ['informacoes-pessoais'],
            'preferencias' => ['preferencias'],
            'privacidade' => ['privacidade'],
            'notificacoes' => ['notificacoes'],
            'seguranca' => ['seguranca'],
        ];
    }

    #[Test]
    #[DataProvider('sacosDeErros')]
    public function apresenta_o_separador_com_erros(
        string $saco,
        string $separador,
        string $rota,
        array $dados,
        string $campo,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $destino = route('perfil.editar');

        $this->actingAs($utilizador, 'sessao')
            ->from($destino)
            ->call($rota === 'perfil.palavra-passe.atualizar' ? 'PUT' : 'PATCH', route($rota), $dados)
            ->assertRedirect($destino)
            ->assertSessionHasErrorsIn($saco, [$campo]);

        $resposta = $this
            ->withCookie(
                config('session.cookie'),
                session()->getId(),
            )
            ->actingAs($utilizador->refresh(), 'sessao')
            ->get($destino);

        $this->validarSeparador($resposta, $separador);
    }

    /**
     * @return array<string, array{string, string, string, array<string, mixed>, string}>
     */
    public static function sacosDeErros(): array
    {
        return [
            'perfil' => [
                'perfil',
                'perfil',
                'perfil.atualizar',
                [],
                'nome',
            ],
            'perfil de membro' => [
                'perfilMembro',
                'informacoes-pessoais',
                'perfil.membro.atualizar',
                [],
                'biografia',
            ],
            'visualizacao' => [
                'preferenciasVisualizacao',
                'preferencias',
                'perfil.visualizacao.atualizar',
                [],
                'plataformas',
            ],
            'audicao' => [
                'preferenciasAudicao',
                'preferencias',
                'perfil.audicao.atualizar',
                [],
                'remover_guardados_ao_ouvir',
            ],
            'privacidade' => [
                'preferenciasPrivacidade',
                'privacidade',
                'perfil.privacidade.atualizar',
                [],
                'partilhar_data_nascimento',
            ],
            'notificacoes' => [
                'permissoesEmail',
                'notificacoes',
                'perfil.permissoes-email.atualizar',
                ['permissoes_email' => [0]],
                'permissoes_email.0',
            ],
            'palavra-passe' => [
                'palavraPasse',
                'seguranca',
                'perfil.palavra-passe.atualizar',
                [],
                'palavra_passe_atual',
            ],
        ];
    }

    #[Test]
    public function nao_apresenta_informacoes_pessoais_a_membro_nao_verificado(): void
    {
        $utilizador = Utilizador::factory()->naoVerificado()->create();

        $resposta = $this
            ->actingAs($utilizador, 'sessao')
            ->get(route('perfil.editar', [
                'separador' => 'informacoes-pessoais',
            ]));

        $resposta
            ->assertDontSee('id="separador-informacoes-pessoais"', false)
            ->assertDontSee('id="painel-informacoes-pessoais"', false);

        $this->validarSeparador($resposta, 'perfil');
    }

    private function validarSeparador(
        TestResponse $resposta,
        string $separador,
    ): void {
        $resposta->assertOk();

        $documento = new DOMDocument;

        self::assertTrue(
            @$documento->loadHTML((string) $resposta->getContent()),
        );

        $xpath = new DOMXPath($documento);

        $ativos = $xpath->query(
            '//*[@role="tab" and @aria-selected="true"]',
        );

        self::assertNotFalse($ativos);
        self::assertSame(1, $ativos->length);

        self::assertSame(
            'separador-'.$separador,
            $ativos->item(0)?->attributes?->getNamedItem('id')?->nodeValue,
        );

        $paineis = $xpath->query(
            '//*[@role="tabpanel" and contains(concat(" ", normalize-space(@class), " "), " active ")]',
        );

        self::assertNotFalse($paineis);
        self::assertSame(1, $paineis->length);

        self::assertSame(
            'painel-'.$separador,
            $paineis->item(0)?->attributes?->getNamedItem('id')?->nodeValue,
        );
    }
}
