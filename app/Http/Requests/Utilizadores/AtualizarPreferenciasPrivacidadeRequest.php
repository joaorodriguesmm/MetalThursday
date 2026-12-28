<?php

declare(strict_types=1);

namespace App\Http\Requests\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida as preferências de privacidade do próprio membro.
 *
 * @since 2.0.0
 */
final class AtualizarPreferenciasPrivacidadeRequest extends FormRequest
{
    protected $errorBag = 'preferenciasPrivacidade';

    public function authorize(): bool
    {
        $utilizador = $this->user('sessao');

        return $utilizador instanceof Utilizador
            && $utilizador->temAcessoAtivo()
            && $utilizador->hasVerifiedEmail();
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'partilhar_data_nascimento' => [
                'required',
                'boolean',
            ],

            'partilhar_estatisticas_pessoais' => [
                'required',
                'boolean',
            ],

            'partilhar_musicas_favoritas' => [
                'required',
                'boolean',
            ],

            'id' => ['missing'],
            'utilizador_id' => ['missing'],
            'nome' => ['missing'],
            'email' => ['missing'],
            'papel' => ['missing'],
            'data_nascimento' => ['missing'],
            'biografia' => ['missing'],
            'localidade' => ['missing'],
            'generos_preferidos' => ['missing'],
            'bandas_preferidas' => ['missing'],
            'ligacoes' => ['missing'],
            'remover_guardados_ao_ouvir' => ['missing'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'É necessário indicar o estado desta preferência.',
            'boolean' => 'O estado desta preferência é inválido.',
            'missing' => 'Este campo não pode ser alterado neste formulário.',
        ];
    }
}
