<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adiciona a preferência de privacidade das mensagens privadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->boolean('permitir_mensagens_privadas')
                ->default(true);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE utilizadores
            ADD CONSTRAINT utilizadores_mensagens_privadas_preferencia_valida
            CHECK (permitir_mensagens_privadas IN (0, 1))
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE utilizadores
            DROP CONSTRAINT utilizadores_mensagens_privadas_preferencia_valida
            SQL);

        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->dropColumn('permitir_mensagens_privadas');
        });
    }
};
