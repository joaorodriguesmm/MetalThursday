<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoApresentacaoReacoesConteudos;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoApresentacaoReacoesConteudosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function agrega_reacoes_sem_consultas_individuais_ou_carregar_nomes(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        $seccaoVazia = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->naOrdem(2)
            ->create();

        $metalThursday->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Metal,
        ]);

        $metalThursday->reacoes()->create([
            'utilizador_id' => $outro->id,
            'tipo_reacao' => TipoReacao::NaoGosto,
        ]);

        $seccao->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Adoro,
        ]);

        $consultas = [];

        DB::listen(static function (QueryExecuted $consulta) use (&$consultas): void {
            $consultas[] = mb_strtolower($consulta->sql);
        });

        $servico = app(ServicoApresentacaoReacoesConteudos::class);

        $dados = $servico->obter(
            [$metalThursday->id],
            [$seccao->id, $seccaoVazia->id],
            $utilizador->id,
        );

        self::assertCount(2, $consultas);

        foreach ($consultas as $consulta) {
            self::assertStringContainsString('reacoes_conteudos', $consulta);
            self::assertStringNotContainsString('join', $consulta);
        }

        $dadosPublicacao = $dados['metal-thursday'][$metalThursday->id];
        $dadosSeccao = $dados['seccao-metal-thursday'][$seccao->id];
        $dadosVazios = $dados['seccao-metal-thursday'][$seccaoVazia->id];

        self::assertSame(TipoReacao::Metal, $dadosPublicacao['tipoReacaoAtual']);
        self::assertSame(1, $dadosPublicacao['contagensReacoes']['metal']);
        self::assertSame(1, $dadosPublicacao['contagensReacoes']['nao_gosto']);
        self::assertSame(2, array_sum($dadosPublicacao['contagensReacoes']));

        self::assertSame(TipoReacao::Adoro, $dadosSeccao['tipoReacaoAtual']);
        self::assertSame(1, $dadosSeccao['contagensReacoes']['adoro']);
        self::assertSame(1, array_sum($dadosSeccao['contagensReacoes']));

        self::assertNull($dadosVazios['tipoReacaoAtual']);
        self::assertCount(7, $dadosVazios['contagensReacoes']);
        self::assertSame(0, array_sum($dadosVazios['contagensReacoes']));

        self::assertSame([
            'metal-thursday' => [],
            'seccao-metal-thursday' => [],
        ], $servico->obter([], [], $utilizador->id));

        self::assertCount(2, $consultas);
    }
}
