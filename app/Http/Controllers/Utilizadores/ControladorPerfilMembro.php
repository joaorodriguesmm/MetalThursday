<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use Illuminate\View\View;

/** Apresenta exclusivamente os dados de identificação partilhados entre membros. */
final class ControladorPerfilMembro extends Controller
{
    public function __invoke(string $utilizador): View
    {
        $identificador = filter_var($utilizador, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        abort_if($identificador === false, 404);

        $membro = Utilizador::query()
            ->comAcessoAtivo()
            ->whereNotNull('email_verified_at')
            ->select(['id', 'nome', 'fotografia'])
            ->findOrFail($identificador);

        return view('utilizadores.perfil-membro', [
            'membro' => $membro,
        ]);
    }
}
