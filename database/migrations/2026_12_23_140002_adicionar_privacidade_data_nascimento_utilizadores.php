<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permite controlar a visibilidade da data de nascimento do membro.
 *
 * A informação permanece privada por predefinição.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->boolean('partilhar_data_nascimento')
                ->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->dropColumn('partilhar_data_nascimento');
        });
    }
};
