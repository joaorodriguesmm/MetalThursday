<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use App\Servicos\Chat\ServicoListagemConversas;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ServicoListagemConversasTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function devolve_a_geral_e_nao_cria_estado_ao_listar(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();

        $resultado = app(ServicoListagemConversas::class)->listar($autor);

        self::assertSame($geral->id, $resultado['geral']['id']);
        self::assertSame('Geral', $resultado['geral']['nome']);
        self::assertSame('coletiva', $resultado['geral']['tipo']);
        self::assertNull($resultado['geral']['interlocutor']);
        self::assertNull($resultado['geral']['ultima_mensagem']);
        self::assertSame(0, $resultado['geral']['nao_lidas']);
        self::assertTrue($resultado['geral']['pode_enviar']);
        self::assertSame([
            'conversa_id' => $geral->id,
            'ultima_sequencia_lida' => 0,
            'silenciada' => false,
            'arquivada_em' => null,
        ], $resultado['geral']['estado']);
        self::assertSame([], $resultado['privadas']);
        self::assertNull($resultado['proxima_pagina']);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function filtra_privadas_pelos_membros_e_nao_pela_participacao_nem_pelo_papel(): void
    {
        $autor = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();

        $autorizada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $inacessivel = Conversa::factory()->privadaEntre($outro, $terceiro)->create();

        Mensagem::factory()->naConversa($inacessivel, $outro)->create(['conteudo' => 'Privada de terceiros.']);
        ParticipanteConversa::factory()->paraConversa($inacessivel, $autor)->create();

        $resultado = app(ServicoListagemConversas::class)->listar($autor);

        self::assertSame([$autorizada->id], array_column($resultado['privadas'], 'id'));
        $resumo = $resultado['privadas'][0];

        self::assertSame($outro->nome, $resumo['nome']);
        self::assertSame([
            'id' => $outro->id,
            'nome' => $outro->nome,
            'url_fotografia' => $outro->url_fotografia,
        ], $resumo['interlocutor']);
        self::assertArrayNotHasKey('chave', $resumo);
        self::assertArrayNotHasKey('utilizador_inferior_id', $resumo);
        self::assertTrue($resumo['pode_enviar']);
        self::assertStringNotContainsString('Privada de terceiros.', json_encode($resultado, JSON_THROW_ON_ERROR));

        $this->assertDatabaseCount('participantes_conversas', 1);
    }

    #[Test]
    public function filtra_arquivo_individual_e_mantem_a_geral_visivel(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();

        $arquivada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $ativa = Conversa::factory()->privadaEntre($autor, $terceiro)->create();

        ParticipanteConversa::factory()->paraConversa($arquivada, $autor)->create([
            'arquivada_em' => now(),
            'silenciada' => true,
        ]);
        ParticipanteConversa::factory()->paraConversa($ativa, $terceiro)->create([
            'arquivada_em' => now(),
        ]);

        $servico = app(ServicoListagemConversas::class);

        $ativas = $servico->listar($autor);
        self::assertSame([$ativa->id], array_column($ativas['privadas'], 'id'));
        self::assertFalse($ativas['arquivadas']);
        self::assertNull($ativas['privadas'][0]['estado']['arquivada_em']);

        $arquivadas = $servico->listar($autor, arquivadas: true);
        self::assertSame([$arquivada->id], array_column($arquivadas['privadas'], 'id'));
        self::assertTrue($arquivadas['arquivadas']);
        self::assertTrue($arquivadas['privadas'][0]['estado']['silenciada']);
        self::assertIsString($arquivadas['privadas'][0]['estado']['arquivada_em']);
        self::assertSame($ativas['geral'], $arquivadas['geral']);
        $this->assertDatabaseCount('participantes_conversas', 2);
    }

    #[Test]
    public function conta_apenas_mensagens_alheias_nao_lidas_e_nao_eliminadas(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();

        ParticipanteConversa::factory()->paraConversa($privada, $autor)->create([
            'ultima_sequencia_lida' => 2,
            'silenciada' => true,
        ]);

        Mensagem::factory()->naConversa($privada, $outro, 2)->create([
            'versao' => 12,
            'editado_em' => now(),
        ]);
        Mensagem::factory()->naConversa($privada, $autor, 4)->create();
        Mensagem::factory()->naConversa($privada, $outro, 6)->create();
        Mensagem::factory()->naConversa($privada, $outro, 7)->create([
            'versao' => 13,
            'conteudo' => null,
            'conteudo_eliminado_em' => now(),
            'eliminado_por_id' => $outro->id,
        ]);
        $ultima = Mensagem::factory()->naConversa($privada, $outro, 9)->create();

        $resumo = app(ServicoListagemConversas::class)->listar($autor)['privadas'][0];

        self::assertSame(2, $resumo['nao_lidas']);
        self::assertSame(2, $resumo['estado']['ultima_sequencia_lida']);
        self::assertTrue($resumo['estado']['silenciada']);
        self::assertSame(13, $resumo['ultima_versao']);
        self::assertSame($ultima->id, $resumo['ultima_mensagem']['id']);
        self::assertSame(9, $resumo['ultima_mensagem']['sequencia']);
        self::assertFalse($resumo['ultima_mensagem']['propria']);
        self::assertArrayNotHasKey('chave_submissao', $resumo['ultima_mensagem']);
        self::assertArrayNotHasKey('assinatura_submissao', $resumo['ultima_mensagem']);
        self::assertArrayNotHasKey('email', $resumo['ultima_mensagem']['autor']);
    }

    #[Test]
    public function estado_ausente_da_geral_usa_ultima_sequencia_e_privada_comeca_em_zero(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $geral = $this->geral();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();

        Mensagem::factory()->naConversa($geral, $outro, 3)->create([
            'versao' => 8,
            'editado_em' => now(),
        ]);
        Mensagem::factory()->naConversa($privada, $outro, 3)->create();

        $servico = app(ServicoListagemConversas::class);
        $resultado = $servico->listar($autor);

        self::assertSame(3, $resultado['geral']['estado']['ultima_sequencia_lida']);
        self::assertSame(0, $resultado['geral']['nao_lidas']);
        self::assertSame(8, $resultado['geral']['ultima_versao']);
        self::assertSame(0, $resultado['privadas'][0]['estado']['ultima_sequencia_lida']);
        self::assertSame(1, $resultado['privadas'][0]['nao_lidas']);
        $this->assertDatabaseCount('participantes_conversas', 0);

        ParticipanteConversa::factory()->paraConversa($geral, $autor)->create([
            'ultima_sequencia_lida' => 1,
        ]);

        $resultado = $servico->listar($autor);
        self::assertSame(1, $resultado['geral']['estado']['ultima_sequencia_lida']);
        self::assertSame(1, $resultado['geral']['nao_lidas']);
    }

    #[Test]
    public function ordem_por_atividade_e_identificador_e_paginacao_sao_deterministicas(): void
    {
        $autor = Utilizador::factory()->create();
        $membros = Utilizador::factory()->count(4)->create();
        $conversas = [];

        foreach ($membros as $membro) {
            $conversas[] = Conversa::factory()->privadaEntre($autor, $membro)->create();
        }

        $instante = now();

        foreach ([0, 1, 2] as $indice) {
            Mensagem::factory()->naConversa($conversas[$indice], $autor)->create([
                'created_at' => $instante,
                'updated_at' => $instante,
            ]);
        }

        $servico = app(ServicoListagemConversas::class);
        $primeira = $servico->listar($autor, pagina: 1, limite: 2);
        $segunda = $servico->listar($autor, pagina: 2, limite: 2);

        self::assertSame([$conversas[2]->id, $conversas[1]->id], array_column($primeira['privadas'], 'id'));
        self::assertSame(2, $primeira['proxima_pagina']);
        self::assertSame([$conversas[0]->id, $conversas[3]->id], array_column($segunda['privadas'], 'id'));
        self::assertNull($segunda['proxima_pagina']);
        self::assertSame($primeira['geral'], $segunda['geral']);
    }

    #[Test]
    public function indicadores_de_envio_refletem_bloqueios_privacidade_e_elegibilidade(): void
    {
        $autor = Utilizador::factory()->create();
        $outros = Utilizador::factory()->count(5)->create();
        $conversas = [];

        foreach ($outros as $outro) {
            $conversas[] = Conversa::factory()->privadaEntre($autor, $outro)->create();
        }

        BloqueioUtilizador::factory()->create(['bloqueador_id' => $autor->id, 'bloqueado_id' => $outros[0]->id]);
        BloqueioUtilizador::factory()->create(['bloqueador_id' => $outros[1]->id, 'bloqueado_id' => $autor->id]);
        DB::table('utilizadores')->where('id', $outros[2]->id)->update(['permitir_mensagens_privadas' => false]);
        DB::table('utilizadores')->where('id', $outros[3]->id)->update(['email_verified_at' => null]);

        // Um bloqueio entre terceiros não interfere na conversa do autor.
        BloqueioUtilizador::factory()->create(['bloqueador_id' => $outros[0]->id, 'bloqueado_id' => $outros[4]->id]);

        $servico = app(ServicoListagemConversas::class);
        $resultado = $servico->listar($autor);
        $indicadores = array_column($resultado['privadas'], 'pode_enviar', 'id');
        self::assertCount(5, $indicadores);

        foreach ([0, 1, 2, 3] as $indice) {
            self::assertFalse($indicadores[$conversas[$indice]->id]);
        }

        self::assertTrue($indicadores[$conversas[4]->id]);
        self::assertTrue($resultado['geral']['pode_enviar']);

        DB::table('utilizadores')->where('id', $autor->id)->update(['permitir_mensagens_privadas' => false]);

        $resultado = $servico->listar($autor);

        self::assertSame([false, false, false, false, false], array_column($resultado['privadas'], 'pode_enviar'));
        self::assertTrue($resultado['geral']['pode_enviar']);
    }

    #[Test]
    public function revalida_a_conta_e_rejeita_paginacao_invalida(): void
    {
        $autor = Utilizador::factory()->create();
        $servico = app(ServicoListagemConversas::class);

        foreach ([0, 1001] as $pagina) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->listar($autor, pagina: $pagina),
            );
        }

        foreach ([0, 101] as $limite) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->listar($autor, limite: $limite),
            );
        }

        DB::table('utilizadores')->where('id', $autor->id)->update(['email_verified_at' => null]);

        $this->confirmarEstadoHttp(
            Response::HTTP_FORBIDDEN,
            static fn () => $servico->listar($autor),
        );
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function listagem_extensa_mantem_consultas_em_lote(): void
    {
        $autor = Utilizador::factory()->create();
        $membros = Utilizador::factory()->count(12)->create();

        foreach ($membros as $membro) {
            $conversa = Conversa::factory()->privadaEntre($autor, $membro)->create();
            Mensagem::factory()->naConversa($conversa, $membro)->create();
        }

        $servico = app(ServicoListagemConversas::class);

        $pequena = $this->medirConsultas(
            static fn () => $servico->listar($autor, limite: 1),
        );
        $extensa = $this->medirConsultas(
            static fn () => $servico->listar($autor, limite: 12),
        );

        self::assertLessThanOrEqual(15, $extensa);
        self::assertSame($pequena, $extensa);
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    private function medirConsultas(Closure $operacao): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $operacao();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function geral(): Conversa
    {
        return Conversa::query()->where('chave', 'geral')->firstOrFail();
    }

    private function confirmarEstadoHttp(int $estado, Closure $operacao): void
    {
        try {
            $operacao();

            self::fail('A operação devia ter sido rejeitada.');
        } catch (HttpExceptionInterface $erro) {
            self::assertSame($estado, $erro->getStatusCode());
        }
    }
}
