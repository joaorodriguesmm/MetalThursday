<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conserva a última entrega diária de lembretes de atraso por responsável.
 *
 * @since 2.0.0
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'entregas_lembretes_atrasos',
            static function (Blueprint $tabela): void {
                $tabela->foreignId('utilizador_id')
                    ->primary()
                    ->constrained('utilizadores')
                    ->cascadeOnDelete();

                $tabela->date('data_ultima_entrega')->nullable();
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('entregas_lembretes_atrasos');
    }
};
