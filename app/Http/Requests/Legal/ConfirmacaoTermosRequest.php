<?php

declare(strict_types=1);

namespace App\Http\Requests\Legal;

use App\Servicos\Legal\ServicoAceitacaoTermos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Mantém um único contrato de confirmação para o registo e os membros existentes.
 */
abstract class ConfirmacaoTermosRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $condicoes = app(ServicoAceitacaoTermos::class)->obterCondicoesAtuais();

        return [
            'versao_termos' => ['bail', 'required', 'string', Rule::in([$condicoes['versao_termos']])],
            'versao_normas' => ['bail', 'required', 'string', Rule::in([$condicoes['versao_normas']])],
            'idade_minima' => ['bail', 'required', 'integer', Rule::in([$condicoes['idade_minima']])],
            'aceitou_termos_e_normas' => ['accepted'],
            'confirmou_idade_minima' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'versao_termos.*' => 'As condições de participação foram alteradas. Consulta-as novamente.',
            'versao_normas.*' => 'As condições de participação foram alteradas. Consulta-as novamente.',
            'idade_minima.*' => 'As condições de participação foram alteradas. Consulta-as novamente.',
            'aceitou_termos_e_normas.accepted' => 'É necessário aceitar os termos e as normas da comunidade.',
            'confirmou_idade_minima.accepted' => 'É necessário confirmar a idade mínima de participação.',
        ];
    }

    /**
     * @return array{versao_termos: string, versao_normas: string, idade_minima: int, aceitou_termos_e_normas: bool, confirmou_idade_minima: bool}
     */
    public function confirmacaoTermos(): array
    {
        $versaoTermos = $this->validated('versao_termos');
        $versaoNormas = $this->validated('versao_normas');

        if (! is_string($versaoTermos) || ! is_string($versaoNormas)) {
            throw new LogicException('O pedido validado não contém versões válidas.');
        }

        return [
            'versao_termos' => $versaoTermos,
            'versao_normas' => $versaoNormas,
            'idade_minima' => $this->integer('idade_minima'),
            'aceitou_termos_e_normas' => $this->boolean('aceitou_termos_e_normas'),
            'confirmou_idade_minima' => $this->boolean('confirmou_idade_minima'),
        ];
    }
}
