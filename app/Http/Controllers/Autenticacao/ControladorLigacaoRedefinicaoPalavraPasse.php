<?php

declare(strict_types=1);

namespace App\Http\Controllers\Autenticacao;

use App\Http\Controllers\Controller;
use App\Http\Requests\Autenticacao\SolicitarRedefinicaoPalavraPasseRequest;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use SensitiveParameter;
use Throwable;

/**
 * Gere o pedido de envio da ligação de redefinição da palavra-passe.
 *
 * O resultado devolvido pelo broker de palavras-passe nunca é apresentado ao
 * visitante, impedindo a enumeração de contas registadas.
 *
 * @since 1.0.0
 */
final class ControladorLigacaoRedefinicaoPalavraPasse extends Controller
{
    /**
     * Mensagem genérica apresentada depois do pedido.
     *
     * A mesma mensagem é utilizada independentemente da existência da conta,
     * do envio efetivo da ligação ou da aplicação de uma limitação temporária.
     *
     * @var string
     *
     * @since 2.0.0
     */
    private const MENSAGEM_PEDIDO_RECEBIDO =
        'Se existir uma conta associada ao endereço indicado, será enviada uma ligação para redefinir a palavra-passe.';

    /**
     * Apresenta o formulário de recuperação da palavra-passe.
     *
     * @return View Formulário de recuperação.
     *
     * @since 1.0.0
     */
    public function apresentar(): View
    {
        return view(
            'autenticacao.recuperar-palavra-passe',
        );
    }

    /**
     * Solicita o envio da ligação de redefinição da palavra-passe.
     *
     * O resultado normal devolvido pelo broker é deliberadamente ignorado.
     * Assim, a resposta não permite distinguir entre um endereço existente,
     * um endereço desconhecido ou um pedido temporariamente limitado.
     *
     * A emissão é transacional e o envio ocorre após a confirmação da transação.
     * Falhas de envio são registadas sem revelar a existência da conta.
     *
     * @param  SolicitarRedefinicaoPalavraPasseRequest  $pedido  Pedido
     *                                                           validado.
     * @return RedirectResponse Redirecionamento para o formulário.
     *
     * @since 1.0.0
     */
    public function enviar(
        SolicitarRedefinicaoPalavraPasseRequest $pedido,
    ): RedirectResponse {
        $email =
            $pedido->email();

        /*
         * A chave `email` pertence ao contrato técnico do broker de
         * palavras-passe do Laravel.
         */
        DB::transaction(static function () use ($email): void {
            $utilizadorBloqueado = Utilizador::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            Password::broker()->sendResetLink(
                [
                    'email' => $email,
                    'id' => $utilizadorBloqueado->id ?? 0,
                ],
                static function (
                    Utilizador $utilizador,
                    #[SensitiveParameter]
                    string $token,
                ): string {
                    DB::afterCommit(static function () use ($utilizador, $token): void {
                        try {
                            $utilizador->sendPasswordResetNotification($token);
                        } catch (Throwable $excecao) {
                            Log::error(
                                'Ocorreu um erro ao enviar a ligação de redefinição da palavra-passe.',
                                ['excecao' => $excecao::class],
                            );
                        }
                    });

                    return Password::RESET_LINK_SENT;
                },
            );
        }, 3);

        return to_route(
            'autenticacao.recuperar-palavra-passe',
        )
            ->withInput([
                'email' => $email,
            ])
            ->with(
                'informacao',
                self::MENSAGEM_PEDIDO_RECEBIDO,
            );
    }
}
