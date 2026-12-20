<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comunicacao\PermissaoEmail;
use Database\Seeders\PermissaoEmailSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DescricaoPermissaoEmailMencoesTest extends TestCase
{
    use RefreshDatabase;

    private function obterMigracao(): Migration
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());

        return require database_path('migrations/2026_11_27_090600_atualizar_descricao_permissao_email_interacoes.php');
    }

    #[Test]
    public function atualiza_e_reverte_descricao_sem_alterar_preferencias(): void
    {
        $migracao = $this->obterMigracao();

        if (! method_exists($migracao, 'up') || ! method_exists($migracao, 'down')) {
            self::fail('A migração não possui os métodos obrigatórios.');
        }
        $this->seed(PermissaoEmailSeeder::class);
        $definicao = IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes;
        $permissao = PermissaoEmail::query()->where('identificador', $definicao->value)->firstOrFail();
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $utilizador->permissoesEmail()->attach($permissao->id);
        $quantidade = DB::table('permissoes_email')->count();

        $migracao->down();
        $descricaoAnterior = $permissao->refresh()->descricao;
        self::assertStringNotContainsString('mencionar', $descricaoAnterior);

        $migracao->up();
        $migracao->up();
        self::assertSame(
            'Receber e-mails quando alguém comentar ou avaliar uma publicação minha, responder a um comentário meu, lhe atribuir um gosto ou me mencionar num comentário, numa resposta ou numa descrição de secção.',
            $permissao->refresh()->descricao,
        );
        self::assertStringContainsString('mencionar', $permissao->descricao);
        self::assertSame('interacoes_nas_minhas_publicacoes', $permissao->identificador);
        self::assertSame($definicao->nome(), $permissao->nome);
        self::assertSame($definicao->ordem(), $permissao->ordem);
        $this->assertDatabaseCount('permissoes_email', $quantidade);
        self::assertTrue($utilizador->temPermissaoEmail($definicao->value));
        self::assertFalse($outro->temPermissaoEmail($definicao->value));

        $migracao->down();
        self::assertSame($descricaoAnterior, $permissao->refresh()->descricao);
        self::assertTrue($utilizador->temPermissaoEmail($definicao->value));
        self::assertFalse($outro->temPermissaoEmail($definicao->value));

        $this->seed(PermissaoEmailSeeder::class);
        self::assertSame($definicao->descricao(), $permissao->refresh()->descricao);
        self::assertTrue($utilizador->temPermissaoEmail($definicao->value));
    }

    #[Test]
    public function migracao_sem_catalogo_nao_cria_permissoes_e_seeder_materializa_descricao(): void
    {
        $migracao = $this->obterMigracao();

        if (! method_exists($migracao, 'up') || ! method_exists($migracao, 'down')) {
            self::fail('A migração não possui os métodos obrigatórios.');
        }
        $definicao = IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes;
        DB::table('permissoes_email')->where('identificador', $definicao->value)->delete();
        $quantidade = DB::table('permissoes_email')->count();

        $migracao->up();
        $this->assertDatabaseCount('permissoes_email', $quantidade);
        $this->assertDatabaseMissing('permissoes_email', ['identificador' => $definicao->value]);

        $this->seed(PermissaoEmailSeeder::class);
        $this->assertDatabaseHas('permissoes_email', [
            'identificador' => $definicao->value,
            'descricao' => $definicao->descricao(),
        ]);
    }
}
