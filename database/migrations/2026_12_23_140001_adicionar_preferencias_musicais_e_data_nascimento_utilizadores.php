<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acrescenta a data de nascimento e as preferências musicais pessoais.
 *
 * Os gostos musicais são independentes das entidades do catálogo
 * e não originam a criação automática de géneros ou artistas.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->date('data_nascimento')->nullable();

            $tabela->json('generos_preferidos')->nullable();

            $tabela->json('bandas_preferidas')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->dropColumn([
                'data_nascimento',
                'generos_preferidos',
                'bandas_preferidas',
            ]);
        });
    }
};
