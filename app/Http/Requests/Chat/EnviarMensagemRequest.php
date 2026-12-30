<?php

declare(strict_types=1);

namespace App\Http\Requests\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Servicos\Chat\NormalizadorConteudoMensagem;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\ServicoMencoesChat;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Valida e autoriza pedidos HTTP de envio de mensagens.
 *
 * @since 2.0.0
 */
final class EnviarMensagemRequest extends FormRequest
{
    private ?Conversa $conversaAutorizada = null;

    public function authorize(ResolvedorConversaChat $resolvedor): bool
    {
        $utilizador = $this->obterUtilizador();
        $identificador = $this->route('conversa');

        abort_unless(is_string($identificador), Response::HTTP_NOT_FOUND);

        $this->conversaAutorizada = $resolvedor->paraEnvio($utilizador, $identificador);

        return true;
    }

    protected function prepareForValidation(): void
    {
        $conteudo = $this->input('conteudo');

        if (is_string($conteudo)) {
            $normalizado = NormalizadorConteudoMensagem::normalizar($conteudo);

            if ($normalizado !== null) {
                $this->merge(['conteudo' => $normalizado]);
            }
        }
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'conteudo' => [
                'bail',
                'required',
                'string',
                'max:'.Mensagem::COMPRIMENTO_MAXIMO_CONTEUDO,
                static function (string $atributo, mixed $valor, Closure $falhar): void {
                    if (is_string($valor) && NormalizadorConteudoMensagem::normalizar($valor) === null) {
                        $falhar('A mensagem deve conter texto válido, sem caracteres de controlo.');
                    }
                },
            ],
            'chave_submissao' => ['required', 'string', 'uuid'],
            'mensagem_resposta_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'mencoes' => ['sometimes', 'array', 'max:'.ServicoMencoesChat::MAXIMO_OCORRENCIAS],
            'mencoes.*' => ['required', 'array:utilizador_id,inicio,comprimento'],
            'mencoes.*.utilizador_id' => ['required', 'integer', 'min:1'],
            'mencoes.*.inicio' => ['required', 'integer', 'min:0'],
            'mencoes.*.comprimento' => ['required', 'integer', 'min:2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'conteudo.required' => 'Por favor, insere o texto da mensagem.',
            'conteudo.string' => 'A mensagem deve conter texto.',
            'conteudo.max' => 'A mensagem não pode ter mais de '.Mensagem::COMPRIMENTO_MAXIMO_CONTEUDO.' caracteres.',
            'chave_submissao.required' => 'A chave de submissão é obrigatória.',
            'chave_submissao.uuid' => 'A chave de submissão é inválida.',
            'mensagem_resposta_id.integer' => 'O identificador da mensagem respondida é inválido.',
            'mensagem_resposta_id.min' => 'O identificador da mensagem respondida é inválido.',
        ];
    }

    public function obterUtilizador(): Utilizador
    {
        $utilizador = $this->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        return $utilizador;
    }

    public function obterConversa(): Conversa
    {
        return $this->conversaAutorizada ?? throw new LogicException('A conversa ainda não foi autorizada.');
    }

    public function obterConteudo(): string
    {
        $conteudo = $this->validated('conteudo');

        if (! is_string($conteudo)) {
            throw new LogicException('O pedido validado não contém o texto da mensagem.');
        }

        return $conteudo;
    }

    public function obterChaveSubmissao(): string
    {
        $chave = $this->validated('chave_submissao');

        if (! is_string($chave)) {
            throw new LogicException('O pedido validado não contém a chave de submissão.');
        }

        return $chave;
    }

    /** @return array<mixed> */
    public function obterMencoes(): array
    {
        $mencoes = $this->validated('mencoes', []);

        if (! is_array($mencoes)) {
            throw new LogicException('O pedido validado não contém menções válidas.');
        }

        return $mencoes;
    }

    public function obterMensagemRespostaId(): ?int
    {
        $identificador = $this->validated('mensagem_resposta_id');

        if ($identificador === null) {
            return null;
        }

        if (is_int($identificador) || is_string($identificador)) {
            return (int) $identificador;
        }

        throw new LogicException('O pedido validado não contém um identificador válido.');
    }
}
