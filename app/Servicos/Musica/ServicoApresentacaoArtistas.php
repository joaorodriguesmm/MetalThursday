<?php

declare(strict_types=1);

namespace App\Servicos\Musica;

use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Artista;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;

/**
 * Prepara nomes e identificadores de artistas sem executar consultas.
 *
 * Os créditos do catálogo prevalecem sobre o artista de referência da secção.
 * Registos legados mantêm o nome histórico, mesmo sem perfil consultável.
 */
final class ServicoApresentacaoArtistas
{
    /**
     * @param  iterable<Artista>  $artistas
     * @return list<array{nome: string, identificador: int|null}>
     */
    public static function preparar(iterable $artistas): array
    {
        $resultado = [];

        foreach ($artistas as $artista) {
            $nome = trim($artista->nome);

            if ($nome === '') {
                continue;
            }

            $resultado[$artista->id] = [
                'nome' => $nome,
                'identificador' => $artista->trashed() ? null : $artista->id,
            ];
        }

        $resultado = array_values($resultado);

        usort(
            $resultado,
            static fn (array $a, array $b): int => strcmp($a['nome'], $b['nome']),
        );

        return $resultado;
    }

    /**
     * @return list<array{nome: string, identificador: int|null}>
     */
    public static function obterParaSeccao(SeccaoMetalThursday $seccao, string $tipo): array
    {
        $relacao = match ($tipo) {
            'musica' => 'musica',
            'lancamento' => 'lancamento',
            default => null,
        };

        if ($relacao !== null && $seccao->relationLoaded($relacao)) {
            $conteudo = $seccao->getRelation($relacao);

            if (($conteudo instanceof Musica || $conteudo instanceof Lancamento)
                && $conteudo->relationLoaded('artistas')) {
                $artistas = self::preparar($conteudo->artistas);

                if ($artistas !== []) {
                    return $artistas;
                }
            }
        }

        $atributos = $seccao->getAttributes();

        if (array_key_exists('nome_artista_apresentacao', $atributos)) {
            $nome = $atributos['nome_artista_apresentacao'];
            $identificador = $atributos['identificador_artista_disponivel_apresentacao'] ?? null;

            if (is_string($nome) && trim($nome) !== '') {
                return [[
                    'nome' => trim($nome),
                    'identificador' => is_numeric($identificador) ? (int) $identificador : null,
                ]];
            }
        } elseif ($seccao->relationLoaded('artista')) {
            $artista = $seccao->getRelation('artista');

            if ($artista instanceof Artista) {
                $artistas = self::preparar([$artista]);

                if ($artistas !== []) {
                    return $artistas;
                }
            }
        }

        return [['nome' => 'Artista indisponível', 'identificador' => null]];
    }
}
