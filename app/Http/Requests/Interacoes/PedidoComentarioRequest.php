<?php

declare(strict_types=1);

namespace App\Http\Requests\Interacoes;

use App\Models\Interacoes\Comentario;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Define a validação comum dos pedidos de comentários.
 *
 * É utilizado pelos pedidos de criação, resposta e atualização de
 * comentários. Cada pedido concreto aplica a respetiva política antes da
 * normalização e da validação dos dados.
 *
 * A normalização efetuada nesta camada melhora a resposta de validação
 * apresentada ao cliente. O modelo {@see Comentario} volta a validar o
 * conteúdo antes da persistência, protegendo outros pontos de entrada.
 *
 * @since 2.0.0
 */
abstract class PedidoComentarioRequest extends FormRequest
{
    /**
     * Normaliza o conteúdo antes da validação.
     *
     * Os finais de linha são convertidos para o formato Unix. Os espaços,
     * tabulações e quebras de linha exteriores são removidos, preservando os
     * restantes caracteres para que a validação possa rejeitá-los quando
     * necessário.
     *
     * Os espaços e as quebras de linha interiores são preservados.
     *
     * @since 2.0.0
     */
    protected function prepareForValidation(): void
    {
        // O formulário AJAX envia a lista em JSON dentro de FormData.
        $mencoes = $this->input('mencoes');
        if (is_string($mencoes) && strlen($mencoes) <= 16384 && str_starts_with(ltrim($mencoes), '[')) {
            try {
                $this->merge(['mencoes' => json_decode($mencoes, true, 16, JSON_THROW_ON_ERROR)]);
            } catch (\JsonException) {
                // Preserva o valor inválido para as regras de validação.
            }
        }

        $conteudo = $this->input(
            'conteudo',
        );

        if (! is_string($conteudo)) {
            return;
        }

        $this->merge([
            'conteudo' => $this->normalizarConteudo(
                $conteudo,
            ),
        ]);
    }

    /**
     * Obtém as regras de validação.
     *
     * @return array<string, list<string|Closure>> Regras de validação.
     *
     * @since 2.0.0
     */
    public function rules(): array
    {
        return [
            'mencoes' => ['sometimes', 'array', 'list', 'max:'.ServicoMencoesUtilizadores::MAXIMO_OCORRENCIAS],
            'mencoes.*' => ['required', 'array:utilizador_id,inicio,comprimento'],
            'mencoes.*.utilizador_id' => ['required', 'integer', 'min:1'],
            'mencoes.*.inicio' => ['required', 'integer', 'min:0'],
            'mencoes.*.comprimento' => ['required', 'integer', 'min:2'],

            'conteudo' => [
                'bail',
                'required',
                'string',
                'max:'.Comentario::COMPRIMENTO_MAXIMO_CONTEUDO,

                /**
                 * Confirma que o conteúdo é texto UTF-8 válido e não contém
                 * caracteres de controlo incompatíveis com um comentário.
                 *
                 * @param  string  $atributo  Nome do atributo.
                 * @param  mixed  $valor  Valor recebido.
                 * @param  Closure(string): void  $falhar  Função de erro.
                 *
                 * @since 2.0.0
                 */
                static function (
                    string $atributo,
                    mixed $valor,
                    Closure $falhar,
                ): void {
                    if (! is_string($valor)) {
                        return;
                    }

                    if (
                        preg_match(
                            '//u',
                            $valor,
                        ) !== 1
                    ) {
                        $falhar(
                            'O comentário contém texto inválido.',
                        );

                        return;
                    }

                    if (
                        preg_match(
                            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
                            $valor,
                        ) === 1
                    ) {
                        $falhar(
                            'O comentário contém caracteres inválidos.',
                        );
                    }
                },
            ],
        ];
    }

    /**
     * Obtém as mensagens de validação.
     *
     * @return array<string, string> Mensagens de validação.
     *
     * @since 2.0.0
     */
    public function messages(): array
    {
        return [
            'conteudo.required' => 'Por favor, insere o texto do comentário.',

            'conteudo.string' => 'O comentário deve ser uma sequência de caracteres.',

            'conteudo.max' => sprintf(
                'O comentário não pode ter mais de %d caracteres.',
                Comentario::COMPRIMENTO_MAXIMO_CONTEUDO,
            ),
        ];
    }

    /**
     * Obtém os nomes apresentados para os atributos.
     *
     * @return array<string, string> Nomes legíveis dos atributos.
     *
     * @since 2.0.0
     */
    public function attributes(): array
    {
        return [
            'conteudo' => 'comentário',
        ];
    }

    /**
     * Obtém o conteúdo validado do comentário.
     *
     * @return string Conteúdo normalizado.
     *
     * @throws LogicException Quando o resultado validado não contém uma
     *                        string não vazia.
     *
     * @since 2.0.0
     */
    final public function obterConteudo(): string
    {
        $conteudo = $this->validated(
            'conteudo',
        );

        if (
            ! is_string($conteudo)
            || $conteudo === ''
        ) {
            throw new LogicException(
                'O pedido validado não contém o texto do comentário.',
            );
        }

        return $conteudo;
    }

    /**
     * Obtém as menções em ordem canónica, com posições no texto normalizado.
     * A ausência do campo distingue clientes antigos de uma remoção explícita.
     *
     * @return list<array{utilizador_id: int, inicio: int, comprimento: int}>|null
     */
    final public function obterMencoes(): ?array
    {
        $dados = $this->validated('mencoes');

        if ($dados === null) {
            return null;
        }

        if (! is_array($dados) || ! array_is_list($dados)) {
            throw ValidationException::withMessages(['mencoes' => 'A lista de menções é inválida.']);
        }

        $mencoes = [];
        foreach ($dados as $mencao) {
            if (! is_array($mencao)
                || ! is_int($id = $mencao['utilizador_id'] ?? null)
                || ! is_int($inicio = $mencao['inicio'] ?? null)
                || ! is_int($comprimento = $mencao['comprimento'] ?? null)) {
                throw ValidationException::withMessages(['mencoes' => 'Os identificadores e posições das menções devem ser inteiros.']);
            }

            $mencoes[] = ['utilizador_id' => $id, 'inicio' => $inicio, 'comprimento' => $comprimento];
        }

        usort($mencoes, static fn (array $a, array $b): int => [$a['inicio'], $a['utilizador_id'], $a['comprimento']]
            <=> [$b['inicio'], $b['utilizador_id'], $b['comprimento']]);

        return $mencoes;
    }

    /**
     * Normaliza o conteúdo de um comentário.
     *
     * @param  string  $conteudo  Conteúdo recebido.
     * @return string Conteúdo normalizado.
     *
     * @since 2.0.0
     */
    private function normalizarConteudo(
        string $conteudo,
    ): string {
        return trim(
            str_replace(
                [
                    "\r\n",
                    "\r",
                ],
                "\n",
                $conteudo,
            ),
            " \t\n",
        );
    }
}
