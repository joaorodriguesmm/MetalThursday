<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pesquisa utilizadores elegíveis para menções em conteúdos da aplicação.
 *
 * A resposta expõe apenas os identificadores e nomes necessários à seleção.
 *
 * @since 2.0.0
 */
final class ControladorMencaoUtilizador extends Controller
{
    /** Número máximo de sugestões devolvidas por pedido. */
    private const MAXIMO_SUGESTOES = 10;

    /** Comprimento máximo do termo de pesquisa. */
    private const MAXIMO_PESQUISA = 100;

    /**
     * Devolve sugestões de utilizadores ativos com e-mail verificado.
     *
     * @throws AuthenticationException Quando não existe autenticação válida.
     */
    public function __invoke(Request $pedido): JsonResponse
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        $dados = $pedido->validate([
            'pesquisa' => ['sometimes', 'nullable', 'string', 'max:'.self::MAXIMO_PESQUISA],
        ]);

        $pesquisa = $dados['pesquisa'] ?? '';
        $pesquisa = is_string($pesquisa) ? trim($pesquisa) : '';

        $consulta = Utilizador::query()
            ->comAcessoAtivo()
            ->whereNotNull('email_verified_at')
            ->whereKeyNot($utilizador->getKey());

        if ($pesquisa !== '') {
            $termo = strtr($pesquisa, ['!' => '!!', '%' => '!%', '_' => '!_']);

            $consulta->whereRaw("nome LIKE ? ESCAPE '!'", ['%'.$termo.'%']);
        }

        $sugestoes = $consulta
            ->orderBy('nome')
            ->orderBy('id')
            ->limit(self::MAXIMO_SUGESTOES)
            ->get(['id', 'nome'])
            ->map(static fn (Utilizador $resultado): array => [
                'id' => $resultado->id,
                'nome' => $resultado->nome,
            ])
            ->values();

        return response()->json(['utilizadores' => $sugestoes]);
    }
}
