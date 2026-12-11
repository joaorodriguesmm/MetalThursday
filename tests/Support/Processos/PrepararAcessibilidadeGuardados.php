<?php

declare(strict_types=1);

use App\Models\Autenticacao\Utilizador;
use App\Models\Geografia\OrigemGeografica;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    $app = require dirname(__DIR__, 3).'/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    if (
        $app->configurationIsCached()
        || ! $app->environment('testing')
        || config('database.default') !== 'mariadb'
        || DB::selectOne('SELECT DATABASE() AS nome')->nome !== 'metalthursday_testes'
        || ! in_array(config('mail.default'), ['array', 'memoria'], true)
        || config('queue.default') !== 'sync'
    ) {
        throw new RuntimeException('Ambiente de testes inseguro.');
    }

    $acao = $argv[1] ?? '';

    if ($acao === 'validar') {
        echo json_encode(['sucesso' => true], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($acao === 'limpar') {
        $sufixo = $argv[2] ?? '';

        if (! preg_match('/^[a-f0-9]{24}$/D', $sufixo)) {
            throw new RuntimeException('Identificador de ensaio invalido.');
        }

        $resultado = DB::transaction(static function () use ($sufixo): array {
            $edicao = DB::table('edicoes')
                ->where('nome', 'Ensaio '.$sufixo)
                ->lockForUpdate()
                ->first(['id']);

            if ($edicao === null) {
                throw new RuntimeException('Edicao de ensaio inexistente.');
            }

            $publicacoes = DB::table('metal_thursdays')
                ->where('edicao_id', $edicao->id)
                ->delete();

            $titulos = array_map(
                static fn (int $ordem): string => sprintf(
                    'Ensaio navegador %02d %s',
                    $ordem,
                    $sufixo,
                ),
                range(1, 6),
            );

            $musicas = DB::table('musicas')
                ->whereIn('titulo', $titulos)
                ->delete();

            $artistas = DB::table('artistas')
                ->where('nome', 'Artista de ensaio '.$sufixo)
                ->delete();

            $edicoes = DB::table('edicoes')
                ->where('id', $edicao->id)
                ->delete();

            $utilizadores = DB::table('utilizadores')
                ->whereIn('email', [
                    'acessibilidade-lista-'.$sufixo.'@example.test',
                    'acessibilidade-vazio-'.$sufixo.'@example.test',
                ])
                ->delete();

            $resultado = [
                'publicacoes' => $publicacoes,
                'musicas' => $musicas,
                'artistas' => $artistas,
                'edicoes' => $edicoes,
                'utilizadores' => $utilizadores,
            ];

            if ($resultado !== [
                'publicacoes' => 2,
                'musicas' => 6,
                'artistas' => 1,
                'edicoes' => 1,
                'utilizadores' => 2,
            ]) {
                throw new RuntimeException('Limpeza de ensaio inconsistente.');
            }

            return $resultado;
        });

        echo json_encode($resultado, JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($acao === 'desverificar') {
        $email = $argv[2] ?? '';

        if (! preg_match('/^acessibilidade-vazio-[a-f0-9]{24}@example\.test$/D', $email)) {
            throw new RuntimeException('Utilizador de teste invalido.');
        }

        $alterados = DB::table('utilizadores')
            ->where('email', $email)
            ->update(['email_verified_at' => null]);

        if ($alterados !== 1) {
            throw new RuntimeException('Utilizador de teste inexistente.');
        }

        echo json_encode(['sucesso' => true], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($acao !== 'preparar') {
        throw new RuntimeException('Acao invalida.');
    }

    $bloqueio = DB::selectOne(
        'SELECT GET_LOCK(?, 30) AS obtido',
        ['metalthursday_testes_acessibilidade_guardados'],
    );

    if ((int) $bloqueio->obtido !== 1) {
        throw new RuntimeException('Nao foi possivel preparar os dados.');
    }

    try {
        $resultado = DB::transaction(static function (): array {
            $sufixo = bin2hex(random_bytes(12));

            $utilizador = Utilizador::factory()->create([
                'nome' => 'Utilizador 1',
                'email' => 'acessibilidade-lista-'.$sufixo.'@example.test',
            ]);

            $vazio = Utilizador::factory()->create([
                'nome' => 'Utilizador 2',
                'email' => 'acessibilidade-vazio-'.$sufixo.'@example.test',
            ]);

            $inicio = null;

            foreach (range(2025, 1980) as $ano) {
                $candidato = CarbonImmutable::create($ano, 1, 1);

                if (! MetalThursday::withTrashed()
                    ->whereBetween('data', [
                        $candidato->toDateString(),
                        $candidato->endOfYear()->toDateString(),
                    ])
                    ->exists()) {
                    $inicio = $candidato;
                    break;
                }
            }

            if ($inicio === null) {
                throw new RuntimeException('Sem periodo livre para o ensaio.');
            }

            $edicao = Edicao::factory()
                ->comPeriodo($inicio, $inicio->endOfYear())
                ->create([
                    'nome' => 'Ensaio '.$sufixo,
                ]);

            $tipo = TipoSeccao::query()
                ->where('identificador', 'musica')
                ->first();

            $tipo ??= TipoSeccao::factory()
                ->comDetalhes()
                ->create(['identificador' => 'musica']);

            if (! $tipo->exige_detalhes) {
                throw new RuntimeException('Tipo de seccao invalido.');
            }

            $data = $inicio->next(CarbonImmutable::THURSDAY);

            $publicacao = MetalThursday::factory()
                ->comEdicao($edicao)
                ->comData($data)
                ->comAutor($utilizador)
                ->comProximoNomeado($vazio)
                ->create();

            $outraPublicacao = MetalThursday::factory()
                ->comEdicao($edicao)
                ->comData($data->addWeek())
                ->comAutor($vazio)
                ->comProximoNomeado($utilizador)
                ->create();

            $origem = OrigemGeografica::query()->first()
                ?? OrigemGeografica::factory()->create([
                    'nome' => 'Portugal',
                    'codigo' => 'PT',
                ]);

            $artista = Artista::factory()
                ->deOrigemGeografica($origem)
                ->create([
                    'nome' => 'Artista de ensaio '.$sufixo,
                ]);

            foreach (range(1, 6) as $ordem) {
                $musica = Musica::factory()->create([
                    'titulo' => sprintf('Ensaio navegador %02d %s', $ordem, $sufixo),
                ]);

                SeccaoMetalThursday::factory()
                    ->comDetalhes($artista)
                    ->doTipo($tipo)
                    ->paraMetalThursday($publicacao)
                    ->create([
                        'musica_id' => $musica->id,
                        'titulo' => $musica->titulo,
                        'ordem' => $ordem,
                    ]);

                if ($ordem === 1) {
                    SeccaoMetalThursday::factory()
                        ->comDetalhes($artista)
                        ->doTipo($tipo)
                        ->paraMetalThursday($outraPublicacao)
                        ->create([
                            'musica_id' => $musica->id,
                            'titulo' => $musica->titulo,
                            'ordem' => 1,
                        ]);
                }

                DB::table('conteudos_ouvir_mais_tarde')->insert([
                    'utilizador_id' => $utilizador->id,
                    'musica_id' => $musica->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return [
                'sufixo' => $sufixo,
                'email_lista' => $utilizador->email,
                'email_vazio' => $vazio->email,
            ];
        });
    } finally {
        DB::selectOne(
            'SELECT RELEASE_LOCK(?) AS libertado',
            ['metalthursday_testes_acessibilidade_guardados'],
        );
    }

    echo json_encode($resultado, JSON_THROW_ON_ERROR);
} catch (Throwable $excecao) {
    fwrite(STDERR, $excecao->getMessage().PHP_EOL);
    exit(1);
}
