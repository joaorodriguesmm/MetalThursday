<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Servicos\Chat\ServicoHistoricoMensagens;
use App\Servicos\Chat\ServicoMensagens;
use App\Servicos\Chat\ServicoParticipantesConversas;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ServicoHistoricoMensagensTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function conversa_vazia_devolve_paginas_vazias_sem_criar_participacao(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoHistoricoMensagens::class);

        self::assertSame([
            'mensagens' => [],
            'tem_mais' => false,
            'proxima_sequencia' => null,
            'versao_conversa' => 0,
        ], $servico->obterHistorico($autor, $geral));

        self::assertSame([
            'mensagens' => [],
            'tem_mais' => false,
            'proxima_versao' => 0,
            'versao_conversa' => 0,
        ], $servico->sincronizar($autor, $geral, 0));

        $this->assertDatabaseCount('participantes_conversas', 0);
        self::assertNull($geral->refresh()->ultima_atividade_em);
    }

    #[Test]
    public function historico_pagina_por_sequencia_sem_duplicar_mensagens(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $servico = app(ServicoHistoricoMensagens::class);

        foreach ([1, 3, 5, 8, 10] as $sequencia) {
            Mensagem::factory()->naConversa($geral, $autor, $sequencia)->create();
        }

        $primeira = $servico->obterHistorico($autor, $geral, limite: 2);
        self::assertSame([8, 10], $this->sequencias($primeira['mensagens']));
        self::assertTrue($primeira['tem_mais']);
        self::assertSame(8, $primeira['proxima_sequencia']);
        self::assertSame(10, $primeira['versao_conversa']);

        $segunda = $servico->obterHistorico($autor, $geral, $primeira['proxima_sequencia'], 2);
        self::assertSame([3, 5], $this->sequencias($segunda['mensagens']));
        self::assertTrue($segunda['tem_mais']);
        self::assertSame(3, $segunda['proxima_sequencia']);

        $terceira = $servico->obterHistorico($autor, $geral, $segunda['proxima_sequencia'], 2);
        self::assertSame([1], $this->sequencias($terceira['mensagens']));
        self::assertFalse($terceira['tem_mais']);
        self::assertNull($terceira['proxima_sequencia']);

        $vazia = $servico->obterHistorico($autor, $geral, 1, 2);
        self::assertSame([], $vazia['mensagens']);
        self::assertFalse($vazia['tem_mais']);

        $exata = $servico->obterHistorico($autor, $geral, limite: 5);
        self::assertSame([1, 3, 5, 8, 10], $this->sequencias($exata['mensagens']));
        self::assertFalse($exata['tem_mais']);
        self::assertNull($exata['proxima_sequencia']);
    }

    #[Test]
    public function historico_preserva_posicao_das_mensagens_editadas_e_eliminadas(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $editada = Mensagem::factory()->naConversa($geral, $autor, 1)->create([
            'versao' => 6,
            'editado_em' => now(),
            'conteudo' => 'Texto revisto.',
        ]);
        $eliminada = Mensagem::factory()->naConversa($geral, $autor, 2)->create([
            'versao' => 8,
            'conteudo' => null,
            'conteudo_eliminado_em' => now(),
            'eliminado_por_id' => $autor->id,
        ]);
        Mensagem::factory()->naConversa($geral, $autor, 3)->create();

        $pagina = app(ServicoHistoricoMensagens::class)->obterHistorico($autor, $geral);

        self::assertSame([1, 2, 3], $this->sequencias($pagina['mensagens']));
        self::assertSame([6, 8, 3], $this->versoes($pagina['mensagens']));
        self::assertSame($editada->id, $pagina['mensagens'][0]->id);
        self::assertSame('Texto revisto.', $pagina['mensagens'][0]->conteudo);
        self::assertSame($eliminada->id, $pagina['mensagens'][1]->id);
        self::assertTrue($pagina['mensagens'][1]->temConteudoEliminado());
        self::assertNull($pagina['mensagens'][1]->conteudo);
        self::assertSame(8, $pagina['versao_conversa']);
        self::assertFalse($pagina['tem_mais']);
    }

    #[Test]
    public function sincronizacao_avanca_por_versao_e_inclui_alteracoes_a_mensagens_antigas(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();

        Mensagem::factory()->naConversa($geral, $autor, 1)->create([
            'versao' => 6,
            'editado_em' => now(),
        ]);
        Mensagem::factory()->naConversa($geral, $autor, 2)->create([
            'versao' => 8,
            'conteudo' => null,
            'conteudo_eliminado_em' => now(),
            'eliminado_por_id' => $autor->id,
        ]);
        Mensagem::factory()->naConversa($geral, $autor, 3)->create();
        Mensagem::factory()->naConversa($geral, $autor, 5)->create();

        $servico = app(ServicoHistoricoMensagens::class);

        $primeira = $servico->sincronizar($autor, $geral, 3, 2);
        self::assertSame([5, 1], $this->sequencias($primeira['mensagens']));
        self::assertSame([5, 6], $this->versoes($primeira['mensagens']));
        self::assertTrue($primeira['tem_mais']);
        self::assertSame(6, $primeira['proxima_versao']);
        self::assertSame(8, $primeira['versao_conversa']);

        $segunda = $servico->sincronizar($autor, $geral, $primeira['proxima_versao'], 2);
        self::assertSame([2], $this->sequencias($segunda['mensagens']));
        self::assertTrue($segunda['mensagens'][0]->temConteudoEliminado());
        self::assertNull($segunda['mensagens'][0]->conteudo);
        self::assertFalse($segunda['tem_mais']);
        self::assertSame(8, $segunda['proxima_versao']);

        $vazia = $servico->sincronizar($autor, $geral, $segunda['proxima_versao']);
        self::assertSame([], $vazia['mensagens']);
        self::assertFalse($vazia['tem_mais']);
        self::assertSame(8, $vazia['proxima_versao']);

        $comIntervalo = $servico->sincronizar($autor, $geral, 4);
        self::assertSame([5, 6, 8], $this->versoes($comIntervalo['mensagens']));
        self::assertFalse($comIntervalo['tem_mais']);
    }

    #[Test]
    public function sincronizacao_recupera_mensagens_criadas_entre_pedidos(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $envio = app(ServicoMensagens::class);
        $historico = app(ServicoHistoricoMensagens::class);

        $envio->enviar($autor, $geral, 'Primeira.', Str::uuid()->toString());
        $inicial = $historico->obterHistorico($autor, $geral);
        self::assertSame(1, $inicial['versao_conversa']);

        $envio->enviar($autor, $geral, 'Segunda.', Str::uuid()->toString());
        $envio->enviar($autor, $geral, 'Terceira.', Str::uuid()->toString());

        $primeira = $historico->sincronizar($autor, $geral, $inicial['versao_conversa'], 1);
        self::assertSame([2], $this->versoes($primeira['mensagens']));
        self::assertTrue($primeira['tem_mais']);

        $envio->enviar($autor, $geral, 'Quarta.', Str::uuid()->toString());

        $seguinte = $historico->sincronizar($autor, $geral, $primeira['proxima_versao']);
        self::assertSame([3, 4], $this->versoes($seguinte['mensagens']));
        self::assertSame(4, $seguinte['proxima_versao']);
        self::assertSame(4, $seguinte['versao_conversa']);
        self::assertFalse($seguinte['tem_mais']);
    }

    #[Test]
    public function historico_e_sincronizacao_nao_misturam_conversas(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $geral = $this->geral();
        $privada = Conversa::factory()->privadaEntre($autor, $outro)->create();
        $outraPrivada = Conversa::factory()->privadaEntre($autor, $terceiro)->create();

        $publica = Mensagem::factory()->naConversa($geral, $autor)->create();
        $mensagem = Mensagem::factory()->naConversa($privada, $outro)->create();
        Mensagem::factory()->naConversa($outraPrivada, $terceiro)->create();

        $servico = app(ServicoHistoricoMensagens::class);

        self::assertSame([$publica->id], $this->identificadores($servico->obterHistorico($autor, $geral)['mensagens']));
        self::assertSame([$mensagem->id], $this->identificadores($servico->obterHistorico($autor, $privada)['mensagens']));
        self::assertSame([$mensagem->id], $this->identificadores($servico->sincronizar($outro, $privada, 0)['mensagens']));
    }

    #[Test]
    public function bloqueio_e_preferencia_privada_preservam_a_consulta_do_historico(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        $mensagem = Mensagem::factory()->naConversa($privada, $primeiro)->create();

        BloqueioUtilizador::factory()->create([
            'bloqueador_id' => $primeiro->id,
            'bloqueado_id' => $segundo->id,
        ]);
        DB::table('utilizadores')->where('id', $segundo->id)->update(['permitir_mensagens_privadas' => false]);

        $servico = app(ServicoHistoricoMensagens::class);

        foreach ([$primeiro, $segundo] as $membro) {
            self::assertSame([$mensagem->id], $this->identificadores($servico->obterHistorico($membro, $privada)['mensagens']));
            self::assertSame([$mensagem->id], $this->identificadores($servico->sincronizar($membro, $privada, 0)['mensagens']));
        }

        DB::table('utilizadores')->where('id', $segundo->id)->update(['email_verified_at' => null]);

        self::assertSame([$mensagem->id], $this->identificadores($servico->obterHistorico($primeiro, $privada)['mensagens']));
        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->obterHistorico($segundo, $privada),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->sincronizar($segundo, $privada, 0),
        );
    }

    #[Test]
    public function terceiros_nao_acedem_a_mensagens_privadas_independentemente_do_papel(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();
        $privada = Conversa::factory()->privadaEntre($primeiro, $segundo)->create();
        Mensagem::factory()->naConversa($privada, $primeiro)->create();

        $servico = app(ServicoHistoricoMensagens::class);

        foreach ([PapelUtilizador::Utilizador, PapelUtilizador::Administrador, PapelUtilizador::SuperAdministrador] as $papel) {
            $terceiro = Utilizador::factory()->comPapel($papel)->create();

            $this->confirmarEstadoHttp(
                Response::HTTP_NOT_FOUND,
                static fn () => $servico->obterHistorico($terceiro, $privada),
            );
            $this->confirmarEstadoHttp(
                Response::HTTP_NOT_FOUND,
                static fn () => $servico->sincronizar($terceiro, $privada, 0),
            );
        }
    }

    #[Test]
    public function consulta_preserva_estado_individual_e_revalida_elegibilidade(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        $outro = Utilizador::factory()->create();
        Mensagem::factory()->naConversa($geral, $outro, 1)->create();

        $participantes = app(ServicoParticipantesConversas::class);
        $estado = $participantes->definirSilencio($autor, $geral, true);

        Mensagem::factory()->naConversa($geral, $outro, 2)->create();

        $servico = app(ServicoHistoricoMensagens::class);
        $this->travel(1)->minutes();

        $servico->obterHistorico($autor, $geral);
        $servico->sincronizar($autor, $geral, 1);

        $atual = $estado->fresh();
        self::assertNotNull($atual);
        self::assertSame(1, $atual->ultima_sequencia_lida);
        self::assertTrue($atual->silenciada);
        self::assertEquals($estado->updated_at, $atual->updated_at);

        DB::table('utilizadores')->where('id', $autor->id)->update(['email_verified_at' => null]);

        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->obterHistorico($autor, $geral),
        );
        $this->confirmarEstadoHttp(
            Response::HTTP_NOT_FOUND,
            static fn () => $servico->sincronizar($autor, $geral, 2),
        );
    }

    #[Test]
    public function rejeita_limites_e_cursores_invalidos(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        Mensagem::factory()->naConversa($geral, $autor, 3)->create();

        $servico = app(ServicoHistoricoMensagens::class);

        foreach ([-1, 0, 101] as $limite) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->obterHistorico($autor, $geral, limite: $limite),
            );
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->sincronizar($autor, $geral, 0, $limite),
            );
        }

        foreach ([-1, 0, 4] as $cursor) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->obterHistorico($autor, $geral, $cursor),
            );
        }

        foreach ([-1, 4] as $cursor) {
            $this->confirmarEstadoHttp(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                static fn () => $servico->sincronizar($autor, $geral, $cursor),
            );
        }

        self::assertSame([3], $this->sequencias($servico->obterHistorico($autor, $geral, limite: 100)['mensagens']));
        self::assertSame([3], $this->versoes($servico->sincronizar($autor, $geral, 0, 100)['mensagens']));
        $this->assertDatabaseCount('participantes_conversas', 0);
    }

    #[Test]
    public function limita_paginas_por_defeito_e_no_limite_maximo(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();

        foreach (range(1, 101) as $sequencia) {
            Mensagem::factory()->naConversa($geral, $autor, $sequencia)->create();
        }

        $servico = app(ServicoHistoricoMensagens::class);

        $historico = $servico->obterHistorico($autor, $geral);
        self::assertSame(range(52, 101), $this->sequencias($historico['mensagens']));
        self::assertTrue($historico['tem_mais']);
        self::assertSame(52, $historico['proxima_sequencia']);

        $historicoMaximo = $servico->obterHistorico($autor, $geral, limite: 100);
        self::assertSame(range(2, 101), $this->sequencias($historicoMaximo['mensagens']));
        self::assertTrue($historicoMaximo['tem_mais']);
        self::assertSame(2, $historicoMaximo['proxima_sequencia']);

        $sincronizacao = $servico->sincronizar($autor, $geral, 0);
        self::assertSame(range(1, 50), $this->versoes($sincronizacao['mensagens']));
        self::assertTrue($sincronizacao['tem_mais']);
        self::assertSame(50, $sincronizacao['proxima_versao']);

        $sincronizacaoMaxima = $servico->sincronizar($autor, $geral, 0, 100);
        self::assertSame(range(1, 100), $this->versoes($sincronizacaoMaxima['mensagens']));
        self::assertTrue($sincronizacaoMaxima['tem_mais']);
        self::assertSame(100, $sincronizacaoMaxima['proxima_versao']);
    }

    #[Test]
    public function sincronizacao_recupera_uma_mensagem_que_muda_de_versao_entre_paginas(): void
    {
        $autor = Utilizador::factory()->create();
        $geral = $this->geral();
        Mensagem::factory()->naConversa($geral, $autor, 1)->create();
        $editada = Mensagem::factory()->naConversa($geral, $autor, 2)->create();
        Mensagem::factory()->naConversa($geral, $autor, 3)->create();

        $servico = app(ServicoHistoricoMensagens::class);

        $primeira = $servico->sincronizar($autor, $geral, 0, 1);
        self::assertSame([1], $this->versoes($primeira['mensagens']));
        self::assertTrue($primeira['tem_mais']);

        $editada->conteudo = 'Edição posterior.';
        $editada->editado_em = now();
        $editada->versao = 4;
        $editada->save();
        $geral->refresh()->ultima_versao = 4;
        $geral->save();

        $segunda = $servico->sincronizar($autor, $geral, $primeira['proxima_versao'], 1);
        self::assertSame([3], $this->versoes($segunda['mensagens']));
        self::assertTrue($segunda['tem_mais']);

        $terceira = $servico->sincronizar($autor, $geral, $segunda['proxima_versao'], 1);
        self::assertSame([4], $this->versoes($terceira['mensagens']));
        self::assertSame([2], $this->sequencias($terceira['mensagens']));
        self::assertSame('Edição posterior.', $terceira['mensagens'][0]->conteudo);
        self::assertFalse($terceira['tem_mais']);
        self::assertSame(4, $terceira['proxima_versao']);
    }

    /**
     * @param  list<Mensagem>  $mensagens
     * @return list<int>
     */
    private function sequencias(array $mensagens): array
    {
        return array_map(static fn (Mensagem $mensagem): int => $mensagem->sequencia, $mensagens);
    }

    /**
     * @param  list<Mensagem>  $mensagens
     * @return list<int>
     */
    private function versoes(array $mensagens): array
    {
        return array_map(static fn (Mensagem $mensagem): int => $mensagem->versao, $mensagens);
    }

    /**
     * @param  list<Mensagem>  $mensagens
     * @return list<int>
     */
    private function identificadores(array $mensagens): array
    {
        return array_map(static fn (Mensagem $mensagem): int => $mensagem->id, $mensagens);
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
