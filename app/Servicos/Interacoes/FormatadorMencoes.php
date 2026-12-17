<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use Illuminate\Support\HtmlString;

/** Apresenta texto simples com menções e, opcionalmente, ligações web. */
final class FormatadorMencoes
{
    /**
     * As posições são pontos de código Unicode, tal como na persistência.
     * Dados inconsistentes são apresentados como texto simples.
     * O reconhecimento de ligações é ativado explicitamente pelos comentários.
     *
     * @param  array<array-key, mixed>  $mencoes
     * @param  array<array-key, mixed>  $perfisMencionados
     */
    public static function renderizar(
        string $texto,
        array $mencoes,
        array $perfisMencionados = [],
        bool $reconhecerLigacoes = false,
    ): HtmlString {
        $textoSimples = new HtmlString(nl2br(e($texto)));

        if (! mb_check_encoding($texto, 'UTF-8') || ($mencoes === [] && ! $reconhecerLigacoes)) {
            return $textoSimples;
        }

        if (! array_is_list($mencoes) || count($mencoes) > ServicoMencoesUtilizadores::MAXIMO_OCORRENCIAS) {
            return $textoSimples;
        }

        $mencoesValidadas = [];

        foreach ($mencoes as $mencao) {
            if (! is_array($mencao)
                || ! is_int($mencao['utilizador_id'] ?? null)
                || ! is_int($mencao['inicio'] ?? null)
                || ! is_int($mencao['comprimento'] ?? null)) {
                return $textoSimples;
            }

            $mencoesValidadas[] = [
                'utilizador_id' => $mencao['utilizador_id'],
                'inicio' => $mencao['inicio'],
                'comprimento' => $mencao['comprimento'],
            ];
        }

        usort($mencoesValidadas, static fn (array $a, array $b): int => $a['inicio'] <=> $b['inicio']);

        $comprimentoTexto = mb_strlen($texto, 'UTF-8');
        $posicao = 0;
        $html = '';

        $ligacoes = $reconhecerLigacoes
            ? ReconhecedorLigacoesComentarios::reconhecer($texto)
            : [];

        foreach ($mencoesValidadas as $mencao) {
            $inicio = $mencao['inicio'];
            $comprimento = $mencao['comprimento'];
            $identificador = $mencao['utilizador_id'];

            if ($identificador < 1 || $inicio < $posicao || $inicio > $comprimentoTexto
                || $comprimento < 2 || $comprimento > $comprimentoTexto - $inicio) {
                return $textoSimples;
            }

            $fim = $inicio + $comprimento;
            $fragmento = mb_substr($texto, $inicio, $comprimento, 'UTF-8');
            $antes = $inicio > 0 ? mb_substr($texto, $inicio - 1, 1, 'UTF-8') : '';
            $depois = mb_substr($texto, $fim, 1, 'UTF-8');

            if (! str_starts_with($fragmento, '@')
                || preg_match('/[\p{L}\p{N}\p{M}_@]/u', $antes) === 1
                || preg_match('/[\p{L}\p{N}\p{M}_@]/u', $depois) === 1
                || str_contains($fragmento, "\n") || str_contains($fragmento, "\r")) {
                return $textoSimples;
            }

            $html .= self::renderizarSegmento($texto, $posicao, $inicio, $ligacoes);
            $endereco = $perfisMencionados[$identificador] ?? null;
            if (is_string($endereco) && preg_match('#^/(?!/)(?:[A-Za-z0-9._%~/-]+/)?utilizadores/'.$identificador.'/perfil$#D', $endereco) === 1) {
                $html .= '<a class="fw-semibold mencao-utilizador" target="_blank" rel="noopener noreferrer" aria-label="'
                    .e($fragmento.' (abre num novo separador)').'" href="'.e($endereco).'" data-mencao-utilizador="'
                    .$identificador.'">'.e($fragmento).'</a>';
            } else {
                $html .= '<span class="fw-semibold mencao-utilizador" data-mencao-utilizador="'
                    .$identificador.'">'.e($fragmento).'</span>';
            }
            $posicao = $fim;
        }

        $html .= self::renderizarSegmento($texto, $posicao, $comprimentoTexto, $ligacoes);

        return new HtmlString($html);
    }

    /**
     * Apresenta um segmento de texto situado fora das menções.
     *
     * Apenas são apresentadas ligações integralmente contidas no segmento,
     * impedindo sobreposições e ligações HTML aninhadas.
     *
     * @param  list<array{inicio: int, comprimento: int, url: string}>  $ligacoes
     */
    private static function renderizarSegmento(
        string $texto,
        int $inicio,
        int $fim,
        array $ligacoes,
    ): string {
        $html = '';
        $posicao = $inicio;

        foreach ($ligacoes as $ligacao) {
            $inicioLigacao = $ligacao['inicio'];
            $fimLigacao = $inicioLigacao + $ligacao['comprimento'];

            if ($inicioLigacao >= $fim) {
                break;
            }

            if ($inicioLigacao < $posicao || $fimLigacao > $fim) {
                continue;
            }

            $html .= nl2br(e(mb_substr($texto, $posicao, $inicioLigacao - $posicao, 'UTF-8')));

            $rotulo = mb_substr($texto, $inicioLigacao, $ligacao['comprimento'], 'UTF-8');

            $html .= '<a class="ligacao-comentario" href="'.e($ligacao['url']).'"'
                .' target="_blank" rel="noopener noreferrer ugc"'
                .' aria-label="'.e($rotulo.' (abre num novo separador)').'">'
                .e($rotulo).'</a>';

            $posicao = $fimLigacao;
        }

        return $html.nl2br(e(mb_substr($texto, $posicao, $fim - $posicao, 'UTF-8')));
    }
}
