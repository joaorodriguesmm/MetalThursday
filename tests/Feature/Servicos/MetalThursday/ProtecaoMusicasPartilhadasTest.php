<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\MetalThursday\ServicoPersistenciaLancamentoSecao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ProtecaoMusicasPartilhadasTest extends TestCase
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

    /** @return array<string, array{string, bool}> */
    public static function referenciasMusicais(): array
    {
        return [
            'sem outras referencias' => ['nenhuma', false],
            'seccao ativa' => ['seccao', true],
            'seccao eliminada' => ['seccao_eliminada', true],
            'outro lancamento' => ['outro_lancamento', true],
            'mesmo lancamento' => ['mesmo_lancamento', true],
            'artista associado' => ['artista', true],
            'musica guardada' => ['guardada', true],
            'musica eliminada' => ['musica_eliminada', true],
        ];
    }

    #[Test]
    #[DataProvider('referenciasMusicais')]
    public function protege_identidade_ao_alterar_titulo(
        string $referencia,
        bool $deveCriarMusica,
    ): void {
        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'lancamento',
        ]);

        $lancamento = Lancamento::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $faixa = FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musica->id,
            'ordem' => 1,
        ]);

        $guardado = null;
        $outraFaixa = null;
        $seccao = null;

        if (in_array($referencia, ['seccao', 'seccao_eliminada'], true)) {
            $artista = Artista::factory()->create();

            $tipoMusica = TipoSeccao::factory()->comDetalhes()->create([
                'identificador' => 'musica',
            ]);

            $seccao = SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipoMusica)
                ->create([
                    'musica_id' => $musica->id,
                    'titulo' => 'Orion',
                ]);

            if ($referencia === 'seccao_eliminada') {
                $seccao->deleteOrFail();
            }
        }

        if (in_array($referencia, ['outro_lancamento', 'mesmo_lancamento'], true)) {
            $outroLancamento = $referencia === 'mesmo_lancamento'
                ? $lancamento
                : Lancamento::factory()->create();

            $outraFaixa = FaixaLancamento::factory()->create([
                'lancamento_id' => $outroLancamento->id,
                'musica_id' => $musica->id,
                'ordem' => 2,
            ]);
        }

        if ($referencia === 'artista') {
            $artista = Artista::factory()->create();
            $musica->artistas()->attach($artista->id);
        }

        if ($referencia === 'guardada') {
            $utilizador = Utilizador::factory()->create();

            $guardado = new ConteudoOuvirMaisTarde;
            $guardado->musica()->associate($musica);
            $utilizador->conteudosOuvirMaisTarde()->save($guardado);
        }

        if ($referencia === 'musica_eliminada') {
            $musica->deleteOrFail();
        }

        $faixas = [[
            'id' => $faixa->id,
            'musica_id' => $musica->id,
            'titulo' => 'Título revisto',
            'posicao' => '1',
        ]];

        if ($referencia === 'mesmo_lancamento' && $outraFaixa !== null) {
            $faixas[] = [
                'id' => $outraFaixa->id,
                'musica_id' => $musica->id,
                'titulo' => 'Orion',
                'posicao' => '2',
            ];
        }

        DB::transaction(
            fn (): Lancamento => app(ServicoPersistenciaLancamentoSecao::class)
                ->sincronizar([
                    'lancamento_id' => $lancamento->id,
                    'lancamento' => [
                        'titulo' => $lancamento->titulo,
                        'tipo' => null,
                        'ano_original' => null,
                        'faixas' => $faixas,
                    ],
                ], $tipo),
        );

        $faixa->refresh();

        self::assertSame('Título revisto', $faixa->musica->titulo);
        self::assertSame(1, $faixa->ordem);
        self::assertFalse($faixa->musica->trashed());

        if ($deveCriarMusica) {
            self::assertNotSame($musica->id, $faixa->musica_id);
            self::assertSame('Orion', $musica->refresh()->titulo);
            self::assertSame(2, Musica::withTrashed()->count());
        } else {
            self::assertSame($musica->id, $faixa->musica_id);
            self::assertSame('Título revisto', $musica->refresh()->titulo);
            self::assertSame(1, Musica::withTrashed()->count());
        }

        if ($outraFaixa !== null) {
            self::assertSame($musica->id, $outraFaixa->refresh()->musica_id);
            self::assertSame('Orion', $outraFaixa->musica->titulo);
        }

        if ($seccao !== null) {
            $this->assertDatabaseHas('seccoes_metal_thursday', [
                'id' => $seccao->id,
                'musica_id' => $musica->id,
                'titulo' => 'Orion',
            ]);
        }

        if ($referencia === 'artista') {
            self::assertCount(1, $musica->artistas()->get());
            self::assertCount(0, $faixa->musica->artistas()->get());
        }

        if ($guardado !== null) {
            $guardado->refresh();

            self::assertSame($musica->id, $guardado->musica_id);
            self::assertSame('Orion', $guardado->musica?->titulo);
            self::assertNotSame(
                $faixa->musica_id,
                $guardado->musica_id,
            );

            self::assertSame(
                1,
                ConteudoOuvirMaisTarde::query()->count(),
            );
        }

        if ($referencia === 'musica_eliminada') {
            self::assertTrue($musica->refresh()->trashed());
        }
    }

    /** @return array<string, array{bool}> */
    public static function referenciasParaAlteracaoPosicao(): array
    {
        return [
            'artista associado' => [false],
            'musica guardada' => [true],
        ];
    }

    #[Test]
    #[DataProvider('referenciasParaAlteracaoPosicao')]
    public function preserva_musica_partilhada_quando_apenas_muda_posicao(
        bool $guardada,
    ): void {
        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'lancamento',
        ]);

        $lancamento = Lancamento::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);
        if ($guardada) {
            $utilizador = Utilizador::factory()->create();

            $conteudo = new ConteudoOuvirMaisTarde;
            $conteudo->musica()->associate($musica);
            $utilizador->conteudosOuvirMaisTarde()->save($conteudo);
        } else {
            $artista = Artista::factory()->create();

            $musica->artistas()->attach($artista->id);
        }

        $faixa = FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musica->id,
            'posicao' => 'A1',
            'ordem' => 1,
        ]);

        DB::transaction(
            fn (): Lancamento => app(ServicoPersistenciaLancamentoSecao::class)
                ->sincronizar([
                    'lancamento_id' => $lancamento->id,
                    'lancamento' => [
                        'titulo' => $lancamento->titulo,
                        'tipo' => null,
                        'ano_original' => null,
                        'faixas' => [[
                            'id' => $faixa->id,
                            'musica_id' => $musica->id,
                            'titulo' => 'Orion',
                            'posicao' => 'B1',
                        ]],
                    ],
                ], $tipo),
        );

        $faixa->refresh();

        self::assertSame($musica->id, $faixa->musica_id);
        self::assertSame('B1', $faixa->posicao);
        self::assertSame('Orion', $musica->refresh()->titulo);
        self::assertSame(1, Musica::withTrashed()->count());
    }

    #[Test]
    public function rejeita_substituicao_forjada_do_identificador_musical(): void
    {
        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'lancamento',
        ]);

        $lancamento = Lancamento::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);
        $outraMusica = Musica::factory()->create(['titulo' => 'Outra música']);

        $faixa = FaixaLancamento::factory()->create([
            'lancamento_id' => $lancamento->id,
            'musica_id' => $musica->id,
            'ordem' => 1,
        ]);

        try {
            DB::transaction(
                fn (): Lancamento => app(ServicoPersistenciaLancamentoSecao::class)
                    ->sincronizar([
                        'lancamento_id' => $lancamento->id,
                        'lancamento' => [
                            'titulo' => $lancamento->titulo,
                            'tipo' => null,
                            'ano_original' => null,
                            'faixas' => [[
                                'id' => $faixa->id,
                                'musica_id' => $outraMusica->id,
                                'titulo' => 'Título adulterado',
                                'posicao' => '1',
                            ]],
                        ],
                    ], $tipo),
            );

            self::fail('A substituição deveria ter sido rejeitada.');
        } catch (InvalidArgumentException $erro) {
            self::assertSame(
                'A música associada a uma faixa existente não pode ser substituída por identificador.',
                $erro->getMessage(),
            );
        }

        self::assertSame($musica->id, $faixa->refresh()->musica_id);
        self::assertSame('Orion', $musica->refresh()->titulo);
        self::assertSame('Outra música', $outraMusica->refresh()->titulo);
        self::assertSame(2, Musica::withTrashed()->count());
    }
}
