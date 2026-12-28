<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Apresenta o diretório comunitário de membros ativos e verificados.
 *
 * @since 2.0.0
 */
final class ControladorDiretorioMembros extends Controller
{
    private const MAXIMO_PESQUISA = 100;

    private const MEMBROS_POR_PAGINA = 24;

    public function __invoke(Request $pedido): Response
    {
        $visitante = $pedido->user('sessao');

        abort_unless(
            $visitante instanceof Utilizador
                && $visitante->temAcessoAtivo()
                && $visitante->hasVerifiedEmail(),
            403,
        );

        $pesquisa = $pedido->query('pesquisa', '');

        if (
            ! is_string($pesquisa)
            || mb_strlen($pesquisa) > self::MAXIMO_PESQUISA
        ) {
            abort(422, 'O termo de pesquisa é inválido.');
        }

        $pesquisa = trim($pesquisa);

        $consulta = Utilizador::query()
            ->comAcessoAtivo()
            ->whereNotNull('email_verified_at')
            ->where('papel', '!=', PapelUtilizador::SuperAdministrador->value)
            ->select([
                'id',
                'nome',
                'fotografia',
                'localidade',
                'membro_desde',
            ]);

        if ($pesquisa !== '') {
            $padrao = '%'.strtr($pesquisa, [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_',
            ]).'%';

            $consulta->where(
                static function (Builder $consulta) use ($padrao): void {
                    $consulta
                        ->whereRaw("nome LIKE ? ESCAPE '!'", [$padrao])
                        ->orWhereRaw("localidade LIKE ? ESCAPE '!'", [$padrao]);
                },
            );
        }

        $membros = $consulta
            ->orderBy('nome')
            ->orderBy('id')
            ->paginate(self::MEMBROS_POR_PAGINA)
            ->appends($pesquisa !== '' ? ['pesquisa' => $pesquisa] : []);

        return response()
            ->view('utilizadores.membros', [
                'membros' => $membros,
                'pesquisa' => $pesquisa,
                'identificadorVisitante' => $visitante->id,
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
