<?php

declare(strict_types=1);

namespace App\Servicos\MetalThursday;

use App\Enumeracoes\DirecaoOrdenacao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use LogicException;

/**
 * Pagina as consultas da listagem sem repetir a contagem em páginas válidas.
 *
 * @since 2.0.0
 */
final class ServicoPaginacaoListagemMetalThursday
{
    /** Atributo técnico usado para transportar o total na consulta paginada. */
    private const ALIAS_TOTAL = 'total_resultados_paginacao';

    /**
     * Pagina uma consulta através de uma função de janela.
     *
     * Quando a página pedida não contém registos, executa a contagem
     * convencional como fallback para preservar o total exato.
     *
     * @template TModel of Model
     *
     * @param  Builder<covariant TModel>  $consulta  Consulta a paginar.
     * @param  int  $porPagina  Número de registos por página.
     * @param  Request  $pedido  Pedido HTTP atual.
     * @param  string  $nomePagina  Nome do parâmetro da página.
     * @return LengthAwarePaginator<int, TModel> Paginador preparado.
     *
     * @since 2.0.0
     */
    public function paginar(
        Builder $consulta,
        int $porPagina,
        Request $pedido,
        string $nomePagina = 'page',
    ): LengthAwarePaginator {
        $pagina = Paginator::resolveCurrentPage(
            $nomePagina,
        );

        $consultaContagem = clone $consulta;

        if ($consulta->getQuery()->columns === null) {
            $consulta->select(
                $consulta
                    ->getModel()
                    ->qualifyColumn('*'),
            );
        }

        $consulta->selectRaw(
            'COUNT(*) OVER() AS '.self::ALIAS_TOTAL,
        );

        $registos =
            $consulta
                ->forPage(
                    $pagina,
                    $porPagina,
                )
                ->get();

        $primeiroRegisto =
            $registos->first();

        $total = $primeiroRegisto === null
            ? $consultaContagem
                ->toBase()
                ->getCountForPagination()
            : $this->obterTotal(
                $primeiroRegisto,
            );

        foreach ($registos as $registo) {
            $registo->offsetUnset(
                self::ALIAS_TOTAL,
            );
        }

        $paginador =
            new LengthAwarePaginator(
                $registos,
                $total,
                $porPagina,
                $pagina,
                [
                    'path' => $pedido->url(),
                    'pageName' => $nomePagina,
                ],
            );

        return $paginador->appends(
            $pedido->query(),
        );
    }

