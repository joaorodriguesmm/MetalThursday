<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cria a lista pessoal de conteúdos guardados para ouvir mais tarde.
 *
 * Cada registo pertence a um utilizador e referencia exatamente
 * uma MetalThursday, um lançamento ou uma música.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'conteudos_ouvir_mais_tarde',
            static function (Blueprint $tabela): void {
                $tabela->id();

                $tabela
                    ->foreignId('utilizador_id')
                    ->constrained('utilizadores')
                    ->cascadeOnDelete()
                    ->cascadeOnUpdate();

                $tabela
                    ->foreignId('metal_thursday_id')
                    ->nullable()
                    ->constrained('metal_thursdays')
                    ->cascadeOnDelete()
                    ->restrictOnUpdate();

                $tabela
                    ->foreignId('lancamento_id')
                    ->nullable()
                    ->constrained('lancamentos')
                    ->cascadeOnDelete()
                    ->restrictOnUpdate();

                $tabela
                    ->foreignId('musica_id')
                    ->nullable()
                    ->constrained('musicas')
                    ->cascadeOnDelete()
                    ->restrictOnUpdate();

                $tabela->timestamps();

                $tabela->unique(
                    ['utilizador_id', 'metal_thursday_id'],
                    'ouvir_mais_tarde_utilizador_mt_unique',
                );

                $tabela->unique(
                    ['utilizador_id', 'lancamento_id'],
                    'ouvir_mais_tarde_utilizador_lancamento_unique',
                );

                $tabela->unique(
                    ['utilizador_id', 'musica_id'],
                    'ouvir_mais_tarde_utilizador_musica_unique',
                );

                $tabela->index(
                    ['utilizador_id', 'created_at', 'id'],
                    'ouvir_mais_tarde_utilizador_data_index',
                );
            },
        );

        DB::statement(<<<'SQL'
            ALTER TABLE conteudos_ouvir_mais_tarde
            ADD CONSTRAINT ouvir_mais_tarde_conteudo_unico_check
            CHECK (
                (metal_thursday_id IS NOT NULL)
                + (lancamento_id IS NOT NULL)
                + (musica_id IS NOT NULL) = 1
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('conteudos_ouvir_mais_tarde');
    }
};
