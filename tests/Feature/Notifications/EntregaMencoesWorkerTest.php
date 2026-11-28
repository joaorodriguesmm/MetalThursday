<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoMencaoUtilizador;
use App\Notifications\NotificacaoMetalThursdayCriada;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use App\Servicos\MetalThursday\ServicoNotificacaoPublicacaoMetalThursday;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EntregaMencoesWorkerTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => DB::getDefaultConnection(),
            'queue.connections.database.queue' => 'mencoes_teste',
            'mail.default' => 'mencoes_teste',
            'mail.mailers.mencoes_teste.transport' => 'array',
            'mail.from.address' => 'teste@example.com',
            'mail.from.name' => 'MetalThursday',
        ]);

        $this->seed(PermissaoEmailSeeder::class);
    }

    /** @return array<string, array{string, bool, int, int}> */
    public static function estadosNaEntrega(): array
    {
        return [
            'permissao mantida' => ['mantida', true, 1, 1],
            'sem permissao' => ['mantida', false, 1, 0],
            'permissao revogada' => ['revogada', true, 1, 0],
            'mencao removida' => ['removida', true, 1, 1],
            'comentario eliminado' => ['eliminado', true, 0, 0],
            'destinatario suspenso' => ['suspenso', true, 0, 0],
            'verificacao perdida' => ['nao_verificado', true, 0, 0],
        ];
    }

    #[Test]
    #[DataProvider('estadosNaEntrega')]
    public function worker_entrega_mencao_de_comentario_conforme_estado_atual(
        string $estado,
        bool $autorizarEmail,
        int $avisosEsperados,
        int $emailsEsperados,
    ): void {
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($alvo)->create();
        $permissao = $this->permissao(IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes);
        if ($autorizarEmail) {
            $alvo->permissoesEmail()->attach($permissao->id);
        }

        $url = route('comentarios.guardar', [
            'tipoComentavel' => 'metal-thursday',
            'identificadorComentavel' => $publicacao->id,
        ]);
        $dados = [
            'conteudo' => '@Álvaro conteúdo reservado ao site.',
            'mencoes' => [['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 7]],
            'chave_submissao' => (string) Str::uuid(),
        ];
        $this->actingAs($autor, 'sessao')->postJson($url, $dados)->assertCreated();
        $this->postJson($url, $dados)->assertCreated();
        $comentario = Comentario::query()->sole();
        $mencao = MencaoComentario::query()->sole();
        self::assertNotNull($mencao->notificada_em);
        $this->assertDatabaseCount('trabalhos_fila', $autorizarEmail ? 2 : 1);
        self::assertSame(0, $alvo->notifications()->count());

        match ($estado) {
            'revogada' => $alvo->permissoesEmail()->detach($permissao->id),
            'removida' => $this->patchJson(route('comentarios.atualizar', $comentario), [
                'conteudo' => $dados['conteudo'], 'mencoes' => [],
            ])->assertOk(),
            'eliminado' => $this->deleteJson(route('comentarios.eliminar', $comentario))->assertSuccessful(),
            'suspenso' => DB::table('utilizadores')->where('id', $alvo->id)->update([
                'suspenso_em' => now(), 'motivo_suspensao' => 'Suspensão de teste.', 'suspenso_por_id' => $autor->id,
            ]),
            'nao_verificado' => DB::table('utilizadores')->where('id', $alvo->id)->update(['email_verified_at' => null]),
            default => null,
        };

        $this->processarFila($autorizarEmail ? 2 : 1, $alvo, $avisosEsperados, $emailsEsperados);
        self::assertSame($avisosEsperados, $alvo->notifications()->count());
        self::assertSame(0, $autor->notifications()->count());
        if ($avisosEsperados === 1) {
            $aviso = $alvo->notifications()->where('type', NotificacaoMencaoUtilizador::class)->sole();
            if ($estado === 'removida') {
                self::assertSame('interacao_utilizador', $aviso->data['tipo']);
                self::assertSame('comentou', $aviso->data['acao']);
                self::assertArrayNotHasKey('identificador_mencao', $aviso->data);
            } else {
                self::assertSame($mencao->id, $aviso->data['identificador_mencao']);
            }
            self::assertSame($autor->id, $aviso->data['identificador_causador']);
            self::assertSame(route('metal-thursday.detalhes', [
                'metalThursday' => $publicacao->id, 'comentario' => $comentario->id,
            ]), $aviso->data['ligacao']);
            self::assertStringNotContainsString('conteúdo reservado ao site', $aviso->data['mensagem']);
        }
    }

    #[Test]
    public function worker_entrega_mencao_de_resposta_sem_aviso_redundante(): void
    {
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $pai = $publicacao->comentarios()->create(['utilizador_id' => $alvo->id, 'conteudo' => 'Comentário inicial.']);
        $alvo->permissoesEmail()->attach($this->permissao(IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes)->id);
        $this->actingAs($autor, 'sessao')->postJson(route('comentarios.respostas.guardar', $pai), [
            'conteudo' => '@Álvaro',
            'mencoes' => [['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 7]],
        ])->assertCreated();
        $resposta = Comentario::query()->where('comentario_pai_id', $pai->id)->sole();
        $this->processarFila(2, $alvo, 1, 1);
        self::assertSame(1, $alvo->notifications()->count());
        $aviso = $alvo->notifications()->where('type', NotificacaoMencaoUtilizador::class)->sole();
        self::assertSame(route('metal-thursday.detalhes', [
            'metalThursday' => $publicacao->id, 'comentario' => $resposta->id,
        ]), $aviso->data['ligacao']);
    }

    #[Test]
    public function worker_entrega_mencao_de_publicacao_com_preferencia_de_novas_publicacoes(): void
    {
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $nomeado = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');
        $publicacao = MetalThursday::factory()->comAutor($autor)->comProximoNomeado($nomeado)->create(['criado_por_id' => $autor->id]);
        $alvo->permissoesEmail()->attach($this->permissao(IdentificadorPermissaoEmail::NovasPublicacoes)->id);
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Álvaro']);
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($seccao, $autor, [
            ['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 7],
        ]));
        $servico = app(ServicoNotificacaoPublicacaoMetalThursday::class);
        self::assertTrue($servico->processar($publicacao));
        self::assertFalse($servico->processar($publicacao));
        $this->processarFila(2, $alvo, 1, 1);
        self::assertSame(1, $alvo->notifications()->count());
        self::assertSame(0, $alvo->notifications()->where('type', NotificacaoMetalThursdayCriada::class)->count());
        $aviso = $alvo->notifications()->where('type', NotificacaoMencaoUtilizador::class)->sole();
        self::assertSame(MencaoSeccao::query()->sole()->id, $aviso->data['identificador_mencao']);
        self::assertSame(route('metal-thursday.detalhes', ['metalThursday' => $publicacao->id]).'#seccao-'.$seccao->id, $aviso->data['ligacao']);
    }

    /** @return array<string, array{string, IdentificadorPermissaoEmail, int, int}> */
    public static function estadosAvisoSubstituido(): array
    {
        return [
            'mencao removida' => ['removida', IdentificadorPermissaoEmail::NovasPublicacoes, 1, 1],
            'seccao eliminada' => ['seccao', IdentificadorPermissaoEmail::NovasPublicacoes, 1, 1],
            'apenas interacoes pessoais' => ['removida', IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes, 1, 0],
            'preferencia de publicacoes revogada' => ['revogada', IdentificadorPermissaoEmail::NovasPublicacoes, 1, 0],
            'publicacao eliminada' => ['eliminada', IdentificadorPermissaoEmail::NovasPublicacoes, 0, 0],
            'data de publicacao alterada' => ['reagendada', IdentificadorPermissaoEmail::NovasPublicacoes, 0, 0],
        ];
    }

    #[Test]
    #[DataProvider('estadosAvisoSubstituido')]
    public function worker_preserva_aviso_geral_apenas_quando_a_publicacao_continua_valida(
        string $estado,
        IdentificadorPermissaoEmail $preferencia,
        int $avisosEsperados,
        int $emailsEsperados,
    ): void {
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $nomeado = Utilizador::factory()->create();
        $this->actingAs($autor, 'sessao');
        $publicacao = MetalThursday::factory()->comAutor($autor)->comProximoNomeado($nomeado)->create(['criado_por_id' => $autor->id]);
        $permissao = $this->permissao($preferencia);
        $alvo->permissoesEmail()->attach($permissao->id);
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Álvaro']);
        $servico = app(ServicoMencoesUtilizadores::class);
        DB::transaction(fn () => $servico->sincronizar($seccao, $autor, [
            ['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 7],
        ]));
        self::assertTrue(app(ServicoNotificacaoPublicacaoMetalThursday::class)->processar($publicacao));
        $this->assertDatabaseCount('trabalhos_fila', 2);

        DB::transaction(fn () => $servico->sincronizar($seccao, $autor, []));

        match ($estado) {
            'seccao' => $seccao->delete(),
            'revogada' => $alvo->permissoesEmail()->detach($permissao->id),
            'eliminada' => $publicacao->delete(),
            'reagendada' => DB::table('metal_thursdays')->where('id', $publicacao->id)->update([
                'data' => $publicacao->data->subDays(7)->format('Y-m-d'),
            ]),
            default => null,
        };

        $this->processarFila(2, $alvo, $avisosEsperados, $emailsEsperados);
        self::assertSame($avisosEsperados, $alvo->notifications()->count());
        if ($avisosEsperados === 1) {
            $aviso = $alvo->notifications()->sole();
            self::assertSame('metal_thursday_criada', $aviso->data['tipo']);
            self::assertSame($publicacao->id, $aviso->data['identificador_metal_thursday']);
            self::assertSame(route('metal-thursday.detalhes', ['metalThursday' => $publicacao->id]), $aviso->data['ligacao']);
            self::assertArrayNotHasKey('identificador_mencao', $aviso->data);
            self::assertArrayNotHasKey('identificador_causador', $aviso->data);
            self::assertSame('Uma nova MetalThursday está disponível.', $aviso->data['mensagem']);
        }
    }

    /** @return array<string, array{string, int}> */
    public static function contextosInteracaoSubstituida(): array
    {
        return [
            'resposta valida' => ['resposta', 1],
            'comentario pai eliminado' => ['pai_eliminado', 0],
            'terceiro mencionado' => ['terceiro', 0],
            'mencao introduzida na edicao' => ['edicao', 0],
        ];
    }

    #[Test]
    #[DataProvider('contextosInteracaoSubstituida')]
    public function worker_preserva_apenas_interacao_original_valida(
        string $contexto,
        int $avisosEsperados,
    ): void {
        $autor = Utilizador::factory()->create();
        $alvo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $alvo->permissoesEmail()->attach($this->permissao(IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes)->id);
        $this->actingAs($autor, 'sessao');
        $dados = [
            'conteudo' => '@Álvaro',
            'mencoes' => [['utilizador_id' => $alvo->id, 'inicio' => 0, 'comprimento' => 7]],
        ];

        if (in_array($contexto, ['resposta', 'pai_eliminado'], true)) {
            $pai = $publicacao->comentarios()->create(['utilizador_id' => $alvo->id, 'conteudo' => 'Comentário inicial.']);
            $this->postJson(route('comentarios.respostas.guardar', $pai), $dados)->assertCreated();
            $comentario = Comentario::query()->where('comentario_pai_id', $pai->id)->sole();
            if ($contexto === 'pai_eliminado') {
                $pai->delete();
            }
        } elseif ($contexto === 'edicao') {
            $comentario = $publicacao->comentarios()->create(['utilizador_id' => $autor->id, 'conteudo' => 'Comentário inicial.']);
            $this->patchJson(route('comentarios.atualizar', $comentario), $dados)->assertOk();
        } else {
            $this->postJson(route('comentarios.guardar', [
                'tipoComentavel' => 'metal-thursday',
                'identificadorComentavel' => $publicacao->id,
            ]), $dados)->assertCreated();
            $comentario = Comentario::query()->sole();
        }

        // A remoção via HTTP exige que o contexto ainda esteja disponível.
        DB::transaction(fn () => app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, []));
        $this->processarFila(2, $alvo, $avisosEsperados, $avisosEsperados);
        self::assertSame($avisosEsperados, $alvo->notifications()->count());
        if ($avisosEsperados === 1) {
            $aviso = $alvo->notifications()->sole();
            self::assertSame('interacao_utilizador', $aviso->data['tipo']);
            self::assertSame('respondeu', $aviso->data['acao']);
            self::assertArrayNotHasKey('identificador_mencao', $aviso->data);
            self::assertSame(route('metal-thursday.detalhes', [
                'metalThursday' => $publicacao->id, 'comentario' => $comentario->id,
            ]), $aviso->data['ligacao']);
        }
    }

    private function permissao(IdentificadorPermissaoEmail $identificador): PermissaoEmail
    {
        return PermissaoEmail::query()->where('identificador', $identificador->value)->sole();
    }

    private function processarFila(int $total, Utilizador $alvo, int $avisosEsperados, int $emailsEsperados): void
    {
        $this->assertDatabaseCount('trabalhos_fila', $total);
        $entregas = [];
        $emails = 0;
        Event::listen(NotificationSent::class, static function (NotificationSent $evento) use (&$entregas): void {
            if ($evento->notifiable instanceof Utilizador) {
                $entregas[] = $evento->notifiable->id.':'.$evento->channel;
            }
        });
        Event::listen(MessageSent::class, static function () use (&$emails): void {
            $emails++;
        });

        $worker = app('queue.worker');
        self::assertInstanceOf(Worker::class, $worker);
        for ($indice = 0; $indice < $total; $indice++) {
            $worker->runNextJob('database', 'mencoes_teste', new WorkerOptions(sleep: 0, maxTries: 1));
        }

        $this->assertDatabaseCount('trabalhos_fila', 0);
        $this->assertDatabaseCount('trabalhos_fila_falhados', 0);
        $esperadas = [];
        if ($avisosEsperados === 1) {
            $esperadas[] = $alvo->id.':database';
        }
        if ($emailsEsperados === 1) {
            $esperadas[] = $alvo->id.':mail';
        }
        self::assertEqualsCanonicalizing($esperadas, $entregas);
        self::assertSame($emailsEsperados, $emails);
    }
}
