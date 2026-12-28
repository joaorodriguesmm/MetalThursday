<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Comum\Ligacao;
use App\Models\MetalThursday\MetalThursday;
use App\Servicos\Interacoes\ServicoListagemFavoritosMusicas;
use App\Servicos\Utilizadores\ServicoEstatisticasPerfilMembro;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Apresenta o perfil comunitário de um membro.
 *
 * A consulta é independente da gestão administrativa e respeita
 * as preferências de privacidade do membro consultado.
 *
 * @since 2.0.0
 */
final class ControladorPerfilMembro extends Controller
{
    public function __invoke(
        Request $pedido,
        string $utilizador,
    ): Response {
        $visitante = $pedido->user('sessao');

        abort_unless(
            $visitante instanceof Utilizador
                && $visitante->temAcessoAtivo()
                && $visitante->hasVerifiedEmail(),
            403,
        );

        $identificador = filter_var($utilizador, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        abort_if($identificador === false, 404);

        $perfilProprio = $visitante->id === $identificador;

        $membro = Utilizador::query()
            ->comAcessoAtivo()
            ->whereNotNull('email_verified_at')
            ->select([
                'id',
                'nome',
                'fotografia',
                'biografia',
                'localidade',
                'membro_desde',
                'generos_preferidos',
                'bandas_preferidas',
                'partilhar_data_nascimento',
            ])
            ->selectRaw(
                'CASE
                    WHEN partilhar_data_nascimento = 1 OR id = ?
                    THEN data_nascimento
                    ELSE NULL
                END AS data_nascimento',
                [$visitante->id],
            )
            ->findOrFail($identificador);

        $ligacoes = $membro
            ->ligacoes()
            ->get(['titulo', 'url'])
            ->filter(static fn (Ligacao $ligacao): bool => in_array(
                mb_strtolower((string) parse_url($ligacao->url, PHP_URL_SCHEME)),
                ['http', 'https'],
                true,
            ))
            ->map(static fn (Ligacao $ligacao): array => [
                'titulo' => $ligacao->titulo,
                'url' => $ligacao->url,
            ])
            ->values()
            ->all();

        $publicacoes = MetalThursday::query()
            ->publicadas()
            ->where('autor_id', $membro->id)
            ->with('edicao:id,nome')
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->paginate(
                8,
                ['id', 'nome', 'data', 'edicao_id'],
                'pagina_publicacoes',
            )
            ->fragment('publicacoes-membro');

        $estatisticasPartilhadas = Utilizador::query()
            ->whereKey($membro->id)
            ->where('partilhar_estatisticas_pessoais', true)
            ->exists();

        $estatisticas = $perfilProprio || $estatisticasPartilhadas
            ? app(ServicoEstatisticasPerfilMembro::class)->obter(
                $membro,
                $publicacoes->total(),
            )
            : null;

        $favoritasPartilhadas = Utilizador::query()
            ->whereKey($membro->id)
            ->where('partilhar_musicas_favoritas', true)
            ->exists();

        $favoritas = null;
        $origensFavoritas = [];

        if ($perfilProprio || $favoritasPartilhadas) {
            $servicoFavoritas = app(ServicoListagemFavoritosMusicas::class);

            $paginaFavoritas = filter_var(
                $pedido->query('pagina_favoritas'),
                FILTER_VALIDATE_INT,
                ['options' => [
                    'min_range' => 1,
                    'max_range' => 1_000_000,
                ]],
            );

            $paginaFavoritas = is_int($paginaFavoritas)
                ? $paginaFavoritas
                : 1;

            $favoritas = $servicoFavoritas->paginar(
                $membro->id,
                null,
                $paginaFavoritas,
                porPagina: 8,
                apenasDisponiveis: true,
                nomePagina: 'pagina_favoritas',
            );

            if ($paginaFavoritas > $favoritas->lastPage()) {
                $favoritas = $servicoFavoritas->paginar(
                    $membro->id,
                    null,
                    $favoritas->lastPage(),
                    porPagina: 8,
                    apenasDisponiveis: true,
                    nomePagina: 'pagina_favoritas',
                );
            }

            $identificadores = [];

            foreach ($favoritas as $favorita) {
                $identificadores[] = $favorita->musica_id;
            }

            $origensFavoritas = $servicoFavoritas->obterOrigens(
                $identificadores,
                null,
            );

            $favoritas
                ->appends('pagina_publicacoes', (string) $publicacoes->currentPage())
                ->fragment('musicas-favoritas-membro');

            $publicacoes->appends(
                'pagina_favoritas',
                (string) $favoritas->currentPage(),
            );
        }

        return response()
            ->view('utilizadores.perfil-membro', [
                'membro' => $membro,
                'perfilProprio' => $perfilProprio,
                'ligacoes' => $ligacoes,
                'publicacoes' => $publicacoes,
                'estatisticas' => $estatisticas,
                'estatisticasPartilhadas' => $estatisticasPartilhadas,
                'favoritas' => $favoritas,
                'favoritasPartilhadas' => $favoritasPartilhadas,
                'origensFavoritas' => $origensFavoritas,
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
