<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;

final class PaginasLegaisTest extends TestCase
{
    public function test_paginas_legais_estao_disponiveis_sem_autenticacao(): void
    {
        config(['session.driver' => 'array']);

        $paginas = [
            'legal.termos-e-condicoes' => 'Termos e condições',
            'legal.politica-de-privacidade' => 'Política de privacidade',
            'legal.politica-de-cookies' => 'Política de cookies',
            'legal.normas-da-comunidade' => 'Normas da comunidade',
        ];

        foreach ($paginas as $rota => $titulo) {
            $resposta = $this->get(route($rota));

            $resposta->assertOk()
                ->assertSee($titulo)
                ->assertSee('joao@joaorodrigues.eu');

            foreach (array_keys($paginas) as $ligacao) {
                $resposta->assertSee(route($ligacao));
            }
        }
    }
}
