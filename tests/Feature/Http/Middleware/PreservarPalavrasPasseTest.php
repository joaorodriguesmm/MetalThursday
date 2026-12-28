<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PreservarPalavrasPasseTest extends TestCase
{
    public function test_preserva_palavras_passe_sem_alterar_normalizacao_dos_restantes_campos(): void
    {
        Route::post(
            '/teste-preservacao-palavras-passe',
            static fn (Request $pedido): JsonResponse => response()->json(
                $pedido->all(),
            ),
        );

        $dados = [
            'palavra_passe' => ' Abc123!Teste ',
            'confirmacao_palavra_passe' => ' Abc123!Teste ',
            'palavra_passe_atual' => ' Abc123!Atual ',
            'nova_palavra_passe' => ' Abc123!Nova ',
            'confirmacao_nova_palavra_passe' => ' Abc123!Nova ',
            'password' => ' Abc123!Teste ',
            'password_confirmation' => ' Abc123!Teste ',
            'current_password' => ' Abc123!Atual ',
            'nome' => ' Nome de teste ',
        ];

        $this->postJson('/teste-preservacao-palavras-passe', $dados)
            ->assertOk()
            ->assertExactJson([
                ...$dados,
                'nome' => 'Nome de teste',
            ]);
    }
}
