<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\MetalThursday;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use App\Servicos\MetalThursday\ServicoPersistenciaMusicaSecao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoPersistenciaMusicaSecaoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function cria_musica_nova_sem_fundir_homonimos(): void
    {
        $artista = Artista::factory()->create();

        $existente = Musica::factory()->create(['titulo' => 'Orion']);
        $existente->artistas()->attach($artista->id);

        $nova = app(ServicoPersistenciaMusicaSecao::class)
            ->obterMusica(new SeccaoMetalThursday, $artista->id, 'Orion');

        self::assertNotSame($existente->id, $nova->id);
        self::assertSame('Orion', $nova->titulo);
        self::assertSame(2, Musica::query()->where('titulo', 'Orion')->count());
        self::assertCount(0, $nova->artistas);
    }

    #[Test]
    public function reutiliza_musica_explicitamente_selecionada(): void
    {
        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);

        $obtida = app(ServicoPersistenciaMusicaSecao::class)
            ->obterMusica(
                new SeccaoMetalThursday,
                $artista->id,
                'Orion',
                $musica->id,
            );

        self::assertSame($musica->id, $obtida->id);
        self::assertSame(1, Musica::query()->count());
    }

    #[Test]
    public function permite_selecionar_musica_fora_do_limite_das_sugestoes(): void
    {
        $artista = Artista::factory()->create();

        $musicas = Musica::factory()
            ->count(21)
            ->create(['titulo' => 'Orion']);

        $artista->musicas()->attach($musicas->modelKeys());

        $ultima = $musicas->last();

        self::assertInstanceOf(Musica::class, $ultima);

        $obtida = app(ServicoPersistenciaMusicaSecao::class)
            ->obterMusica(
                new SeccaoMetalThursday,
                $artista->id,
                'Orion',
                $ultima->id,
            );

        self::assertSame($ultima->id, $obtida->id);
        self::assertSame(21, Musica::query()->count());
    }

    #[Test]
    public function preserva_identidade_historica_inclusivamente_apos_eliminacao_logica(): void
    {
        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => 'Orion',
            ]);

        $servico = app(ServicoPersistenciaMusicaSecao::class);

        self::assertSame(
            $musica->id,
            $servico->obterMusica($seccao, $artista->id, 'Orion')->id,
        );

        $musica->deleteOrFail();

        $obtida = $servico->obterMusica(
            $seccao,
            $artista->id,
            'Orion',
            $musica->id,
        );

        self::assertSame($musica->id, $obtida->id);
        self::assertTrue($obtida->trashed());
    }

    #[Test]
    public function alterar_titulo_ou_artista_nao_modifica_musica_original(): void
    {
        $artista = Artista::factory()->create();
        $outroArtista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => 'Orion',
            ]);

        $servico = app(ServicoPersistenciaMusicaSecao::class);

        $novoTitulo = $servico->obterMusica(
            $seccao,
            $artista->id,
            'Outro título',
        );

        $novoArtista = $servico->obterMusica(
            $seccao,
            $outroArtista->id,
            'Orion',
        );

        self::assertNotSame($musica->id, $novoTitulo->id);
        self::assertNotSame($musica->id, $novoArtista->id);
        self::assertNotSame($novoTitulo->id, $novoArtista->id);
        self::assertSame('Orion', $musica->refresh()->titulo);
        self::assertSame('Outro título', $novoTitulo->titulo);
        self::assertSame($musica->id, $seccao->refresh()->musica_id);
    }

    #[Test]
    public function rejeita_musica_de_outro_artista(): void
    {
        $artista = Artista::factory()->create();
        $outroArtista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($outroArtista->id);

        $this->expectException(InvalidArgumentException::class);

        app(ServicoPersistenciaMusicaSecao::class)
            ->obterMusica(
                new SeccaoMetalThursday,
                $artista->id,
                'Orion',
                $musica->id,
            );
    }

    #[Test]
    public function rejeita_musica_com_titulo_incompativel(): void
    {
        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);

        $this->expectException(InvalidArgumentException::class);

        app(ServicoPersistenciaMusicaSecao::class)
            ->obterMusica(
                new SeccaoMetalThursday,
                $artista->id,
                'Outro título',
                $musica->id,
            );
    }

    #[Test]
    public function rejeita_nova_associacao_a_musica_eliminada(): void
    {
        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($artista->id);
        $musica->deleteOrFail();

        $this->expectException(InvalidArgumentException::class);

        app(ServicoPersistenciaMusicaSecao::class)
            ->obterMusica(
                new SeccaoMetalThursday,
                $artista->id,
                'Orion',
                $musica->id,
            );
    }
}
