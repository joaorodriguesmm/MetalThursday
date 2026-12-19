<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Atualiza a descrição sem alterar as preferências dos utilizadores.
     */
    public function up(): void
    {
        $this->atualizarDescricao(
            'Receber e-mails quando alguém comentar ou avaliar uma publicação minha, responder a um comentário meu, reagir positivamente a conteúdos meus ou me mencionar num comentário, numa resposta ou numa descrição de secção.',
        );
    }

    public function down(): void
    {
        $this->atualizarDescricao(
            'Receber e-mails quando alguém comentar ou avaliar uma publicação minha, responder a um comentário meu, lhe atribuir um gosto ou me mencionar num comentário, numa resposta ou numa descrição de secção.',
        );
    }

    private function atualizarDescricao(string $descricao): void
    {
        DB::table('permissoes_email')
            ->where('identificador', 'interacoes_nas_minhas_publicacoes')
            ->update([
                'descricao' => $descricao,
                'updated_at' => now(),
            ]);
    }
};
