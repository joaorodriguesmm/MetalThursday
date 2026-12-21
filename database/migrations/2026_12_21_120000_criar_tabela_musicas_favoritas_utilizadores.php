<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cria os favoritos pessoais de músicas, independentes do TOP 3 das edições.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'musicas_favoritas_utilizadores',
            static function (Blueprint $tabela): void {
                $tabela->id();

                $tabela
                    ->foreignId('utilizador_id')
                    ->constrained('utilizadores')
                    ->cascadeOnDelete()
                    ->cascadeOnUpdate();

                $tabela
                    ->foreignId('musica_id')
                    ->constrained('musicas')
                    ->cascadeOnDelete()
                    ->restrictOnUpdate();

                $tabela->timestamps();

                $tabela->unique(
                    ['utilizador_id', 'musica_id'],
                    'favoritos_utilizador_musica_unique',
                );

                $tabela->index(
                    ['utilizador_id', 'created_at', 'id'],
                    'favoritos_utilizador_data_index',
                );
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('musicas_favoritas_utilizadores');
    }
};
