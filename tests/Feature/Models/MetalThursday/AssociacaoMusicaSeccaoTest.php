<?php

declare(strict_types=1);

namespace Tests\Feature\Models\MetalThursday;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Musica;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Testa a integridade da associação entre secções e músicas.
 *
 * @since 2.0.0
 */
final class AssociacaoMusicaSeccaoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function permite_seccao_sem_musica_associada(): void
    {
        $seccao = SeccaoMetalThursday::factory()->create();

        self::assertNull($seccao->musica_id);
        self::assertNull($seccao->musica);
    }

    #[Test]
    public function associa_musica_a_seccao(): void
    {
        $musica = Musica::factory()->create();
        $seccao = $this->criarSeccaoAssociada($musica);

        self::assertSame($musica->id, $seccao->musica_id);
        self::assertInstanceOf(Musica::class, $seccao->musica);
        self::assertTrue($seccao->musica->is($musica));
    }

    #[Test]
    public function permite_reutilizar_musica_em_varias_seccoes(): void
    {
        $musica = Musica::factory()->create();

        $primeira = $this->criarSeccaoAssociada($musica);
        $segunda = $this->criarSeccaoAssociada($musica);

        self::assertNotSame($primeira->id, $segunda->id);
        self::assertSame($musica->id, $primeira->musica_id);
        self::assertSame($musica->id, $segunda->musica_id);
        self::assertSame(2, $musica->seccoes()->count());
    }

    #[Test]
    public function preserva_musica_eliminada_logicamente(): void
    {
        $musica = Musica::factory()->create();
        $seccao = $this->criarSeccaoAssociada($musica);

        $musica->deleteOrFail();
        $seccao->refresh();

        self::assertSame($musica->id, $seccao->musica_id);
        self::assertInstanceOf(Musica::class, $seccao->musica);
        self::assertTrue($seccao->musica->trashed());
    }

    #[Test]
    public function preserva_seccao_apos_eliminacao_fisica_da_musica(): void
    {
        $musica = Musica::factory()->create();
        $seccao = $this->criarSeccaoAssociada($musica);

        $musica->forceDelete();
        $seccao->refresh();

        self::assertNull($seccao->musica_id);
        self::assertNull($seccao->musica);
        self::assertFalse($seccao->trashed());
    }

    #[Test]
    public function rejeita_musica_inexistente(): void
    {
        $seccao = SeccaoMetalThursday::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('seccoes_metal_thursday')
            ->where('id', $seccao->id)
            ->update(['musica_id' => PHP_INT_MAX]);
    }

    private function criarSeccaoAssociada(Musica $musica): SeccaoMetalThursday
    {
        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->create();

        $seccao->musica()->associate($musica);
        $seccao->saveOrFail();
        $seccao->refresh();

        return $seccao;
    }
}
