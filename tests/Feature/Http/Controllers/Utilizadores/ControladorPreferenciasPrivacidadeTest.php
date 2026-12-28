<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ControladorPreferenciasPrivacidadeTest extends TestCase
{
    use RefreshDatabase;

    private const CAMPOS = [
        'partilhar_data_nascimento',
        'partilhar_estatisticas_pessoais',
        'partilhar_musicas_favoritas',
    ];

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    /** @return array<string, bool> */
    private static function preferencias(bool $estado): array
    {
        return array_fill_keys(self::CAMPOS, $estado);
    }

    public function test_preferencias_sao_privadas_por_predefinicao(): void
    {
        $utilizador = Utilizador::factory()->create()->refresh();

        foreach (self::CAMPOS as $campo) {
            self::assertFalse($utilizador->{$campo});
        }
    }

    public function test_guarda_preferencias_sem_alterar_restantes_dados(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $antes = $utilizador->refresh()->getRawOriginal();
        $antesOutro = $outro->refresh()->getRawOriginal();

        Notification::fake();

        $this->actingAs($utilizador, 'sessao')
            ->patch(route('perfil.privacidade.atualizar'), [
                'partilhar_data_nascimento' => '1',
                'partilhar_estatisticas_pessoais' => '0',
                'partilhar_musicas_favoritas' => '1',
            ])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHas('sucesso')
            ->assertSessionHas('separador_perfil', 'privacidade');

        $utilizador->refresh();

        self::assertTrue($utilizador->partilhar_data_nascimento);
        self::assertFalse($utilizador->partilhar_estatisticas_pessoais);
        self::assertTrue($utilizador->partilhar_musicas_favoritas);

        $excluir = array_fill_keys(
            [...self::CAMPOS, 'updated_at'],
            true,
        );

        self::assertSame(
            array_diff_key($antes, $excluir),
            array_diff_key($utilizador->getRawOriginal(), $excluir),
        );

        self::assertSame(
            $antesOutro,
            $outro->refresh()->getRawOriginal(),
        );

        Notification::assertNothingSent();
    }

    public function test_permite_ativar_e_desativar_todas_as_preferencias(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        foreach ([true, false] as $estado) {
            $this->patch(
                route('perfil.privacidade.atualizar'),
                self::preferencias($estado),
            )->assertRedirect(route('perfil.editar'));

            $utilizador->refresh();

            foreach (self::CAMPOS as $campo) {
                self::assertSame($estado, $utilizador->{$campo});
            }
        }
    }

    /**
     * @return iterable<string, array{string, mixed, bool}>
     */
    public static function dadosInvalidos(): iterable
    {
        foreach (self::CAMPOS as $campo) {
            yield $campo.' ausente' => [$campo, null, true];

            foreach ([
                'nulo' => null,
                'vazio' => '',
                'texto' => 'invalido',
                'texto booleano' => 'true',
                'numero' => 2,
                'decimal' => 1.5,
                'lista' => [true],
            ] as $nome => $valor) {
                yield $campo.' '.$nome => [$campo, $valor, false];
            }
        }
    }

    #[DataProvider('dadosInvalidos')]
    public function test_rejeita_preferencias_invalidas(
        string $campo,
        mixed $valor,
        bool $omitir,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $dados = self::preferencias(true);

        if ($omitir) {
            unset($dados[$campo]);
        } else {
            $dados[$campo] = $valor;
        }

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(route('perfil.privacidade.atualizar'), $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($campo);

        $utilizador->refresh();

        foreach (self::CAMPOS as $preferencia) {
            self::assertFalse($utilizador->{$preferencia});
        }
    }

    public function test_rejeita_identificador_de_outro_membro(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(route('perfil.privacidade.atualizar'), [
                ...self::preferencias(true),
                'utilizador_id' => $outro->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('utilizador_id');

        $utilizador->refresh();
        $outro->refresh();

        foreach (self::CAMPOS as $campo) {
            self::assertFalse($utilizador->{$campo});
            self::assertFalse($outro->{$campo});
        }
    }

    public function test_rejeita_alteracoes_a_campos_protegidos(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(route('perfil.privacidade.atualizar'), [
                ...self::preferencias(true),
                'nome' => 'Nome indevido',
                'data_nascimento' => '1990-01-01',
                'remover_guardados_ao_ouvir' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'nome',
                'data_nascimento',
                'remover_guardados_ao_ouvir',
            ]);

        $utilizador->refresh();

        foreach (self::CAMPOS as $campo) {
            self::assertFalse($utilizador->{$campo});
        }

        self::assertTrue($utilizador->remover_guardados_ao_ouvir);
    }

    public function test_rejeita_visitante(): void
    {
        $this->patchJson(
            route('perfil.privacidade.atualizar'),
            self::preferencias(true),
        )->assertUnauthorized();
    }

    public function test_rejeita_membro_nao_verificado(): void
    {
        $utilizador = Utilizador::factory()
            ->naoVerificado()
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(
                route('perfil.privacidade.atualizar'),
                self::preferencias(true),
            )
            ->assertForbidden();

        $utilizador->refresh();

        foreach (self::CAMPOS as $campo) {
            self::assertFalse($utilizador->{$campo});
        }
    }

    public function test_rejeita_membro_suspenso(): void
    {
        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $utilizador = Utilizador::factory()
            ->suspensoPor($responsavel)
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(
                route('perfil.privacidade.atualizar'),
                self::preferencias(true),
            )
            ->assertForbidden();

        $utilizador->refresh();

        foreach (self::CAMPOS as $campo) {
            self::assertFalse($utilizador->{$campo});
        }
    }

    public function test_utiliza_saco_de_erros_proprio(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.privacidade.atualizar'), [])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrorsIn(
                'preferenciasPrivacidade',
                self::CAMPOS,
            );
    }
}
