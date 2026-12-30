<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Persiste as mensagens e as respetivas versões de sincronização.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensagens', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->foreignId('conversa_id')
                ->constrained('conversas')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->foreignId('utilizador_id')
                ->constrained('utilizadores')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->text('conteudo')
                ->nullable();

            $tabela->foreignId('mensagem_resposta_id')
                ->nullable();

            $tabela->unsignedBigInteger('sequencia');
            $tabela->unsignedBigInteger('versao');

            $tabela->uuid('chave_submissao');

            $tabela->char('assinatura_submissao', 64)
                ->charset('ascii')
                ->collation('ascii_bin');

            $tabela->timestamp('editado_em')->nullable();
            $tabela->timestamp('conteudo_eliminado_em')->nullable();

            $tabela->foreignId('eliminado_por_id')
                ->nullable()
                ->constrained('utilizadores')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->timestamps();

            $tabela->unique(
                ['conversa_id', 'sequencia'],
                'mensagens_conversa_sequencia_unica',
            );

            $tabela->unique(
                ['conversa_id', 'versao'],
                'mensagens_conversa_versao_unica',
            );

            $tabela->unique(
                ['utilizador_id', 'chave_submissao'],
                'mensagens_utilizador_submissao_unica',
            );

            $tabela->unique(
                ['conversa_id', 'id'],
                'mensagens_conversa_id_unico',
            );

            $tabela->foreign(
                ['conversa_id', 'mensagem_resposta_id'],
                'mensagens_resposta_mesma_conversa_fk',
            )
                ->references(['conversa_id', 'id'])
                ->on('mensagens')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE mensagens
            ADD CONSTRAINT mensagens_estado_conteudo_valido
            CHECK (
                (
                    conteudo_eliminado_em IS NULL
                    AND eliminado_por_id IS NULL
                    AND conteudo IS NOT NULL
                    AND CHAR_LENGTH(conteudo) BETWEEN 1 AND 2000
                    AND conteudo REGEXP '[^[:space:]]'
                )
                OR
                (
                    conteudo_eliminado_em IS NOT NULL
                    AND eliminado_por_id IS NOT NULL
                    AND conteudo IS NULL
                )
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE mensagens
            ADD CONSTRAINT mensagens_sequencia_versao_validas
            CHECK (
                sequencia >= 1
                AND (
                    (
                        editado_em IS NULL
                        AND conteudo_eliminado_em IS NULL
                        AND versao = sequencia
                    )
                    OR
                    (
                        (
                            editado_em IS NOT NULL
                            OR conteudo_eliminado_em IS NOT NULL
                        )
                        AND versao > sequencia
                    )
                )
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE mensagens
            ADD CONSTRAINT mensagens_assinatura_submissao_valida
            CHECK (assinatura_submissao REGEXP '^[0-9a-f]{64}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mensagens');
    }
};
