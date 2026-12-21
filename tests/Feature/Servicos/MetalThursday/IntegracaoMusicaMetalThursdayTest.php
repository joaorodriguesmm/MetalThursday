<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use App\Servicos\MetalThursday\ServicoNotificacaoPublicacaoMetalThursday;
use App\Servicos\MetalThursday\ServicoPersistenciaMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IntegracaoMusicaMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function cria_musica_ao_persistir_nova_seccao(): void
    {
        $dados = $this->dadosMetalThursday();

        $metalThursday = app(ServicoPersistenciaMetalThursday::class)
            ->criar($dados);

        $seccao = $metalThursday->seccoes->first();

        self::assertInstanceOf(SeccaoMetalThursday::class, $seccao);
        self::assertInstanceOf(Musica::class, $seccao->musica);
        self::assertSame('Orion', $seccao->musica->titulo);
        self::assertSame(1, Musica::query()->count());
        $this->assertDatabaseHas('artista_musica', [
            'artista_id' => $seccao->artista_id,
            'musica_id' => $seccao->musica_id,
        ]);
    }

    #[Test]
    public function reutiliza_musica_em_varias_seccoes(): void
    {
        $dados = $this->dadosMetalThursday();

        $musica = Musica::factory()->create(['titulo' => 'Orion']);
        $musica->artistas()->attach($dados['seccoes'][0]['artista_id']);

        $dados['seccoes'][0]['musica_id'] = $musica->id;
        $dados['seccoes'][] = $dados['seccoes'][0];

        $metalThursday = app(ServicoPersistenciaMetalThursday::class)
            ->criar($dados);

        self::assertSame(
            [$musica->id, $musica->id],
            $metalThursday->seccoes->pluck('musica_id')->all(),
        );

        self::assertSame(1, Musica::query()->count());
    }

    #[Test]
    public function preserva_musica_ao_editar_descricao(): void
    {
        $dados = $this->dadosMetalThursday();
        $servico = app(ServicoPersistenciaMetalThursday::class);

        $metalThursday = $servico->criar($dados);
        $seccao = $metalThursday->seccoes->first();

        self::assertInstanceOf(SeccaoMetalThursday::class, $seccao);
        self::assertNotNull($seccao->musica_id);

        $identificador = $seccao->musica_id;

        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['seccoes'][0]['descricao'] = 'Descrição atualizada.';

        $servico->atualizar($metalThursday, $dados);

        $seccao->refresh();

        self::assertSame($identificador, $seccao->musica_id);
        self::assertSame('Descrição atualizada.', $seccao->descricao);
        self::assertSame(1, Musica::query()->count());
    }

    #[Test]
    public function alterar_titulo_nao_modifica_musica_original(): void
    {
        $dados = $this->dadosMetalThursday();
        $servico = app(ServicoPersistenciaMetalThursday::class);

        $metalThursday = $servico->criar($dados);
        $seccao = $metalThursday->seccoes->first();

        self::assertInstanceOf(SeccaoMetalThursday::class, $seccao);
        self::assertInstanceOf(Musica::class, $seccao->musica);

        $original = $seccao->musica;

        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['seccoes'][0]['titulo'] = 'Outro título';

        $servico->atualizar($metalThursday, $dados);

        $seccao->refresh();

        self::assertNotSame($original->id, $seccao->musica_id);
        self::assertSame('Orion', $original->refresh()->titulo);
        self::assertSame('Outro título', $seccao->titulo);
        self::assertInstanceOf(Musica::class, $seccao->musica);
        self::assertSame('Outro título', $seccao->musica->titulo);
        self::assertSame(2, Musica::query()->count());
    }

    #[Test]
    public function preserva_seccao_historica_sem_musica_associada(): void
    {
        $dados = $this->dadosMetalThursday();
        $servico = app(ServicoPersistenciaMetalThursday::class);

        $metalThursday = $servico->criar($dados);
        $seccao = $metalThursday->seccoes->first();

        self::assertInstanceOf(SeccaoMetalThursday::class, $seccao);

        $seccao->musica()->dissociate();
        $seccao->saveOrFail();

        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['seccoes'][0]['descricao'] = 'Descrição histórica atualizada.';

        $servico->atualizar($metalThursday, $dados);

        self::assertNull($seccao->refresh()->musica_id);
        self::assertSame(1, Musica::query()->count());
    }

    #[Test]
    public function mudar_tipo_remove_associacao_sem_eliminar_musica(): void
    {
        $dados = $this->dadosMetalThursday();
        $servico = app(ServicoPersistenciaMetalThursday::class);

        $metalThursday = $servico->criar($dados);
        $seccao = $metalThursday->seccoes->first();

        self::assertInstanceOf(SeccaoMetalThursday::class, $seccao);
        self::assertNotNull($seccao->musica_id);

        $identificador = $seccao->musica_id;

        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        $dados['seccoes'][0] = [
            'id' => $seccao->id,
            'tipo_seccao_id' => $tipo->id,
            'descricao' => 'Secção sem detalhes.',
        ];

        $servico->atualizar($metalThursday, $dados);

        self::assertNull($seccao->refresh()->musica_id);
        self::assertTrue(Musica::query()->whereKey($identificador)->exists());
    }

    #[Test]
    public function associacao_invalida_reverte_toda_a_criacao(): void
    {
        $dados = $this->dadosMetalThursday();

        $outroArtista = Artista::factory()->create();
        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $musica->artistas()->attach($outroArtista->id);

        $dados['seccoes'][] = [
            ...$dados['seccoes'][0],
            'musica_id' => $musica->id,
        ];

        try {
            app(ServicoPersistenciaMetalThursday::class)->criar($dados);

            self::fail('A associação inválida deveria ter sido rejeitada.');
        } catch (ValidationException $erro) {
            self::assertSame([
                'seccoes.1.musica_id' => [
                    'A música selecionada não corresponde aos dados indicados.',
                ],
            ], $erro->errors());
        }

        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
        $this->assertDatabaseCount('musicas', 1);
    }

    #[Test]
    public function consolida_creditos_manuais_apenas_na_publicacao(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-01-01 12:00:00', 'Europe/Lisbon'));
        $dados = $this->dadosMetalThursday();
        $tipo = TipoSeccao::factory()->comDetalhes()->create(['identificador' => 'lancamento']);
        $dados['seccoes'][] = [
            'tipo_seccao_id' => $tipo->id,
            'artista_id' => $dados['seccoes'][0]['artista_id'],
            'descricao' => 'Lançamento manual.',
            'lancamento' => [
                'titulo' => 'Álbum manual',
                'tipo' => 'album_estudio',
                'ano_original' => 2020,
                'faixas' => [['titulo' => 'Faixa manual', 'posicao' => '1']],
            ],
            'ligacoes' => [],
        ];

        $metalThursday = app(ServicoPersistenciaMetalThursday::class)->criar($dados);

        $this->assertDatabaseCount('artista_musica', 0);
        $this->assertDatabaseCount('artista_lancamento', 0);

        $this->travelTo(CarbonImmutable::parse('2026-01-08 12:00:00', 'Europe/Lisbon'));
        $servico = app(ServicoNotificacaoPublicacaoMetalThursday::class);
        self::assertTrue($servico->processar($metalThursday));
        self::assertFalse($servico->processar($metalThursday));

        $this->assertDatabaseCount('artista_musica', 2);
        $this->assertDatabaseCount('artista_lancamento', 1);
    }

    /**
     * @return array{
     *     edicao_id: int,
     *     data: string,
     *     nome: null,
     *     autor_id: int,
     *     proximo_nomeado_id: null,
     *     seccoes: list<array<string, mixed>>
     * }
     */
    private function dadosMetalThursday(): array
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-01-31'),
            )
            ->create();

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $artista = Artista::factory()->create();

        return [
            'edicao_id' => $edicao->id,
            'data' => '2026-01-08',
            'nome' => null,
            'autor_id' => $utilizador->id,
            'proximo_nomeado_id' => null,
            'seccoes' => [
                [
                    'tipo_seccao_id' => $tipo->id,
                    'artista_id' => $artista->id,
                    'titulo' => 'Orion',
                    'descricao' => 'Descrição da música.',
                    'ano' => 1986,
                    'ligacoes' => [],
                ],
            ],
        ];
    }
}
