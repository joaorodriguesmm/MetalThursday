<?php

declare(strict_types=1);

namespace App\Http\Requests\MetalThursday\Suporte;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use Closure;

/**
 * Valida a estrutura das menções das secções, incluindo as de rascunhos.
 * A validação dos destinatários e das ocorrências no conteúdo definitivo
 * pertence ao serviço de menções, na transação de persistência.
 *
 * @since 2.0.0
 */
final class RegrasMencoesSecao
{
    /** @return array<string, list<string|Closure>> */
    public static function obter(): array
    {
        $inteiro = static function (string $atributo, mixed $valor, Closure $falhar): void {
            if (! is_int($valor)) {
                $falhar('Os identificadores e posições das menções devem ser inteiros.');
            }
        };

        $maximo = SeccaoMetalThursday::COMPRIMENTO_MAXIMO_DESCRICAO;

        return [
            'seccoes.*.mencoes' => ['sometimes', 'array', 'list', 'max:'.ServicoMencoesUtilizadores::MAXIMO_OCORRENCIAS],
            'seccoes.*.mencoes.*' => ['required', 'array:utilizador_id,inicio,comprimento'],
            'seccoes.*.mencoes.*.utilizador_id' => ['bail', 'required', 'integer', $inteiro, 'min:1'],
            'seccoes.*.mencoes.*.inicio' => ['bail', 'required', 'integer', $inteiro, 'min:0', 'max:'.$maximo],
            'seccoes.*.mencoes.*.comprimento' => ['bail', 'required', 'integer', $inteiro, 'min:2', 'max:'.$maximo],
        ];
    }
}
