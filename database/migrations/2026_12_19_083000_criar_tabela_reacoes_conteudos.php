<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cria as reações independentes às publicações e respetivas secções.
     */
    public function up(): void
    {
        Schema::create('reacoes_conteudos', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->foreignId('utilizador_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete();

            $tabela->foreignId('metal_thursday_id')
                ->nullable()
                ->constrained('metal_thursdays')
                ->cascadeOnDelete();

            $tabela->foreignId('seccao_metal_thursday_id')
                ->nullable()
                ->constrained('seccoes_metal_thursday')
                ->cascadeOnDelete();

            $tabela->string('tipo_reacao', 16)
                ->charset('ascii')
                ->collation('ascii_bin');

            $tabela->timestamps();

            $tabela->unique(
                ['utilizador_id', 'metal_thursday_id'],
                'reacoes_conteudos_utilizador_publicacao_unico',
            );

            $tabela->unique(
                ['utilizador_id', 'seccao_metal_thursday_id'],
                'reacoes_conteudos_utilizador_seccao_unico',
            );

            $tabela->index(
                ['metal_thursday_id', 'tipo_reacao'],
                'reacoes_conteudos_publicacao_tipo_indice',
            );

            $tabela->index(
                ['seccao_metal_thursday_id', 'tipo_reacao'],
                'reacoes_conteudos_seccao_tipo_indice',
            );
        });

        DB::statement(
            <<<'SQL'
            ALTER TABLE `reacoes_conteudos`
                ADD CONSTRAINT `reacoes_conteudos_entidade_valida`
                CHECK (
                    (
                        `metal_thursday_id` IS NOT NULL
                        AND `seccao_metal_thursday_id` IS NULL
                    )
                    OR (
                        `metal_thursday_id` IS NULL
                        AND `seccao_metal_thursday_id` IS NOT NULL
                    )
                )
            SQL,
        );

        DB::statement(
            <<<'SQL'
            ALTER TABLE `reacoes_conteudos`
                ADD CONSTRAINT `reacoes_conteudos_tipo_valido`
                CHECK (
                    BINARY `tipo_reacao` IN (
                        'gosto',
                        'adoro',
                        'metal',
                        'excelente',
                        'divertido',
                        'surpresa',
                        'nao_gosto'
                    )
                )
            SQL,
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('reacoes_conteudos');
    }
};
