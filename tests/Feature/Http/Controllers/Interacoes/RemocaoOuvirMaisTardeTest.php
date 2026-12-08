<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RemocaoOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    /** @return array<string, array{string}> */
    public static function situacoesConteudo(): array
    {
        return [
            'musica sem origem' => ['musica_sem_origem'],
            'musica eliminada' => ['musica_eliminada'],
            'lancamento eliminado' => ['lancamento_eliminado'],
            'publicacao futura' => ['publicacao_futura'],
            'publicacao eliminada' => ['publicacao_eliminada'],
            'publicacao disponivel' => ['publicacao_disponivel'],
        ];
    }

    #[Test]
    #[DataProvider('situacoesConteudo')]
    public function permite_remover_conteudo_independentemente_da_origem(
        string $situacao,
    ): void {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $conteudo = match ($situacao) {
            'musica_sem_origem', 'musica_eliminada' => Musica::factory()->create(),

            'lancamento_eliminado' => Lancamento::factory()->create(),

            default => MetalThursday::factory()->create(),
        };

        $campo = match (true) {
            $conteudo instanceof Musica => 'musica_id',
            $conteudo instanceof Lancamento => 'lancamento_id',
            default => 'metal_thursday_id',
        };

        $identificador = $this->criarGuardado(
            $utilizador,
            $campo,
            $conteudo->id,
        );

        $outroGuardado = $this->criarGuardado(
            $outro,
            $campo,
            $conteudo->id,
        );

        if ($conteudo instanceof MetalThursday) {
            $this->travelTo(
                $situacao === 'publicacao_futura'
                    ? $conteudo->data->subDay()
                    : $conteudo->data->addDay(),
            );
        }

        if (str_ends_with($situacao, 'eliminada')
            || str_ends_with($situacao, 'eliminado')) {
            $conteudo->deleteOrFail();
        }

        $this->actingAs($utilizador, 'sessao');

        $resposta = $this->deleteJson(
            $this->endereco($identificador),
        )->assertNoContent();

        self::assertTrue(
            $resposta->headers->hasCacheControlDirective('private'),
        );

        self::assertTrue(
            $resposta->headers->hasCacheControlDirective('no-store'),
        );

        $this->assertDatabaseMissing(self::TABELA, [
            'id' => $identificador,
        ]);

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $outroGuardado,
            'utilizador_id' => $outro->id,
            $campo => $conteudo->id,
        ]);

        $this->assertDatabaseHas($conteudo->getTable(), [
            'id' => $conteudo->id,
        ]);

        $this->deleteJson($this->endereco($identificador))
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABELA, 1);
    }

    #[Test]
    public function nao_distingue_registos_inexistentes_de_registos_de_terceiros(): void
    {
        $proprietario = Utilizador::factory()->create();

        $administrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $musica = Musica::factory()->create();

        $guardado = $this->criarGuardado(
            $proprietario,
            'musica_id',
            $musica->id,
        );

        $this->actingAs($administrador, 'sessao');

        $this->deleteJson($this->endereco($guardado))
            ->assertNoContent();

        $this->deleteJson($this->endereco(PHP_INT_MAX))
            ->assertNoContent();

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $guardado,
            'utilizador_id' => $proprietario->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseCount(self::TABELA, 1);
    }

    #[Test]
    public function rejeita_visitante(): void
    {
        $this->deleteJson($this->endereco(1))
            ->assertUnauthorized();
    }

    #[Test]
    public function rejeita_utilizador_nao_verificado(): void
    {
        $utilizador = Utilizador::factory()
            ->naoVerificado()
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->deleteJson($this->endereco(1))
            ->assertForbidden();
    }

    #[Test]
    public function rejeita_utilizador_suspenso_e_preserva_registo(): void
    {
        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $utilizador = Utilizador::factory()
            ->suspensoPor($responsavel)
            ->create();

        $musica = Musica::factory()->create();

        $guardado = $this->criarGuardado(
            $utilizador,
            'musica_id',
            $musica->id,
        );

        $this->actingAs($utilizador, 'sessao')
            ->deleteJson($this->endereco($guardado))
            ->assertForbidden();

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $guardado,
            'utilizador_id' => $utilizador->id,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function identificadoresInvalidos(): array
    {
        return [
            'zero' => ['0'],
            'fora do intervalo' => ['99999999999999999999999999'],
            'alfanumerico' => ['abc'],
        ];
    }

    #[Test]
    #[DataProvider('identificadoresInvalidos')]
    public function rejeita_identificadores_invalidos(
        string $identificador,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->deleteJson('/ouvir-mais-tarde/'.$identificador)
            ->assertNotFound();
    }

    private function criarGuardado(
        Utilizador $utilizador,
        string $campo,
        int $identificador,
    ): int {
        return (int) DB::table(self::TABELA)->insertGetId([
            'utilizador_id' => $utilizador->id,
            $campo => $identificador,
        ]);
    }

    private function endereco(int $identificador): string
    {
        return route('ouvir-mais-tarde.remover', [
            'identificadorRegisto' => $identificador,
        ]);
    }
}
