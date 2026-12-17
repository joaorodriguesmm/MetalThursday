<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApresentacaoMencoesSeccoesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function apresenta_mencoes_nos_dois_tipos_de_seccao_sem_consultas_individuais(): void
    {
        $this->withoutVite();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $homonimo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $texto = "🤘 @Álvaro e @Álvaro.\n<script>alert(1)</script>";
        $simples = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => $texto]);
        $musical = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->comDetalhes()->naOrdem(2)
            ->create(['descricao' => $texto]);
        $this->registarMencao($simples, $destinatario);
        $this->registarMencao($musical, $homonimo);
        $this->actingAs($autor, 'sessao');

        foreach ([route('inicio', ['vista' => 'completa']), route('metal-thursday.detalhes', $publicacao)] as $endereco) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $this->get($endereco)->assertOk()
                    ->assertSeeHtml('target="_blank" rel="noopener noreferrer" aria-label="@Álvaro (abre num novo separador)" href="'.route('utilizadores.perfil', $destinatario, false).'" data-mencao-utilizador="'.$destinatario->id.'">@Álvaro</a> e @Álvaro.')
                    ->assertSeeHtml('target="_blank" rel="noopener noreferrer" aria-label="@Álvaro (abre num novo separador)" href="'.route('utilizadores.perfil', $homonimo, false).'" data-mencao-utilizador="'.$homonimo->id.'">@Álvaro</a> e @Álvaro.')
                    ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;')
                    ->assertDontSeeHtml('<script>alert(1)</script>');

                $consultasMencoes = array_filter(DB::getQueryLog(), static fn (array $consulta): bool => str_contains(strtolower($consulta['query']), 'mencoes_seccoes'));
                self::assertCount(1, $consultasMencoes);
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        $this->get(route('inicio', ['vista' => 'simplificada']))->assertOk()
            ->assertDontSeeHtml('data-mencao-utilizador=');
    }

    #[Test]
    public function mencao_removida_mantem_descricao_sem_destaque(): void
    {
        $this->withoutVite();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '🤘 @Álvaro']);
        $this->registarMencao($seccao, $destinatario);
        DB::table('mencoes_seccoes')->where('seccao_metal_thursday_id', $seccao->id)->update(['removida_em' => now()]);

        $this->actingAs($autor, 'sessao')->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()->assertSee('🤘 @Álvaro')->assertDontSeeHtml('data-mencao-utilizador=');
    }

    #[Test]
    public function perfil_suspenso_preserva_mencao_sem_ligacao(): void
    {
        $this->withoutVite();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->suspensoPor($autor)->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '🤘 @Álvaro']);
        $this->registarMencao($seccao, $destinatario);

        $this->actingAs($autor, 'sessao')->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSeeHtml('data-mencao-utilizador="'.$destinatario->id.'">@Álvaro</span>')
            ->assertDontSeeHtml('href="'.route('utilizadores.perfil', $destinatario, false).'" data-mencao-utilizador=');
    }

    private function registarMencao(SeccaoMetalThursday $seccao, Utilizador $destinatario): void
    {
        DB::table('mencoes_seccoes')->insert([
            'seccao_metal_thursday_id' => $seccao->id,
            'utilizador_id' => $destinatario->id,
            'ocorrencias' => json_encode([['inicio' => 2, 'comprimento' => 7, 'texto' => '@Álvaro']], JSON_THROW_ON_ERROR),
        ]);
    }
}
