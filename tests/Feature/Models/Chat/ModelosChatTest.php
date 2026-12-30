<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\Chat\MotivoDenunciaMensagem;
use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\DenunciaMensagem;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Confirma os modelos, as conversões e as factories do chat.
 */
final class ModelosChatTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function reconhece_a_conversa_coletiva_existente(): void
    {
        $conversa = Conversa::query()->where('chave', 'geral')->firstOrFail();

        self::assertSame(TipoConversa::Coletiva, $conversa->tipo);
        self::assertTrue($conversa->eColetiva());
        self::assertFalse($conversa->ePrivada());
        self::assertSame(0, $conversa->ultima_versao);
    }

    #[Test]
    public function factory_cria_conversa_privada_com_par_canonico(): void
    {
        $conversa = Conversa::factory()->create()->refresh();

        self::assertSame(TipoConversa::Privada, $conversa->tipo);
        self::assertTrue($conversa->ePrivada());

        self::assertNotNull($conversa->utilizador_inferior_id);
        self::assertNotNull($conversa->utilizador_superior_id);
        self::assertLessThan($conversa->utilizador_superior_id, $conversa->utilizador_inferior_id);
        self::assertSame(
            "privada:{$conversa->utilizador_inferior_id}:{$conversa->utilizador_superior_id}",
            $conversa->chave,
        );

        self::assertArrayNotHasKey('chave', $conversa->toArray());
    }

    #[Test]
    public function factory_aceita_membros_existentes_em_ordem_invertida(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $conversa = Conversa::factory()->privadaEntre($segundo, $primeiro)->create();

        self::assertSame(min($primeiro->id, $segundo->id), $conversa->utilizador_inferior_id);
        self::assertSame(max($primeiro->id, $segundo->id), $conversa->utilizador_superior_id);
    }

    #[Test]
    public function factory_cria_participacao_com_estado_individual(): void
    {
        $participante = ParticipanteConversa::factory()->create()->refresh();

        self::assertSame(0, $participante->ultima_sequencia_lida);
        self::assertFalse($participante->silenciada);
        self::assertFalse($participante->estaArquivada());

        $participante->silenciada = true;
        $participante->arquivada_em = now();
        $participante->saveOrFail();
        $participante->refresh();

        self::assertTrue($participante->silenciada);
        self::assertTrue($participante->estaArquivada());
        self::assertInstanceOf(CarbonImmutable::class, $participante->arquivada_em);
    }

    #[Test]
    public function factory_cria_mensagem_com_autor_e_versao_coerentes(): void
    {
        $mensagem = Mensagem::factory()->create()->refresh();
        $conversa = Conversa::query()->findOrFail($mensagem->conversa_id);

        self::assertSame($conversa->utilizador_inferior_id, $mensagem->utilizador_id);
        self::assertSame(1, $mensagem->sequencia);
        self::assertSame(1, $mensagem->versao);
        self::assertSame(1, $conversa->ultima_versao);
        self::assertInstanceOf(CarbonImmutable::class, $conversa->ultima_atividade_em);

        self::assertFalse($mensagem->foiEditada());
        self::assertFalse($mensagem->temConteudoEliminado());

        $serializada = $mensagem->toArray();

        self::assertArrayNotHasKey('conteudo', $serializada);
        self::assertArrayNotHasKey('chave_submissao', $serializada);
        self::assertArrayNotHasKey('assinatura_submissao', $serializada);
    }

    #[Test]
    public function factory_atualiza_versao_da_conversa_com_mensagens_sucessivas(): void
    {
        $mensagem = Mensagem::factory()->create();
        $conversa = Conversa::query()->findOrFail($mensagem->conversa_id);

        $autor = Utilizador::query()->findOrFail($mensagem->utilizador_id);

        $segunda = Mensagem::factory()
            ->naConversa($conversa, $autor, 2)
            ->create();

        self::assertSame(2, $segunda->sequencia);
        self::assertSame(2, $segunda->versao);

        $conversa->refresh();

        self::assertSame(2, $conversa->ultima_versao);
    }

    #[Test]
    public function factory_cria_denuncia_com_copia_e_versao_da_mensagem(): void
    {
        $denuncia = DenunciaMensagem::factory()->create()->refresh();
        $mensagem = Mensagem::query()->findOrFail($denuncia->mensagem_id);
        $conversa = Conversa::query()->findOrFail($mensagem->conversa_id);

        self::assertSame(MotivoDenunciaMensagem::Spam, $denuncia->motivo);
        self::assertSame(EstadoDenunciaMensagem::Pendente, $denuncia->estado);
        self::assertTrue($denuncia->estaPendente());
        self::assertSame($mensagem->conteudo, $denuncia->conteudo_denunciado);
        self::assertSame($mensagem->versao, $denuncia->versao_mensagem);
        self::assertNotSame($mensagem->utilizador_id, $denuncia->denunciante_id);
        self::assertSame($conversa->utilizador_superior_id, $denuncia->denunciante_id);
        self::assertArrayNotHasKey('conteudo_denunciado', $denuncia->toArray());
        self::assertArrayNotHasKey('detalhes', $denuncia->toArray());
    }

    #[Test]
    public function factory_cria_bloqueio_entre_utilizadores_distintos(): void
    {
        $bloqueio = BloqueioUtilizador::factory()->create()->refresh();

        self::assertNotSame($bloqueio->bloqueador_id, $bloqueio->bloqueado_id);
        self::assertIsInt($bloqueio->bloqueador_id);
        self::assertIsInt($bloqueio->bloqueado_id);
    }

    #[Test]
    public function protege_campos_do_chat_contra_atribuicao_em_massa(): void
    {
        self::assertFalse((new Conversa)->isFillable('tipo'));
        self::assertFalse((new Mensagem)->isFillable('utilizador_id'));
        self::assertFalse((new Mensagem)->isFillable('conteudo'));
        self::assertFalse((new ParticipanteConversa)->isFillable('ultima_sequencia_lida'));
        self::assertFalse((new DenunciaMensagem)->isFillable('estado'));
        self::assertFalse((new BloqueioUtilizador)->isFillable('bloqueador_id'));
        self::assertFalse((new Utilizador)->isFillable('permitir_mensagens_privadas'));
    }

    #[Test]
    public function integra_preferencia_privada_no_modelo_utilizador(): void
    {
        $utilizador = Utilizador::factory()->create()->refresh();

        self::assertTrue($utilizador->permitir_mensagens_privadas);

        $utilizador->permitir_mensagens_privadas = false;
        $utilizador->saveOrFail();
        $utilizador->refresh();

        self::assertFalse($utilizador->permitir_mensagens_privadas);
        self::assertArrayNotHasKey('permitir_mensagens_privadas', $utilizador->toArray());
    }
}
