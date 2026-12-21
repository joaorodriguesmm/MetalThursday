<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Servicos\Interacoes\ServicoFavoritosMusicas;
use App\Servicos\Interacoes\ServicoListagemFavoritosMusicas;
use App\Servicos\MetalThursday\ServicoParametrosListagemMetalThursday;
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
        $filtros = $this->obterFiltros($pedido);
        $paginador = $servico->paginar($utilizador->id, $edicao, $pagina, ...$filtros);

        if ($pagina > $paginador->lastPage()) {
            $paginador = $servico->paginar(
                $utilizador->id,
                $edicao,
                $paginador->lastPage(),
                ...$filtros,
            );
        }

        $parametros = $edicao === null ? [] : ['edicao_id' => $edicao];
        $parametros += $this->parametrosListagem($filtros);

        $paginador->appends($parametros);

        $identificadores = [];

        foreach ($paginador as $registo) {
            $identificadores[] = $registo->musica_id;
        }

        return response()->view('musicas-favoritas.indice', [
            'paginador' => $paginador,
            'edicoes' => $edicoes,
            'edicaoAtual' => $edicao,
            'parametros' => $parametros,
            'pesquisaAtual' => $filtros['pesquisa'],
            'porPagina' => $filtros['porPagina'],
            'ordenarPor' => $filtros['ordenarPor'],
            'ordem' => $filtros['ordem'],
            'opcoesPorPagina' => ServicoParametrosListagemMetalThursday::OPCOES_POR_PAGINA,
            'origens' => $servico->obterOrigens($identificadores, $edicao),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Remove um favorito pela lista e preserva os filtros, a ordenação e a página.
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

        $parametros += $this->parametrosListagem($this->obterFiltros($pedido));

        return to_route('musicas-favoritas.indice', $parametros)
            ->with('sucesso', 'Lista de músicas favoritas atualizada.')
            ->header('Cache-Control', 'private, no-store');
    }

    /** @return array{pesquisa: ?string, porPagina: int, ordenarPor: string, ordem: string} */
    private function obterFiltros(Request $pedido): array
    {
        $pesquisa = $pedido->query('pesquisa');

        if (! is_string($pesquisa) || ! mb_check_encoding($pesquisa, 'UTF-8') || mb_strlen(trim($pesquisa)) > 100) {
            $pesquisa = null;
        } else {
            $pesquisa = trim($pesquisa);
            $pesquisa = $pesquisa !== '' ? $pesquisa : null;
        }

        return [
            'pesquisa' => $pesquisa,
            'porPagina' => app(ServicoParametrosListagemMetalThursday::class)->obterNumeroPorPagina($pedido),
            'ordenarPor' => $pedido->query('ordenar_por') === 'titulo' ? 'titulo' : 'data',
            'ordem' => $pedido->query('ordem') === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * @param  array{pesquisa: ?string, porPagina: int, ordenarPor: string, ordem: string}  $filtros
     * @return array<string, int|string>
     */
    private function parametrosListagem(array $filtros): array
    {
        $parametros = [];

        if ($filtros['pesquisa'] !== null) {
            $parametros['pesquisa'] = $filtros['pesquisa'];
        }

        if ($filtros['porPagina'] !== 10) {
            $parametros['por_pagina'] = $filtros['porPagina'];
        }

        if ($filtros['ordenarPor'] !== 'data') {
            $parametros['ordenar_por'] = $filtros['ordenarPor'];
        }

        if ($filtros['ordem'] !== 'desc') {
            $parametros['ordem'] = $filtros['ordem'];
        }

        return $parametros;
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
