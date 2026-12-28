<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Utilizadores\ServicoLigacaoPerfilMembro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LigacoesPerfilMembroTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );
    }

    #[Test]
    public function gera_ligacoes_sem_consultas_adicionais(): void
    {
        $ativo = Utilizador::factory()->create();
        $suspenso = Utilizador::factory()->suspensoPor($ativo)->create();
        $pendente = Utilizador::factory()->naoVerificado()->create();

        $parcial = Utilizador::query()
            ->select(['id', 'nome'])
            ->findOrFail($ativo->id);

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            self::assertSame(
                route('utilizadores.perfil', $ativo->id),
                ServicoLigacaoPerfilMembro::obterEndereco($ativo),
            );

            foreach ([$suspenso, $pendente, $parcial, null] as $utilizador) {
                self::assertNull(
                    ServicoLigacaoPerfilMembro::obterEndereco($utilizador),
                );
            }

            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    #[Test]
    public function apresenta_ligacoes_nas_vistas_das_publicacoes(): void
    {
        $this->withoutVite();

        $visitante = Utilizador::factory()->create();
        $autor = Utilizador::factory()->create(['nome' => 'Autor comunitário']);
        $nomeado = Utilizador::factory()->create(['nome' => 'Próximo membro']);

        $publicacao = MetalThursday::factory()
            ->comAutor($autor)
            ->comProximoNomeado($nomeado)
            ->create();

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)
            ->comDetalhes()
            ->create();

        $this->actingAs($visitante, 'sessao');

        $ligacaoAutor = 'href="'.route('utilizadores.perfil', $autor->id).'"';
        $ligacaoNomeado = 'href="'.route('utilizadores.perfil', $nomeado->id).'"';

        foreach ([
            route('inicio', ['vista' => 'completa']),
            route('metal-thursday.detalhes', $publicacao),
        ] as $endereco) {
            $this->get($endereco)
                ->assertOk()
                ->assertSeeHtml($ligacaoAutor)
                ->assertSeeHtml($ligacaoNomeado);
        }

        $this->get(route('inicio', ['vista' => 'simplificada']))
            ->assertOk()
            ->assertSeeHtml($ligacaoAutor);

        DB::table('utilizadores')->where('id', $autor->id)
            ->update([
                'suspenso_em' => now(),
                'motivo_suspensao' => 'Suspensão criada para testes.',
                'suspenso_por_id' => $visitante->id,
            ]);

        DB::table('utilizadores')->where('id', $nomeado->id)
            ->update(['email_verified_at' => null]);

        $this->get(route('metal-thursday.detalhes', $publicacao))
            ->assertOk()
            ->assertSee('Autor comunitário')
            ->assertSee('Próximo membro')
            ->assertDontSeeHtml($ligacaoAutor)
            ->assertDontSeeHtml($ligacaoNomeado);
    }

    #[Test]
    public function apresenta_ligacoes_nos_comentarios_e_respostas(): void
    {
        Notification::fake();

        $autor = Utilizador::factory()->create(['nome' => 'Autor do comentário']);
        $visitante = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $parametros = [
            'tipoComentavel' => 'metal-thursday',
            'identificadorComentavel' => $publicacao->id,
        ];

        $ligacao = 'href="'.route('utilizadores.perfil', $autor->id).'"';

        $html = $this->actingAs($autor, 'sessao')
            ->postJson(route('comentarios.guardar', $parametros), [
                'conteudo' => 'Comentário comunitário.',
            ])
            ->assertCreated()
            ->json('comentario_html');

        self::assertIsString($html);
        self::assertStringContainsString($ligacao, $html);

        $comentario = Comentario::query()->sole();

        $html = $this->postJson(
            route('comentarios.respostas.guardar', $comentario),
            ['conteudo' => 'Resposta comunitária.'],
        )->assertCreated()->json('comentario_html');

        self::assertIsString($html);
        self::assertStringContainsString($ligacao, $html);

        DB::table('utilizadores')->where('id', $autor->id)
            ->update([
                'suspenso_em' => now(),
                'motivo_suspensao' => 'Suspensão criada para testes.',
                'suspenso_por_id' => $visitante->id,
            ]);

        $html = $this->actingAs($visitante, 'sessao')
            ->getJson(route('comentarios.indice', $parametros))
            ->assertOk()
            ->json('comentarios_html');

        self::assertIsString($html);
        self::assertStringContainsString('Autor do comentário', $html);
        self::assertStringNotContainsString($ligacao, $html);

        $html = $this->getJson(
            route('comentarios.respostas.indice', $comentario),
        )->assertOk()->json('respostas.0.comentario_html');

        self::assertIsString($html);
        self::assertStringNotContainsString($ligacao, $html);
    }

    #[Test]
    public function respeita_disponibilidade_dos_perfis_nas_reacoes(): void
    {
        $ativo = Utilizador::factory()->create(['nome' => 'A Ativo']);

        $suspenso = Utilizador::factory()
            ->suspensoPor($ativo)
            ->create(['nome' => 'B Suspenso']);

        $pendente = Utilizador::factory()
            ->naoVerificado()
            ->create(['nome' => 'C Pendente']);

        $publicacao = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)
            ->comDetalhes()
            ->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $ativo->id,
            'conteudo' => 'Comentário com reações.',
            'comentario_pai_id' => null,
        ]);

        foreach ([$ativo, $suspenso, $pendente] as $membro) {
            $dados = [
                'utilizador_id' => $membro->id,
                'tipo_reacao' => 'metal',
            ];

            $publicacao->reacoes()->create($dados);
            $seccao->reacoes()->create($dados);
            $comentario->gostos()->create($dados);
        }

        $esperado = [
            [
                'nome' => 'A Ativo',
                'endereco' => route('utilizadores.perfil', $ativo->id),
            ],
            [
                'nome' => 'B Suspenso',
                'endereco' => null,
            ],
            [
                'nome' => 'C Pendente',
                'endereco' => null,
            ],
        ];

        $this->actingAs($ativo, 'sessao');

        foreach ([
            "/reacoes-conteudos/metal-thursday/{$publicacao->id}/utilizadores",
            "/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}/utilizadores",
            route('comentarios.utilizadores-gosto', $comentario),
        ] as $endereco) {
            $this->getJson($endereco)
                ->assertOk()
                ->assertJsonPath('perfis_por_reacao.metal', $esperado)
                ->assertJsonPath('utilizadores_por_reacao.metal', [
                    'A Ativo',
                    'B Suspenso',
                    'C Pendente',
                ]);
        }
    }
}