    /**
     * Pagina publicações e reservas em atraso na mesma sequência cronológica.
     *
     * A consulta combinada transporta apenas os identificadores, as datas
     * e os tipos de registo. Os modelos e as relações são carregados
     * exclusivamente para os elementos da página pedida.
     *
     * @param  Builder<covariant MetalThursday>  $publicacoes
     * @param  Builder<ReservaMetalThursday>  $atrasos
     * @return LengthAwarePaginator<int, MetalThursday|ReservaMetalThursday>
     *
     * @since 2.0.0
     */
    public function paginarComAtrasos(
        Builder $publicacoes,
        Builder $atrasos,
        int $porPagina,
        Request $pedido,
        string $nomePagina = 'page',
    ): LengthAwarePaginator {
        $pagina = Paginator::resolveCurrentPage($nomePagina);

        $direcao = (
            DirecaoOrdenacao::tentarCriar(
                $pedido->query('direcao_ordenacao'),
            ) ?? DirecaoOrdenacao::Descendente
        )->paraSql();

        $ligacao = $publicacoes->getModel()->getConnection();

        return $ligacao->transaction(
            function () use (
                $publicacoes,
                $atrasos,
                $porPagina,
                $pedido,
                $nomePagina,
                $pagina,
                $direcao,
                $ligacao,
            ): LengthAwarePaginator {
                $consultaPublicacoes = (clone $publicacoes)
                    ->reorder()
                    ->select([
                        'metal_thursdays.id as identificador',
                        'metal_thursdays.data as data',
                    ])
                    ->selectRaw("'publicacao' AS tipo")
                    ->toBase();

                $consultaAtrasos = (clone $atrasos)
                    ->reorder()
                    ->select([
                        'reservas_metal_thursday.id as identificador',
                        'reservas_metal_thursday.data as data',
                    ])
                    ->selectRaw("'atraso' AS tipo")
                    ->toBase();

                $consulta = $ligacao->query()->fromSub(
                    $consultaPublicacoes->unionAll($consultaAtrasos),
                    'arquivo',
                );

                $linhas = (clone $consulta)
                    ->select('arquivo.*')
                    ->selectRaw(
                        'COUNT(*) OVER() AS '.self::ALIAS_TOTAL,
                    )
                    ->orderBy('data', $direcao)
                    ->orderBy('identificador', $direcao)
                    ->orderBy('tipo', $direcao)
                    ->forPage($pagina, $porPagina)
                    ->get();

                $primeiraLinha = $linhas->first();

                $total = $primeiraLinha === null
                    ? $consulta->count()
                    : (int) $primeiraLinha->{self::ALIAS_TOTAL};

                $identificadoresPublicacoes = [];
                $identificadoresAtrasos = [];

                foreach ($linhas as $linha) {
                    if (
                        ! is_numeric($linha->identificador)
                        || (int) $linha->identificador < 1
                    ) {
                        throw new LogicException(
                            'Identificador inválido na listagem combinada.',
                        );
                    }

                    $identificador = (int) $linha->identificador;

                    if ($linha->tipo === 'publicacao') {
                        $identificadoresPublicacoes[] = $identificador;
                    } elseif ($linha->tipo === 'atraso') {
                        $identificadoresAtrasos[] = $identificador;
                    } else {
                        throw new LogicException(
                            'Tipo de registo inválido na listagem combinada.',
                        );
                    }
                }

                $modelosPublicacoes = $identificadoresPublicacoes === []
                    ? []
                    : (clone $publicacoes)
                        ->whereKey($identificadoresPublicacoes)
                        ->get()
                        ->keyBy('id')
                        ->all();

                $modelosAtrasos = $identificadoresAtrasos === []
                    ? []
                    : (clone $atrasos)
                        ->whereKey($identificadoresAtrasos)
                        ->select([
                            'id',
                            'data',
                            'responsavel_id',
                            'metal_thursday_id',
                        ])
                        ->with('responsavel:id,nome')
                        ->get()
                        ->keyBy('id')
                        ->all();

                $registos = [];

                foreach ($linhas as $linha) {
                    $identificador = (int) $linha->identificador;

                    $modelo = $linha->tipo === 'publicacao'
                        ? ($modelosPublicacoes[$identificador] ?? null)
                        : ($modelosAtrasos[$identificador] ?? null);

                    if (
                        ! $modelo instanceof MetalThursday
                        && ! $modelo instanceof ReservaMetalThursday
                    ) {
                        throw new LogicException(
                            'Não foi possível carregar um registo da página.',
                        );
                    }

                    $registos[] = $modelo;
                }

                $paginador = new LengthAwarePaginator(
                    $registos,
                    $total,
                    $porPagina,
                    $pagina,
                    [
                        'path' => $pedido->url(),
                        'pageName' => $nomePagina,
                    ],
                );

                return $paginador->appends($pedido->query());
            },
        );
    }

    /**
     * Obtém o total transportado pela função de janela.
     *
     * @param  Model  $modelo  Modelo da primeira linha da página.
     * @return int Total de resultados.
     *
     * @since 2.0.0
     */
    private function obterTotal(
        Model $modelo,
    ): int {
        $valor =
            $modelo->getAttributes()[
                self::ALIAS_TOTAL
            ] ?? null;

        if (! is_numeric($valor)) {
            throw new LogicException(
                'A consulta paginada não devolveu um total válido.',
            );
        }

        return (int) $valor;
    }
}
