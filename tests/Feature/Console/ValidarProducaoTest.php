<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ValidarProducaoTest extends TestCase
{
    private string $diretorioPublico;

    protected function setUp(): void
    {
        parent::setUp();

        $this->diretorioPublico = sys_get_temp_dir()
            .DIRECTORY_SEPARATOR
            .'metalthursday-'.bin2hex(random_bytes(8));

        File::makeDirectory(
            $this->diretorioPublico.'/build/assets',
            0755,
            true,
        );

        $this->app->usePublicPath($this->diretorioPublico);

        File::put(
            public_path('build/manifest.json'),
            '{"resources/js/app.js":{"file":"assets/app.js"}}',
        );

        File::put(public_path('build/assets/app.js'), '');

        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.url' => 'https://metalthursday.example.com',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'session.driver' => 'database',
            'session.encrypt' => true,
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'database.default' => 'mariadb',
            'cache.default' => 'database',
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'mariadb',
            'queue.connections.database.retry_after' => 90,
            'mail.default' => 'smtp',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->diretorioPublico);

        parent::tearDown();
    }

    #[Test]
    public function aprova_configuracao_essencial_valida(): void
    {
        $this->artisan('metalthursday:validar-producao')
            ->expectsOutput('Configuração essencial de produção validada.')
            ->assertSuccessful();
    }

    #[Test]
    public function rejeita_configuracao_insegura(): void
    {
        config([
            'app.env' => 'local',
            'app.debug' => true,
            'app.url' => 'http://metalthursday.example.com',
            'app.key' => '',
            'session.secure' => false,
            'queue.default' => 'sync',
            'mail.default' => 'registo',
        ]);

        $this->artisan('metalthursday:validar-producao')
            ->expectsOutput('APP_ENV deve ser production.')
            ->expectsOutput('APP_DEBUG deve estar desativado.')
            ->expectsOutput('APP_URL deve ser um endereço HTTPS válido.')
            ->expectsOutput('APP_KEY deve conter uma chave válida.')
            ->expectsOutput('Os cookies de sessão devem utilizar Secure.')
            ->expectsOutput('A ligação da fila deve ser database.')
            ->expectsOutput('O envio de correio deve utilizar SMTP.')
            ->assertFailed();
    }

    #[Test]
    public function rejeita_ficheiro_hot_de_desenvolvimento(): void
    {
        File::put(public_path('hot'), 'http://127.0.0.1:5173');

        $this->artisan('metalthursday:validar-producao')
            ->expectsOutput('O ficheiro public/hot não deve existir.')
            ->assertFailed();
    }

    #[Test]
    public function rejeita_recursos_compilados_em_falta(): void
    {
        File::delete(public_path('build/assets/app.js'));

        $this->artisan('metalthursday:validar-producao')
            ->expectsOutput('O manifesto e os recursos compilados devem estar disponíveis.')
            ->assertFailed();
    }
}
