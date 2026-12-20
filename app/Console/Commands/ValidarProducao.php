<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class ValidarProducao extends Command
{
    protected $signature = 'metalthursday:validar-producao';

    protected $description = 'Valida os requisitos essenciais da configuração de produção.';

    public function handle(): int
    {
        $url = config('app.url');
        $intervaloNovaTentativa = config('queue.connections.database.retry_after');

        $verificacoes = [
            'APP_ENV deve ser production.' => config('app.env') === 'production',

            'APP_DEBUG deve estar desativado.' => config('app.debug') === false,

            'APP_URL deve ser um endereço HTTPS válido.' => is_string($url)
                && filter_var($url, FILTER_VALIDATE_URL) !== false
                && parse_url($url, PHP_URL_SCHEME) === 'https',

            'APP_KEY deve conter uma chave válida.' => $this->chaveValida(),

            'O driver de sessões deve ser database.' => config('session.driver') === 'database',

            'As sessões devem estar encriptadas.' => config('session.encrypt') === true,

            'Os cookies de sessão devem utilizar Secure.' => config('session.secure') === true,

            'Os cookies de sessão devem utilizar HttpOnly.' => config('session.http_only') === true,

            'A política SameSite deve ser lax ou strict.' => in_array(config('session.same_site'), ['lax', 'strict'], true),

            'A ligação da base de dados deve ser mariadb.' => config('database.default') === 'mariadb',

            'O armazenamento de cache deve ser persistente.' => in_array(config('cache.default'), ['database', 'file'], true),

            'A ligação da fila deve ser database.' => config('queue.default') === 'database',

            'A fila database deve utilizar a mesma ligação da aplicação.' => config('queue.connections.database.connection') === config('database.default'),

            'O retry_after da fila deve ser superior a 60 segundos.' => is_int($intervaloNovaTentativa) && $intervaloNovaTentativa > 60,

            'O envio de correio deve utilizar SMTP.' => config('mail.default') === 'smtp',

            'O ficheiro public/hot não deve existir.' => ! file_exists(public_path('hot'))
                && ! is_link(public_path('hot')),

            'O manifesto e os recursos compilados devem estar disponíveis.' => $this->recursosCompiladosValidos(),
        ];

        $falhas = 0;

        foreach ($verificacoes as $mensagem => $valida) {
            if (! $valida) {
                $this->error($mensagem);
                $falhas++;
            }
        }

        if ($falhas > 0) {
            $this->error("Foram encontrados {$falhas} problemas de configuração.");

            return self::FAILURE;
        }

        $this->info('Configuração essencial de produção validada.');

        return self::SUCCESS;
    }

    private function chaveValida(): bool
    {
        $chave = config('app.key');

        if (! is_string($chave)) {
            return false;
        }

        if (str_starts_with($chave, 'base64:')) {
            $chave = base64_decode(substr($chave, 7), true);
        }

        return is_string($chave) && strlen($chave) === 32;
    }

    private function recursosCompiladosValidos(): bool
    {
        $caminho = public_path('build/manifest.json');

        if (! is_file($caminho) || ! is_readable($caminho)) {
            return false;
        }

        $conteudo = file_get_contents($caminho);

        if ($conteudo === false) {
            return false;
        }

        $manifesto = json_decode($conteudo, true);

        if (! is_array($manifesto) || $manifesto === []) {
            return false;
        }

        foreach ($manifesto as $entrada) {
            if (! is_array($entrada)
                || ! is_string($entrada['file'] ?? null)
                || ! is_file(public_path('build/'.$entrada['file']))
            ) {
                return false;
            }

            foreach (['css', 'assets'] as $tipo) {
                $recursos = $entrada[$tipo] ?? [];

                if (! is_array($recursos)) {
                    return false;
                }

                foreach ($recursos as $recurso) {
                    if (! is_string($recurso)
                        || ! is_file(public_path('build/'.$recurso))
                    ) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
