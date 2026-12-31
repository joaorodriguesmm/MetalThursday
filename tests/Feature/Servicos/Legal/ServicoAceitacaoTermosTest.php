<?php

declare(strict_types=1);

namespace Tests\Feature\Servicos\Legal;

use App\Models\Autenticacao\Utilizador;
use App\Servicos\Legal\ServicoAceitacaoTermos;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o registo expresso e o histórico de versões.
 */
final class ServicoAceitacaoTermosTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'legal.versoes.termos_e_condicoes' => '1.0',
            'legal.versoes.normas_da_comunidade' => '1.0',
            'legal.idade_minima' => 13,
        ]);
    }

    #[Test]
    public function apenas_considera_aceites_as_condicoes_confirmadas(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);

        self::assertFalse($servico->temAceitacaoAtual($utilizador));

        $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

        self::assertTrue($servico->temAceitacaoAtual($utilizador));

        $this->assertDatabaseHas('aceitacoes_termos', [
            'utilizador_id' => $utilizador->id,
            'versao_termos' => '1.0',
            'versao_normas' => '1.0',
            'idade_minima_confirmada' => 13,
        ]);
    }

    #[Test]
    public function rejeita_a_ausencia_de_aceitacao_expressa(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);

        try {
            $servico->aceitar($utilizador, '1.0', '1.0', 13, false, true);

            self::fail('A aceitação devia ter sido rejeitada.');
        } catch (DomainException) {
            self::assertFalse($servico->temAceitacaoAtual($utilizador));
        }
    }

    #[Test]
    public function rejeita_a_ausencia_de_confirmacao_da_idade(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);

        try {
            $servico->aceitar($utilizador, '1.0', '1.0', 13, true, false);

            self::fail('A confirmação devia ter sido rejeitada.');
        } catch (DomainException) {
            self::assertFalse($servico->temAceitacaoAtual($utilizador));
        }
    }

    #[Test]
    public function rejeita_condicoes_desatualizadas(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);

        config(['legal.versoes.termos_e_condicoes' => '2.0']);

        try {
            $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

            self::fail('A versão desatualizada devia ter sido rejeitada.');
        } catch (DomainException) {
            $this->assertDatabaseMissing('aceitacoes_termos', [
                'utilizador_id' => $utilizador->id,
            ]);
        }
    }

    #[Test]
    public function preserva_a_data_original_em_confirmacoes_repetidas(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);

        $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

        DB::table('aceitacoes_termos')
            ->where('utilizador_id', $utilizador->id)
            ->update(['aceite_em' => '2025-01-01 00:00:00']);

        $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

        $this->assertDatabaseHas('aceitacoes_termos', [
            'utilizador_id' => $utilizador->id,
            'aceite_em' => '2025-01-01 00:00:00',
        ]);

        self::assertSame(
            1,
            DB::table('aceitacoes_termos')->where('utilizador_id', $utilizador->id)->count(),
        );
    }

    #[Test]
    public function exige_nova_aceitacao_se_as_normas_forem_alteradas(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);

        $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

        config(['legal.versoes.normas_da_comunidade' => '2.0']);

        self::assertFalse($servico->temAceitacaoAtual($utilizador));

        $servico->aceitar($utilizador, '1.0', '2.0', 13, true, true);

        self::assertTrue($servico->temAceitacaoAtual($utilizador));

        self::assertSame(
            2,
            DB::table('aceitacoes_termos')->where('utilizador_id', $utilizador->id)->count(),
        );
    }
}
