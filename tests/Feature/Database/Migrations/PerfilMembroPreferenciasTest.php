<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PerfilMembroPreferenciasTest extends TestCase
{
    use RefreshDatabase;

    private const CAMPOS_PERFIL = [
        'biografia',
        'localidade',
        'membro_desde',
        'data_nascimento',
        'generos_preferidos',
        'bandas_preferidas',
        'partilhar_data_nascimento',
        'partilhar_estatisticas_pessoais',
        'partilhar_musicas_favoritas',
    ];

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function possui_informacoes_pessoais_e_preferencias_privadas(): void
    {
        self::assertTrue(
            Schema::hasColumns('utilizadores', self::CAMPOS_PERFIL),
        );

        $utilizador = Utilizador::factory()->create();

        $this->validarValoresPredefinidos($utilizador->id);
    }

    #[Test]
    public function aplica_valores_predefinidos_na_propria_base_de_dados(): void
    {
        $atributos = Arr::except(
            Utilizador::factory()->make()->getAttributes(),
            self::CAMPOS_PERFIL,
        );

        $identificador = DB::table('utilizadores')
            ->insertGetId($atributos);

        $this->validarValoresPredefinidos((int) $identificador);
    }

    #[Test]
    public function nao_possui_tabelas_redundantes_de_preferencias(): void
    {
        self::assertFalse(Schema::hasTable('genero_utilizador'));
        self::assertFalse(Schema::hasTable('artista_utilizador'));
    }

    #[Test]
    public function persiste_preferencias_independentes_do_catalogo(): void
    {
        $utilizador = Utilizador::factory()->create();

        $totalGeneros = DB::table('generos')->count();
        $totalArtistas = DB::table('artistas')->count();

        $generos = ['Género experimental', 'Metal progressivo'];
        $bandas = ['Banda independente', 'Outra banda'];

        DB::table('utilizadores')
            ->where('id', $utilizador->id)
            ->update([
                'data_nascimento' => '1990-05-15',
                'generos_preferidos' => json_encode(
                    $generos,
                    JSON_THROW_ON_ERROR,
                ),
                'bandas_preferidas' => json_encode(
                    $bandas,
                    JSON_THROW_ON_ERROR,
                ),
            ]);

        $utilizador->refresh();

        self::assertSame($generos, $utilizador->generos_preferidos);
        self::assertSame($bandas, $utilizador->bandas_preferidas);
        self::assertSame('1990-05-15', $utilizador->data_nascimento?->toDateString());

        self::assertSame($totalGeneros, DB::table('generos')->count());
        self::assertSame($totalArtistas, DB::table('artistas')->count());
    }

    #[Test]
    #[DataProvider('colunasJson')]
    public function rejeita_json_invalido(
        string $coluna,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $utilizador->id)
            ->update([
                $coluna => 'JSON inválido',
            ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function colunasJson(): array
    {
        return [
            'generos' => ['generos_preferidos'],
            'bandas' => ['bandas_preferidas'],
        ];
    }

    private function validarValoresPredefinidos(
        int $identificador,
    ): void {
        $this->assertDatabaseHas('utilizadores', [
            'id' => $identificador,
            'biografia' => null,
            'localidade' => null,
            'membro_desde' => null,
            'data_nascimento' => null,
            'generos_preferidos' => null,
            'bandas_preferidas' => null,
            'partilhar_data_nascimento' => false,
            'partilhar_estatisticas_pessoais' => false,
            'partilhar_musicas_favoritas' => false,
        ]);
    }
}
