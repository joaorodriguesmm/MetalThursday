<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preserva o conteúdo existente no momento da denúncia.
 *
 * As denúncias anteriores permanecem sem uma cópia quando não é
 * possível garantir qual era o conteúdo original do comentário.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('denuncias_comentarios', static function (Blueprint $tabela): void {
            $tabela->text('conteudo_denunciado')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('denuncias_comentarios', static function (Blueprint $tabela): void {
            $tabela->dropColumn('conteudo_denunciado');
        });
    }
};
