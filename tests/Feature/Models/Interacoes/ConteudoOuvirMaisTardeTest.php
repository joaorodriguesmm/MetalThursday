<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o modelo da lista pessoal de audição.
 *
 * @since 2.0.0
 */
final class ConteudoOuvirMaisTardeTest extends TestCase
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
    public function associa_metal_thursday_ao_proprietario(): void
    {
        $utilizador = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $conteudo = new ConteudoOuvirMaisTarde;
        $conteudo->utilizador()->associate($utilizador);
        $conteudo->metalThursday()->associate($metalThursday);
        $conteudo->saveOrFail();
        $conteudo->refresh();

        self::assertSame($utilizador->id, $conteudo->utilizador_id);
        self::assertSame($metalThursday->id, $conteudo->metal_thursday_id);
        self::assertTrue($conteudo->utilizador?->is($utilizador));
        self::assertTrue($conteudo->metalThursday?->is($metalThursday));
        self::assertNull($conteudo->lancamento);
        self::assertNull($conteudo->musica);
    }

    #[Test]
    public function associa_lancamento_ao_proprietario(): void
    {
        $utilizador = Utilizador::factory()->create();
        $lancamento = Lancamento::factory()->create();

        $conteudo = new ConteudoOuvirMaisTarde;
        $conteudo->lancamento()->associate($lancamento);

        $utilizador->conteudosOuvirMaisTarde()->save($conteudo);

        $conteudo->refresh();

        self::assertSame($utilizador->id, $conteudo->utilizador_id);
        self::assertSame($lancamento->id, $conteudo->lancamento_id);
        self::assertTrue($conteudo->lancamento?->is($lancamento));
        self::assertNull($conteudo->metalThursday);
        self::assertNull($conteudo->musica);
    }

    #[Test]
    public function associa_musica_ao_proprietario(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $conteudo = new ConteudoOuvirMaisTarde;
        $conteudo->musica()->associate($musica);

        $utilizador->conteudosOuvirMaisTarde()->save($conteudo);

        $conteudo->refresh();

        self::assertSame($utilizador->id, $conteudo->utilizador_id);
        self::assertSame($musica->id, $conteudo->musica_id);
        self::assertTrue($conteudo->musica?->is($musica));
        self::assertNull($conteudo->metalThursday);
        self::assertNull($conteudo->lancamento);
    }

    #[Test]
    public function relacao_do_utilizador_exclui_guardados_de_terceiros(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            $conteudo = new ConteudoOuvirMaisTarde;
            $conteudo->musica()->associate($musica);
            $utilizador->conteudosOuvirMaisTarde()->save($conteudo);
        }

        self::assertSame(
            1,
            $primeiro->conteudosOuvirMaisTarde()->count(),
        );

        self::assertSame(
            [$primeiro->id],
            $primeiro->conteudosOuvirMaisTarde()
                ->pluck('utilizador_id')
                ->all(),
        );

        self::assertSame(
            [$segundo->id],
            $segundo->conteudosOuvirMaisTarde()
                ->pluck('utilizador_id')
                ->all(),
        );
    }

    #[Test]
    public function protege_identificadores_contra_atribuicao_em_massa(): void
    {
        $conteudo = new ConteudoOuvirMaisTarde;

        foreach ([
            'id',
            'utilizador_id',
            'metal_thursday_id',
            'lancamento_id',
            'musica_id',
            'created_at',
            'updated_at',
        ] as $campo) {
            self::assertFalse($conteudo->isFillable($campo));
        }
    }

    #[Test]
    public function relacao_exclui_musica_eliminada_logicamente(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $conteudo = new ConteudoOuvirMaisTarde;
        $conteudo->musica()->associate($musica);
        $utilizador->conteudosOuvirMaisTarde()->save($conteudo);

        $musica->deleteOrFail();
        $conteudo->refresh();

        self::assertSame($musica->id, $conteudo->musica_id);
        self::assertNull($conteudo->musica);

        $musica->restore();
        $conteudo->refresh();

        self::assertTrue($conteudo->musica?->is($musica));
    }
}
