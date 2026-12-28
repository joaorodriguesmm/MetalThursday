<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class ControladorPerfilMembroEdicaoTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function atualiza_informacoes_do_membro_autenticado(): void
    {
        $membro = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->patch(route('perfil.membro.atualizar'), [
                'biografia' => 'Apresentação pessoal',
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
            ])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHas('sucesso', 'Informações pessoais atualizadas com sucesso.');

        $membro->refresh();
        $outro->refresh();

        $this->assertDatabaseHas('utilizadores', [
            'id' => $membro->id,
            'biografia' => 'Apresentação pessoal',
            'localidade' => 'Mirandela',
            'data_nascimento' => '1990-05-15',
        ]);

        self::assertSame(['Doom Metal', 'Género independente'], $membro->generos_preferidos);
        self::assertSame(['Katatonia', 'Banda independente'], $membro->bandas_preferidas);
        self::assertSame(1, $membro->ligacoes()->count());

        self::assertFalse($membro->partilhar_data_nascimento);
        self::assertFalse($membro->partilhar_estatisticas_pessoais);
        self::assertFalse($membro->partilhar_musicas_favoritas);

        self::assertNull($outro->biografia);
        self::assertNull($outro->localidade);
        self::assertNull($outro->data_nascimento);
        self::assertNull($outro->generos_preferidos);
        self::assertNull($outro->bandas_preferidas);
        self::assertSame(0, $outro->ligacoes()->count());
    }

    #[Test]
    public function permite_limpar_informacoes_atraves_do_formulario(): void
    {
        $membro = Utilizador::factory()->create();

        $membro->biografia = 'Biografia original';
        $membro->localidade = 'Localidade original';
        $membro->data_nascimento = '1990-05-15';
        $membro->generos_preferidos = ['Doom Metal'];
        $membro->bandas_preferidas = ['Katatonia'];
        $membro->saveOrFail();

        $membro->ligacoes()->create([
            'titulo' => 'Perfil musical',
            'url' => 'https://example.com/perfil',
            'ordem' => 1,
        ]);

        $this->actingAs($membro, 'sessao')
            ->patch(route('perfil.membro.atualizar'), [
                'biografia' => '',
                'localidade' => '',
                'data_nascimento' => '',
                'generos' => '',
                'bandas' => '',
                'ligacoes' => '',
            ])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasNoErrors();

        $membro->refresh();

        self::assertNull($membro->biografia);
        self::assertNull($membro->localidade);
        self::assertNull($membro->data_nascimento);
        self::assertSame([], $membro->generos_preferidos);
        self::assertSame([], $membro->bandas_preferidas);
        self::assertSame(0, $membro->ligacoes()->count());
    }

    #[Test]
    public function apresenta_erros_no_saco_do_perfil_de_membro(): void
    {
        $membro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.membro.atualizar'), $this->dadosValidos([
                'biografia' => str_repeat('a', 2001),
            ]))
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrorsIn('perfilMembro', ['biografia']);

        self::assertNull($membro->refresh()->biografia);
    }

    #[Test]
    public function rejeita_tentativa_de_alterar_outro_membro_ou_campos_protegidos(): void
    {
        $membro = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->patchJson(route('perfil.membro.atualizar'), $this->dadosValidos([
                'utilizador_id' => $outro->id,
                'membro_desde' => '2000-01-01',
                'partilhar_data_nascimento' => true,
                'partilhar_estatisticas_pessoais' => true,
                'partilhar_musicas_favoritas' => true,
                'email' => 'outro@example.com',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'utilizador_id',
                'membro_desde',
                'partilhar_data_nascimento',
                'partilhar_estatisticas_pessoais',
                'partilhar_musicas_favoritas',
                'email',
            ]);

        foreach ([$membro, $outro] as $utilizador) {
            $utilizador->refresh();

            self::assertNull($utilizador->biografia);
            self::assertNull($utilizador->membro_desde);
            self::assertFalse($utilizador->partilhar_data_nascimento);
            self::assertFalse($utilizador->partilhar_estatisticas_pessoais);
            self::assertFalse($utilizador->partilhar_musicas_favoritas);
        }
    }

    #[Test]
    public function rejeita_preferencias_que_nao_sejam_texto(): void
    {
        $membro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->patchJson(route('perfil.membro.atualizar'), $this->dadosValidos([
                'generos' => [true],
                'bandas' => [1.5],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['generos.0', 'bandas.0']);

        self::assertNull($membro->refresh()->biografia);
        self::assertNull($membro->generos_preferidos);
        self::assertNull($membro->bandas_preferidas);
    }

    #[Test]
    public function visitante_nao_pode_atualizar_perfil(): void
    {
        $this->patchJson(
            route('perfil.membro.atualizar'),
            $this->dadosValidos(),
        )->assertUnauthorized();
    }

    #[Test]
    public function membro_nao_verificado_nao_pode_atualizar_perfil(): void
    {
        $membro = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($membro, 'sessao')
            ->patchJson(route('perfil.membro.atualizar'), $this->dadosValidos())
            ->assertForbidden();

        self::assertNull($membro->refresh()->biografia);
    }

    #[Test]
    public function membro_suspenso_nao_pode_atualizar_perfil(): void
    {
        $responsavel = Utilizador::factory()->create();
        $membro = Utilizador::factory()->suspensoPor($responsavel)->create();

        $this->actingAs($membro, 'sessao')
            ->patchJson(route('perfil.membro.atualizar'), $this->dadosValidos())
            ->assertForbidden();

        self::assertNull($membro->refresh()->biografia);
    }

    #[Test]
    public function nao_sincroniza_preferencias_quando_a_gravacao_e_cancelada(): void
    {
        $membro = Utilizador::factory()->create();

        $membro->generos_preferidos = ['Doom Metal'];
        $membro->bandas_preferidas = ['Katatonia'];
        $membro->data_nascimento = '1990-05-15';
        $membro->saveOrFail();

        Utilizador::saving(
            static fn (Utilizador $utilizador): ?bool => $utilizador->biografia === 'Gravação cancelada' ? false : null,
        );

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($membro, 'sessao')
                ->patch(route('perfil.membro.atualizar'), $this->dadosValidos([
                    'biografia' => 'Gravação cancelada',
                    'data_nascimento' => '1995-10-25',
                    'generos' => ['Black Metal'],
                    'bandas' => ['Amorphis'],
                    'ligacoes' => [
                        [
                            'titulo' => 'Nova ligação',
                            'url' => 'https://example.com/nova',
                        ],
                    ],
                ]));

            self::fail('A gravação cancelada deveria interromper a operação.');
        } catch (RuntimeException $excecao) {
            self::assertSame(
                'Não foi possível guardar as informações pessoais.',
                $excecao->getMessage(),
            );
        }

        $membro->refresh();

        self::assertNull($membro->biografia);
        self::assertSame('1990-05-15', $membro->data_nascimento?->toDateString());
        self::assertSame(['Doom Metal'], $membro->generos_preferidos);
        self::assertSame(['Katatonia'], $membro->bandas_preferidas);
        self::assertSame(0, $membro->ligacoes()->count());
    }

    /**
     * @param  array<string, mixed>  $substituicoes
     * @return array<string, mixed>
     */
    private function dadosValidos(array $substituicoes = []): array
    {
        return [
            'biografia' => 'Apresentação pessoal',
            'localidade' => null,
            'data_nascimento' => null,
            'generos' => [],
            'bandas' => [],
            'ligacoes' => [],
            ...$substituicoes,
        ];
    }
}
