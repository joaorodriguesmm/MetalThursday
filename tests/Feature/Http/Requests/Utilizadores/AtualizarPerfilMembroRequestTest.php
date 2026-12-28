<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Requests\Utilizadores;

use App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AtualizarPerfilMembroRequestTest extends TestCase
{
    use RefreshDatabase;

    private const ENDERECO = '/testes/validar-perfil-membro';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Route::post(
            self::ENDERECO,
            static fn (AtualizarPerfilMembroRequest $pedido): JsonResponse => response()->json(
                $pedido->validated(),
            ),
        );
    }

    #[Test]
    public function aceita_informacoes_pessoais_completas(): void
    {
        $this->autenticarMembro();

        $dados = [
            'biografia' => "Apresentação pessoal.\nPreferências musicais.",
            'localidade' => 'Mirandela',
            'data_nascimento' => '1990-05-15',
            'generos' => ['Doom Metal', 'Género independente'],
            'bandas' => ['Katatonia', 'Banda independente'],
            'ligacoes' => [
                [
                    'titulo' => 'Perfil musical',
                    'url' => 'https://example.com/perfil',
                ],
            ],
        ];

        $this->postJson(self::ENDERECO, $dados)
            ->assertOk()
            ->assertExactJson($dados);
    }

    #[Test]
    public function normaliza_os_espacos_nas_preferencias_musicais(): void
    {
        $this->autenticarMembro();

        $this->postJson(self::ENDERECO, $this->dadosValidos([
            'generos' => ['  Doom   Metal  '],
            'bandas' => ['  Iron   Maiden  '],
        ]))
            ->assertOk()
            ->assertExactJson($this->dadosValidos([
                'generos' => ['Doom Metal'],
                'bandas' => ['Iron Maiden'],
            ]));
    }

    #[Test]
    public function aceita_perfil_sem_informacoes_opcionais(): void
    {
        $this->autenticarMembro();

        $this->postJson(self::ENDERECO, $this->dadosValidos())
            ->assertOk()
            ->assertExactJson($this->dadosValidos());

        $this->postJson(self::ENDERECO, $this->dadosValidos([
            'generos' => null,
            'bandas' => null,
            'ligacoes' => null,
        ]))->assertOk()
            ->assertExactJson($this->dadosValidos());
    }

    #[Test]
    public function rejeita_campos_obrigatorios_omitidos(): void
    {
        $this->autenticarMembro();

        foreach (array_keys($this->dadosValidos()) as $campo) {
            $dados = $this->dadosValidos();
            unset($dados[$campo]);

            $this->postJson(self::ENDERECO, $dados)
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$campo]);
        }
    }

    #[Test]
    public function rejeita_textos_invalidos_ou_demasiado_longos(): void
    {
        $this->autenticarMembro();

        foreach ([
            ['biografia', str_repeat('a', 2001)],
            ['biografia', '<script>alert(1)</script>'],
            ['biografia', "Texto\x01inválido"],
            ['biografia', ['texto']],
            ['localidade', str_repeat('a', 101)],
            ['localidade', '<b>Mirandela</b>'],
            ['localidade', "Mirandela\nPortugal"],
        ] as [$campo, $valor]) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                $campo => $valor,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors([$campo]);
        }
    }

    #[Test]
    public function rejeita_datas_de_nascimento_invalidas(): void
    {
        $this->autenticarMembro();

        foreach ([
            '15/05/1990',
            '2025-02-29',
            '0999-12-31',
            now()->addDay()->toDateString(),
            'data inválida',
            19900515,
            ['1990-05-15'],
        ] as $valor) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                'data_nascimento' => $valor,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors(['data_nascimento']);
        }
    }

    #[Test]
    public function aceita_datas_de_nascimento_nos_limites_permitidos(): void
    {
        $this->autenticarMembro();

        foreach ([
            '1000-01-01',
            now()->toDateString(),
            '2000-02-29',
        ] as $data) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                'data_nascimento' => $data,
            ]))->assertOk()
                ->assertJsonPath('data_nascimento', $data);
        }
    }

    #[Test]
    public function aceita_listas_nos_limites_definidos(): void
    {
        $this->autenticarMembro();

        $dados = $this->dadosValidos([
            'generos' => array_map(
                static fn (int $numero): string => 'Género '.$numero,
                range(1, 10),
            ),
            'bandas' => array_map(
                static fn (int $numero): string => 'Banda '.$numero,
                range(1, 20),
            ),
            'ligacoes' => array_map(
                static fn (int $numero): array => [
                    'titulo' => 'Ligação '.$numero,
                    'url' => 'https://example.com/'.$numero,
                ],
                range(1, 10),
            ),
        ]);

        $this->postJson(self::ENDERECO, $dados)
            ->assertOk()
            ->assertExactJson($dados);
    }

    #[Test]
    public function rejeita_listas_invalidas_ou_acima_dos_limites(): void
    {
        $this->autenticarMembro();

        foreach ([
            ['generos', 'inválido'],
            ['bandas', ['chave' => 'Banda']],
            ['generos', array_fill(0, 11, 'Género')],
            ['bandas', array_fill(0, 21, 'Banda')],
            ['ligacoes', array_fill(0, 11, [
                'titulo' => 'Ligação',
                'url' => 'https://example.com',
            ])],
        ] as [$campo, $valor]) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                $campo => $valor,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors([$campo]);
        }
    }

    #[Test]
    public function rejeita_preferencias_duplicadas(): void
    {
        $this->autenticarMembro();

        $this->postJson(self::ENDERECO, $this->dadosValidos([
            'generos' => ['Doom Metal', 'doom metal'],
            'bandas' => ['Iron Maiden', '  IRON   MAIDEN  '],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['generos.1', 'bandas.1']);
    }

    #[Test]
    public function rejeita_preferencias_com_valores_invalidos(): void
    {
        $this->autenticarMembro();

        foreach ([
            1,
            1.5,
            true,
            null,
            '',
            '   ',
            ['Banda'],
            str_repeat('a', 121),
            '<script>',
            "Nome\x01inválido",
        ] as $valor) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                'generos' => [$valor],
                'bandas' => [$valor],
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors([
                    'generos.0',
                    'bandas.0',
                ]);
        }
    }

    #[Test]
    public function rejeita_ligacoes_invalidas_ou_duplicadas(): void
    {
        $this->autenticarMembro();

        foreach ([
            'javascript:alert(1)',
            'file:///tmp/ficheiro',
            'https://utilizador:segredo@example.com',
            'endereco-invalido',
        ] as $url) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                'ligacoes' => [
                    ['titulo' => 'Ligação', 'url' => $url],
                ],
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors(['ligacoes.0.url']);
        }

        $this->postJson(self::ENDERECO, $this->dadosValidos([
            'ligacoes' => [
                ['titulo' => 'Primeira', 'url' => 'https://example.com'],
                ['titulo' => 'Segunda', 'url' => 'https://example.com'],
            ],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['ligacoes.1.url']);

        $this->postJson(self::ENDERECO, $this->dadosValidos([
            'ligacoes' => [
                [
                    'titulo' => 'Ligação',
                    'url' => 'https://example.com',
                    'utilizador_id' => 1,
                ],
            ],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['ligacoes.0']);
    }

    #[Test]
    public function rejeita_manipulacao_de_campos_protegidos(): void
    {
        $this->autenticarMembro();

        foreach ([
            'id',
            'utilizador_id',
            'nome',
            'email',
            'email_verified_at',
            'fotografia',
            'password',
            'palavra_passe',
            'papel',
            'membro_desde',
            'disponivel_para_nomeacao',
            'generos_preferidos',
            'bandas_preferidas',
            'artistas',
            'partilhar_data_nascimento',
            'partilhar_estatisticas_pessoais',
            'partilhar_musicas_favoritas',
        ] as $campo) {
            $this->postJson(self::ENDERECO, $this->dadosValidos([
                $campo => null,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors([$campo]);
        }
    }

    #[Test]
    public function nao_devolve_atributos_desconhecidos_como_validados(): void
    {
        $this->autenticarMembro();

        $this->postJson(self::ENDERECO, $this->dadosValidos([
            'suspenso_em' => null,
            'motivo_suspensao' => 'Alteração indevida',
            'preferencias_visualizacao_ligacoes' => [],
            'remember_token' => 'inválido',
        ]))->assertOk()
            ->assertExactJson($this->dadosValidos());
    }

    #[Test]
    public function rejeita_visitantes_e_membros_sem_acesso_autorizado(): void
    {
        $this->postJson(self::ENDERECO, $this->dadosValidos())
            ->assertForbidden();

        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($naoVerificado, 'sessao')
            ->postJson(self::ENDERECO, $this->dadosValidos())
            ->assertForbidden();

        $responsavel = Utilizador::factory()->create();
        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create();

        $this->actingAs($suspenso, 'sessao')
            ->postJson(self::ENDERECO, $this->dadosValidos())
            ->assertForbidden();
    }

    private function autenticarMembro(): void
    {
        $this->actingAs(Utilizador::factory()->create(), 'sessao');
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
