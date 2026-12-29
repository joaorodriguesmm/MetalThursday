<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Utilizadores;

use App\Servicos\Utilizadores\ProcessadorFotografiaUtilizador;
use GdImage;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Tests\TestCase;

final class ProcessadorFotografiaUtilizadorTest extends TestCase
{
    public function test_redimensiona_jpeg_e_remove_metadados_preservando_orientacao(): void
    {
        $imagem = imagecreatetruecolor(1200, 600);
        self::assertInstanceOf(GdImage::class, $imagem);

        ob_start();
        imagejpeg($imagem);
        $jpeg = ob_get_clean();

        self::assertIsString($jpeg);

        $exif = "Exif\0\0II"
            .pack('vV', 42, 8)
            .pack('v', 1)
            .pack('vvVv', 0x0112, 3, 1, 6)
            ."\0\0"
            .pack('V', 0);

        $segmentoExif = "\xFF\xE1"
            .pack('n', strlen($exif) + 2)
            .$exif;

        $metadado = 'Metadado privado de teste';

        $segmentoComentario = "\xFF\xFE"
            .pack('n', strlen($metadado) + 2)
            .$metadado;

        $jpegOriginal = substr($jpeg, 0, 2)
            .$segmentoExif
            .$segmentoComentario
            .substr($jpeg, 2);

        $fotografia = UploadedFile::fake()->createWithContent(
            'fotografia.jpg',
            $jpegOriginal,
        );

        $resultado = (new ProcessadorFotografiaUtilizador)->processar($fotografia);

        $dimensoes = getimagesizefromstring($resultado['conteudo']);

        self::assertIsArray($dimensoes);
        self::assertSame('jpg', $resultado['extensao']);
        self::assertSame(512, $dimensoes[0]);
        self::assertSame(1024, $dimensoes[1]);
        self::assertStringNotContainsString($metadado, $resultado['conteudo']);
        self::assertStringNotContainsString("Exif\0\0", $resultado['conteudo']);
    }

    public function test_preserva_transparencia_png_sem_ampliar_imagem(): void
    {
        $imagem = imagecreatetruecolor(20, 10);
        self::assertInstanceOf(GdImage::class, $imagem);

        imagealphablending($imagem, false);
        imagesavealpha($imagem, true);

        $cor = imagecolorallocatealpha($imagem, 0, 0, 0, 127);
        self::assertIsInt($cor);

        imagefill($imagem, 0, 0, $cor);

        ob_start();
        imagepng($imagem);
        $png = ob_get_clean();

        self::assertIsString($png);

        $fotografia = UploadedFile::fake()->createWithContent('imagem.png', $png);

        $resultado = (new ProcessadorFotografiaUtilizador)->processar($fotografia);
        $reconstruida = imagecreatefromstring($resultado['conteudo']);

        self::assertInstanceOf(GdImage::class, $reconstruida);
        self::assertSame('png', $resultado['extensao']);
        self::assertSame(20, imagesx($reconstruida));
        self::assertSame(10, imagesy($reconstruida));

        $pixel = imagecolorat($reconstruida, 0, 0);
        self::assertIsInt($pixel);
        self::assertSame(127, ($pixel >> 24) & 0x7F);
    }

    public function test_preserva_formato_webp(): void
    {
        $imagem = imagecreatetruecolor(100, 50);
        self::assertInstanceOf(GdImage::class, $imagem);

        ob_start();
        imagewebp($imagem);
        $webp = ob_get_clean();

        self::assertIsString($webp);

        $fotografia = UploadedFile::fake()->createWithContent('imagem.webp', $webp);

        $resultado = (new ProcessadorFotografiaUtilizador)->processar($fotografia);
        $dimensoes = getimagesizefromstring($resultado['conteudo']);

        self::assertIsArray($dimensoes);
        self::assertSame('webp', $resultado['extensao']);
        self::assertSame(IMAGETYPE_WEBP, $dimensoes[2]);
    }

    public function test_rejeita_imagem_com_dimensoes_excessivas_antes_da_descodificacao(): void
    {
        $cabecalho = pack('NNCCCCC', 6000, 5000, 8, 2, 0, 0, 0);

        $png = "\x89PNG\r\n\x1A\n"
            .pack('N', strlen($cabecalho))
            .'IHDR'
            .$cabecalho
            .pack('N', crc32('IHDR'.$cabecalho));

        $fotografia = UploadedFile::fake()->createWithContent('imagem.png', $png);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('24 milhões de píxeis');

        (new ProcessadorFotografiaUtilizador)->processar($fotografia);
    }
}
