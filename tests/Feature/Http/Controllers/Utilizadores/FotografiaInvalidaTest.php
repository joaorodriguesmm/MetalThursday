<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Servicos\Autenticacao\ServicoConvites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FotografiaInvalidaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function perfil_rejeita_fotografia_com_dimensoes_excessivas(): void
    {
        $disco = Storage::fake('publico');

        $caminho = 'fotografias/utilizadores/anterior.png';

        $disco->put($caminho, 'fotografia-anterior');

        $utilizador = Utilizador::factory()
            ->comFotografia($caminho)
            ->create();

        $this->actingAs($utilizador, 'sessao')
            ->from(route('perfil.editar'))
            ->patch(route('perfil.atualizar'), [
                'nome' => 'Novo Nome',
                'email' => $utilizador->email,
                'fotografia' => $this->criarFotografiaExcessiva(),
            ])
            ->assertRedirect(route('perfil.editar'))
            ->assertSessionHasErrors(['fotografia'], null, 'perfil')
            ->assertSessionHasInput('nome', 'Novo Nome');

        $utilizador->refresh();

        self::assertSame($caminho, $utilizador->fotografia);
        self::assertNotSame('Novo Nome', $utilizador->nome);
        self::assertSame([$caminho], $disco->allFiles());

        $this->assertAuthenticatedAs($utilizador, 'sessao');
    }

    #[Test]
    public function registo_rejeita_fotografia_sem_consumir_convite(): void
    {
        Notification::fake();

        $disco = Storage::fake('publico');

        $criador = Utilizador::factory()->create();

        $resultado = app(ServicoConvites::class)->criar(
            nomeConvidado: 'Novo Utilizador',
            emailDestino: 'convidado@exemplo.pt',
            criador: $criador,
            expiraEm: null,
        );

        $codigo = $resultado->obterCodigo();

        $destino = route('convites.aceitar', [
            'codigoConvite' => $codigo,
        ]);

        $this->from($destino)
            ->post(route('convites.registar'), [
                'codigo_convite' => $codigo,
                'nome' => 'Novo Utilizador',
                'email' => 'convidado@exemplo.pt',
                'palavra_passe' => 'MetalThursday#2026',
                'confirmacao_palavra_passe' => 'MetalThursday#2026',
                'permissoes_email' => [],
                'versao_termos' => '1.0',
                'versao_normas' => '1.0',
                'idade_minima' => 13,
                'aceitou_termos_e_normas' => '1',
                'confirmou_idade_minima' => '1',
                'fotografia' => $this->criarFotografiaExcessiva(),
            ])
            ->assertRedirect($destino)
            ->assertSessionHasErrors(['fotografia'])
            ->assertSessionHasInput('nome', 'Novo Utilizador')
            ->assertSessionMissing('_old_input.palavra_passe')
            ->assertSessionMissing('_old_input.confirmacao_palavra_passe');

        $this->assertDatabaseMissing('utilizadores', [
            'email' => 'convidado@exemplo.pt',
        ]);

        $this->assertDatabaseHas('convites', [
            'id' => $resultado->obterConvite()->getKey(),
            'utilizado_por_id' => null,
            'utilizado_em' => null,
        ]);

        self::assertSame([], $disco->allFiles());
    }

    private function criarFotografiaExcessiva(): UploadedFile
    {
        $cabecalho = pack('NNCCCCC', 6000, 6000, 8, 2, 0, 0, 0);

        $bloco = 'IHDR'.$cabecalho;

        $conteudo = "\x89PNG\r\n\x1a\n"
            .pack('N', strlen($cabecalho))
            .$bloco
            .pack('N', crc32($bloco));

        return UploadedFile::fake()->createWithContent(
            'fotografia.png',
            $conteudo,
        );
    }
}
