<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve identificadores HTTP e aplica a política sem revelar conversas
 * privadas de terceiros. Os serviços voltam a autorizar cada operação.
 *
 * @since 2.0.0
 */
final class ResolvedorConversaChat
{
    public function paraConsulta(Utilizador $utilizador, string $identificador): Conversa
    {
        return $this->resolver($utilizador, $identificador, 'view');
    }

    public function paraEnvio(Utilizador $utilizador, string $identificador): Conversa
    {
        return $this->resolver($utilizador, $identificador, 'enviarMensagem');
    }

    private function resolver(Utilizador $utilizador, string $identificador, string $capacidade): Conversa
    {
        $id = filter_var($identificador, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, Response::HTTP_NOT_FOUND);

        $conversa = Conversa::query()->find($id);
        abort_unless($conversa !== null, Response::HTTP_NOT_FOUND);

        $decisao = Gate::forUser($utilizador)->inspect($capacidade, $conversa);

        abort_unless($decisao->allowed(), $decisao->status() ?? Response::HTTP_FORBIDDEN);

        return $conversa;
    }
}
