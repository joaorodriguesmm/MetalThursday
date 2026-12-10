<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Servicos\Interacoes\ServicoListagemOuvirMaisTarde;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use App\Servicos\MetalThursday\ServicoParametrosListagemMetalThursday;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Apresenta a lista pessoal de conteúdos guardados para ouvir mais tarde.
 *
 * A identidade do proprietário é obtida exclusivamente da sessão.
 *
 * @since 2.0.0
 */
final class ControladorListagemOuvirMaisTarde extends Controller
{
    /**
     * Remove um guardado e regressa à listagem pessoal.
     *
     * A remoção utiliza o mesmo serviço das operações AJAX.
     * O redirecionamento nunca aceita um URL fornecido pelo cliente.
     */
    public function remover(
        Request $pedido,
        string $identificadorRegisto,
        ServicoOuvirMaisTarde $servico,
    ): RedirectResponse {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        abort_unless($utilizador->temAcessoAtivo(), 403);

        $identificador = filter_var(
            $identificadorRegisto,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        abort_unless(is_int($identificador), 404);

        $servico->removerRegisto(
            $identificador,
            $utilizador->id,
        );

        $parametros = [];

        foreach (['tipo', 'ordenacao', 'pesquisa', 'por_pagina', 'page'] as $chave) {
            $valor = $pedido->query($chave);

            if (
                is_string($valor)
                && mb_check_encoding($valor, 'UTF-8')
                && mb_strlen($valor) <= 100
            ) {
                $parametros[$chave] = $valor;
            }
        }

        return to_route('ouvir-mais-tarde.indice', $parametros)
            ->with('sucesso', 'Lista de conteúdos guardados atualizada.')
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Permite escolher a ocorrência musical que será marcada como ouvida.
     */
    public function ocorrencias(
        Request $pedido,
        string $identificadorRegisto,
        ServicoListagemOuvirMaisTarde $servico,
    ): Response {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        abort_unless($utilizador->temAcessoAtivo(), 403);

        Gate::forUser($utilizador)->authorize(
            'viewAny',
            MetalThursday::class,
        );

        $identificador = filter_var(
            $identificadorRegisto,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        abort_unless(is_int($identificador), 404);

        $pagina = filter_var(
            $pedido->query('page', 1),
            FILTER_VALIDATE_INT,
            ['options' => [
                'min_range' => 1,
                'max_range' => 1_000_000,
            ]],
        );

        $pagina = is_int($pagina) ? $pagina : 1;

        $ocorrencias = $servico->paginarOcorrencias(
            $utilizador->id,
            $identificador,
            $pagina,
        );

        if ($pagina > $ocorrencias->lastPage()) {
            $ocorrencias = $servico->paginarOcorrencias(
                $utilizador->id,
                $identificador,
                $ocorrencias->lastPage(),
            );
        }

        $parametros = [];

        foreach (['tipo', 'ordenacao', 'pesquisa', 'por_pagina', 'pagina_lista'] as $chave) {
            $valor = $pedido->query($chave);

            if (
                is_string($valor)
                && mb_check_encoding($valor, 'UTF-8')
                && mb_strlen($valor) <= 100
            ) {
                $parametros[$chave] = $valor;
            }
        }

        $ocorrencias->appends($parametros);

        $parametrosRegresso = $parametros;

        if (isset($parametrosRegresso['pagina_lista'])) {
            $parametrosRegresso['page'] =
                $parametrosRegresso['pagina_lista'];

            unset($parametrosRegresso['pagina_lista']);
        }

        $dados = $servico->obterDadosApresentacao(
            $utilizador->id,
            [$identificador],
        );

        $conteudo = $dados[$identificador] ?? null;

        abort_if($conteudo === null, 404);

        $servico->revalidarOcorrencias(
            $utilizador->id,
            $identificador,
            $ocorrencias,
        );

        return response()->view(
            'ouvir-mais-tarde.ocorrencias',
            [
                'ocorrencias' => $ocorrencias,
                'conteudo' => $conteudo,
                'identificadorRegisto' => $identificador,
                'parametrosRegresso' => $parametrosRegresso,
            ],
        )->header('Cache-Control', 'private, no-store');
    }

    public function indice(
        Request $pedido,
        ServicoListagemOuvirMaisTarde $servico,
    ): Response {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        abort_unless($utilizador->temAcessoAtivo(), 403);

        Gate::forUser($utilizador)->authorize(
            'viewAny',
            MetalThursday::class,
        );

        $tipo = $pedido->query('tipo', 'todos');

        if (! is_string($tipo) || ! in_array($tipo, [
            'todos',
            'metal_thursday',
            'lancamento',
            'musica',
        ], true)) {
            $tipo = 'todos';
        }

        $ordenacao = $pedido->query('ordenacao', 'recentes');

        if (! is_string($ordenacao) || ! in_array($ordenacao, [
            'recentes',
            'antigos',
            'alfabetica_asc',
            'alfabetica_desc',
        ], true)) {
            $ordenacao = 'recentes';
        }

        $ordenarPor = $pedido->query('ordenar_por');
        $ordem = $pedido->query('ordem');

        if (in_array($ordenarPor, ['data', 'titulo'], true)) {
            $ordenacao = match ($ordenarPor) {
                'titulo' => $ordem === 'asc'
                    ? 'alfabetica_asc'
                    : 'alfabetica_desc',
                default => $ordem === 'asc'
                    ? 'antigos'
                    : 'recentes',
            };
        }

        $porPagina = app(
            ServicoParametrosListagemMetalThursday::class,
        )->obterNumeroPorPagina($pedido);

        $pesquisa = $pedido->query('pesquisa');

        if (
            ! is_string($pesquisa)
            || ! mb_check_encoding($pesquisa, 'UTF-8')
            || mb_strlen(trim($pesquisa)) > 100
        ) {
            $pesquisa = null;
        } else {
            $pesquisa = trim($pesquisa);
            $pesquisa = $pesquisa !== '' ? $pesquisa : null;
        }

        $pagina = filter_var(
            $pedido->query('page', 1),
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 1_000_000,
                ],
            ],
        );

        $pagina = is_int($pagina) ? $pagina : 1;

        $parametros = [
            'tipo' => $tipo,
            'ordenacao' => $ordenacao,
            'por_pagina' => $porPagina,
        ];

        if ($pesquisa !== null) {
            $parametros['pesquisa'] = $pesquisa;
        }

        $paginador = $servico->paginar(
            $utilizador->id,
            tipo: $tipo,
            pagina: $pagina,
            porPagina: $porPagina,
            ordenacao: $ordenacao,
            pesquisa: $pesquisa,
        );

        if ($pagina > $paginador->lastPage()) {
            $paginador = $servico->paginar(
                $utilizador->id,
                tipo: $tipo,
                pagina: $paginador->lastPage(),
                porPagina: $porPagina,
                ordenacao: $ordenacao,
                pesquisa: $pesquisa,
            );
        }

        $paginador->appends($parametros);

        $identificadores = [];

        foreach ($paginador as $registo) {
            $identificadores[] = $registo->id;
        }

        return response()->view(
            'ouvir-mais-tarde.indice',
            [
                'paginador' => $paginador,
                'dados' => $servico->obterDadosApresentacao(
                    $utilizador->id,
                    $identificadores,
                ),
                'totais' => $servico->contarPorTipo($utilizador->id),
                'tipoAtual' => $tipo,
                'ordenacaoAtual' => $ordenacao,
                'porPagina' => $porPagina,
                'opcoesPorPagina' => ServicoParametrosListagemMetalThursday::OPCOES_POR_PAGINA,
                'pesquisaAtual' => $pesquisa,
                'parametros' => $parametros,
            ],
        )->header('Cache-Control', 'private, no-store');
    }
}
