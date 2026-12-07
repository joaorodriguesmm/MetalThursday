<?php

declare(strict_types=1);

namespace App\Http\Controllers\Musica;

use App\Http\Controllers\Controller;
use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use App\Servicos\Musica\ServicoContextoIdentidadeMusical;
use App\Servicos\Musica\ServicoIdentidadeMusical;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Disponibiliza sugestões de músicas existentes para os formulários
 * de criação e edição de MetalThursdays.
 *
 * A pesquisa não cria músicas nem altera associações do catálogo.
 *
 * @since 2.0.0
 */
final class ControladorPesquisaMusica extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ServicoIdentidadeMusical $identidade,
        private readonly ServicoContextoIdentidadeMusical $contexto,
    ) {}

    public function pesquisar(Request $pedido): JsonResponse
    {
        if ($pedido->has('metal_thursday_id')) {
            $contexto = $pedido->validate([
                'metal_thursday_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]);

            $metalThursday = MetalThursday::query()
                ->findOrFail((int) $contexto['metal_thursday_id']);

            $this->authorize('update', $metalThursday);
        } else {
            $this->authorize('create', MetalThursday::class);
        }

        $dados = $pedido->validate([
            'artista_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'titulo' => [
                'required',
                'string',
                'max:'.Musica::COMPRIMENTO_MAXIMO_TITULO,
            ],
        ], [
            'artista_id.required' => 'Seleciona o artista da música.',
            'artista_id.integer' => 'O artista selecionado não é válido.',
            'artista_id.min' => 'O artista selecionado não é válido.',
            'titulo.required' => 'Indica o título da música.',
            'titulo.string' => 'O título da música não é válido.',
            'titulo.max' => 'O título da música excede o comprimento permitido.',
        ]);

        $artista = Artista::query()
            ->findOrFail((int) $dados['artista_id']);

        $this->authorize('view', $artista);

        $candidatas = $this->identidade
            ->obterCandidatas($artista->id, $dados['titulo']);

        $contextos = $this->contexto->obterContextos(
            array_values(
                $candidatas->map(
                    static fn (Musica $musica): int => $musica->id,
                )->all(),
            ),
            $artista->id,
        );

        $resultados = $candidatas
            ->map(static fn (Musica $musica): array => [
                'id' => $musica->id,
                'titulo' => $musica->titulo,
                ...$contextos[$musica->id],
            ])
            ->values()
            ->all();

        return response()->json([
            'resultados' => $resultados,
        ])->header('Cache-Control', 'private, no-store');
    }
}
