<?php

declare(strict_types=1);

namespace Tests\Feature\View\Components\MetalThursday;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use App\View\Components\MetalThursday\ItemSeccaoFormulario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ItemSeccaoFormularioMusicaTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function recupera_identidade_musical_persistida(): void
    {
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $artista = Artista::factory()->create();

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipo)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => 'Orion',
            ]);

        $componente = $this->criarComponente($seccao);

        self::assertSame(
            (string) $musica->id,
            $componente->musicaFormulario,
        );

        self::assertFalse(
            $componente->criarMusicaNovaFormulario,
        );
    }

    #[Test]
    public function recupera_selecao_musical_de_rascunho(): void
    {
        $componente = $this->criarComponente([
            'musica_id' => 77,
            'criar_musica_nova' => false,
        ]);

        self::assertSame('77', $componente->musicaFormulario);
        self::assertFalse($componente->criarMusicaNovaFormulario);
    }

    #[Test]
    public function recupera_intencao_explicita_de_rascunho(): void
    {
        foreach ([true, 1, '1'] as $valor) {
            $componente = $this->criarComponente([
                'musica_id' => null,
                'criar_musica_nova' => $valor,
            ]);

            self::assertSame('', $componente->musicaFormulario);
            self::assertTrue($componente->criarMusicaNovaFormulario);
        }
    }

    #[Test]
    public function dados_submetidos_prevalecem_sobre_identidade_anterior(): void
    {
        $pedido = Request::create('/');

        $sessao = $this->app['session.store'];

        $pedido->setLaravelSession($sessao);

        $sessao->flashInput([
            'seccoes' => [
                [
                    'musica_id' => null,
                    'criar_musica_nova' => '1',
                ],
            ],
        ]);

        $componente = $this->criarComponente([
            'musica_id' => 77,
            'criar_musica_nova' => false,
        ], $pedido);

        self::assertSame('', $componente->musicaFormulario);
        self::assertTrue($componente->criarMusicaNovaFormulario);

        $sessao->flashInput([
            'seccoes' => [
                [
                    'musica_id' => '88',
                    'criar_musica_nova' => '0',
                ],
            ],
        ]);

        $componente = $this->criarComponente([
            'musica_id' => null,
            'criar_musica_nova' => true,
        ], $pedido);

        self::assertSame('88', $componente->musicaFormulario);
        self::assertFalse($componente->criarMusicaNovaFormulario);
    }

    #[Test]
    public function modelo_de_nova_seccao_nao_inventa_identidade(): void
    {
        $componente = $this->criarComponente(
            null,
            null,
            '__INDICE_SECCAO__',
        );

        self::assertSame('', $componente->musicaFormulario);
        self::assertFalse($componente->criarMusicaNovaFormulario);

        self::assertSame(
            'seccoes.__INDICE_SECCAO__.musica_id',
            $componente->chavesErro['musica'],
        );

        self::assertSame(
            'seccoes.__INDICE_SECCAO__.criar_musica_nova',
            $componente->chavesErro['criarMusicaNova'],
        );
    }

    /**
     * @param  SeccaoMetalThursday|array<string, mixed>|null  $seccao
     */
    private function criarComponente(
        SeccaoMetalThursday|array|null $seccao,
        ?Request $pedido = null,
        int|string $indice = 0,
    ): ItemSeccaoFormulario {
        return new ItemSeccaoFormulario(
            $pedido ?? Request::create('/'),
            $indice,
            TipoSeccao::query()->get(),
            Artista::query()->get(),
            $seccao,
        );
    }
}
