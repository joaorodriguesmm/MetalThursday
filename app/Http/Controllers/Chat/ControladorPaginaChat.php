<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoModeracaoChat;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ControladorPaginaChat extends Controller
{
    use AuthorizesRequests;

    public function __invoke(Request $pedido, ServicoModeracaoChat $moderacao): Response
    {
        $this->authorize('viewAny', Conversa::class);

        $autor = $pedido->user('sessao');
        $podeModerar = $autor instanceof Utilizador && $autor->possuiPrivilegiosAdministrativos();

        return response()->view('chat.indice', [
            'podeModerar' => $podeModerar,
            'denunciasPendentes' => $autor instanceof Utilizador && $podeModerar ? $moderacao->contarPendentes($autor) : 0,
        ], 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
