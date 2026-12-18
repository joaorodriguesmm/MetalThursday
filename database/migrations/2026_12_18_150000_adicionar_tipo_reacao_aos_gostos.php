<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Evolui os gostos existentes para suportar reações aos comentários.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gostos', static function (Blueprint $tabela): void {
            $tabela->enum('tipo_reacao', [
                'gosto',
                'adoro',
                'metal',
                'excelente',
                'divertido',
                'surpresa',
                'nao_gosto',
            ])->default('gosto');
        });
    }

    public function down(): void
    {
        if (DB::table('gostos')->where('tipo_reacao', '<>', 'gosto')->exists()) {
            throw new RuntimeException(
                'Não é possível reverter a migração sem perder os tipos de reação existentes.',
            );
        }

        Schema::table('gostos', static function (Blueprint $tabela): void {
            $tabela->dropColumn('tipo_reacao');
        });
    }
};
