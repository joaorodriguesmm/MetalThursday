<?php

declare(strict_types=1);

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Legal\AceitarTermosRequest;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Legal\ServicoAceitacaoTermos;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Permite aos membros confirmar as condições de participação em vigor.
 */
final class ControladorAceitacaoTermos extends Controller
{
    public function __construct(
        private readonly ServicoAceitacaoTermos $servicoAceitacaoTermos,
    ) {}

    public function apresentar(Request $pedido): View|RedirectResponse
    {
        $utilizador = $this->obterUtilizador($pedido);

        if ($this->servicoAceitacaoTermos->temAceitacaoAtual($utilizador)) {
            return to_route('inicio');
        }

        return view('legal.aceitar-termos', [
            'condicoesParticipacao' => $this->servicoAceitacaoTermos->obterCondicoesAtuais(),
        ]);
    }

    public function aceitar(AceitarTermosRequest $pedido): RedirectResponse
    {
        $utilizador = $this->obterUtilizador($pedido);
        $confirmacao = $pedido->confirmacaoTermos();

        try {
            $this->servicoAceitacaoTermos->aceitar(
                $utilizador,
                $confirmacao['versao_termos'],
                $confirmacao['versao_normas'],
                $confirmacao['idade_minima'],
                $confirmacao['aceitou_termos_e_normas'],
                $confirmacao['confirmou_idade_minima'],
            );
        } catch (DomainException) {
            throw ValidationException::withMessages([
                'versao_termos' => 'As condições de participação foram alteradas. Consulta-as novamente.',
            ])->redirectTo(route('legal.aceitacao.apresentar'));
        }

        return to_route('inicio')->with('sucesso', 'Condições de participação aceites.');
    }

    private function obterUtilizador(Request $pedido): Utilizador
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            abort(403);
        }

        return $utilizador;
    }
}
