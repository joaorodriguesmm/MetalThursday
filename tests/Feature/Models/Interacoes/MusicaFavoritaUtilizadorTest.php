<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\MusicaFavoritaEdicao;
use App\Models\Musica\Musica;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a persistência e a integridade dos favoritos pessoais.
 *
 * @since 2.0.0
 */
final class MusicaFavoritaUtilizadorTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'musicas_favoritas_utilizadores';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function associa_musica_ao_proprietario(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $favorita = new MusicaFavoritaUtilizador;
        $favorita->musica()->associate($musica);
        $utilizador->musicasFavoritasPessoais()->save($favorita);
        $favorita->refresh();

        self::assertSame($utilizador->id, $favorita->utilizador_id);
        self::assertSame($musica->id, $favorita->musica_id);
        self::assertTrue($favorita->utilizador?->is($utilizador));
        self::assertTrue($favorita->musica?->is($musica));
        self::assertSame(1, $musica->favoritosUtilizadores()->count());
        self::assertNotNull($favorita->created_at);
        self::assertNotNull($favorita->updated_at);
    }

    #[Test]
    public function permite_a_mesma_musica_a_utilizadores_distintos(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            MusicaFavoritaUtilizador::factory()
                ->for($utilizador, 'utilizador')
                ->for($musica, 'musica')
                ->create();
        }

        self::assertSame(2, $musica->favoritosUtilizadores()->count());
        self::assertSame(
            [$primeiro->id],
            $primeiro->musicasFavoritasPessoais()->pluck('utilizador_id')->all(),
        );
        self::assertSame(
            [$segundo->id],
            $segundo->musicasFavoritasPessoais()->pluck('utilizador_id')->all(),
        );

        $primeiro->musicasFavoritasPessoais()->delete();

        self::assertSame(0, $primeiro->musicasFavoritasPessoais()->count());
        self::assertSame(1, $segundo->musicasFavoritasPessoais()->count());
    }

    #[Test]
    public function permite_mais_de_tres_musicas_e_titulos_iguais(): void
    {
        $utilizador = Utilizador::factory()->create();

        $musicas = Musica::factory()->count(4)->create([
            'titulo' => 'Mesmo título',
        ]);

        foreach ($musicas as $musica) {
            MusicaFavoritaUtilizador::factory()
                ->for($utilizador, 'utilizador')
                ->for($musica, 'musica')
                ->create();
        }

        self::assertSame(4, $utilizador->musicasFavoritasPessoais()->count());
    }

    #[Test]
    public function rejeita_favorito_duplicado(): void
    {
        $favorita = MusicaFavoritaUtilizador::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionCode(23000);

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $favorita->utilizador_id,
            'musica_id' => $favorita->musica_id,
        ]);
    }

    /** @return array<string, array{string, int|null}> */
    public static function referenciasInvalidas(): array
    {
        return [
            'Utilizador inexistente' => ['utilizador_id', PHP_INT_MAX],
            'Música inexistente' => ['musica_id', PHP_INT_MAX],
            'Utilizador nulo' => ['utilizador_id', null],
            'Música nula' => ['musica_id', null],
        ];
    }

    #[Test]
    #[DataProvider('referenciasInvalidas')]
    public function rejeita_referencias_invalidas(
        string $campo,
        ?int $valor,
    ): void {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $dados = [
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ];
        $dados[$campo] = $valor;

        $this->expectException(QueryException::class);
        $this->expectExceptionCode(23000);

        DB::table(self::TABELA)->insert($dados);
    }

    #[Test]
    public function protege_identificadores_contra_atribuicao_em_massa(): void
    {
        $favorita = new MusicaFavoritaUtilizador;

        foreach (['id', 'utilizador_id', 'musica_id', 'created_at', 'updated_at'] as $campo) {
            self::assertFalse($favorita->isFillable($campo));
        }
    }

    #[Test]
    public function preserva_favorito_apos_eliminacao_logica(): void
    {
        $musica = Musica::factory()->create();

        $favorita = MusicaFavoritaUtilizador::factory()
            ->for($musica, 'musica')
            ->create();

        $musica->deleteOrFail();
        $favorita->refresh();

        self::assertSame($musica->id, $favorita->musica_id);
        self::assertNull($favorita->musica);

        $musica->restore();
        $favorita->refresh();

        self::assertTrue($favorita->musica?->is($musica));
    }

    #[Test]
    public function elimina_favoritos_apos_eliminacao_fisica_da_musica(): void
    {
        $musica = Musica::factory()->create();

        MusicaFavoritaUtilizador::factory()
            ->count(2)
            ->for($musica, 'musica')
            ->create();

        $outra = MusicaFavoritaUtilizador::factory()->create();

        $musica->forceDelete();

        $this->assertDatabaseMissing(self::TABELA, ['musica_id' => $musica->id]);
        $this->assertDatabaseHas(self::TABELA, ['id' => $outra->id]);
    }

    #[Test]
    public function elimina_apenas_favoritos_do_utilizador_eliminado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            MusicaFavoritaUtilizador::factory()
                ->for($utilizador, 'utilizador')
                ->for($musica, 'musica')
                ->create();
        }

        DB::table('utilizadores')->where('id', $primeiro->id)->delete();

        $this->assertDatabaseMissing(self::TABELA, ['utilizador_id' => $primeiro->id]);
        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $segundo->id,
            'musica_id' => $musica->id,
        ]);
        $this->assertDatabaseHas('musicas', ['id' => $musica->id]);
    }

    #[Test]
    public function adicionar_e_remover_favorito_nao_altera_top_tres(): void
    {
        $utilizador = Utilizador::factory()->create();

        $escolha = MusicaFavoritaEdicao::factory()
            ->for($utilizador, 'utilizador')
            ->create();

        $dadosOriginais = $escolha->refresh()->getAttributes();

        $favorita = MusicaFavoritaUtilizador::factory()
            ->for($utilizador, 'utilizador')
            ->create();

        self::assertSame($dadosOriginais, $escolha->fresh()?->getAttributes());
        self::assertSame(1, $utilizador->musicasFavoritasEdicao()->count());

        $favorita->deleteOrFail();

        self::assertSame($dadosOriginais, $escolha->fresh()?->getAttributes());
        self::assertSame(1, $utilizador->musicasFavoritasEdicao()->count());
    }
}
