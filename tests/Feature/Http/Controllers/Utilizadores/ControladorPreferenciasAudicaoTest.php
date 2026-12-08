<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ControladorPreferenciasAudicaoTest extends TestCase
{
    use RefreshDatabase;

    private const CAMPO = 'remover_guardados_ao_ouvir';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_perfil_apresenta_preferencia_ativa(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('perfil.editar'))
            ->assertOk()
            ->assertSee('Preferências de audição')
            ->assertSeeHtml('id="remover-guardados-ao-ouvir"')
            ->assertSeeHtml('name="remover_guardados_ao_ouvir"');

        self::assertTrue($utilizador->remover_guardados_ao_ouvir);
    }

    public function test_guarda_preferencia_e_preserva_restantes_dados(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $antes = $utilizador->refresh()->getRawOriginal();

        Notification::fake();

        $this->actingAs($utilizador, 'sessao')
            ->patch(route('perfil.audicao.atualizar'), [
                self::CAMPO => '0',
            ])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHas('sucesso');

        $utilizador->refresh();

        self::assertFalse($utilizador->remover_guardados_ao_ouvir);
        self::assertTrue($outro->refresh()->remover_guardados_ao_ouvir);

        $depois = $utilizador->getRawOriginal();

        unset(
            $antes[self::CAMPO],
            $antes['updated_at'],
            $depois[self::CAMPO],
            $depois['updated_at'],
        );

        self::assertSame($antes, $depois);

        $this->patch(route('perfil.audicao.atualizar'), [
            self::CAMPO => '1',
        ])->assertRedirect(route('perfil.editar'));

        self::assertTrue($utilizador->refresh()->remover_guardados_ao_ouvir);

        Notification::assertNothingSent();
    }

    public function test_preferencia_nao_remove_conteudos_existentes(): void
    {
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        app(ServicoOuvirMaisTarde::class)->definirEstado(
            $publicacao,
            $utilizador->id,
            true,
            'metal_thursday',
            $publicacao->id,
        );

        $antes = DB::table('conteudos_ouvir_mais_tarde')->sole();

        $this->actingAs($utilizador, 'sessao')
            ->patch(route('perfil.audicao.atualizar'), [
                self::CAMPO => '0',
            ])
            ->assertRedirect(route('perfil.editar'));

        $this->patch(route('perfil.audicao.atualizar'), [
            self::CAMPO => '1',
        ])->assertRedirect(route('perfil.editar'));

        self::assertEquals(
            $antes,
            DB::table('conteudos_ouvir_mais_tarde')->sole(),
        );
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function dadosInvalidos(): array
    {
        return [
            'ausente' => [[]],
            'nulo' => [[self::CAMPO => null]],
            'texto' => [[self::CAMPO => 'invalido']],
            'numero' => [[self::CAMPO => 2]],
            'lista' => [[self::CAMPO => [false]]],
        ];
    }

    #[DataProvider('dadosInvalidos')]
    public function test_rejeita_preferencias_invalidas(array $dados): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(route('perfil.audicao.atualizar'), $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(self::CAMPO);

        self::assertTrue($utilizador->refresh()->remover_guardados_ao_ouvir);
    }

    public function test_rejeita_identificador_de_outro_utilizador(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(route('perfil.audicao.atualizar'), [
                self::CAMPO => false,
                'utilizador_id' => $outro->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('utilizador_id');

        self::assertTrue($utilizador->refresh()->remover_guardados_ao_ouvir);
        self::assertTrue($outro->refresh()->remover_guardados_ao_ouvir);
    }

    public function test_rejeita_pedido_sem_sessao(): void
    {
        $this->patchJson(route('perfil.audicao.atualizar'), [
            self::CAMPO => false,
        ])->assertUnauthorized();
    }

    public function test_rejeita_utilizador_suspenso(): void
    {
        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $utilizador = Utilizador::factory()
            ->suspensoPor($responsavel)
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->patchJson(route('perfil.audicao.atualizar'), [
                self::CAMPO => false,
            ])
            ->assertForbidden();

        self::assertTrue($utilizador->refresh()->remover_guardados_ao_ouvir);
    }
}
