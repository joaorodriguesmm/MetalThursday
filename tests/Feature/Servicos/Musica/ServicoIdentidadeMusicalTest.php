<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Musica;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Musica\ServicoIdentidadeMusical;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoIdentidadeMusicalTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function encontra_musicas_pelas_quatro_origens_sem_duplicados(): void
    {
        $artista = Artista::factory()->create();

        $direta = Musica::factory()->create(['titulo' => 'Orion']);
        $porLancamento = Musica::factory()->create(['titulo' => 'Orion']);
        $porSeccao = Musica::factory()->create(['titulo' => 'Orion']);
        $porTracklist = Musica::factory()->create(['titulo' => 'Orion']);

        $direta->artistas()->attach($artista->id);
        $porSeccao->artistas()->attach($artista->id);

        $lancamento = Lancamento::factory()->create();
        $lancamento->artistas()->attach($artista->id);

        FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $porLancamento->id,
        ]);

        $tipoMusica = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipoMusica)
            ->create([
                'musica_id' => $porSeccao->id,
                'titulo' => 'Orion',
            ]);

        $outroLancamento = Lancamento::factory()->create();

        FaixaLancamento::factory()->create([
            'lancamento_id' => $outroLancamento->id,
            'musica_id' => $porTracklist->id,
        ]);

        $tipoLancamento = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'lancamento',
        ]);

        SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipoLancamento)
            ->create([
                'lancamento_id' => $outroLancamento->id,
            ]);

        $obtidas = app(ServicoIdentidadeMusical::class)
            ->obterCandidatas($artista->id, 'Orion')
            ->modelKeys();

        self::assertSame([
            $direta->id,
            $porLancamento->id,
            $porSeccao->id,
            $porTracklist->id,
        ], $obtidas);
    }

    #[Test]
    public function exclui_musicas_eliminadas_e_de_outros_artistas(): void
    {
        $artista = Artista::factory()->create();
        $outroArtista = Artista::factory()->create();

        $eliminada = Musica::factory()->create(['titulo' => 'Orion']);
        $alheia = Musica::factory()->create(['titulo' => 'Orion']);

        $eliminada->artistas()->attach($artista->id);
        $alheia->artistas()->attach($outroArtista->id);

        $eliminada->deleteOrFail();

        self::assertCount(0, app(ServicoIdentidadeMusical::class)
            ->obterCandidatas($artista->id, 'Orion'));
    }

    #[Test]
    public function exclui_seccoes_ainda_nao_publicadas(): void
    {
        $artista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes($artista)
            ->doTipo($tipo)
            ->create(['musica_id' => $musica->id]);

        $servico = app(ServicoIdentidadeMusical::class);

        self::assertSame(
            [$musica->id],
            $servico->obterCandidatas($artista->id, 'Orion')->modelKeys(),
        );

        $this->travelTo($seccao->metalThursday->data->subDay());

        self::assertCount(
            0,
            $servico->obterCandidatas($artista->id, 'Orion'),
        );

        $this->travelBack();
    }

    #[Test]
    public function limita_resultados_sem_fundir_musicas_homonimas(): void
    {
        $artista = Artista::factory()->create();

        $musicas = Musica::factory()
            ->count(21)
            ->create(['titulo' => 'Orion']);

        $artista->musicas()->attach($musicas->modelKeys());

        $servico = app(ServicoIdentidadeMusical::class);

        self::assertCount(20, $servico->obterCandidatas(
            $artista->id,
            'Orion',
        ));

        self::assertCount(0, $servico->obterCandidatas($artista->id, ''));
        self::assertCount(0, $servico->obterCandidatas(0, 'Orion'));
        self::assertCount(0, $servico->obterCandidatas($artista->id, str_repeat('a', 256)));

        self::assertSame(21, Musica::query()->where('titulo', 'Orion')->count());
    }

    #[Test]
    public function nao_atribui_faixas_importadas_ao_artista_do_lancamento(): void
    {
        $principal = Artista::factory()->create();
        $convidado = Artista::factory()->create();
        $lancamento = Lancamento::factory()->create(['discogs_release_id' => 123]);
        $lancamento->artistas()->attach($principal->id);

        $musica = Musica::factory()->create(['titulo' => 'Orion']);
        $musica->artistas()->attach($convidado->id);
        $semCredito = Musica::factory()->create(['titulo' => 'Orion']);

        foreach ([$musica, $semCredito] as $indice => $registo) {
            FaixaLancamento::factory()->create([
                'lancamento_id' => $lancamento->id,
                'musica_id' => $registo->id,
                'ordem' => $indice + 1,
            ]);
        }

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'lancamento',
        ]);
        SeccaoMetalThursday::factory()
            ->comDetalhes($principal)
            ->doTipo($tipo)
            ->create(['lancamento_id' => $lancamento->id]);

        $servico = app(ServicoIdentidadeMusical::class);

        self::assertCount(0, $servico->obterCandidatas($principal->id, 'Orion'));
        self::assertSame(
            [$musica->id],
            $servico->obterCandidatas($convidado->id, 'Orion')->modelKeys(),
        );
    }
}
