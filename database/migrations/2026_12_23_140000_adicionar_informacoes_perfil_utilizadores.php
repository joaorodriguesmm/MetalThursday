<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acrescenta as informações comunitárias e as preferências de
 * privacidade dos perfis dos utilizadores.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->text('biografia')->nullable();

            $tabela->string('localidade', 100)->nullable();

            $tabela->date('membro_desde')->nullable();

            $tabela->boolean('partilhar_estatisticas_pessoais')
                ->default(false);

            $tabela->boolean('partilhar_musicas_favoritas')
                ->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('utilizadores', static function (Blueprint $tabela): void {
            $tabela->dropColumn([
                'biografia',
                'localidade',
                'membro_desde',
                'partilhar_estatisticas_pessoais',
                'partilhar_musicas_favoritas',
            ]);
        });
    }
};
