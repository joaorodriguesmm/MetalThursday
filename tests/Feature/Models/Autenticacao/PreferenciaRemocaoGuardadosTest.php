<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Autenticacao;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PreferenciaRemocaoGuardadosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    public function test_novo_modelo_tem_preferencia_ativa(): void
    {
        $utilizador = new Utilizador;

        self::assertTrue($utilizador->remover_guardados_ao_ouvir);
    }

    public function test_base_de_dados_aplica_preferencia_ativa_por_predefinicao(): void
    {
        $utilizador = Utilizador::factory()->make();

        unset($utilizador->remover_guardados_ao_ouvir);

        $utilizador->saveOrFail();
        $utilizador->refresh();

        self::assertTrue($utilizador->remover_guardados_ao_ouvir);
    }

    public function test_preferencia_pode_ser_desativada_e_reativada(): void
    {
        $utilizador = Utilizador::factory()->create();

        $utilizador->remover_guardados_ao_ouvir = false;
        $utilizador->saveOrFail();

        self::assertFalse(
            $utilizador->refresh()->remover_guardados_ao_ouvir,
        );

        $utilizador->remover_guardados_ao_ouvir = true;
        $utilizador->saveOrFail();

        self::assertTrue(
            $utilizador->refresh()->remover_guardados_ao_ouvir,
        );
    }

    public function test_preferencia_e_individual(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $primeiro->remover_guardados_ao_ouvir = false;
        $primeiro->saveOrFail();

        self::assertFalse($primeiro->refresh()->remover_guardados_ao_ouvir);
        self::assertTrue($segundo->refresh()->remover_guardados_ao_ouvir);
    }

    public function test_preferencia_nao_permite_atribuicao_em_massa(): void
    {
        self::assertFalse(
            (new Utilizador)->isFillable('remover_guardados_ao_ouvir'),
        );
    }

    public function test_preferencia_nao_e_exposta_na_serializacao_geral(): void
    {
        $utilizador = Utilizador::factory()->create();

        self::assertArrayNotHasKey(
            'remover_guardados_ao_ouvir',
            $utilizador->attributesToArray(),
        );
    }
}
