<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\Comum\Ligacao;
use App\Models\Musica\Artista;
use App\Models\Musica\Genero;
use App\Servicos\Utilizadores\ServicoAtualizacaoPerfilMembro;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class ServicoAtualizacaoPerfilMembroTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function atualiza_informacoes_sem_alterar_dados_da_conta(): void
    {
        $membro = Utilizador::factory()->create();

        $nome = $membro->nome;
        $email = $membro->email;
        $password = $membro->password;
        $papel = $membro->papel;
        $disponibilidade = $membro->disponivel_para_nomeacao;

        $membro->partilhar_data_nascimento = true;
        $membro->partilhar_estatisticas_pessoais = true;
        $membro->partilhar_musicas_favoritas = true;
        $membro->saveOrFail();

        $this->servico()->atualizar(
            $membro,
            "  Apresentação pessoal.\r\nPreferências musicais.  ",
            '  Vila   Real  ',
            '1990-05-15',
            ['Doom Metal', 'Género independente'],
            ['Katatonia', 'Banda independente'],
            [
                [
                    'titulo' => ' Perfil   musical ',
                    'url' => 'https://example.com/perfil',
                ],
            ],
        );

        $membro->refresh();

        self::assertSame("Apresentação pessoal.\nPreferências musicais.", $membro->biografia);
        self::assertSame('Vila Real', $membro->localidade);
        self::assertSame('1990-05-15', $membro->data_nascimento?->toDateString());
        self::assertSame(['Doom Metal', 'Género independente'], $membro->generos_preferidos);
        self::assertSame(['Katatonia', 'Banda independente'], $membro->bandas_preferidas);

        $this->assertDatabaseHas('ligacoes', [
            'tipo_ligavel' => 'utilizador',
            'ligavel_id' => $membro->id,
            'titulo' => 'Perfil musical',
            'url' => 'https://example.com/perfil',
            'ordem' => 1,
        ]);

        self::assertSame($nome, $membro->nome);
        self::assertSame($email, $membro->email);
        self::assertSame($password, $membro->password);
        self::assertSame($papel, $membro->papel);
        self::assertSame($disponibilidade, $membro->disponivel_para_nomeacao);
        self::assertTrue($membro->hasVerifiedEmail());
        self::assertTrue($membro->partilhar_data_nascimento);
        self::assertTrue($membro->partilhar_estatisticas_pessoais);
        self::assertTrue($membro->partilhar_musicas_favoritas);
        self::assertNull($membro->membro_desde);
    }

    #[Test]
    public function remove_apenas_preferencias_e_ligacoes_do_proprio_membro(): void
    {
        $membro = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $genero = Genero::factory()->comNome('Doom Metal')->create();
        $artista = Artista::factory()->comNome('Katatonia')->create();

        foreach ([$membro, $outro] as $utilizador) {
            $this->servico()->atualizar(
                $utilizador,
                'Biografia',
                'Localidade',
                '1990-05-15',
                ['Doom Metal'],
                ['Katatonia'],
                $this->ligacoes(),
            );
        }

        $this->servico()->atualizar(
            $membro, ' ', ' ', null, [], [], [],
        );

        $membro->refresh();
        $outro->refresh();

        self::assertNull($membro->biografia);
        self::assertNull($membro->localidade);
        self::assertNull($membro->data_nascimento);
        self::assertSame([], $membro->generos_preferidos);
        self::assertSame([], $membro->bandas_preferidas);
        self::assertSame(0, $membro->ligacoes()->count());

        self::assertSame('Biografia', $outro->biografia);
        self::assertSame('Localidade', $outro->localidade);
        self::assertSame('1990-05-15', $outro->data_nascimento?->toDateString());
        self::assertSame(['Doom Metal'], $outro->generos_preferidos);
        self::assertSame(['Katatonia'], $outro->bandas_preferidas);
        self::assertSame(2, $outro->ligacoes()->count());

        $this->assertDatabaseHas('generos', ['id' => $genero->id]);
        $this->assertDatabaseHas('artistas', ['id' => $artista->id]);
    }

    #[Test]
    public function preserva_ligacoes_quando_o_conteudo_nao_muda(): void
    {
        $membro = Utilizador::factory()->create();

        $this->servico()->atualizar(
            $membro, null, null, null, [], [], $this->ligacoes(),
        );

        $identificadores = $membro->ligacoes()->get()->modelKeys();

        $this->servico()->atualizar(
            $membro, null, null, null, [], [], $this->ligacoes(),
        );

        self::assertSame(
            $identificadores,
            $membro->ligacoes()->get()->modelKeys(),
        );

        self::assertSame(2, $membro->ligacoes()->count());
    }

    #[Test]
    public function atualiza_a_ordem_das_ligacoes(): void
    {
        $membro = Utilizador::factory()->create();

        $this->servico()->atualizar(
            $membro, null, null, null, [], [], $this->ligacoes(),
        );

        $this->servico()->atualizar(
            $membro, null, null, null, [], [], array_reverse($this->ligacoes()),
        );

        self::assertSame(
            ['Segunda ligação', 'Primeira ligação'],
            $membro->ligacoes()->pluck('titulo')->all(),
        );

        self::assertSame(
            [1, 2],
            $membro->ligacoes()->get()->pluck('ordem')->all(),
        );
    }

    #[Test]
    public function aceita_preferencias_ausentes_do_catalogo_sem_criar_entidades(): void
    {
        $membro = Utilizador::factory()->create();

        $totalGeneros = DB::table('generos')->count();
        $totalArtistas = DB::table('artistas')->count();

        $this->servico()->atualizar(
            $membro,
            'Biografia',
            null,
            null,
            ['Género musical independente'],
            ['Banda musical independente'],
            [],
        );

        $membro->refresh();

        self::assertSame(['Género musical independente'], $membro->generos_preferidos);
        self::assertSame(['Banda musical independente'], $membro->bandas_preferidas);

        self::assertSame($totalGeneros, DB::table('generos')->count());
        self::assertSame($totalArtistas, DB::table('artistas')->count());
    }

    #[Test]
    public function rejeita_alteracao_quando_o_membro_perdeu_acesso(): void
    {
        $responsavel = Utilizador::factory()->create();
        $suspenso = Utilizador::factory()->create();
        $naoVerificado = Utilizador::factory()->create();

        DB::table('utilizadores')->where('id', $suspenso->id)->update([
            'suspenso_em' => now(),
            'motivo_suspensao' => 'Suspensão de teste',
            'suspenso_por_id' => $responsavel->id,
        ]);

        DB::table('utilizadores')->where('id', $naoVerificado->id)->update([
            'email_verified_at' => null,
        ]);

        foreach ([$suspenso, $naoVerificado] as $membro) {
            try {
                $this->servico()->atualizar(
                    $membro,
                    'Alteração indevida',
                    null,
                    '1990-05-15',
                    ['Doom Metal'],
                    ['Katatonia'],
                    $this->ligacoes(),
                );

                self::fail('O pedido deveria ter sido rejeitado.');
            } catch (AuthorizationException) {
                $membro->refresh();

                self::assertNull($membro->biografia);
                self::assertNull($membro->data_nascimento);
                self::assertNull($membro->generos_preferidos);
                self::assertNull($membro->bandas_preferidas);
                self::assertSame(0, $membro->ligacoes()->count());
            }
        }
    }

    #[Test]
    public function reverte_todas_as_alteracoes_quando_a_persistencia_falha(): void
    {
        $membro = Utilizador::factory()->create();

        $this->servico()->atualizar(
            $membro,
            'Biografia original',
            'Localidade original',
            '1990-05-15',
            ['Doom Metal'],
            ['Katatonia'],
            $this->ligacoes(),
        );

        $ligacoesOriginais = $membro->ligacoes()->get()->modelKeys();

        Ligacao::creating(static function (Ligacao $ligacao): void {
            if ($ligacao->url === 'https://example.com/falha') {
                throw new RuntimeException('Falha simulada na persistência.');
            }
        });

        try {
            $this->servico()->atualizar(
                $membro,
                'Nova biografia',
                'Nova localidade',
                '1995-10-25',
                ['Black Metal'],
                ['Amorphis'],
                [
                    [
                        'titulo' => 'Ligação inválida no teste',
                        'url' => 'https://example.com/falha',
                    ],
                ],
            );

            self::fail('A falha simulada deveria ter interrompido a operação.');
        } catch (RuntimeException $excecao) {
            self::assertSame(
                'Falha simulada na persistência.',
                $excecao->getMessage(),
            );
        }

        $membro->refresh();

        self::assertSame('Biografia original', $membro->biografia);
        self::assertSame('Localidade original', $membro->localidade);
        self::assertSame('1990-05-15', $membro->data_nascimento?->toDateString());
        self::assertSame(['Doom Metal'], $membro->generos_preferidos);
        self::assertSame(['Katatonia'], $membro->bandas_preferidas);
        self::assertSame($ligacoesOriginais, $membro->ligacoes()->get()->modelKeys());
    }

    #[Test]
    public function rejeita_utilizador_nao_persistido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->servico()->atualizar(
            new Utilizador, null, null, null, [], [], [],
        );
    }

    private function servico(): ServicoAtualizacaoPerfilMembro
    {
        return app(ServicoAtualizacaoPerfilMembro::class);
    }

    /** @return list<array{titulo: string, url: string}> */
    private function ligacoes(): array
    {
        return [
            [
                'titulo' => 'Primeira ligação',
                'url' => 'https://example.com/primeira',
            ],
            [
                'titulo' => 'Segunda ligação',
                'url' => 'https://example.com/segunda',
            ],
        ];
    }
}
