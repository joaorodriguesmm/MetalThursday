<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Utilizadores;

use App\Servicos\Utilizadores\ServicoFotografiasUtilizador;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ArmazenamentoFotografiaProcessadaTest extends TestCase
{
    public function test_apenas_a_fotografia_reconstruida_e_armazenada(): void
    {
        Storage::fake('publico');

        $fotografia = UploadedFile::fake()->image('fotografia.jpg', 1600, 800);

        $jpeg = file_get_contents($fotografia->getPathname());

        self::assertIsString($jpeg);

        $metadado = 'Informacao privada de teste';

        $segmento = "\xFF\xFE"
            .pack('n', strlen($metadado) + 2)
            .$metadado;

        $jpegOriginal = substr($jpeg, 0, 2)
            .$segmento
            .substr($jpeg, 2);

        $fotografia = UploadedFile::fake()->createWithContent(
            'fotografia.jpg',
            $jpegOriginal,
        );

        $caminho = (new ServicoFotografiasUtilizador)->guardar($fotografia);

        $disco = Storage::disk('publico');

        $disco->assertExists($caminho);

        $conteudo = $disco->get($caminho);

        self::assertIsString($conteudo);
        self::assertStringNotContainsString($metadado, $conteudo);
        self::assertStringEndsWith('.jpg', $caminho);

        $dimensoes = getimagesizefromstring($conteudo);

        self::assertIsArray($dimensoes);
        self::assertSame(1024, $dimensoes[0]);
        self::assertSame(512, $dimensoes[1]);
        self::assertSame(IMAGETYPE_JPEG, $dimensoes[2]);

        self::assertSame([$caminho], $disco->allFiles());
    }
}
