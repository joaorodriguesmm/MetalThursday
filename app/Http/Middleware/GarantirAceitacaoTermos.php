<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Autenticacao\Utilizador;
use App\Servicos\Legal\ServicoAceitacaoTermos;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige a aceitação das condições em vigor antes do acesso à aplicação.
 *
 * A verificação é efetuada em cada pedido autenticado, sem confiar num
 * estado de aceitação guardado na sessão do utilizador.
 */
final class GarantirAceitacaoTermos
{
    /** @var list<string> */
    private const ROTAS_DISPENSADAS = [
        'legal.termos-e-condicoes',
        'legal.normas-da-comunidade',
        'legal.politica-de-privacidade',
        'legal.politica-de-cookies',
        'legal.aceitacao.apresentar',
        'legal.aceitacao.aceitar',
        'logout',
        'verification.verify',
        'verification.notice',
        'autenticacao.verificacao-email.recuperar',
    ];

    public function __construct(
        private readonly ServicoAceitacaoTermos $servicoAceitacaoTermos,
    ) {}

    /** @param Closure(Request): Response $seguinte */
    public function handle(Request $pedido, Closure $seguinte): Response
    {
        $utilizador = Auth::guard('sessao')->user();

        if (
            ! $utilizador instanceof Utilizador
            || $pedido->routeIs(...self::ROTAS_DISPENSADAS)
            || $this->servicoAceitacaoTermos->temAceitacaoAtual($utilizador)
        ) {
            return $seguinte($pedido);
        }

        // Uma conta ainda por verificar deve poder concluir a verificação
        // antes de confirmar as condições numa sessão válida.
        $rota = $utilizador->hasVerifiedEmail()
            ? 'legal.aceitacao.apresentar'
            : 'verification.notice';

        if ($pedido->expectsJson() || $pedido->ajax()) {
            return response()->json([
                'mensagem' => 'É necessário confirmares as condições de participação para continuares.',
                'codigo' => 'aceitacao_termos_necessaria',
                'url_aceitacao' => route($rota),
            ], Response::HTTP_FORBIDDEN)
                ->header('Cache-Control', 'private, no-store');
        }

        // Nunca repetir automaticamente uma operação de escrita.
        $estado = $pedido->isMethodSafe()
            ? Response::HTTP_FOUND
            : Response::HTTP_SEE_OTHER;

        return to_route($rota, [], $estado)
            ->header('Cache-Control', 'private, no-store');
    }
}
