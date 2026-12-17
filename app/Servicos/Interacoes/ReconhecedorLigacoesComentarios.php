<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

/**
 * Reconhece ligações web no conteúdo textual dos comentários.
 *
 * O reconhecimento não altera o texto original, não interpreta HTML
 * e não efetua pedidos externos.
 *
 * As posições são expressas em pontos de código Unicode,
 * mantendo a compatibilidade com as menções de utilizadores.
 *
 * @since 2.0.0
 */
final class ReconhecedorLigacoesComentarios
{
    private const PADRAO_LIGACOES = <<<'REGEX'
~(?:^|\s)[(\[{"'“‘«]*\K(?:https?://|www\.)[^\s<>"“”‘’«»]+~iu
REGEX;

    /**
     * Obtém as ligações reconhecidas no texto original.
     *
     * @return list<array{
     *     inicio: int,
     *     comprimento: int,
     *     url: string
     * }>
     *
     * @since 2.0.0
     */
    public static function reconhecer(string $texto): array
    {
        if ($texto === '' || ! mb_check_encoding($texto, 'UTF-8')) {
            return [];
        }

        $quantidade = preg_match_all(
            self::PADRAO_LIGACOES,
            $texto,
            $ocorrencias,
            PREG_OFFSET_CAPTURE,
        );

        if ($quantidade === false || $quantidade === 0) {
            return [];
        }

        $ligacoes = [];

        foreach ($ocorrencias[0] as [$fragmento, $inicioBytes]) {
            $fragmento = self::removerPontuacaoExterior($fragmento);

            $url = self::obterEnderecoValido($fragmento);

            if ($url === null) {
                continue;
            }

            $ligacoes[] = [
                'inicio' => mb_strlen(
                    substr($texto, 0, $inicioBytes),
                    'UTF-8',
                ),
                'comprimento' => mb_strlen(
                    $fragmento,
                    'UTF-8',
                ),
                'url' => $url,
            ];
        }

        return $ligacoes;
    }

    /**
     * Exclui pontuação exterior sem remover delimitadores equilibrados.
     *
     * @since 2.0.0
     */
    private static function removerPontuacaoExterior(
        string $fragmento,
    ): string {
        $pares = [
            ')' => '(',
            ']' => '[',
            '}' => '{',
        ];

        $excedentes = [];

        foreach ($pares as $fecho => $abertura) {
            $excedentes[$fecho] = max(
                0,
                substr_count($fragmento, $fecho)
                    - substr_count($fragmento, $abertura),
            );
        }

        while ($fragmento !== '') {
            $ultimo = substr($fragmento, -1);

            if (str_contains('.,;:!?\'', $ultimo)) {
                $fragmento = substr($fragmento, 0, -1);

                continue;
            }

            if (($excedentes[$ultimo] ?? 0) > 0) {
                $fragmento = substr($fragmento, 0, -1);
                $excedentes[$ultimo]--;

                continue;
            }

            break;
        }

        return $fragmento;
    }

    /**
     * Normaliza e valida o endereço destinado ao atributo href.
     *
     * Endereços inválidos permanecem como texto simples.
     *
     * @since 2.0.0
     */
    private static function obterEnderecoValido(
        string $fragmento,
    ): ?string {
        if ($fragmento === '') {
            return null;
        }

        $url = str_starts_with(
            strtolower($fragmento),
            'www.',
        )
            ? 'https://'.$fragmento
            : $fragmento;

        if (
            str_contains($url, '\\')
            || preg_match('/[\p{Cc}\p{Cf}]/u', $url) !== 0
            || preg_match('/%(?![0-9a-f]{2})/i', $url) !== 0
            || preg_match('~\Ahttps?://[^/?#]*:(?:[0-9]{6,})?(?=[/?#]|\z)~i', $url) !== 0
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            return null;
        }

        $componentes = parse_url($url);

        if (
            $componentes === false
            || ! in_array(
                strtolower($componentes['scheme'] ?? ''),
                ['http', 'https'],
                true,
            )
            || ($componentes['host'] ?? '') === ''
            || array_key_exists('user', $componentes)
            || array_key_exists('pass', $componentes)
        ) {
            return null;
        }

        $host = rtrim($componentes['host'] ?? '', '.');

        if (
            str_starts_with(strtolower($fragmento), 'www.')
            && strtolower($host) === 'www'
        ) {
            return null;
        }

        /*
         * A validação sintática de URLs não garante que os domínios
         * internacionalizados em Punycode sejam válidos.
         */
        if (preg_match('/(?:^|\.)xn--/i', $host) === 1) {
            if (! function_exists('idn_to_ascii')) {
                return null;
            }

            $informacao = [];

            $hostAscii = idn_to_ascii(
                $host,
                IDNA_USE_STD3_RULES
                    | IDNA_CHECK_BIDI
                    | IDNA_CHECK_CONTEXTJ
                    | IDNA_NONTRANSITIONAL_TO_ASCII,
                INTL_IDNA_VARIANT_UTS46,
                $informacao,
            );

            if (
                $hostAscii === false
                || ($informacao['errors'] ?? 1) !== 0
                || strcasecmp($hostAscii, $host) !== 0
            ) {
                return null;
            }
        }

        /*
         * Os navegadores interpretam domínios terminados em valores
         * numéricos como potenciais endereços IPv4.
         * Apenas são aceites endereços IPv4 convencionais e válidos.
         */
        if (
            preg_match(
                '/(?:^|\.)(?:[0-9]+|0x[0-9a-f]*)\z/i',
                $host,
            ) !== 0
            && filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4,
            ) === false
        ) {
            return null;
        }

        return $url;
    }
}
