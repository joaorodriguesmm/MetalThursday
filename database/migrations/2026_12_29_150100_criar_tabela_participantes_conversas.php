<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guarda o estado individual dos membros relativamente a cada conversa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participantes_conversas', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->foreignId('conversa_id')
                ->constrained('conversas')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $tabela->foreignId('utilizador_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $tabela->unsignedBigInteger('ultima_sequencia_lida')
                ->default(0);

            $tabela->boolean('silenciada')
                ->default(false);

            $tabela->timestamp('arquivada_em')
                ->nullable();

            $tabela->timestamps();

            $tabela->unique(
                ['conversa_id', 'utilizador_id'],
                'participantes_conversas_conversa_utilizador_unico',
            );

            $tabela->index(
                ['utilizador_id', 'arquivada_em', 'conversa_id'],
                'participantes_conversas_utilizador_arquivo_indice',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE participantes_conversas
            ADD CONSTRAINT participantes_conversas_silenciada_valida
            CHECK (silenciada IN (0, 1))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('participantes_conversas');
    }
};
