<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\DenunciaMensagem;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida as relações Eloquent do domínio de chat.
 */
final class RelacoesChatTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function conversa_coletiva_nao_tem_par_privado(): void
    {
        $geral = Conversa::query()
            ->with(['utilizadorInferior', 'utilizadorSuperior'])
            ->where('chave', 'geral')
            ->firstOrFail();

        self::assertNull($geral->utilizadorInferior);
        self::assertNull($geral->utilizadorSuperior);
    }

    #[Test]
    public function conversa_privada_relaciona_os_membros_nos_dois_sentidos(): void
    {
        $conversa = Conversa::factory()->create();
        $conversa->load(['utilizadorInferior', 'utilizadorSuperior']);

        $inferior = $conversa->utilizadorInferior;
        $superior = $conversa->utilizadorSuperior;

        self::assertNotNull($inferior);
        self::assertNotNull($superior);

        self::assertSame($conversa->utilizador_inferior_id, $inferior->id);
        self::assertSame($conversa->utilizador_superior_id, $superior->id);

        self::assertTrue($inferior->conversasPrivadasComoInferior()->whereKey($conversa->id)->exists());
        self::assertTrue($superior->conversasPrivadasComoSuperior()->whereKey($conversa->id)->exists());

        self::assertFalse($inferior->conversasPrivadasComoSuperior()->whereKey($conversa->id)->exists());
        self::assertFalse($superior->conversasPrivadasComoInferior()->whereKey($conversa->id)->exists());
    }

    #[Test]
    public function relaciona_a_participacao_com_utilizador_e_conversa(): void
    {
        $participante = ParticipanteConversa::factory()->create();
        $participante->load(['conversa', 'utilizador']);

        self::assertNotNull($participante->conversa);
        self::assertNotNull($participante->utilizador);

        self::assertSame($participante->conversa_id, $participante->conversa->id);
        self::assertSame($participante->utilizador_id, $participante->utilizador->id);

        self::assertTrue(
            $participante->conversa->participantes()->whereKey($participante->id)->exists(),
        );

        self::assertTrue(
            $participante->utilizador->participacoesConversas()->whereKey($participante->id)->exists(),
        );
    }

    #[Test]
    public function relaciona_mensagens_autores_conversas_e_respostas(): void
    {
        $mensagem = Mensagem::factory()->create();
        $mensagem->load(['conversa', 'autor', 'mensagemRespondida']);

        $conversa = $mensagem->conversa;
        $autor = $mensagem->autor;

        self::assertNotNull($conversa);
        self::assertNotNull($autor);
        self::assertNull($mensagem->mensagemRespondida);

        $resposta = Mensagem::factory()
            ->naConversa($conversa, $autor, 2)
            ->create(['mensagem_resposta_id' => $mensagem->id]);

        $resposta->load('mensagemRespondida');

        self::assertNotNull($resposta->mensagemRespondida);
        self::assertTrue($resposta->mensagemRespondida->is($mensagem));
        self::assertTrue($mensagem->respostas()->whereKey($resposta->id)->exists());
        self::assertSame(2, $conversa->mensagens()->count());
        self::assertSame(2, $autor->mensagensChat()->count());

        $outra = Mensagem::factory()->create();

        self::assertFalse($conversa->mensagens()->whereKey($outra->id)->exists());
    }

    #[Test]
    public function identifica_responsavel_pela_eliminacao_da_mensagem(): void
    {
        $mensagem = Mensagem::factory()->create();

        $moderador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $mensagem->conteudo = null;
        $mensagem->versao = 2;
        $mensagem->conteudo_eliminado_em = now();
        $mensagem->eliminado_por_id = $moderador->id;
        $mensagem->saveOrFail();
        $mensagem->load('responsavelEliminacao');

        self::assertNotNull($mensagem->responsavelEliminacao);
        self::assertTrue($mensagem->responsavelEliminacao->is($moderador));

        self::assertTrue(
            $moderador->mensagensChatEliminadas()->whereKey($mensagem->id)->exists(),
        );
    }

    #[Test]
    public function relaciona_denuncia_mensagem_denunciante_e_moderador(): void
    {
        $denuncia = DenunciaMensagem::factory()->create();
        $denuncia->load(['mensagem', 'denunciante', 'moderador']);

        self::assertNotNull($denuncia->mensagem);
        self::assertNotNull($denuncia->denunciante);
        self::assertNull($denuncia->moderador);

        self::assertTrue(
            $denuncia->mensagem->denuncias()->whereKey($denuncia->id)->exists(),
        );

        self::assertTrue(
            $denuncia->denunciante->denunciasMensagensEfetuadas()->whereKey($denuncia->id)->exists(),
        );

        $moderador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $denuncia->estado = EstadoDenunciaMensagem::Rejeitada;
        $denuncia->moderador_id = $moderador->id;
        $denuncia->decidida_em = now();
        $denuncia->saveOrFail();
        $denuncia->load('moderador');

        self::assertNotNull($denuncia->moderador);
        self::assertTrue($denuncia->moderador->is($moderador));

        self::assertTrue(
            $moderador->denunciasMensagensModeradas()->whereKey($denuncia->id)->exists(),
        );
    }

    #[Test]
    public function distingue_bloqueios_efetuados_dos_bloqueios_recebidos(): void
    {
        $bloqueio = BloqueioUtilizador::factory()->create();
        $bloqueio->load(['bloqueador', 'bloqueado']);

        $bloqueador = $bloqueio->bloqueador;
        $bloqueado = $bloqueio->bloqueado;

        self::assertNotNull($bloqueador);
        self::assertNotNull($bloqueado);

        self::assertTrue($bloqueador->bloqueiosChatEfetuados()->whereKey($bloqueio->id)->exists());
        self::assertTrue($bloqueado->bloqueiosChatRecebidos()->whereKey($bloqueio->id)->exists());
        self::assertFalse($bloqueador->bloqueiosChatRecebidos()->whereKey($bloqueio->id)->exists());
        self::assertFalse($bloqueado->bloqueiosChatEfetuados()->whereKey($bloqueio->id)->exists());
    }

    #[Test]
    public function nao_serializa_automaticamente_relacoes_privadas_carregadas(): void
    {
        $denuncia = DenunciaMensagem::factory()->create();
        $denuncia->load(['mensagem', 'denunciante', 'moderador']);

        $mensagem = $denuncia->mensagem;

        self::assertNotNull($mensagem);

        $mensagem->load(['conversa', 'autor', 'denuncias']);

        $conversa = $mensagem->conversa;
        $autor = $mensagem->autor;

        self::assertNotNull($conversa);
        self::assertNotNull($autor);

        ParticipanteConversa::factory()->paraConversa($conversa, $autor)->create();

        $conversa->load(['utilizadorInferior', 'utilizadorSuperior', 'participantes', 'mensagens']);

        $autor->load([
            'conversasPrivadasComoInferior',
            'conversasPrivadasComoSuperior',
            'participacoesConversas',
            'mensagensChat',
            'mensagensChatEliminadas',
            'denunciasMensagensEfetuadas',
            'denunciasMensagensModeradas',
            'bloqueiosChatEfetuados',
            'bloqueiosChatRecebidos',
        ]);

        foreach (array_keys($autor->getRelations()) as $relacao) {
            self::assertArrayNotHasKey($relacao, $autor->toArray());
            self::assertArrayNotHasKey(Str::snake($relacao), $autor->toArray());
        }

        self::assertArrayNotHasKey('mensagens', $conversa->toArray());
        self::assertArrayNotHasKey('participantes', $conversa->toArray());
        self::assertArrayNotHasKey('utilizador_inferior', $conversa->toArray());
        self::assertArrayNotHasKey('conteudo', $mensagem->toArray());
        self::assertArrayNotHasKey('denuncias', $mensagem->toArray());
        self::assertArrayNotHasKey('conversa', $mensagem->toArray());
        self::assertArrayNotHasKey('conteudo_denunciado', $denuncia->toArray());
        self::assertArrayNotHasKey('mensagem', $denuncia->toArray());
        self::assertArrayNotHasKey('denunciante', $denuncia->toArray());
    }
}
