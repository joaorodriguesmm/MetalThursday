<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoRemocaoAutomaticaOuvirMaisTarde;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

final class ServicoRemocaoAutomaticaOuvirMaisTardeTest extends TestCase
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

    public function test_remove_publicacao_acabada_de_ouvir(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();

        $this->guardar($utilizador, $publicacao);

        $this->remover($publicacao, $utilizador, [], true);

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    public function test_remove_apenas_conteudos_ouvidos_pelo_utilizador(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $outroUtilizador = Utilizador::factory()->create();

        $musica = Musica::factory()->create();
        $lancamento = Lancamento::factory()->create();
        $outraMusica = Musica::factory()->create();

        $primeira = $this->criarSeccao($publicacao, $musica, 1);
        $segunda = $this->criarSeccao($publicacao, $lancamento, 2);

        $this->criarSeccao($publicacao, $outraMusica, 3);

        $this->guardar($utilizador, $publicacao);
        $this->guardar($utilizador, $musica);
        $this->guardar($utilizador, $lancamento);
        $this->guardar($utilizador, $outraMusica);
        $this->guardar($outroUtilizador, $musica);
        $this->guardar($outroUtilizador, $lancamento);

        Notification::fake();

        $this->remover(
            $publicacao,
            $utilizador,
            [$primeira->id, $segunda->id],
            false,
        );

        $this->assertDatabaseMissing(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseMissing(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'lancamento_id' => $lancamento->id,
        ]);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ]);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'musica_id' => $outraMusica->id,
        ]);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $outroUtilizador->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $outroUtilizador->id,
            'lancamento_id' => $lancamento->id,
        ]);

        $this->assertDatabaseCount(self::TABELA, 4);
        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount('avaliacoes', 0);

        Notification::assertNothingSent();
    }

    public function test_remove_publicacao_e_seccoes_na_mesma_operacao(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();

        $musica = Musica::factory()->create();
        $lancamento = Lancamento::factory()->create();

        $primeira = $this->criarSeccao($publicacao, $musica, 1);
        $segunda = $this->criarSeccao($publicacao, $lancamento, 2);

        $this->guardar($utilizador, $publicacao);
        $this->guardar($utilizador, $musica);
        $this->guardar($utilizador, $lancamento);

        $this->remover(
            $publicacao,
            $utilizador,
            [$primeira->id, $segunda->id],
            true,
        );

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    public function test_respeita_preferencia_desativada(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();

        $musica = Musica::factory()->create();
        $seccao = $this->criarSeccao($publicacao, $musica, 1);

        $this->guardar($utilizador, $publicacao);
        $this->guardar($utilizador, $musica);

        $utilizador->remover_guardados_ao_ouvir = false;
        $utilizador->saveOrFail();

        $this->remover(
            $publicacao,
            $utilizador,
            [$seccao->id],
            true,
        );

        $this->assertDatabaseCount(self::TABELA, 2);
    }

    public function test_preserva_guardados_quando_nao_existem_transicoes(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();

        $this->guardar($utilizador, $publicacao);

        $antes = DB::table(self::TABELA)->get()->all();

        $this->remover($publicacao, $utilizador, [], false);

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->get()->all(),
        );
    }

    public function test_ignora_seccoes_eliminadas_textuais_ou_de_outra_publicacao(): void
    {
        $publicacao = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $outraPublicacao = MetalThursday::factory()
            ->comEdicao($publicacao->edicao)
            ->comData(CarbonImmutable::parse('2026-01-15'))
            ->create();

        $utilizador = Utilizador::factory()->create();

        $musicaEliminada = Musica::factory()->create();
        $musicaExterna = Musica::factory()->create();
        $musicaTexto = Musica::factory()->create();

        $eliminada = $this->criarSeccao(
            $publicacao,
            $musicaEliminada,
            1,
        );

        $externa = $this->criarSeccao(
            $outraPublicacao,
            $musicaExterna,
            1,
        );

        $texto = SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)
            ->naOrdem(2)
            ->create();

        DB::table('seccoes_metal_thursday')
            ->where('id', $texto->id)
            ->update(['musica_id' => $musicaTexto->id]);

        $eliminada->deleteOrFail();

        $this->guardar($utilizador, $musicaEliminada);
        $this->guardar($utilizador, $musicaExterna);
        $this->guardar($utilizador, $musicaTexto);

        $this->remover(
            $publicacao,
            $utilizador,
            [$eliminada->id, $externa->id, $texto->id],
            false,
        );

        $this->assertDatabaseCount(self::TABELA, 3);
    }

    public function test_remove_identidade_musical_partilhada_uma_unica_vez(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $primeira = $this->criarSeccao($publicacao, $musica, 1);
        $segunda = $this->criarSeccao($publicacao, $musica, 2);

        $this->guardar($utilizador, $musica);

        $this->remover(
            $publicacao,
            $utilizador,
            [$primeira->id, $segunda->id],
            false,
        );

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    public function test_remocao_e_revertida_se_transacao_falhar(): void
    {
        $publicacao = MetalThursday::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();
        $seccao = $this->criarSeccao($publicacao, $musica, 1);

        $this->guardar($utilizador, $publicacao);
        $this->guardar($utilizador, $musica);

        $antes = DB::table(self::TABELA)->orderBy('id')->get()->all();

        try {
            DB::transaction(function () use ($publicacao, $utilizador, $seccao): void {
                $this->remover(
                    $publicacao,
                    $utilizador,
                    [$seccao->id],
                    true,
                );

                $this->assertDatabaseCount(self::TABELA, 0);

                throw new RuntimeException('Falha simulada.');
            });

            self::fail('A transação deveria ter sido revertida.');
        } catch (RuntimeException $erro) {
            self::assertSame('Falha simulada.', $erro->getMessage());
        }

        self::assertEquals(
            $antes,
            DB::table(self::TABELA)->orderBy('id')->get()->all(),
        );
    }

    private function criarSeccao(
        MetalThursday $publicacao,
        Musica|Lancamento $conteudo,
        int $ordem,
    ): SeccaoMetalThursday {
        $identificador = $conteudo instanceof Musica
            ? 'musica'
            : 'lancamento';

        $tipo = TipoSeccao::query()
            ->where('identificador', $identificador)
            ->first()
            ?? TipoSeccao::factory()
                ->comDetalhes()
                ->create(['identificador' => $identificador]);

        return SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->naOrdem($ordem)
            ->create([
                $identificador.'_id' => $conteudo->id,
                'titulo' => $conteudo->titulo,
            ]);
    }

    private function guardar(
        Utilizador $utilizador,
        MetalThursday|Musica|Lancamento $conteudo,
    ): void {
        $campo = match (true) {
            $conteudo instanceof MetalThursday => 'metal_thursday_id',
            $conteudo instanceof Musica => 'musica_id',
            $conteudo instanceof Lancamento => 'lancamento_id',
        };

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            $campo => $conteudo->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<int>  $seccoes
     */
    private function remover(
        MetalThursday $publicacao,
        Utilizador $utilizador,
        array $seccoes,
        bool $global,
    ): void {
        DB::transaction(static function () use (
            $publicacao,
            $utilizador,
            $seccoes,
            $global,
        ): void {
            $bloqueada = MetalThursday::query()
                ->whereKey($publicacao->id)
                ->lockForUpdate()
                ->firstOrFail();

            app(ServicoRemocaoAutomaticaOuvirMaisTarde::class)
                ->removerAposAudicao(
                    $bloqueada,
                    $utilizador->id,
                    $seccoes,
                    $global,
                );
        });
    }
}
