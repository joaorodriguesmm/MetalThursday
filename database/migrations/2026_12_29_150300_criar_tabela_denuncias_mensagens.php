<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Persiste as denúncias de mensagens e as decisões de moderação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('denuncias_mensagens', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->foreignId('mensagem_id')
                ->constrained('mensagens')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->foreignId('denunciante_id')
                ->constrained('utilizadores')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->string('motivo', 24)
                ->charset('ascii')
                ->collation('ascii_bin');

            $tabela->string('detalhes', 1000)->nullable();

            $tabela->text('conteudo_denunciado');
            $tabela->unsignedBigInteger('versao_mensagem');

            $tabela->string('estado', 16)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->default('pendente');

            $tabela->foreignId('moderador_id')
                ->nullable()
                ->constrained('utilizadores')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->timestamp('decidida_em')->nullable();
            $tabela->timestamps();

            $tabela->unique(
                ['mensagem_id', 'denunciante_id'],
                'denuncias_mensagens_mensagem_denunciante_unica',
            );

            $tabela->index(
                ['estado', 'created_at', 'id'],
                'denuncias_mensagens_estado_data_indice',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE denuncias_mensagens
            ADD CONSTRAINT denuncias_mensagens_motivo_valido
            CHECK (
                BINARY motivo IN ('spam', 'ofensivo', 'assedio', 'outro')
                AND (
                    detalhes IS NULL
                    OR detalhes REGEXP '[^[:space:]]'
                )
                AND (
                    BINARY motivo <> 'outro'
                    OR detalhes IS NOT NULL
                )
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE denuncias_mensagens
            ADD CONSTRAINT denuncias_mensagens_conteudo_valido
            CHECK (
                CHAR_LENGTH(conteudo_denunciado) BETWEEN 1 AND 2000
                AND conteudo_denunciado REGEXP '[^[:space:]]'
                AND versao_mensagem >= 1
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE denuncias_mensagens
            ADD CONSTRAINT denuncias_mensagens_decisao_valida
            CHECK (
                (
                    BINARY estado = 'pendente'
                    AND moderador_id IS NULL
                    AND decidida_em IS NULL
                )
                OR
                (
                    BINARY estado IN ('aceite', 'rejeitada')
                    AND moderador_id IS NOT NULL
                    AND decidida_em IS NOT NULL
                )
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('denuncias_mensagens');
    }
};
