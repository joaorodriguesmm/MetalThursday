<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mensagens', static function (Blueprint $tabela): void {
            $tabela->json('mencoes')->nullable()->after('conteudo');
        });
    }

    public function down(): void
    {
        Schema::table('mensagens', static function (Blueprint $tabela): void {
            $tabela->dropColumn('mencoes');
        });
    }
};
