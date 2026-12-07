<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metal_thursdays', function (Blueprint $tabela): void {
            $tabela->unsignedInteger('versao_edicao')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('metal_thursdays', function (Blueprint $tabela): void {
            $tabela->dropColumn('versao_edicao');
        });
    }
};
