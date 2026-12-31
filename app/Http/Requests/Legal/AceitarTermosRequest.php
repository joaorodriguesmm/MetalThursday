<?php

declare(strict_types=1);

namespace App\Http\Requests\Legal;

use App\Models\Autenticacao\Utilizador;

final class AceitarTermosRequest extends ConfirmacaoTermosRequest
{
    public function authorize(): bool
    {
        return $this->user('sessao') instanceof Utilizador;
    }
}
