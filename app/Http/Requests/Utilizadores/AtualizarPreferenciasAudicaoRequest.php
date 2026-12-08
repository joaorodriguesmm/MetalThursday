<?php

declare(strict_types=1);

namespace App\Http\Requests\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida as preferências pessoais relacionadas com as audições.
 *
 * @since 2.0.0
 */
final class AtualizarPreferenciasAudicaoRequest extends FormRequest
{
    /** @var string */
    protected $errorBag = 'preferenciasAudicao';

    public function authorize(): bool
    {
        return $this->user('sessao') instanceof Utilizador;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'remover_guardados_ao_ouvir' => [
                'bail',
                'required',
                'boolean',
            ],
            'utilizador_id' => ['missing'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'remover_guardados_ao_ouvir' => 'remoção automática dos conteúdos guardados',
            'utilizador_id' => 'identificador do utilizador',
        ];
    }

    public function removerGuardadosAoOuvir(): bool
    {
        return $this->boolean('remover_guardados_ao_ouvir');
    }
}
