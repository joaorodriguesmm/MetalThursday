<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guarda a preferência pessoal de remoção automática de conteúdos ouvidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->boolean('remover_guardados_ao_ouvir')
                ->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->dropColumn('remover_guardados_ao_ouvir');
        });
    }
};
