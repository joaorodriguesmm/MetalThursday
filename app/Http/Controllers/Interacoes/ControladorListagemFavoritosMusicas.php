<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Servicos\Interacoes\ServicoFavoritosMusicas;
use App\Servicos\Interacoes\ServicoListagemFavoritosMusicas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Apresenta a lista de favoritos do utilizador autenticado.
 *
 * @since 2.0.0
 */
final class ControladorListagemFavoritosMusicas extends Controller
{
    public function indice(
        Request $pedido,
        ServicoListagemFavoritosMusicas $servico,
    ): Response {
        $utilizador = $this->obterUtilizador();
        $edicoes = $servico->obterEdicoes();
        $edicao = $this->normalizarInteiro($pedido->query('edicao_id'));

        if ($edicao !== null && ! $edicoes->contains('id', $edicao)) {
            $edicao = null;
        }

        $pagina = $this->obterPagina($pedido);
        $paginador = $servico->paginar($utilizador->id, $edicao, $pagina);

        if ($pagina > $paginador->lastPage()) {
            $paginador = $servico->paginar(
                $utilizador->id,
                $edicao,
                $paginador->lastPage(),
            );
        }

        $parametros = $edicao === null ? [] : ['edicao_id' => $edicao];

        $paginador->appends($parametros);

        return response()->view('musicas-favoritas.indice', [
            'paginador' => $paginador,
            'edicoes' => $edicoes,
            'edicaoAtual' => $edicao,
            'parametros' => $parametros,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Remove um favorito pela lista e preserva apenas o filtro e a página.
     */
    public function remover(
        Request $pedido,
        string $identificadorRegisto,
        ServicoFavoritosMusicas $servico,
    ): RedirectResponse {
        $utilizador = $this->obterUtilizador();

        $pedido->validate(['utilizador_id' => ['missing']]);

        $identificador = $this->normalizarInteiro($identificadorRegisto);

        abort_if($identificador === null, 404);

        $servico->removerRegisto($identificador, $utilizador->id);

        $edicao = $this->normalizarInteiro($pedido->query('edicao_id'));
        $parametros = ['page' => $this->obterPagina($pedido)];

        if ($edicao !== null) {
            $parametros['edicao_id'] = $edicao;
        }

        return to_route('musicas-favoritas.indice', $parametros)
            ->with('sucesso', 'Lista de músicas favoritas atualizada.')
            ->header('Cache-Control', 'private, no-store');
    }

    private function obterUtilizador(): Utilizador
    {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        abort_unless($utilizador->temAcessoAtivo(), 403);

        Gate::forUser($utilizador)->authorize('viewAny', MetalThursday::class);

        return $utilizador;
    }

    private function obterPagina(Request $pedido): int
    {
        $pagina = $this->normalizarInteiro($pedido->query('page'));

        return $pagina !== null && $pagina <= 1_000_000 ? $pagina : 1;
    }

    private function normalizarInteiro(mixed $valor): ?int
    {
        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }

        $inteiro = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        return is_int($inteiro) ? $inteiro : null;
    }
}
