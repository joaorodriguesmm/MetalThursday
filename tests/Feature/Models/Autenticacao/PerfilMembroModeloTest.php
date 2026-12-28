<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Autenticacao;

use App\Models\Autenticacao\Utilizador;
use App\Models\Musica\Artista;
use App\Models\Musica\Genero;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PerfilMembroModeloTest extends TestCase
{
    use RefreshDatabase;

    private const ATRIBUTOS_PROTEGIDOS = [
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
    public function possui_preferencias_privadas_por_predefinicao(): void
    {
        $utilizador = new Utilizador;

        self::assertNull($utilizador->biografia);
        self::assertNull($utilizador->localidade);
        self::assertNull($utilizador->membro_desde);
        self::assertNull($utilizador->data_nascimento);
        self::assertNull($utilizador->generos_preferidos);
        self::assertNull($utilizador->bandas_preferidas);
        self::assertFalse($utilizador->partilhar_data_nascimento);
        self::assertFalse($utilizador->partilhar_estatisticas_pessoais);
        self::assertFalse($utilizador->partilhar_musicas_favoritas);
    }

    #[Test]
    public function persiste_e_converte_informacoes_pessoais(): void
    {
        $utilizador = Utilizador::factory()->create();

        $utilizador->biografia = "Apresentação pessoal.\nPreferências musicais.";
        $utilizador->localidade = 'Mirandela';
        $utilizador->membro_desde = CarbonImmutable::parse('2020-01-15');
        $utilizador->data_nascimento = CarbonImmutable::parse('1990-05-15');
        $utilizador->partilhar_data_nascimento = true;
        $utilizador->partilhar_estatisticas_pessoais = true;
        $utilizador->partilhar_musicas_favoritas = true;
        $utilizador->save();

        $utilizador->refresh();

        self::assertSame("Apresentação pessoal.\nPreferências musicais.", $utilizador->biografia);
        self::assertSame('Mirandela', $utilizador->localidade);

        self::assertInstanceOf(CarbonImmutable::class, $utilizador->membro_desde);
        self::assertSame('2020-01-15', $utilizador->membro_desde->toDateString());

        self::assertInstanceOf(CarbonImmutable::class, $utilizador->data_nascimento);
        self::assertSame('1990-05-15', $utilizador->data_nascimento->toDateString());

        self::assertTrue($utilizador->partilhar_data_nascimento);
        self::assertTrue($utilizador->partilhar_estatisticas_pessoais);
        self::assertTrue($utilizador->partilhar_musicas_favoritas);
    }

    #[Test]
    public function protege_atributos_do_perfil_contra_atribuicao_em_massa(): void
    {
        $utilizador = new Utilizador;

        foreach (self::ATRIBUTOS_PROTEGIDOS as $atributo) {
            self::assertFalse($utilizador->isFillable($atributo));
        }
    }

    #[Test]
    public function preserva_a_ordem_e_isolamento_das_preferencias_musicais(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $utilizador->generos_preferidos = [
            'Thrash Metal',
            'Black Metal',
            'Doom Metal',
        ];

        $utilizador->bandas_preferidas = [
            'Testament',
            'Amorphis',
            'Katatonia',
        ];

        $utilizador->save();

        $outro->generos_preferidos = ['Heavy Metal'];
        $outro->bandas_preferidas = ['Iron Maiden'];
        $outro->save();

        $utilizador->refresh();
        $outro->refresh();

        self::assertSame(
            ['Thrash Metal', 'Black Metal', 'Doom Metal'],
            $utilizador->generos_preferidos,
        );

        self::assertSame(
            ['Testament', 'Amorphis', 'Katatonia'],
            $utilizador->bandas_preferidas,
        );

        self::assertSame(['Heavy Metal'], $outro->generos_preferidos);
        self::assertSame(['Iron Maiden'], $outro->bandas_preferidas);

        $utilizador->generos_preferidos = [];
        $utilizador->bandas_preferidas = [];
        $utilizador->save();

        self::assertSame([], $utilizador->refresh()->generos_preferidos);
        self::assertSame([], $utilizador->bandas_preferidas);

        self::assertSame(['Heavy Metal'], $outro->refresh()->generos_preferidos);
        self::assertSame(['Iron Maiden'], $outro->bandas_preferidas);
    }

    #[Test]
    public function alteracoes_no_catalogo_nao_modificam_os_gostos_pessoais(): void
    {
        $utilizador = Utilizador::factory()->create();

        $genero = Genero::factory()->comNome('Doom Metal')->create();
        $artista = Artista::factory()->comNome('Katatonia')->create();

        $utilizador->generos_preferidos = ['Doom Metal', 'Género independente'];
        $utilizador->bandas_preferidas = ['Katatonia', 'Banda independente'];
        $utilizador->save();

        $genero->delete();
        $artista->delete();

        $utilizador->refresh();

        self::assertSame(
            ['Doom Metal', 'Género independente'],
            $utilizador->generos_preferidos,
        );

        self::assertSame(
            ['Katatonia', 'Banda independente'],
            $utilizador->bandas_preferidas,
        );
    }

    #[Test]
    public function obtem_apenas_ligacoes_do_membro_por_ordem(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $segunda = $utilizador->ligacoes()->create([
            'titulo' => 'Discord',
            'url' => 'https://example.com/segunda',
            'ordem' => 2,
        ]);

        $primeira = $utilizador->ligacoes()->create([
            'titulo' => 'Spotify',
            'url' => 'https://example.com/primeira',
            'ordem' => 1,
        ]);

        $outro->ligacoes()->create([
            'titulo' => 'Outra ligação',
            'url' => 'https://example.com/outra',
            'ordem' => 1,
        ]);

        self::assertSame(
            [$primeira->id, $segunda->id],
            $utilizador->ligacoes()->get()->modelKeys(),
        );

        $this->assertDatabaseHas('ligacoes', [
            'id' => $primeira->id,
            'tipo_ligavel' => 'utilizador',
            'ligavel_id' => $utilizador->id,
        ]);

        self::assertTrue($primeira->ligavel->is($utilizador));
    }

    #[Test]
    public function oculta_informacoes_e_relacoes_na_serializacao_automatica(): void
    {
        $utilizador = Utilizador::factory()->create();

        $utilizador->biografia = 'Apresentação pessoal';
        $utilizador->localidade = 'Mirandela';
        $utilizador->membro_desde = CarbonImmutable::parse('2020-01-15');
        $utilizador->data_nascimento = CarbonImmutable::parse('1990-05-15');
        $utilizador->generos_preferidos = ['Doom Metal'];
        $utilizador->bandas_preferidas = ['Katatonia'];
        $utilizador->partilhar_data_nascimento = true;
        $utilizador->partilhar_estatisticas_pessoais = true;
        $utilizador->partilhar_musicas_favoritas = true;

        $utilizador->ligacoes()->create([
            'titulo' => 'Ligação pessoal',
            'url' => 'https://example.com/pessoal',
            'ordem' => 1,
        ]);

        $utilizador->load('ligacoes');

        $dados = $utilizador->toArray();

        foreach ([
            ...self::ATRIBUTOS_PROTEGIDOS,
            'ligacoes',
        ] as $atributo) {
            self::assertArrayNotHasKey($atributo, $dados);
        }

        self::assertArrayHasKey('id', $dados);
        self::assertArrayHasKey('nome', $dados);
    }
}
