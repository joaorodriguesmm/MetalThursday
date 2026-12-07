<?php

declare(strict_types=1);

namespace Tests\Feature\Models\MetalThursday;

use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class VersaoEdicaoMetalThursdayTest extends TestCase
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
    public function inicia_versionamento_a_zero(): void
    {
        self::assertTrue(
            Schema::hasColumn('metal_thursdays', 'versao_edicao'),
        );

        $metalThursday = new MetalThursday;

        self::assertSame(0, $metalThursday->versao_edicao);

        $persistida = MetalThursday::factory()->create();

        self::assertSame(0, $persistida->refresh()->versao_edicao);

        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $persistida->id,
            'versao_edicao' => 0,
        ]);
    }

    #[Test]
    public function impede_atribuicao_em_massa_da_versao(): void
    {
        $metalThursday = MetalThursday::factory()->create();

        self::assertFalse(
            $metalThursday->isFillable('versao_edicao'),
        );

        self::assertSame(
            0,
            $metalThursday->refresh()->versao_edicao,
        );
    }

    #[Test]
    public function incremento_pode_ser_persistido_e_revertido(): void
    {
        $metalThursday = MetalThursday::factory()->create();

        DB::transaction(static function () use ($metalThursday): void {
            $bloqueada = MetalThursday::query()
                ->whereKey($metalThursday->id)
                ->lockForUpdate()
                ->firstOrFail();

            $bloqueada->versao_edicao++;
            $bloqueada->saveOrFail();
        });

        self::assertSame(
            1,
            $metalThursday->refresh()->versao_edicao,
        );

        DB::beginTransaction();

        try {
            $bloqueada = MetalThursday::query()
                ->whereKey($metalThursday->id)
                ->lockForUpdate()
                ->firstOrFail();

            $bloqueada->versao_edicao++;
            $bloqueada->saveOrFail();

            self::assertSame(
                2,
                $bloqueada->refresh()->versao_edicao,
            );
        } finally {
            DB::rollBack();
        }

        self::assertSame(
            1,
            $metalThursday->refresh()->versao_edicao,
        );
    }
}
