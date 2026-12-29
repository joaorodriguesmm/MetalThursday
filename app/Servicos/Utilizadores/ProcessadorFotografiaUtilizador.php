<?php

declare(strict_types=1);

namespace App\Servicos\Utilizadores;

use GdImage;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Reconstrói fotografias de perfil sem preservar os metadados originais.
 */
final class ProcessadorFotografiaUtilizador
{
    private const DIMENSAO_MAXIMA = 1024;

    private const PIXEIS_MAXIMOS = 24_000_000;

    /**
     * @return array{conteudo: string, extensao: string}
     */
    public function processar(UploadedFile $fotografia): array
    {
        if (! extension_loaded('gd') || ! extension_loaded('exif')) {
            throw new RuntimeException('O processamento de fotografias não está disponível.');
        }

        $caminho = $fotografia->getPathname();

        $dimensoes = @getimagesize($caminho);

        if ($dimensoes === false) {
            throw new FotografiaInvalida('A fotografia não é válida.');
        }

        [$largura, $altura, $tipo] = $dimensoes;

        $extensao = match ($tipo) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => throw new FotografiaInvalida('O formato da fotografia não é suportado.'),
        };

        if (
            $largura < 1
            || $altura < 1
            || $largura > intdiv(self::PIXEIS_MAXIMOS, $altura)
        ) {
            throw new FotografiaInvalida('A fotografia excede o limite de 24 milhões de píxeis.');
        }

        $conteudoOriginal = @file_get_contents($caminho);

        if ($conteudoOriginal === false) {
            throw new FotografiaInvalida('Não foi possível ler a fotografia.');
        }

        $original = @imagecreatefromstring($conteudoOriginal);

        unset($conteudoOriginal);

        if (! $original instanceof GdImage) {
            throw new FotografiaInvalida('Não foi possível descodificar a fotografia.');
        }

        $escala = min(
            1,
            self::DIMENSAO_MAXIMA / max($largura, $altura),
        );

        $larguraFinal = max(1, (int) round($largura * $escala));
        $alturaFinal = max(1, (int) round($altura * $escala));

        $imagem = imagecreatetruecolor($larguraFinal, $alturaFinal);

        if (! $imagem instanceof GdImage) {
            throw new RuntimeException('Não foi possível preparar a fotografia.');
        }

        imagealphablending($imagem, false);
        imagesavealpha($imagem, true);

        if (! imagecopyresampled(
            $imagem,
            $original,
            0,
            0,
            0,
            0,
            $larguraFinal,
            $alturaFinal,
            $largura,
            $altura,
        )) {
            throw new RuntimeException('Não foi possível redimensionar a fotografia.');
        }

        unset($original);

        if ($tipo === IMAGETYPE_JPEG) {
            $imagem = $this->corrigirOrientacaoJpeg($imagem, $caminho);
        }

        ob_start();

        try {
            $sucesso = match ($tipo) {
                IMAGETYPE_JPEG => imagejpeg($imagem, null, 85),
                IMAGETYPE_PNG => imagepng($imagem, null, 6),
                IMAGETYPE_WEBP => imagewebp($imagem, null, 85),
            };
        } finally {
            $conteudo = ob_get_clean();
        }

        if (! $sucesso || ! is_string($conteudo) || $conteudo === '') {
            throw new RuntimeException('Não foi possível reconstruir a fotografia.');
        }

        return [
            'conteudo' => $conteudo,
            'extensao' => $extensao,
        ];
    }

    /**
     * Aplica a orientação EXIF sem conservar os metadados JPEG.
     */
    private function corrigirOrientacaoJpeg(
        GdImage $imagem,
        string $caminho,
    ): GdImage {
        $metadados = @exif_read_data($caminho, 'IFD0');

        $orientacao = is_array($metadados)
            ? ($metadados['Orientation'] ?? 1)
            : 1;

        $orientacao = is_numeric($orientacao) ? (int) $orientacao : 1;

        $reflexao = match ($orientacao) {
            2, 5, 7 => IMG_FLIP_HORIZONTAL,
            4 => IMG_FLIP_VERTICAL,
            default => null,
        };

        if ($reflexao !== null && ! imageflip($imagem, $reflexao)) {
            throw new RuntimeException('Não foi possível corrigir a orientação da fotografia.');
        }

        $graus = match ($orientacao) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        if ($graus === 0) {
            return $imagem;
        }

        $imagemRodada = imagerotate($imagem, $graus, 0);

        if (! $imagemRodada instanceof GdImage) {
            throw new RuntimeException('Não foi possível rodar a fotografia.');
        }

        return $imagemRodada;
    }
}
