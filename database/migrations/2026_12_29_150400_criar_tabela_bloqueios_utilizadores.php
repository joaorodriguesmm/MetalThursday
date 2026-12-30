<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Persiste os bloqueios individuais de mensagens privadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bloqueios_utilizadores', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->foreignId('bloqueador_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $tabela->foreignId('bloqueado_id')
                ->constrained('utilizadores')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $tabela->timestamps();

            $tabela->unique(
                ['bloqueador_id', 'bloqueado_id'],
                'bloqueios_utilizadores_par_unico',
            );

            $tabela->index(
                ['bloqueado_id', 'bloqueador_id'],
                'bloqueios_utilizadores_bloqueado_indice',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE bloqueios_utilizadores
            ADD CONSTRAINT bloqueios_utilizadores_membros_distintos
            CHECK (bloqueador_id <> bloqueado_id)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('bloqueios_utilizadores');
    }
};
