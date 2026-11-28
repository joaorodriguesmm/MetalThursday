<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Interacoes;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ServicoMencoesUtilizadoresTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function guarda_ocorrencias_unicode_e_distingue_nomes_iguais(): void
    {
        [$autor, $comentario] = $this->contexto('🤘 @Álvaro e @Álvaro.');
        $primeiro = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $segundo = Utilizador::factory()->create(['nome' => 'Álvaro']);

        $pendentes = $this->sincronizar($comentario, $autor, [
            $this->ocorrencia($segundo, 12, 7),
            $this->ocorrencia($primeiro, 2, 7),
        ]);

        self::assertSame([$primeiro->id, $segundo->id], $pendentes);
        $mencao = MencaoComentario::query()->where('utilizador_id', $primeiro->id)->firstOrFail();
        self::assertSame([['inicio' => 2, 'comprimento' => 7, 'texto' => '@Álvaro']], $mencao->ocorrencias);
        self::assertSame($comentario->id, $mencao->comentario->id);
        self::assertSame($primeiro->id, $mencao->utilizador->id);
        $this->assertDatabaseCount('mencoes_comentarios', 2);
    }

    #[Test]
    public function agrupa_ocorrencias_e_sincroniza_descricoes_de_seccoes(): void
    {
        [$autor, $comentario] = $this->contexto('@Nome e @Nome');
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($comentario->comentavel)->create([
            'descricao' => '@Nome e @Nome',
        ]);
        $dados = [$this->ocorrencia($destinatario, 8, 5), $this->ocorrencia($destinatario, 0, 5)];

        self::assertSame([$destinatario->id], $this->sincronizar($seccao, $autor, $dados));
        $mencao = MencaoSeccao::query()->firstOrFail();
        self::assertSame([0, 8], array_column($mencao->ocorrencias, 'inicio'));
        self::assertSame($seccao->id, $mencao->seccao->id);
        $this->assertDatabaseCount('mencoes_seccoes', 1);
        $this->assertDatabaseCount('mencoes_comentarios', 0);
    }

    #[Test]
    public function preserva_historico_e_nao_repete_destinatario_ja_notificado(): void
    {
        [$autor, $comentario] = $this->contexto('@Nome');
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $dados = [$this->ocorrencia($destinatario, 0, 5)];
        self::assertSame([$destinatario->id], $this->sincronizar($comentario, $autor, $dados));
        $mencao = MencaoComentario::query()->firstOrFail();
        DB::table('mencoes_comentarios')->where('id', $mencao->id)->update(['notificada_em' => now()]);
        self::assertSame([], $this->sincronizar($comentario, $autor, []));
        $mencao->refresh();
        self::assertNotNull($mencao->removida_em);
        self::assertSame([], $mencao->ocorrencias);
        self::assertSame([], $this->sincronizar($comentario, $autor, $dados));
        $mencao->refresh();
        self::assertNull($mencao->removida_em);
        self::assertNotNull($mencao->notificada_em);
        $this->assertDatabaseCount('mencoes_comentarios', 1);
    }

    #[Test]
    public function preserva_mencao_existente_apos_alteracao_de_nome(): void
    {
        [$autor, $comentario] = $this->contexto('@Nome');
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $this->sincronizar($comentario, $autor, [$this->ocorrencia($destinatario, 0, 5)]);
        $destinatario->updateOrFail(['nome' => 'Outro Nome']);
        DB::transaction(function () use ($comentario, $autor, $destinatario): void {
            $comentario->updateOrFail(['conteudo' => 'Olá @Nome!']);
            app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, [$this->ocorrencia($destinatario, 4, 5)]);
        });
        self::assertSame([['inicio' => 4, 'comprimento' => 5, 'texto' => '@Nome']], MencaoComentario::query()->firstOrFail()->ocorrencias);
    }

    #[Test]
    public function rejeita_identificadores_e_intervalos_manipulados(): void
    {
        [$autor, $comentario] = $this->contexto('@Nome e @Outro');
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $outro = Utilizador::factory()->create(['nome' => 'Outro']);
        foreach ([
            [['utilizador_id' => 999999999, 'inicio' => 0, 'comprimento' => 5]],
            [$this->ocorrencia($outro, 0, 5)],
            [$this->ocorrencia($destinatario, -1, 5)],
            [$this->ocorrencia($destinatario, 0, 99999)],
            [$this->ocorrencia($destinatario, 1, 4)],
            [$this->ocorrencia($destinatario, 0, 5), $this->ocorrencia($destinatario, 0, 5)],
            [['utilizador_id' => $destinatario->id, 'inicio' => '0', 'comprimento' => 5]],
            array_fill(0, 51, $this->ocorrencia($destinatario, 0, 5)),
        ] as $dados) {
            $this->confirmarRejeicao($comentario, $autor, $dados);
        }
        $this->assertDatabaseCount('mencoes_comentarios', 0);
    }

    #[Test]
    public function rejeita_mencoes_novas_a_contas_inelegiveis(): void
    {
        [$autor, $comentario] = $this->contexto('@Nome');
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create(['nome' => 'Nome']);
        $naoVerificado = Utilizador::factory()->naoVerificado()->create(['nome' => 'Nome']);
        $autor->updateOrFail(['nome' => 'Nome']);
        foreach ([$suspenso, $naoVerificado, $autor] as $destinatario) {
            $this->confirmarRejeicao($comentario, $autor, [$this->ocorrencia($destinatario, 0, 5)]);
        }
        $this->assertDatabaseCount('mencoes_comentarios', 0);
    }

    #[Test]
    public function rejeita_fragmentos_de_palavras_e_enderecos_de_email(): void
    {
        [$autor, $comentario] = $this->contexto('a@Nome @NomeExtra');
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $this->confirmarRejeicao($comentario, $autor, [$this->ocorrencia($destinatario, 1, 5)]);
        $this->confirmarRejeicao($comentario, $autor, [$this->ocorrencia($destinatario, 7, 5)]);
    }

    #[Test]
    public function preserva_conteudo_e_mencoes_quando_a_edicao_e_invalida(): void
    {
        [$autor, $comentario] = $this->contexto('@Nome');
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $dados = [$this->ocorrencia($destinatario, 0, 5)];
        $this->sincronizar($comentario, $autor, $dados);
        try {
            DB::transaction(function () use ($comentario, $autor, $dados): void {
                $comentario->updateOrFail(['conteudo' => 'Texto alterado']);
                app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, $dados);
            });
            self::fail('A edição inválida foi aceite.');
        } catch (ValidationException $excecao) {
            self::assertArrayHasKey('mencoes', $excecao->errors());
        }
        self::assertSame('@Nome', $comentario->refresh()->conteudo);
        self::assertSame('@Nome', MencaoComentario::query()->firstOrFail()->ocorrencias[0]['texto']);
    }

    /** @return array{Utilizador, Comentario} */
    private function contexto(string $texto): array
    {
        $autor = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => $texto,
            'comentario_pai_id' => null,
        ]);

        return [$autor, $comentario];
    }

    /** @return array{utilizador_id: int, inicio: int, comprimento: int} */
    private function ocorrencia(Utilizador $utilizador, int $inicio, int $comprimento): array
    {
        return ['utilizador_id' => $utilizador->id, 'inicio' => $inicio, 'comprimento' => $comprimento];
    }

    /** @param array<mixed> $dados
     * @return list<int>
     */
    private function sincronizar(Comentario|SeccaoMetalThursday $conteudo, Utilizador $autor, array $dados): array
    {
        return DB::transaction(static fn (): array => app(ServicoMencoesUtilizadores::class)->sincronizar($conteudo, $autor, $dados));
    }

    /** @param array<mixed> $dados */
    private function confirmarRejeicao(Comentario $comentario, Utilizador $autor, array $dados): void
    {
        try {
            $this->sincronizar($comentario, $autor, $dados);
            self::fail('A menção inválida foi aceite.');
        } catch (ValidationException $excecao) {
            self::assertArrayHasKey('mencoes', $excecao->errors());
        }
    }
}
