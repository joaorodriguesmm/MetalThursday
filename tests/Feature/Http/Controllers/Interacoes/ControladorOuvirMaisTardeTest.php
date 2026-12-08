<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o contrato HTTP da lista pessoal de audição.
 *
 * @since 2.0.0
 */
final class ControladorOuvirMaisTardeTest extends TestCase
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
    public function guarda_e_remove_conteudo_autenticado(
        string $tipo,
    ): void {
        [$endereco, $dados] = $this->criarPedido($tipo);

        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        $resposta = $this->postJson($endereco, $dados)
            ->assertOk()
            ->assertExactJson([
                'guardado_para_ouvir_mais_tarde' => true,
                'tipo_conteudo' => $tipo,
                'identificador_conteudo' => $dados['identificador_conteudo'],
                'mensagem' => 'Conteúdo guardado para ouvir mais tarde.',
            ]);

        self::assertTrue(
            $resposta->headers->hasCacheControlDirective('private'),
        );

        self::assertTrue(
            $resposta->headers->hasCacheControlDirective('no-store'),
        );

        $this->postJson($endereco, $dados)
            ->assertOk()
            ->assertJsonPath('guardado_para_ouvir_mais_tarde', true);

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            $tipo.'_id' => $dados['identificador_conteudo'],
        ]);

        $dados['estado_desejado'] = false;

        $this->postJson($endereco, $dados)
            ->assertOk()
            ->assertJsonPath('guardado_para_ouvir_mais_tarde', false);

        $this->postJson($endereco, $dados)
            ->assertOk()
            ->assertJsonPath('guardado_para_ouvir_mais_tarde', false);

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_visitante(): void
    {
        [$endereco, $dados] = $this->criarPedido('musica');

        $this->postJson($endereco, $dados)
            ->assertUnauthorized();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_utilizador_nao_verificado(): void
    {
        [$endereco, $dados] = $this->criarPedido('musica');

        $utilizador = Utilizador::factory()
            ->naoVerificado()
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertForbidden();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_utilizador_suspenso(): void
    {
        [$endereco, $dados] = $this->criarPedido('musica');

        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $utilizador = Utilizador::factory()
            ->suspensoPor($responsavel)
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertForbidden();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function superadministrador_nao_pode_alterar_lista_de_terceiros(): void
    {
        [$endereco, $dados] = $this->criarPedido('musica');

        $utilizador = Utilizador::factory()->create();

        $administrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertOk();

        $this->actingAs($administrador, 'sessao');

        $dados['estado_desejado'] = false;

        $this->postJson($endereco, [
            ...$dados,
            'utilizador_id' => $utilizador->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('utilizador_id');

        $this->postJson($endereco, $dados)
            ->assertOk()
            ->assertJsonPath('guardado_para_ouvir_mais_tarde', false);

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'musica_id' => $dados['identificador_conteudo'],
        ]);
    }

    /** @return array<string, array{string, mixed, bool}> */
    public static function dadosInvalidos(): array
    {
        return [
            'estado ausente' => ['estado_desejado', null, true],
            'estado inválido' => ['estado_desejado', 'alternar', false],
            'tipo ausente' => ['tipo_conteudo', null, true],
            'tipo inválido' => ['tipo_conteudo', 'seccao', false],
            'identificador ausente' => ['identificador_conteudo', null, true],
            'identificador zero' => ['identificador_conteudo', 0, false],
            'identificador inválido' => ['identificador_conteudo', 'abc', false],
        ];
    }

    #[Test]
    #[DataProvider('dadosInvalidos')]
    public function rejeita_dados_invalidos(
        string $campo,
        mixed $valor,
        bool $omitir,
    ): void {
        [$endereco, $dados] = $this->criarPedido('musica');

        $utilizador = Utilizador::factory()->create();

        if ($omitir) {
            unset($dados[$campo]);
        } else {
            $dados[$campo] = $valor;
        }

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($campo);

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_identidade_desatualizada(): void
    {
        [$endereco, $dados] = $this->criarPedido('musica');

        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertOk();

        $novaMusica = Musica::factory()->create();

        DB::table('seccoes_metal_thursday')
            ->where('musica_id', $dados['identificador_conteudo'])
            ->update(['musica_id' => $novaMusica->id]);

        $this->postJson($endereco, $dados)
            ->assertStatus(409);

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'musica_id' => $dados['identificador_conteudo'],
        ]);
    }

    #[Test]
    public function rejeita_publicacao_futura(): void
    {
        [$endereco, $dados] = $this->criarPedido('metal_thursday');

        $publicacao = MetalThursday::query()
            ->findOrFail($dados['identificador_conteudo']);

        $this->travelTo($publicacao->data->subDay());

        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_identificador_de_origem_fora_do_intervalo(): void
    {
        [, $dados] = $this->criarPedido('musica');

        $utilizador = Utilizador::factory()->create();

        $endereco = route('ouvir-mais-tarde.definir-estado', [
            'tipoOrigem' => 'seccao-metal-thursday',
            'identificadorOrigem' => '99999999999999999999999999',
        ]);

        $this->actingAs($utilizador, 'sessao')
            ->postJson($endereco, $dados)
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function partilha_limite_entre_guardar_e_remover(): void
    {
        config([
            'interacoes.limites_pedidos_http.escritas_por_minuto' => 2,
        ]);

        [$endereco, $dados] = $this->criarPedido('musica');

        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        $this->postJson($endereco, $dados)
            ->assertOk();

        $guardado = $utilizador
            ->conteudosOuvirMaisTarde()
            ->sole();

        $this->postJson($endereco, $dados)
            ->assertOk();

        $enderecoRemocao = route('ouvir-mais-tarde.remover', [
            'identificadorRegisto' => $guardado->id,
        ]);

        $resposta = $this->deleteJson($enderecoRemocao)
            ->assertStatus(429);

        $resposta->assertHeader('Retry-After');

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $guardado->id,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $dados['identificador_conteudo'],
        ]);

        $this->travel(61)->seconds();

        $this->deleteJson($enderecoRemocao)
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function limite_de_escrita_e_independente_por_utilizador(): void
    {
        config([
            'interacoes.limites_pedidos_http.escritas_por_minuto' => 2,
        ]);

        [$endereco, $dados] = $this->criarPedido('musica');

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $this->actingAs($primeiro, 'sessao');

        $this->postJson($endereco, $dados)
            ->assertOk();

        $guardado = $primeiro
            ->conteudosOuvirMaisTarde()
            ->sole();

        $this->deleteJson(route('ouvir-mais-tarde.remover', [
            'identificadorRegisto' => $guardado->id,
        ]))->assertNoContent();

        $this->postJson($endereco, $dados)
            ->assertStatus(429);

        $this->assertDatabaseCount(self::TABELA, 0);

        $this->actingAs($segundo, 'sessao');

        $this->postJson($endereco, $dados)
            ->assertOk();

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $segundo->id,
            'musica_id' => $dados['identificador_conteudo'],
        ]);

        $this->actingAs($primeiro, 'sessao');

        $this->postJson($endereco, $dados)
            ->assertStatus(429);

        $this->assertDatabaseCount(self::TABELA, 1);
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function criarPedido(string $tipo): array
    {
        if ($tipo === 'metal_thursday') {
            $publicacao = MetalThursday::factory()->create();

            $origem = $publicacao;
            $conteudo = $publicacao;
            $tipoOrigem = 'metal-thursday';
        } else {
            $tipoSeccao = TipoSeccao::factory()
                ->comDetalhes()
                ->create(['identificador' => $tipo]);

            $conteudo = match ($tipo) {
                'lancamento' => Lancamento::factory()->create(),
                'musica' => Musica::factory()->create(),
            };

            $origem = SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipoSeccao)
                ->create([
                    $tipo.'_id' => $conteudo->id,
                    'titulo' => $conteudo->titulo,
                ]);

            $publicacao = $origem->metalThursday;
            $tipoOrigem = 'seccao-metal-thursday';
        }

        $this->travelTo($publicacao->data->addDay());

        return [
            route('ouvir-mais-tarde.definir-estado', [
                'tipoOrigem' => $tipoOrigem,
                'identificadorOrigem' => $origem->id,
            ]),
            [
                'estado_desejado' => true,
                'tipo_conteudo' => $tipo,
                'identificador_conteudo' => $conteudo->id,
            ],
        ];
    }
}
