<?php

declare(strict_types=1);

namespace App\Http\Requests\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\Comum\Ligacao;
use App\Regras\Musica\EnderecoWebSeguro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use LogicException;

/**
 * Valida as informações comunitárias do perfil do membro autenticado.
 *
 * Os gostos musicais são independentes do catálogo da aplicação.
 * Os dados administrativos e as preferências de privacidade são geridos
 * separadamente.
 *
 * @since 2.0.0
 */
final class AtualizarPerfilMembroRequest extends FormRequest
{
    public const COMPRIMENTO_MAXIMO_BIOGRAFIA = 2000;

    public const COMPRIMENTO_MAXIMO_LOCALIDADE = 100;

    public const COMPRIMENTO_MAXIMO_PREFERENCIA = 120;

    public const MAXIMO_GENEROS = 10;

    public const MAXIMO_BANDAS = 20;

    public const MAXIMO_LIGACOES = 10;

    /** @var string */
    protected $errorBag = 'perfilMembro';

    public function authorize(): bool
    {
        $utilizador = $this->user('sessao');

        return $utilizador instanceof Utilizador
            && $utilizador->temAcessoAtivo()
            && $utilizador->hasVerifiedEmail();
    }

    /**
     * Normaliza listas expressamente enviadas sem elementos e espaços
     * nos nomes das preferências musicais.
     */
    protected function prepareForValidation(): void
    {
        foreach (['generos', 'bandas', 'ligacoes'] as $campo) {
            if ($this->has($campo) && $this->input($campo) === null) {
                $this->merge([$campo => []]);
            }
        }

        foreach (['generos', 'bandas'] as $campo) {
            $valores = $this->input($campo);

            if (! is_array($valores)) {
                continue;
            }

            $this->merge([
                $campo => array_map(
                    static function (mixed $valor): mixed {
                        if (
                            is_string($valor)
                            && preg_match('/\A[^\x00-\x1F\x7F<>]*\z/u', $valor) === 1
                        ) {
                            return Str::squish($valor);
                        }

                        return $valor;
                    },
                    $valores,
                ),
            ]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'biografia' => [
                'bail',
                'present',
                'nullable',
                'string',
                'max:'.self::COMPRIMENTO_MAXIMO_BIOGRAFIA,
                'regex:/\A[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F<>]*\z/u',
            ],

            'localidade' => [
                'bail',
                'present',
                'nullable',
                'string',
                'max:'.self::COMPRIMENTO_MAXIMO_LOCALIDADE,
                'regex:/\A[^\x00-\x1F\x7F<>]*\z/u',
            ],

            'data_nascimento' => [
                'bail',
                'present',
                'nullable',
                'string',
                'date_format:Y-m-d',
                'after_or_equal:1000-01-01',
                'before_or_equal:today',
            ],

            'generos' => [
                'bail',
                'present',
                'array',
                'list',
                'max:'.self::MAXIMO_GENEROS,
            ],

            'generos.*' => $this->regrasPreferenciaMusical(),

            'bandas' => [
                'bail',
                'present',
                'array',
                'list',
                'max:'.self::MAXIMO_BANDAS,
            ],

            'bandas.*' => $this->regrasPreferenciaMusical(),

            'ligacoes' => [
                'bail',
                'present',
                'array',
                'list',
                'max:'.self::MAXIMO_LIGACOES,
            ],

            'ligacoes.*' => [
                'bail',
                'array:titulo,url',
                'required_array_keys:titulo,url',
            ],

            'ligacoes.*.titulo' => [
                'bail',
                'required',
                'string',
                'max:'.Ligacao::COMPRIMENTO_MAXIMO_TITULO,
                'regex:/\A[^\x00-\x1F\x7F<>]+\z/u',
            ],

            'ligacoes.*.url' => [
                'bail',
                'required',
                'string',
                'max:'.Ligacao::COMPRIMENTO_MAXIMO_URL,
                'regex:/\A[^\x00-\x1F\x7F]+\z/u',
                new EnderecoWebSeguro,
                'distinct:strict',
            ],

            'id' => ['missing'],
            'utilizador_id' => ['missing'],
            'nome' => ['missing'],
            'email' => ['missing'],
            'email_verified_at' => ['missing'],
            'fotografia' => ['missing'],
            'password' => ['missing'],
            'palavra_passe' => ['missing'],
            'papel' => ['missing'],
            'membro_desde' => ['missing'],
            'disponivel_para_nomeacao' => ['missing'],
            'generos_preferidos' => ['missing'],
            'bandas_preferidas' => ['missing'],
            'artistas' => ['missing'],
            'partilhar_data_nascimento' => ['missing'],
            'partilhar_estatisticas_pessoais' => ['missing'],
            'partilhar_musicas_favoritas' => ['missing'],
        ];
    }

    /** @return list<string> */
    private function regrasPreferenciaMusical(): array
    {
        return [
            'bail',
            'required',
            'string',
            'max:'.self::COMPRIMENTO_MAXIMO_PREFERENCIA,
            'regex:/\A[^\x00-\x1F\x7F<>]+\z/u',
            'distinct:ignore_case',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'biografia.max' => 'A biografia não pode ter mais de 2000 caracteres.',
            'biografia.regex' => 'A biografia deve conter apenas texto simples válido.',
            'localidade.max' => 'A localidade não pode ter mais de 100 caracteres.',
            'localidade.regex' => 'A localidade deve conter apenas texto simples válido.',
            'data_nascimento.date_format' => 'A data de nascimento não é válida.',
            'data_nascimento.before_or_equal' => 'A data de nascimento não pode ser futura.',
            'data_nascimento.after_or_equal' => 'A data de nascimento não é válida.',
            'generos.max' => 'Podes indicar até 10 géneros preferidos.',
            'generos.*.distinct' => 'O mesmo género foi indicado mais do que uma vez.',
            'generos.*.regex' => 'O nome do género contém caracteres inválidos.',
            'bandas.max' => 'Podes indicar até 20 bandas preferidas.',
            'bandas.*.distinct' => 'A mesma banda foi indicada mais do que uma vez.',
            'bandas.*.regex' => 'O nome da banda contém caracteres inválidos.',
            'ligacoes.max' => 'Podes adicionar até 10 ligações ao perfil.',
            'ligacoes.*.titulo.regex' => 'O título da ligação contém caracteres inválidos.',
            'ligacoes.*.url.distinct' => 'A mesma ligação foi indicada mais do que uma vez.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'biografia' => 'biografia',
            'localidade' => 'localidade',
            'data_nascimento' => 'data de nascimento',
            'generos' => 'géneros preferidos',
            'generos.*' => 'género preferido',
            'bandas' => 'bandas preferidas',
            'bandas.*' => 'banda preferida',
            'ligacoes' => 'ligações externas',
            'ligacoes.*.titulo' => 'título da ligação',
            'ligacoes.*.url' => 'endereço da ligação',
        ];
    }

    /**
     * Obtém exclusivamente os dados comunitários validados.
     *
     * @return array{
     *     biografia: string|null,
     *     localidade: string|null,
     *     dataNascimento: string|null,
     *     generos: list<string>,
     *     bandas: list<string>,
     *     ligacoes: list<array{titulo: string, url: string}>
     * }
     */
    public function obterDados(): array
    {
        $biografia = $this->validated('biografia');
        $localidade = $this->validated('localidade');
        $dataNascimento = $this->validated('data_nascimento');
        $ligacoes = $this->validated('ligacoes');

        if (
            ($biografia !== null && ! is_string($biografia))
            || ($localidade !== null && ! is_string($localidade))
            || ($dataNascimento !== null && ! is_string($dataNascimento))
            || ! is_array($ligacoes)
        ) {
            throw new LogicException('Os dados validados do perfil não são válidos.');
        }

        $ligacoesPreparadas = [];

        foreach ($ligacoes as $ligacao) {
            if (
                ! is_array($ligacao)
                || ! is_string($ligacao['titulo'] ?? null)
                || ! is_string($ligacao['url'] ?? null)
            ) {
                throw new LogicException('O pedido contém uma ligação inesperada.');
            }

            $ligacoesPreparadas[] = [
                'titulo' => $ligacao['titulo'],
                'url' => $ligacao['url'],
            ];
        }

        return [
            'biografia' => $biografia,
            'localidade' => $localidade,
            'dataNascimento' => $dataNascimento,
            'generos' => $this->obterPreferencias('generos'),
            'bandas' => $this->obterPreferencias('bandas'),
            'ligacoes' => $ligacoesPreparadas,
        ];
    }

    /** @return list<string> */
    private function obterPreferencias(string $campo): array
    {
        $valores = $this->validated($campo);

        if (! is_array($valores)) {
            throw new LogicException('A lista de preferências validadas não é válida.');
        }

        $preferencias = [];

        foreach ($valores as $valor) {
            if (! is_string($valor) || $valor === '') {
                throw new LogicException('A lista contém uma preferência inválida.');
            }

            $preferencias[] = $valor;
        }

        return $preferencias;
    }
}
