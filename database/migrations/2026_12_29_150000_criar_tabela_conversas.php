<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cria as conversas coletivas e privadas do chat da comunidade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversas', static function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->string('tipo', 8)
                ->charset('ascii')
                ->collation('ascii_bin');

            $tabela->string('chave', 64)
                ->charset('ascii')
                ->collation('ascii_bin');

            $tabela->string('nome', 100)
                ->nullable();

            $tabela->foreignId('utilizador_inferior_id')
                ->nullable()
                ->constrained('utilizadores')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->foreignId('utilizador_superior_id')
                ->nullable()
                ->constrained('utilizadores')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $tabela->unsignedBigInteger('ultima_versao')
                ->default(0);

            $tabela->timestamp('ultima_atividade_em')
                ->nullable();

            $tabela->timestamps();

            $tabela->unique(
                'chave',
                'conversas_chave_unica',
            );

            $tabela->unique(
                [
                    'utilizador_inferior_id',
                    'utilizador_superior_id',
                ],
                'conversas_par_privado_unico',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE conversas
            ADD CONSTRAINT conversas_estrutura_valida
            CHECK (
                (
                    BINARY tipo = 'coletiva'
                    AND BINARY chave = 'geral'
                    AND nome IS NOT NULL
                    AND nome REGEXP '[^[:space:]]'
                    AND utilizador_inferior_id IS NULL
                    AND utilizador_superior_id IS NULL
                )
                OR
                (
                    BINARY tipo = 'privada'
                    AND nome IS NULL
                    AND utilizador_inferior_id IS NOT NULL
                    AND utilizador_superior_id IS NOT NULL
                    AND utilizador_inferior_id < utilizador_superior_id
                    AND BINARY chave = CONCAT(
                        'privada:',
                        utilizador_inferior_id,
                        ':',
                        utilizador_superior_id
                    )
                )
            )
            SQL);

        DB::table('conversas')->insert([
            'tipo' => 'coletiva',
            'chave' => 'geral',
            'nome' => 'Geral',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('conversas');
    }
};
