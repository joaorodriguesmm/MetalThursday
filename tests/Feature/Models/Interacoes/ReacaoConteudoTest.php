<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ReacaoConteudo;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ReacaoConteudoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function persiste_reacoes_independentes_e_resolve_as_relacoes(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        self::assertTrue(class_exists(ReacaoConteudo::class));

        $utilizador = Utilizador::factory()->create();

        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->create();

        $reacaoPublicacao = $metalThursday->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Metal,
        ]);

        $reacaoSeccao = $seccao->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::NaoGosto,
        ]);

        self::assertInstanceOf(ReacaoConteudo::class, $reacaoPublicacao);
        self::assertInstanceOf(ReacaoConteudo::class, $reacaoSeccao);

        $reacaoPublicacao->refresh();
        $reacaoSeccao->refresh();

        self::assertSame(TipoReacao::Metal, $reacaoPublicacao->tipo_reacao);
        self::assertSame(TipoReacao::NaoGosto, $reacaoSeccao->tipo_reacao);

        self::assertSame($metalThursday->id, $reacaoPublicacao->metal_thursday_id);
        self::assertNull($reacaoPublicacao->seccao_metal_thursday_id);

        self::assertSame($seccao->id, $reacaoSeccao->seccao_metal_thursday_id);
        self::assertNull($reacaoSeccao->metal_thursday_id);

        self::assertTrue($metalThursday->is($reacaoPublicacao->metalThursday));
        self::assertTrue($seccao->is($reacaoSeccao->seccaoMetalThursday));

        self::assertNull($reacaoPublicacao->seccaoMetalThursday);
        self::assertNull($reacaoSeccao->metalThursday);

        self::assertTrue($utilizador->is($reacaoPublicacao->utilizador));
        self::assertTrue($utilizador->is($reacaoSeccao->utilizador));

        self::assertSame(1, $metalThursday->reacoes()->count());
        self::assertSame(1, $seccao->reacoes()->count());
        self::assertSame(2, $utilizador->reacoesConteudos()->count());

        self::assertFalse($reacaoPublicacao->isFillable('metal_thursday_id'));
        self::assertFalse($reacaoPublicacao->isFillable('seccao_metal_thursday_id'));

        $this->assertDatabaseHas('reacoes_conteudos', [
            'id' => $reacaoPublicacao->id,
            'tipo_reacao' => 'metal',
        ]);

        $this->assertDatabaseHas('reacoes_conteudos', [
            'id' => $reacaoSeccao->id,
            'tipo_reacao' => 'nao_gosto',
        ]);
    }
}
