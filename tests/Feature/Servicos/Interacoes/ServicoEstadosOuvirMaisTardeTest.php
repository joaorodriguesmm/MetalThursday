<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoEstadosOuvirMaisTarde;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a consulta em lote dos estados pessoais de audição futura.
 *
 * @since 2.0.0
 */
final class ServicoEstadosOuvirMaisTardeTest extends TestCase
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

    #[Test]
    public function consulta_varios_conteudos_em_apenas_tres_consultas(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        $tipoMusica = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $tipoLancamento = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'lancamento']);

        $musica = Musica::factory()->create(['titulo' => 'Orion']);
        $lancamento = Lancamento::factory()->create();

        $identificadores = [];

        for ($ordem = 1; $ordem <= 20; $ordem++) {
            $seccao = SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipoMusica)
                ->paraMetalThursday($publicacao)
                ->naOrdem($ordem)
                ->create([
                    'musica_id' => $musica->id,
                    'titulo' => $musica->titulo,
                ]);

            $identificadores[] = $seccao->id;
        }

        $seccaoLancamento = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoLancamento)
            ->paraMetalThursday($publicacao)
            ->naOrdem(21)
            ->create([
                'lancamento_id' => $lancamento->id,
                'titulo' => $lancamento->titulo,
            ]);

        DB::table(self::TABELA)->insert([
            [
                'utilizador_id' => $utilizador->id,
                'metal_thursday_id' => $publicacao->id,
                'musica_id' => null,
                'lancamento_id' => null,
            ],
            [
                'utilizador_id' => $utilizador->id,
                'metal_thursday_id' => null,
                'musica_id' => $musica->id,
                'lancamento_id' => null,
            ],
            [
                'utilizador_id' => $outro->id,
                'metal_thursday_id' => null,
                'musica_id' => null,
                'lancamento_id' => $lancamento->id,
            ],
        ]);

        $servico = app(ServicoEstadosOuvirMaisTarde::class);

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $resultado = $servico->obter(
                [$publicacao->id],
                [...$identificadores, $seccaoLancamento->id],
                $utilizador->id,
            );

            $consultas = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertCount(3, $consultas);

        self::assertSame([
            'tipo_conteudo' => 'metal_thursday',
            'identificador_conteudo' => $publicacao->id,
            'guardado_para_ouvir_mais_tarde' => true,
        ], $resultado['metal-thursday'][$publicacao->id]);

        self::assertCount(21, $resultado['seccao-metal-thursday']);

        foreach ($identificadores as $identificador) {
            self::assertSame([
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => $musica->id,
                'guardado_para_ouvir_mais_tarde' => true,
            ], $resultado['seccao-metal-thursday'][$identificador]);
        }

        self::assertSame([
            'tipo_conteudo' => 'lancamento',
            'identificador_conteudo' => $lancamento->id,
            'guardado_para_ouvir_mais_tarde' => false,
        ], $resultado['seccao-metal-thursday'][$seccaoLancamento->id]);

        $resultadoOutro = $servico->obter(
            [$publicacao->id],
            [...$identificadores, $seccaoLancamento->id],
            $outro->id,
        );

        self::assertFalse(
            $resultadoOutro['metal-thursday'][$publicacao->id]['guardado_para_ouvir_mais_tarde'],
        );

        foreach ($identificadores as $identificador) {
            self::assertFalse(
                $resultadoOutro['seccao-metal-thursday'][$identificador]['guardado_para_ouvir_mais_tarde'],
            );
        }

        self::assertTrue(
            $resultadoOutro['seccao-metal-thursday'][$seccaoLancamento->id]['guardado_para_ouvir_mais_tarde'],
        );

        $this->assertDatabaseCount(self::TABELA, 3);
    }

    /** @return array<string, array{string}> */
    public static function indisponibilidades(): array
    {
        return [
            'publicacao futura' => ['futura'],
            'publicacao eliminada' => ['publicacao_eliminada'],
            'seccao eliminada' => ['seccao_eliminada'],
            'musica eliminada' => ['musica_eliminada'],
            'sem identidade' => ['legada'],
        ];
    }

    #[Test]
    #[DataProvider('indisponibilidades')]
    public function exclui_conteudos_indisponiveis(
        string $situacao,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $musica = Musica::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        $publicacao = $seccao->metalThursday;

        $this->travelTo($publicacao->data->addDay());

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ]);

        match ($situacao) {
            'futura' => $this->travelTo($publicacao->data->subDay()),
            'publicacao_eliminada' => $publicacao->deleteOrFail(),
            'seccao_eliminada' => $seccao->deleteOrFail(),
            'musica_eliminada' => $musica->deleteOrFail(),
            'legada' => DB::table('seccoes_metal_thursday')
                ->where('id', $seccao->id)
                ->update(['musica_id' => null]),
        };

        $resultado = app(ServicoEstadosOuvirMaisTarde::class)->obter(
            [$publicacao->id],
            [$seccao->id],
            $utilizador->id,
        );

        self::assertSame([], $resultado['seccao-metal-thursday']);

        if (in_array($situacao, ['futura', 'publicacao_eliminada'], true)) {
            self::assertSame([], $resultado['metal-thursday']);
        } else {
            self::assertTrue(
                $resultado['metal-thursday'][$publicacao->id]['guardado_para_ouvir_mais_tarde'],
            );
        }

        $this->assertDatabaseCount(self::TABELA, 2);
    }

    #[Test]
    public function exclui_seccoes_de_texto(): void
    {
        $utilizador = Utilizador::factory()->create();
        $seccao = SeccaoMetalThursday::factory()->create();

        $this->travelTo($seccao->metalThursday->data->addDay());

        $resultado = app(ServicoEstadosOuvirMaisTarde::class)->obter(
            [],
            [$seccao->id],
            $utilizador->id,
        );

        self::assertSame([
            'metal-thursday' => [],
            'seccao-metal-thursday' => [],
        ], $resultado);
    }

    #[Test]
    public function exclui_origens_inexistentes(): void
    {
        $utilizador = Utilizador::factory()->create();

        $resultado = app(ServicoEstadosOuvirMaisTarde::class)->obter(
            [PHP_INT_MAX],
            [PHP_INT_MAX],
            $utilizador->id,
        );

        self::assertSame([
            'metal-thursday' => [],
            'seccao-metal-thursday' => [],
        ], $resultado);
    }

    #[Test]
    public function nao_executa_consultas_quando_nao_existem_origens(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoEstadosOuvirMaisTarde::class);

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $resultado = $servico->obter([], [], $utilizador->id);

            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame([
            'metal-thursday' => [],
            'seccao-metal-thursday' => [],
        ], $resultado);
    }

    /** @return array<string, array{list<int>, list<int>, int}> */
    public static function identificadoresInvalidos(): array
    {
        return [
            'utilizador invalido' => [[], [], 0],
            'publicacao invalida' => [[0], [], 1],
            'seccao invalida' => [[], [-1], 1],
        ];
    }

    #[Test]
    #[DataProvider('identificadoresInvalidos')]
    public function rejeita_identificadores_invalidos(
        array $publicacoes,
        array $seccoes,
        int $utilizador,
    ): void {
        $this->expectException(LogicException::class);

        app(ServicoEstadosOuvirMaisTarde::class)->obter(
            $publicacoes,
            $seccoes,
            $utilizador,
        );
    }
}
