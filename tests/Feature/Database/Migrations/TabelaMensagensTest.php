<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a integridade persistente das mensagens.
 */
final class TabelaMensagensTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function possui_a_estrutura_necessaria(): void
    {
        self::assertTrue(Schema::hasColumns('mensagens', [
            'id',
            'conversa_id',
            'utilizador_id',
            'conteudo',
            'mensagem_resposta_id',
            'sequencia',
            'versao',
            'chave_submissao',
            'assinatura_submissao',
            'editado_em',
            'conteudo_eliminado_em',
            'eliminado_por_id',
            'created_at',
            'updated_at',
        ]));
    }

    #[Test]
    public function permite_mensagem_com_texto_e_quebras_de_linha(): void
    {
        $dados = $this->dadosMensagem();
        $dados['conteudo'] = "Primeira linha.\nSegunda linha.";

        DB::table('mensagens')->insert($dados);

        $this->assertDatabaseHas('mensagens', [
            ...$dados,
            'mensagem_resposta_id' => null,
            'editado_em' => null,
            'conteudo_eliminado_em' => null,
            'eliminado_por_id' => null,
        ]);
    }

    #[Test]
    public function permite_conteudo_com_2000_caracteres_unicode(): void
    {
        $dados = $this->dadosMensagem();
        $dados['conteudo'] = str_repeat('á', 2000);

        DB::table('mensagens')->insert($dados);

        $this->assertDatabaseHas('mensagens', $dados);
    }

    #[Test]
    public function permite_mensagens_com_mesma_sequencia_em_conversas_distintas(): void
    {
        $primeira = $this->dadosMensagem();
        $conversa = $this->criarConversaPrivada($primeira['utilizador_id']);

        $segunda = $this->dadosMensagem(
            $conversa,
            $primeira['utilizador_id'],
        );

        DB::table('mensagens')->insert($primeira);
        DB::table('mensagens')->insert($segunda);

        self::assertSame(2, DB::table('mensagens')->count());
    }

    #[Test]
    public function impede_repetir_sequencia_dentro_da_mesma_conversa(): void
    {
        $dados = $this->dadosMensagem();
        $identificador = DB::table('mensagens')->insertGetId($dados);

        DB::table('mensagens')->where('id', $identificador)->update([
            'versao' => 2,
            'editado_em' => now(),
        ]);

        $segunda = $this->dadosMensagem($dados['conversa_id']);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('mensagens')->insert($segunda);
    }

    #[Test]
    public function impede_repetir_versao_dentro_da_mesma_conversa(): void
    {
        $dados = $this->dadosMensagem();
        $identificador = DB::table('mensagens')->insertGetId($dados);

        DB::table('mensagens')->where('id', $identificador)->update([
            'versao' => 2,
            'editado_em' => now(),
        ]);

        $segunda = $this->dadosMensagem(
            conversa: $dados['conversa_id'],
            sequencia: 2,
        );

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('mensagens')->insert($segunda);
    }

    #[Test]
    public function impede_reutilizar_submissao_do_mesmo_autor_noutra_conversa(): void
    {
        $dados = $this->dadosMensagem();

        DB::table('mensagens')->insert($dados);

        $conversa = $this->criarConversaPrivada($dados['utilizador_id']);

        $segunda = $this->dadosMensagem(
            $conversa,
            $dados['utilizador_id'],
        );

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('mensagens')->insert([
            ...$segunda,
            'chave_submissao' => $dados['chave_submissao'],
        ]);
    }

    #[Test]
    public function permite_responder_a_mensagem_da_mesma_conversa(): void
    {
        $dados = $this->dadosMensagem();
        $identificador = DB::table('mensagens')->insertGetId($dados);

        $resposta = $this->dadosMensagem(
            conversa: $dados['conversa_id'],
            sequencia: 2,
        );

        DB::table('mensagens')->insert([
            ...$resposta,
            'mensagem_resposta_id' => $identificador,
        ]);

        $this->assertDatabaseHas('mensagens', [
            ...$resposta,
            'mensagem_resposta_id' => $identificador,
        ]);
    }

    #[Test]
    public function impede_responder_a_mensagem_de_outra_conversa(): void
    {
        $dados = $this->dadosMensagem();
        $identificador = DB::table('mensagens')->insertGetId($dados);
        $conversa = $this->criarConversaPrivada($dados['utilizador_id']);

        $resposta = $this->dadosMensagem(
            $conversa,
            $dados['utilizador_id'],
        );

        $this->expectException(QueryException::class);

        DB::table('mensagens')->insert([
            ...$resposta,
            'mensagem_resposta_id' => $identificador,
        ]);
    }

    #[Test]
    public function permite_editar_e_eliminar_conteudo_sem_perder_sequencia_e_respostas(): void
    {
        $dados = $this->dadosMensagem();
        $identificador = DB::table('mensagens')->insertGetId($dados);

        $resposta = $this->dadosMensagem(
            conversa: $dados['conversa_id'],
            sequencia: 2,
        );

        DB::table('mensagens')->insert([
            ...$resposta,
            'mensagem_resposta_id' => $identificador,
        ]);

        DB::table('mensagens')->where('id', $identificador)->update([
            'conteudo' => 'Conteúdo editado.',
            'versao' => 3,
            'editado_em' => now(),
        ]);

        $this->assertDatabaseHas('mensagens', [
            'id' => $identificador,
            'sequencia' => 1,
            'versao' => 3,
            'conteudo' => 'Conteúdo editado.',
        ]);

        DB::table('mensagens')->where('id', $identificador)->update([
            'conteudo' => null,
            'versao' => 4,
            'conteudo_eliminado_em' => now(),
            'eliminado_por_id' => $dados['utilizador_id'],
        ]);

        $this->assertDatabaseHas('mensagens', [
            'id' => $identificador,
            'sequencia' => 1,
            'versao' => 4,
            'conteudo' => null,
            'eliminado_por_id' => $dados['utilizador_id'],
            'chave_submissao' => $dados['chave_submissao'],
        ]);

        $this->assertDatabaseHas('mensagens', [
            ...$resposta,
            'mensagem_resposta_id' => $identificador,
        ]);
    }

    #[Test]
    #[DataProvider('casosInvalidos')]
    public function rejeita_mensagem_invalida(string $caso): void
    {
        $dados = $this->dadosMensagem();

        $alteracoes = match ($caso) {
            'vazia' => ['conteudo' => ''],
            'espacos' => ['conteudo' => " \n\t "],
            'extensa' => ['conteudo' => str_repeat('á', 2001)],
            'conteudo_nulo' => ['conteudo' => null],
            'eliminada_com_conteudo' => [
                'conteudo_eliminado_em' => now(),
                'eliminado_por_id' => $dados['utilizador_id'],
                'versao' => 2,
            ],
            'eliminada_sem_responsavel' => [
                'conteudo' => null,
                'conteudo_eliminado_em' => now(),
                'versao' => 2,
            ],
            'responsavel_sem_eliminacao' => [
                'eliminado_por_id' => $dados['utilizador_id'],
            ],
            'sequencia_zero' => ['sequencia' => 0, 'versao' => 0],
            'sequencia_negativa' => ['sequencia' => -1],
            'versao_inicial_invalida' => ['versao' => 2],
            'versao_anterior_sequencia' => [
                'sequencia' => 2,
                'versao' => 1,
                'editado_em' => now(),
            ],
            'edicao_sem_nova_versao' => ['editado_em' => now()],
            'eliminacao_sem_nova_versao' => [
                'conteudo' => null,
                'conteudo_eliminado_em' => now(),
                'eliminado_por_id' => $dados['utilizador_id'],
            ],
            'assinatura_invalida' => [
                'assinatura_submissao' => str_repeat('z', 64),
            ],
            'assinatura_curta' => ['assinatura_submissao' => 'abc'],
            'conversa_inexistente' => ['conversa_id' => PHP_INT_MAX],
            'autor_inexistente' => ['utilizador_id' => PHP_INT_MAX],
            'resposta_inexistente' => ['mensagem_resposta_id' => PHP_INT_MAX],
            'responsavel_inexistente' => [
                'conteudo' => null,
                'conteudo_eliminado_em' => now(),
                'eliminado_por_id' => PHP_INT_MAX,
                'versao' => 2,
            ],
        };

        $this->expectException(QueryException::class);

        DB::table('mensagens')->insert(
            array_replace($dados, $alteracoes),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function casosInvalidos(): array
    {
        return [
            'mensagem vazia' => ['vazia'],
            'apenas espacos' => ['espacos'],
            'mais de 2000 caracteres' => ['extensa'],
            'conteudo ativo nulo' => ['conteudo_nulo'],
            'conteudo eliminado ainda presente' => ['eliminada_com_conteudo'],
            'eliminacao sem responsavel' => ['eliminada_sem_responsavel'],
            'responsavel sem eliminacao' => ['responsavel_sem_eliminacao'],
            'sequencia zero' => ['sequencia_zero'],
            'sequencia negativa' => ['sequencia_negativa'],
            'versao inicial invalida' => ['versao_inicial_invalida'],
            'versao anterior a sequencia' => ['versao_anterior_sequencia'],
            'edicao sem nova versao' => ['edicao_sem_nova_versao'],
            'eliminacao sem nova versao' => ['eliminacao_sem_nova_versao'],
            'assinatura nao hexadecimal' => ['assinatura_invalida'],
            'assinatura curta' => ['assinatura_curta'],
            'conversa inexistente' => ['conversa_inexistente'],
            'autor inexistente' => ['autor_inexistente'],
            'resposta inexistente' => ['resposta_inexistente'],
            'responsavel inexistente' => ['responsavel_inexistente'],
        ];
    }

    #[Test]
    public function impede_eliminar_conversa_com_mensagens(): void
    {
        $dados = $this->dadosMensagem();

        DB::table('mensagens')->insert($dados);

        $this->expectException(QueryException::class);

        DB::table('conversas')
            ->where('id', $dados['conversa_id'])
            ->delete();
    }

    #[Test]
    public function impede_eliminar_autor_com_mensagens(): void
    {
        $dados = $this->dadosMensagem();

        DB::table('mensagens')->insert($dados);

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $dados['utilizador_id'])
            ->delete();
    }

    #[Test]
    public function impede_eliminar_fisicamente_mensagem_com_respostas(): void
    {
        $dados = $this->dadosMensagem();
        $identificador = DB::table('mensagens')->insertGetId($dados);

        $resposta = $this->dadosMensagem(
            conversa: $dados['conversa_id'],
            sequencia: 2,
        );

        DB::table('mensagens')->insert([
            ...$resposta,
            'mensagem_resposta_id' => $identificador,
        ]);

        $this->expectException(QueryException::class);

        DB::table('mensagens')
            ->where('id', $identificador)
            ->delete();
    }

    /**
     * @return array{
     *     conversa_id: int,
     *     utilizador_id: int,
     *     conteudo: string,
     *     sequencia: int,
     *     versao: int,
     *     chave_submissao: string,
     *     assinatura_submissao: string
     * }
     */
    private function dadosMensagem(
        ?int $conversa = null,
        ?int $utilizador = null,
        int $sequencia = 1,
    ): array {
        $conversa ??= (int) DB::table('conversas')
            ->where('chave', 'geral')
            ->value('id');

        $utilizador ??= Utilizador::factory()->create()->id;

        self::assertGreaterThan(0, $conversa);

        return [
            'conversa_id' => $conversa,
            'utilizador_id' => $utilizador,
            'conteudo' => 'Mensagem de teste.',
            'sequencia' => $sequencia,
            'versao' => $sequencia,
            'chave_submissao' => Str::uuid()->toString(),
            'assinatura_submissao' => hash('sha256', 'Mensagem de teste.'),
        ];
    }

    private function criarConversaPrivada(int $utilizador): int
    {
        $outro = Utilizador::factory()->create();

        $inferior = min($utilizador, $outro->id);
        $superior = max($utilizador, $outro->id);

        return (int) DB::table('conversas')->insertGetId([
            'tipo' => 'privada',
            'chave' => "privada:{$inferior}:{$superior}",
            'nome' => null,
            'utilizador_inferior_id' => $inferior,
            'utilizador_superior_id' => $superior,
        ]);
    }
}
