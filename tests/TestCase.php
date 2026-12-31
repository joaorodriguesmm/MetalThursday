<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\GarantirAceitacaoTermos;
use Illuminate\Foundation\Testing\TestCase as TesteBase;

/**
 * Classe base dos testes funcionais da aplicação.
 *
 * @since 2.0.0
 */
abstract class TestCase extends TesteBase
{
    /**
     * Prepara o ambiente comum dos testes funcionais.
     *
     * @since 2.0.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Os testes de funcionalidades anteriores isolam as respetivas
        // regras de domínio. Os testes de aceitação e os testes de browser
        // exercitam expressamente o middleware real, sem dispensas na aplicação.
        $this->withoutMiddleware(GarantirAceitacaoTermos::class);
    }
}
