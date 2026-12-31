<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regista a aceitação expressa das versões dos termos e das normas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aceitacoes_termos', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->foreignId('utilizador_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $tabela->string('versao_termos', 32);
            $tabela->string('versao_normas', 32);
            $tabela->unsignedTinyInteger('idade_minima_confirmada');
            $tabela->dateTime('aceite_em');

            $tabela->unique(
                ['utilizador_id', 'versao_termos', 'versao_normas'],
                'aceitacoes_termos_versoes_unicas',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aceitacoes_termos');
    }
};
