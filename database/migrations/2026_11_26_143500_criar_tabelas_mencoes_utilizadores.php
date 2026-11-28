<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regista as menções de utilizadores nos comentários e nas secções.
 * Cada destinatário possui um único registo por conteúdo, incluindo o
 * histórico necessário para evitar notificações repetidas após edições.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mencoes_comentarios', static function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('comentario_id')
                ->constrained('comentarios')
                ->cascadeOnDelete();

            $tabela->foreignId('utilizador_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete();

            $tabela->foreignId('causador_id')
                ->nullable()
                ->constrained('utilizadores')
                ->nullOnDelete();

            $tabela->json('ocorrencias');
            $tabela->timestamp('removida_em')->nullable();
            $tabela->timestamp('notificada_em')->nullable();
            $tabela->timestamps();

            $tabela->unique(
                ['comentario_id', 'utilizador_id'],
                'mencoes_comentarios_unicidade',
            );

            $tabela->index(
                ['utilizador_id', 'removida_em'],
                'mencoes_comentarios_utilizador_estado',
            );
        });

        Schema::create('mencoes_seccoes', static function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('seccao_metal_thursday_id')
                ->constrained('seccoes_metal_thursday')
                ->cascadeOnDelete();

            $tabela->foreignId('utilizador_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete();

            $tabela->foreignId('causador_id')
                ->nullable()
                ->constrained('utilizadores')
                ->nullOnDelete();

            $tabela->json('ocorrencias');
            $tabela->timestamp('removida_em')->nullable();
            $tabela->timestamp('notificada_em')->nullable();
            $tabela->timestamps();

            $tabela->unique(
                ['seccao_metal_thursday_id', 'utilizador_id'],
                'mencoes_seccoes_unicidade',
            );

            $tabela->index(
                ['utilizador_id', 'removida_em'],
                'mencoes_seccoes_utilizador_estado',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mencoes_seccoes');
        Schema::dropIfExists('mencoes_comentarios');
    }
};
