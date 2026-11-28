<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoMencaoUtilizador;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class NotificacaoMencaoUtilizadorTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function comentario_notifica_apenas_destinatario_e_liga_ao_conteudo(): void
    {
        [$autor, $destinatario, $publicacao, $mencao] = $this->contexto();
        $notificacao = new NotificacaoMencaoUtilizador($mencao, $autor, $publicacao);

        self::assertSame(['database'], $notificacao->via($destinatario));
        self::assertSame([], $notificacao->via($autor));
        self::assertTrue($notificacao->shouldSend($destinatario, 'database'));
        self::assertFalse($notificacao->shouldSend($autor, 'database'));
        self::assertFalse($notificacao->shouldSend($destinatario, 'mail'));
        $dados = $notificacao->toArray($destinatario);
        self::assertSame('mencao_utilizador', $dados['tipo']);
        self::assertSame('Autor mencionou-te num comentário.', $dados['mensagem']);
        self::assertSame(route('metal-thursday.detalhes', [
            'metalThursday' => $publicacao->id,
            'comentario' => $mencao->comentario_id,
        ]), $dados['ligacao']);
    }

    #[Test]
    public function email_respeita_preferencia_e_revogacao_durante_espera(): void
    {
        [$autor, $destinatario, $publicacao, $mencao] = $this->contexto();
        $this->seed(PermissaoEmailSeeder::class);
        $permissao = PermissaoEmail::query()->where('identificador', IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes->value)->firstOrFail();
        $destinatario->permissoesEmail()->sync([$permissao->id]);
        $destinatario->load('permissoesEmail');
        $notificacao = new NotificacaoMencaoUtilizador($mencao, $autor, $publicacao);

        self::assertSame(['database', 'mail'], $notificacao->via($destinatario));
        self::assertTrue($notificacao->shouldSend($destinatario, 'mail'));
        self::assertSame('MetalThursday — Nova menção', $notificacao->toMail($destinatario)->subject);
        $destinatario->permissoesEmail()->detach();
        self::assertFalse($notificacao->shouldSend($destinatario, 'mail'));
        self::assertTrue($notificacao->shouldSend($destinatario, 'database'));
    }

    #[Test]
    public function suspensao_ou_perda_de_verificacao_invalida_entrega(): void
    {
        [$autor, $destinatario, $publicacao, $mencao] = $this->contexto();
        $notificacao = new NotificacaoMencaoUtilizador($mencao, $autor, $publicacao);

        DB::table('utilizadores')->where('id', $destinatario->id)->update([
            'suspenso_em' => now(),
            'motivo_suspensao' => 'Suspensão para validar a entrega tardia.',
            'suspenso_por_id' => $autor->id,
        ]);
        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
        self::assertFalse($notificacao->shouldSend($destinatario, 'mail'));
        DB::table('utilizadores')->where('id', $destinatario->id)->update([
            'suspenso_em' => null,
            'motivo_suspensao' => null,
            'suspenso_por_id' => null,
            'email_verified_at' => null,
        ]);
        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
    }

    #[Test]
    public function mencao_removida_ou_comentario_eliminado_invalida_entrega(): void
    {
        [$autor, $destinatario, $publicacao, $mencao] = $this->contexto();
        $notificacao = new NotificacaoMencaoUtilizador($mencao, $autor, $publicacao);

        DB::table('mencoes_comentarios')->where('id', $mencao->id)->update(['removida_em' => now(), 'ocorrencias' => '[]']);
        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
        DB::table('mencoes_comentarios')->where('id', $mencao->id)->update([
            'removida_em' => null,
            'ocorrencias' => json_encode($mencao->ocorrencias, JSON_THROW_ON_ERROR),
        ]);
        self::assertTrue($notificacao->shouldSend($destinatario, 'database'));
        DB::table('comentarios')->where('id', $mencao->comentario_id)->update(['deleted_at' => now()]);
        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
    }

    #[Test]
    public function seccao_tem_ligacao_propria_e_nao_notifica_antes_da_publicacao(): void
    {
        [$autor, $destinatario, $publicacao] = $this->contexto();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Nome']);
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($seccao, $autor, [
            ['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 5],
        ]));
        $mencao = MencaoSeccao::query()->where('seccao_metal_thursday_id', $seccao->id)->firstOrFail();
        $notificacao = new NotificacaoMencaoUtilizador($mencao, $autor, $publicacao);

        self::assertTrue($notificacao->shouldSend($destinatario, 'database'));
        self::assertSame(route('metal-thursday.detalhes', $publicacao).'#seccao-'.$seccao->id, $notificacao->toArray($destinatario)['ligacao']);
        $this->travelTo($publicacao->data->copy()->subDay());
        try {
            self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
        } finally {
            $this->travelBack();
        }
        $seccao->delete();
        self::assertFalse($notificacao->shouldSend($destinatario, 'database'));
    }

    /** @return array{Utilizador, Utilizador, MetalThursday, MencaoComentario} */
    private function contexto(): array
    {
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => '@Nome',
            'comentario_pai_id' => null,
        ]);
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, [
            ['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 5],
        ]));

        return [$autor, $destinatario, $publicacao, MencaoComentario::query()->where('comentario_id', $comentario->id)->firstOrFail()];
    }
}
