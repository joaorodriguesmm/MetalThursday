<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Servicos\Chat\ServicoPesquisaMembrosChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorPesquisaMembrosChatTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function visitante_nao_pode_pesquisar_membros(): void
    {
        $this->getJson(route('chat.membros.pesquisar'))->assertUnauthorized();
    }

    #[Test]
    public function utilizadores_inelegiveis_nao_podem_pesquisar(): void
    {
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($super)->create();

        $this->actingAs($naoVerificado, 'sessao')
            ->getJson(route('chat.membros.pesquisar'))
            ->assertForbidden();

        $this->flushSession();
        $this->actingAs($suspenso, 'sessao')
            ->getJson(route('chat.membros.pesquisar'))
            ->assertForbidden();

        $this->assertGuest('sessao');
    }

    #[Test]
    public function devolve_apenas_membros_disponiveis_e_dados_publicos(): void
    {
        $autor = Utilizador::factory()->create();
        $primeiro = Utilizador::factory()->create(['nome' => 'Ana Alves']);
        $segundo = Utilizador::factory()->comPapel(PapelUtilizador::Administrador)->create(['nome' => 'Bruno Silva']);
        $super = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        Utilizador::factory()->suspensoPor($super)->create();
        Utilizador::factory()->naoVerificado()->create();

        $privacidade = Utilizador::factory()->create();
        DB::table('utilizadores')->where('id', $privacidade->id)->update(['permitir_mensagens_privadas' => false]);

        $bloqueado = Utilizador::factory()->create();
        $bloqueador = Utilizador::factory()->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $autor->id,
            'bloqueado_id' => $bloqueado->id,
        ]);

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $bloqueador->id,
            'bloqueado_id' => $autor->id,
        ]);

        // Um bloqueio entre terceiros não deve excluir os membros.
        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $segundo->id,
        ]);

        $resposta = $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.membros.pesquisar'))
            ->assertOk()
            ->assertExactJson([
                'membros' => [
                    ['id' => $primeiro->id, 'nome' => $primeiro->nome, 'url_fotografia' => $primeiro->url_fotografia],
                    ['id' => $segundo->id, 'nome' => $segundo->nome, 'url_fotografia' => $segundo->url_fotografia],
                ],
                'proxima_pagina' => null,
            ]);

        self::assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        $this->assertDatabaseCount('conversas', 1);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function pesquisa_por_nome_e_nao_por_email(): void
    {
        $autor = Utilizador::factory()->create();
        $ana = Utilizador::factory()->create(['nome' => 'Ana Alves']);
        Utilizador::factory()->create(['nome' => 'Bruno Silva', 'email' => 'alves@example.invalid']);

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.membros.pesquisar', ['pesquisa' => 'Alves']))
            ->assertOk()
            ->assertJsonCount(1, 'membros')
            ->assertJsonPath('membros.0.id', $ana->id);

        foreach (['%', '_', '!', 'inexistente'] as $termo) {
            $this->getJson(route('chat.membros.pesquisar', ['pesquisa' => $termo]))
                ->assertOk()
                ->assertExactJson(['membros' => [], 'proxima_pagina' => null]);
        }
    }

    #[Test]
    public function ordena_e_pagina_depois_de_filtrar_membros(): void
    {
        $autor = Utilizador::factory()->create();
        $primeiro = Utilizador::factory()->create(['nome' => 'Ana Alves']);
        $segundo = Utilizador::factory()->create(['nome' => 'Ana Silva']);
        $terceiro = Utilizador::factory()->create(['nome' => 'Bruno Silva']);
        $excluido = Utilizador::factory()->naoVerificado()->create(['nome' => 'Abel Alves']);

        $this->actingAs($autor, 'sessao');

        $this->getJson(route('chat.membros.pesquisar', ['limite' => 2]))
            ->assertOk()
            ->assertJsonCount(2, 'membros')
            ->assertJsonPath('membros.0.id', $primeiro->id)
            ->assertJsonPath('membros.1.id', $segundo->id)
            ->assertJsonMissing(['id' => $excluido->id])
            ->assertJsonPath('proxima_pagina', 2);

        $this->getJson(route('chat.membros.pesquisar', ['limite' => 2, 'pagina' => 2]))
            ->assertOk()
            ->assertJsonCount(1, 'membros')
            ->assertJsonPath('membros.0.id', $terceiro->id)
            ->assertJsonPath('proxima_pagina', null);

        $this->getJson(route('chat.membros.pesquisar', ['limite' => 2, 'pagina' => 3]))
            ->assertOk()
            ->assertExactJson(['membros' => [], 'proxima_pagina' => null]);
    }

    #[Test]
    public function respeita_preferencia_atual_do_autor_e_do_destinatario(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');

        $this->getJson(route('chat.membros.pesquisar'))
            ->assertOk()
            ->assertJsonPath('membros.0.id', $outro->id);

        foreach ([$autor, $outro] as $membro) {
            DB::table('utilizadores')->where('id', $membro->id)->update(['permitir_mensagens_privadas' => false]);

            $this->getJson(route('chat.membros.pesquisar'))
                ->assertOk()
                ->assertExactJson(['membros' => [], 'proxima_pagina' => null]);

            DB::table('utilizadores')->where('id', $membro->id)->update(['permitir_mensagens_privadas' => true]);
        }

        $this->getJson(route('chat.membros.pesquisar'))
            ->assertOk()
            ->assertJsonPath('membros.0.id', $outro->id);
    }

    #[Test]
    public function superadministrador_pesquisa_membros_mas_nao_outros_superadministradores(): void
    {
        $autor = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.membros.pesquisar'))
            ->assertOk()
            ->assertJsonCount(1, 'membros')
            ->assertJsonPath('membros.0.id', $outro->id);
    }

    #[Test]
    public function valida_parametros_da_pesquisa(): void
    {
        $autor = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');

        foreach ([
            ['pagina', 0],
            ['pagina', 1001],
            ['limite', 0],
            ['limite', 51],
            ['pesquisa', str_repeat('a', 101)],
            ['pesquisa', ['Ana']],
        ] as [$campo, $valor]) {
            $this->getJson(route('chat.membros.pesquisar', [$campo => $valor]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campo);
        }
    }

    #[Test]
    public function pesquisa_partilha_limite_de_leitura_e_abertura_revalida_autorizacao(): void
    {
        config(['chat.limites_pedidos_http.leituras_por_minuto' => 2]);

        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('chat.membros.pesquisar'))
            ->assertOk()
            ->assertJsonPath('membros.0.id', $outro->id);

        $this->getJson(route('chat.conversas.indice'))->assertOk();
        $this->getJson(route('chat.membros.pesquisar'))->assertTooManyRequests();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $outro->id,
            'bloqueado_id' => $autor->id,
        ]);

        $this->postJson(route('chat.conversas.privada'), ['destinatario_id' => $outro->id])
            ->assertForbidden();

        $this->assertDatabaseCount('conversas', 1);
    }

    #[Test]
    public function pesquisa_extensa_mantem_numero_de_consultas_limitado(): void
    {
        $autor = Utilizador::factory()->create();
        Utilizador::factory()->create();
        $servico = app(ServicoPesquisaMembrosChat::class);

        DB::enableQueryLog();

        try {
            DB::flushQueryLog();
            $pequena = $servico->pesquisar($autor);
            $consultasPequena = count(DB::getQueryLog());

            self::assertCount(1, $pequena['membros']);

            Utilizador::factory()->count(12)->create();
            DB::flushQueryLog();

            $extensa = $servico->pesquisar($autor);
            $consultasExtensa = count(DB::getQueryLog());

            self::assertCount(13, $extensa['membros']);
            self::assertSame($consultasPequena, $consultasExtensa);
            self::assertLessThanOrEqual(4, $consultasExtensa);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
