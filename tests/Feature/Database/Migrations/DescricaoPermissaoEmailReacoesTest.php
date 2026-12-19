<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DescricaoPermissaoEmailReacoesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function migracoesDescricoes(): array
    {
        $descricaoGostos = 'Receber e-mails quando alguém comentar ou avaliar uma publicação minha, responder a um comentário meu, lhe atribuir um gosto ou me mencionar num comentário, numa resposta ou numa descrição de secção.';

        $descricaoPositivas = 'Receber e-mails quando alguém comentar ou avaliar uma publicação minha, responder a um comentário meu, reagir positivamente a conteúdos meus ou me mencionar num comentário, numa resposta ou numa descrição de secção.';

        $descricaoTodas = 'Receber e-mails quando alguém comentar ou avaliar uma publicação minha, responder a um comentário meu, reagir a conteúdos meus ou me mencionar num comentário, numa resposta ou numa descrição de secção.';

        return [
            'Migração inicial das reações' => [
                '2026_12_19_070000_atualizar_descricao_permissao_email_reacoes.php',
                $descricaoGostos,
                $descricaoPositivas,
            ],
            'Uniformização das reações' => [
                '2026_12_19_103000_uniformizar_descricao_permissao_email_reacoes.php',
                $descricaoPositivas,
                $descricaoTodas,
            ],
        ];
    }

    #[Test]
    #[DataProvider('migracoesDescricoes')]
    public function atualiza_descricao_preservando_permissao_e_preferencias(
        string $ficheiro,
        string $descricaoAnterior,
        string $descricaoNova,
    ): void {
        $permissao = IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes;

        $caminho = database_path('migrations/'.$ficheiro);

        self::assertFileExists($caminho);

        $migracao = require $caminho;
        self::assertInstanceOf(Migration::class, $migracao);

        if (! method_exists($migracao, 'up') || ! method_exists($migracao, 'down')) {
            self::fail('A migração não possui os métodos obrigatórios.');
        }

        DB::table('permissoes_email')->updateOrInsert(
            ['identificador' => $permissao->value],
            [
                'nome' => $permissao->nome(),
                'descricao' => $descricaoAnterior,
                'ordem' => $permissao->ordem(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $consulta = DB::table('permissoes_email')
            ->where('identificador', $permissao->value);

        $identificador = $consulta->value('id');
        self::assertIsInt($identificador);

        $utilizador = Utilizador::factory()->create();

        $preferencia = [
            'utilizador_id' => $utilizador->id,
            'permissao_email_id' => $identificador,
        ];

        DB::table('permissao_email_utilizador')
            ->insertOrIgnore($preferencia);

        $migracao->up();

        self::assertSame($identificador, $consulta->value('id'));
        self::assertSame($descricaoNova, $consulta->value('descricao'));

        $this->assertDatabaseHas('permissao_email_utilizador', $preferencia);

        $migracao->down();

        self::assertSame($identificador, $consulta->value('id'));
        self::assertSame($descricaoAnterior, $consulta->value('descricao'));

        $this->assertDatabaseHas('permissao_email_utilizador', $preferencia);
    }
}
