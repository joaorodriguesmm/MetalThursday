<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Associa as secções musicais às músicas do catálogo.
 *
 * A associação opcional preserva os registos históricos
 * ainda não regularizados.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'seccoes_metal_thursday',
            static function (Blueprint $tabela): void {
                $tabela
                    ->foreignId('musica_id')
                    ->nullable()
                    ->constrained('musicas')
                    ->nullOnDelete()
                    ->cascadeOnUpdate();
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'seccoes_metal_thursday',
            static function (Blueprint $tabela): void {
                $tabela->dropConstrainedForeignId('musica_id');
            },
        );
    }
};
