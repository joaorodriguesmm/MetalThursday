<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Valida a persistência idempotente da lista pessoal de audição.
 *
 * @since 2.0.0
 */
final class ServicoOuvirMaisTardeTest extends TestCase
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
    public static function tiposConteudo(): array
    {
        return [
            'MetalThursday' => ['metal_thursday'],
            'Lançamento' => ['lancamento'],
            'Música' => ['musica'],
        ];
    }

    #[Test]
    #[DataProvider('tiposConteudo')]
    public function guarda_e_remove_conteudo_de_forma_idempotente(
        string $tipo,
    ): void {
        [$origem, $conteudo] = $this->criarOrigem($tipo);

        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoOuvirMaisTarde::class);

        self::assertFalse(
            $this->definirEstado($servico, $origem, $utilizador->id, false),
        );

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);

        self::assertTrue(
            $this->definirEstado($servico, $origem, $utilizador->id, true),
        );

        $registo = $utilizador->conteudosOuvirMaisTarde()
            ->sole();

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $registo->id,
            'utilizador_id' => $utilizador->id,
            $tipo.'_id' => $conteudo->id,
        ]);

        $atributos = $registo->getRawOriginal();

        $this->travel(1)->minutes();

        self::assertTrue(
            $this->definirEstado($servico, $origem, $utilizador->id, true),
        );

        self::assertSame(
            $atributos,
            $registo->refresh()->getRawOriginal(),
        );

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 1);

        self::assertFalse(
            $this->definirEstado($servico, $origem, $utilizador->id, false),
        );

        self::assertFalse(
            $this->definirEstado($servico, $origem, $utilizador->id, false),
        );

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
    }

    #[Test]
    public function preserva_guardados_de_outros_utilizadores(): void
    {
        [$origem] = $this->criarOrigem('musica');

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $servico = app(ServicoOuvirMaisTarde::class);

        $this->definirEstado($servico, $origem, $primeiro->id, true);
        $this->definirEstado($servico, $origem, $segundo->id, true);

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 2);

        $this->definirEstado($servico, $origem, $primeiro->id, false);

        self::assertSame(
            0,
            $primeiro->conteudosOuvirMaisTarde()->count(),
        );

        self::assertSame(
            1,
            $segundo->conteudosOuvirMaisTarde()->count(),
        );
    }

    #[Test]
    public function reutiliza_identidade_em_seccoes_distintas(): void
    {
        [$primeira, $musica] = $this->criarOrigem('musica');

        self::assertInstanceOf(SeccaoMetalThursday::class, $primeira);
        self::assertInstanceOf(Musica::class, $musica);

        $segunda = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($primeira->tipoSeccao)
            ->paraMetalThursday($primeira->metalThursday)
            ->naOrdem(2)
            ->create([
                'musica_id' => $musica->id,
                'titulo' => $musica->titulo,
            ]);

        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoOuvirMaisTarde::class);

        $this->definirEstado($servico, $primeira, $utilizador->id, true);
        $this->definirEstado($servico, $segunda, $utilizador->id, true);

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 1);

        $this->definirEstado($servico, $segunda, $utilizador->id, false);

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
    }

    #[Test]
    public function guardar_nao_altera_audicoes_avaliacoes_ou_notificacoes(): void
    {
        [$origem] = $this->criarOrigem('musica');

        $utilizador = Utilizador::factory()->create();

        Notification::fake();

        $tabelas = [
            'audicoes',
            'avaliacoes',
            'notificacoes',
            'trabalhos_fila',
            'trabalhos_fila_falhados',
        ];

        $antes = [];

        foreach ($tabelas as $tabela) {
            $antes[$tabela] = DB::table($tabela)->count();
        }

        $servico = app(ServicoOuvirMaisTarde::class);

        $this->definirEstado($servico, $origem, $utilizador->id, true);
        $this->definirEstado($servico, $origem, $utilizador->id, false);

        foreach ($antes as $tabela => $quantidade) {
            $this->assertDatabaseCount($tabela, $quantidade);
        }

        Notification::assertNothingSent();
    }

    #[Test]
    public function rejeita_utilizador_suspenso(): void
    {
        [$origem] = $this->criarOrigem('musica');

        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $utilizador = Utilizador::factory()
            ->suspensoPor($responsavel)
            ->create();

        try {
            $this->definirEstado(app(ServicoOuvirMaisTarde::class), $origem, $utilizador->id, true);

            self::fail('O acesso deveria ter sido rejeitado.');
        } catch (HttpException $erro) {
            self::assertSame(403, $erro->getStatusCode());
        }

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
    }

    #[Test]
    public function rejeita_utilizador_inexistente(): void
    {
        [$origem] = $this->criarOrigem('musica');

        $this->expectException(ModelNotFoundException::class);

        $this->definirEstado(app(ServicoOuvirMaisTarde::class), $origem, PHP_INT_MAX, true);
    }

    #[Test]
    public function rejeita_identificador_de_utilizador_invalido(): void
    {
        [$origem] = $this->criarOrigem('musica');

        $this->expectException(NotFoundHttpException::class);

        $this->definirEstado(app(ServicoOuvirMaisTarde::class), $origem, 0, true);
    }

    #[Test]
    public function rejeita_publicacao_futura_sem_criar_guardado(): void
    {
        [$origem] = $this->criarOrigem('metal_thursday');

        self::assertInstanceOf(MetalThursday::class, $origem);

        $utilizador = Utilizador::factory()->create();

        $this->travelTo($origem->data->subDay());

        try {
            $this->definirEstado(app(ServicoOuvirMaisTarde::class), $origem, $utilizador->id, true);

            self::fail('A publicação deveria estar indisponível.');
        } catch (NotFoundHttpException $erro) {
            self::assertSame(404, $erro->getStatusCode());
        }

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
    }

    #[Test]
    public function preserva_guardado_quando_origem_fica_indisponivel(): void
    {
        [$origem] = $this->criarOrigem('musica');

        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoOuvirMaisTarde::class);

        $this->definirEstado($servico, $origem, $utilizador->id, true);

        $origem->deleteOrFail();

        try {
            $this->definirEstado($servico, $origem, $utilizador->id, false);

            self::fail('A origem deveria estar indisponível.');
        } catch (NotFoundHttpException $erro) {
            self::assertSame(404, $erro->getStatusCode());
        }

        self::assertSame(
            1,
            ConteudoOuvirMaisTarde::query()->count(),
        );
    }

    /** @return array<string, array{bool}> */
    public static function estadosDesatualizados(): array
    {
        return [
            'guardar' => [true],
            'remover' => [false],
        ];
    }

    #[Test]
    #[DataProvider('estadosDesatualizados')]
    public function rejeita_pedido_com_identidade_musical_desatualizada(
        bool $guardar,
    ): void {
        [$origem, $musica] = $this->criarOrigem('musica');

        self::assertInstanceOf(SeccaoMetalThursday::class, $origem);
        self::assertInstanceOf(Musica::class, $musica);

        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoOuvirMaisTarde::class);

        $servico->definirEstado(
            $origem,
            $utilizador->id,
            true,
            'musica',
            $musica->id,
        );

        $novaMusica = Musica::factory()->create();

        DB::table('seccoes_metal_thursday')
            ->where('id', $origem->id)
            ->update(['musica_id' => $novaMusica->id]);

        if (! $guardar) {
            $servico->definirEstado(
                $origem,
                $utilizador->id,
                true,
                'musica',
                $novaMusica->id,
            );
        }

        $antes = DB::table('conteudos_ouvir_mais_tarde')
            ->orderBy('id')
            ->get()
            ->all();

        try {
            $servico->definirEstado(
                $origem,
                $utilizador->id,
                $guardar,
                'musica',
                $musica->id,
            );

            self::fail('O pedido desatualizado deveria ter sido rejeitado.');
        } catch (ConflictHttpException $erro) {
            self::assertSame(409, $erro->getStatusCode());
        }

        self::assertEquals(
            $antes,
            DB::table('conteudos_ouvir_mais_tarde')
                ->orderBy('id')
                ->get()
                ->all(),
        );

        $this->assertDatabaseCount(
            'conteudos_ouvir_mais_tarde',
            $guardar ? 1 : 2,
        );
    }

    #[Test]
    public function rejeita_tipo_incorreto_mesmo_com_identificador_correto(): void
    {
        [$origem, $musica] = $this->criarOrigem('musica');

        $utilizador = Utilizador::factory()->create();

        try {
            app(ServicoOuvirMaisTarde::class)->definirEstado(
                $origem,
                $utilizador->id,
                true,
                'lancamento',
                $musica->id,
            );

            self::fail('O tipo incorreto deveria ter sido rejeitado.');
        } catch (ConflictHttpException $erro) {
            self::assertSame(409, $erro->getStatusCode());
        }

        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
    }

    private function definirEstado(
        ServicoOuvirMaisTarde $servico,
        MetalThursday|SeccaoMetalThursday $origem,
        int $identificadorUtilizador,
        bool $guardar,
    ): bool {
        $tipo = match (true) {
            $origem instanceof MetalThursday => 'metal_thursday',
            $origem->musica_id !== null => 'musica',
            default => 'lancamento',
        };

        $identificador = match (true) {
            $origem instanceof MetalThursday => $origem->id,
            $origem->musica_id !== null => $origem->musica_id,
            default => $origem->lancamento_id ?? 0,
        };

        return $servico->definirEstado(
            $origem,
            $identificadorUtilizador,
            $guardar,
            $tipo,
            $identificador,
        );
    }

    /**
     * @return array{
     *     MetalThursday|SeccaoMetalThursday,
     *     MetalThursday|Lancamento|Musica
     * }
     */
    private function criarOrigem(string $tipo): array
    {
        if ($tipo === 'metal_thursday') {
            $publicacao = MetalThursday::factory()->create();

            $this->travelTo($publicacao->data->addDay());

            return [$publicacao, $publicacao];
        }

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
}
