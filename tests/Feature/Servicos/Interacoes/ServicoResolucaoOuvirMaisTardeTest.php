<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoResolucaoOuvirMaisTarde;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Valida a resolução segura das identidades guardáveis.
 *
 * @since 2.0.0
 */
final class ServicoResolucaoOuvirMaisTardeTest extends TestCase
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

    /** @return array<string, array{string}> */
    public static function tiposMusicais(): array
    {
        return [
            'Lançamento' => ['lancamento'],
            'Música' => ['musica'],
        ];
    }

    #[Test]
    public function resolve_metal_thursday_publicada(): void
    {
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        $resultado = $this->resolver($publicacao);

        self::assertInstanceOf(MetalThursday::class, $resultado);
        self::assertTrue($resultado->is($publicacao));
    }

    #[Test]
    #[DataProvider('tiposMusicais')]
    public function resolve_conteudo_do_catalogo(
        string $tipo,
    ): void {
        [$seccao, $conteudo] = $this->criarSeccaoMusical($tipo);

        $resultado = $this->resolver($seccao);

        self::assertTrue($resultado->is($conteudo));

        self::assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
        self::assertDatabaseCount('audicoes', 0);
        self::assertDatabaseCount('avaliacoes', 0);
    }

    #[Test]
    public function resolve_mesma_musica_em_seccoes_distintas(): void
    {
        [$primeira, $musica] = $this->criarSeccaoMusical('musica');

        $segunda = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($primeira->tipoSeccao)
            ->paraMetalThursday($primeira->metalThursday)
            ->naOrdem(2)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        self::assertNotSame($primeira->id, $segunda->id);

        self::assertTrue(
            $this->resolver($primeira)->is($this->resolver($segunda)),
        );
    }

    #[Test]
    public function rejeita_metal_thursday_futura(): void
    {
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->subDay());

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($publicacao);
    }

    #[Test]
    public function rejeita_seccao_de_publicacao_futura(): void
    {
        [$seccao] = $this->criarSeccaoMusical('musica');

        $this->travelTo($seccao->metalThursday->data->subDay());

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($seccao);
    }

    #[Test]
    public function rejeita_publicacao_eliminada(): void
    {
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        $publicacao->deleteOrFail();

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($publicacao);
    }

    #[Test]
    public function rejeita_seccao_eliminada(): void
    {
        [$seccao] = $this->criarSeccaoMusical('musica');

        $seccao->deleteOrFail();

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($seccao);
    }

    #[Test]
    public function rejeita_seccao_de_publicacao_eliminada(): void
    {
        [$seccao] = $this->criarSeccaoMusical('musica');

        $seccao->metalThursday->deleteOrFail();

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($seccao);
    }

    #[Test]
    public function rejeita_seccao_de_texto(): void
    {
        $seccao = SeccaoMetalThursday::factory()->create();

        $this->travelTo($seccao->metalThursday->data->addDay());

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($seccao);
    }

    #[Test]
    #[DataProvider('tiposMusicais')]
    public function rejeita_seccao_sem_identidade_no_catalogo(
        string $tipo,
    ): void {
        [$seccao] = $this->criarSeccaoMusical($tipo);

        DB::table('seccoes_metal_thursday')
            ->where('id', $seccao->id)
            ->update([$tipo.'_id' => null]);

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($seccao);
    }

    #[Test]
    #[DataProvider('tiposMusicais')]
    public function rejeita_conteudo_eliminado_logicamente(
        string $tipo,
    ): void {
        [$seccao, $conteudo] = $this->criarSeccaoMusical($tipo);

        $conteudo->deleteOrFail();

        $this->expectException(NotFoundHttpException::class);

        $this->resolver($seccao);
    }

    #[Test]
    public function resolve_associacao_atual_em_vez_da_instancia_antiga(): void
    {
        [$seccao, $musica] = $this->criarSeccaoMusical('musica');

        $novaMusica = Musica::factory()->create();

        DB::table('seccoes_metal_thursday')
            ->where('id', $seccao->id)
            ->update(['musica_id' => $novaMusica->id]);

        self::assertSame($musica->id, $seccao->musica_id);

        self::assertTrue(
            $this->resolver($seccao)->is($novaMusica),
        );
    }

    #[Test]
    public function rejeita_origem_nao_persistida(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->resolver(new MetalThursday);
    }

    /**
     * @return array{SeccaoMetalThursday, Lancamento|Musica}
     */
    private function criarSeccaoMusical(string $tipo): array
    {
        $tipoSeccao = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => $tipo]);

        $conteudo = match ($tipo) {
            'lancamento' => Lancamento::factory()->create(),
            'musica' => Musica::factory()->create(),
        };

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoSeccao)
            ->create([
                $tipo.'_id' => $conteudo->id,
                'titulo' => $conteudo->titulo,
            ]);

        $this->travelTo($seccao->metalThursday->data->addDay());

        return [$seccao, $conteudo];
    }

    private function resolver(
        MetalThursday|SeccaoMetalThursday $origem,
    ): MetalThursday|Lancamento|Musica {
        return DB::transaction(
            fn (): MetalThursday|Lancamento|Musica => app(ServicoResolucaoOuvirMaisTarde::class)
                ->resolverComBloqueio($origem),
        );
    }
}
