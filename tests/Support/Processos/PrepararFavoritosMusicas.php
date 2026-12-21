<?php

declare(strict_types=1);

use App\Models\Autenticacao\Utilizador;
use App\Models\Geografia\OrigemGeografica;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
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

    if ($acao === 'limpar') {
        $sufixo = $argv[2] ?? '';

        if (! preg_match('/^[a-f0-9]{24}$/D', $sufixo)) {
            throw new RuntimeException('Identificador de ensaio invalido.');
        }

        $resultado = DB::transaction(static function () use ($sufixo): array {
            $edicoes = DB::table('edicoes')
                ->whereIn('nome', [
                    'Favoritos A '.$sufixo,
                    'Favoritos B '.$sufixo,
                ])
                ->lockForUpdate()
                ->pluck('id');

            if ($edicoes->count() !== 2) {
                throw new RuntimeException('Edicoes de ensaio inexistentes.');
            }

            $publicacoes = DB::table('metal_thursdays')
                ->whereIn('edicao_id', $edicoes)
                ->delete();

            $lancamento = DB::table('lancamentos')
                ->where('titulo', 'Lancamento favoritos '.$sufixo)
                ->lockForUpdate()
                ->first(['id']);

            if ($lancamento === null) {
                throw new RuntimeException('Lancamento de ensaio inexistente.');
            }

            DB::table('faixas_lancamento')
                ->where('lancamento_id', $lancamento->id)
                ->delete();

            $lancamentos = DB::table('lancamentos')
                ->where('id', $lancamento->id)
                ->delete();

            $identificadoresMusicas = DB::table('musicas')
                ->whereIn('titulo', [
                    'Musica comum '.$sufixo,
                    'Faixa exclusiva '.$sufixo,
                    'Musica outra edicao '.$sufixo,
                ])
                ->lockForUpdate()
                ->pluck('id');

            if ($identificadoresMusicas->count() !== 3) {
                throw new RuntimeException('Musicas de ensaio inexistentes.');
            }

            DB::table('artista_musica')
                ->whereIn('musica_id', $identificadoresMusicas)
                ->delete();

            $musicas = DB::table('musicas')
                ->whereIn('id', $identificadoresMusicas)
                ->delete();

            $artistas = DB::table('artistas')
                ->where('nome', 'Artista favoritos '.$sufixo)
                ->delete();

            $totalEdicoes = DB::table('edicoes')
                ->whereIn('id', $edicoes)
                ->delete();

            $utilizadores = DB::table('utilizadores')
                ->whereIn('email', [
                    'favoritos-lista-'.$sufixo.'@example.test',
                    'favoritos-vazio-'.$sufixo.'@example.test',
                ])
                ->delete();

            $resultado = [
                'publicacoes' => $publicacoes,
                'lancamentos' => $lancamentos,
                'musicas' => $musicas,
                'artistas' => $artistas,
                'edicoes' => $totalEdicoes,
                'utilizadores' => $utilizadores,
            ];

            if ($resultado !== [
                'publicacoes' => 2,
                'lancamentos' => 1,
                'musicas' => 3,
                'artistas' => 1,
                'edicoes' => 2,
                'utilizadores' => 2,
            ]) {
                throw new RuntimeException('Limpeza de ensaio inconsistente.');
            }

            return $resultado;
        });

        echo json_encode($resultado, JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($acao !== 'preparar') {
        throw new RuntimeException('Acao invalida.');
    }

    // Partilha o bloqueio com os restantes ensaios que reservam datas.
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
                'email' => 'favoritos-lista-'.$sufixo.'@example.test',
            ]);

            $vazio = Utilizador::factory()->create([
                'nome' => 'Utilizador 2',
                'email' => 'favoritos-vazio-'.$sufixo.'@example.test',
            ]);

            $periodos = [];

            foreach (range(2025, 1980) as $ano) {
                $candidato = CarbonImmutable::create($ano, 1, 1);

                if (! MetalThursday::withTrashed()
                    ->whereBetween('data', [
                        $candidato->toDateString(),
                        $candidato->endOfYear()->toDateString(),
                    ])
                    ->exists()) {
                    $periodos[] = $candidato;
                }

                if (count($periodos) === 2) {
                    break;
                }
            }

            if (count($periodos) !== 2) {
                throw new RuntimeException('Sem periodos livres para o ensaio.');
            }

            $edicaoA = Edicao::factory()
                ->comPeriodo($periodos[0], $periodos[0]->endOfYear())
                ->create(['nome' => 'Favoritos A '.$sufixo]);

            $edicaoB = Edicao::factory()
                ->comPeriodo($periodos[1], $periodos[1]->endOfYear())
                ->create(['nome' => 'Favoritos B '.$sufixo]);

            $publicacaoA = MetalThursday::factory()
                ->comEdicao($edicaoA)
                ->comData($periodos[0]->next(CarbonImmutable::THURSDAY))
                ->comAutor($utilizador)
                ->comProximoNomeado($vazio)
                ->create();

            $publicacaoB = MetalThursday::factory()
                ->comEdicao($edicaoB)
                ->comData($periodos[1]->next(CarbonImmutable::THURSDAY))
                ->comAutor($vazio)
                ->comProximoNomeado($utilizador)
                ->create();

            $tipoMusica = TipoSeccao::query()
                ->where('identificador', 'musica')
                ->first();

            $tipoMusica ??= TipoSeccao::factory()
                ->comDetalhes()
                ->create(['identificador' => 'musica']);

            $tipoLancamento = TipoSeccao::query()
                ->where('identificador', 'lancamento')
                ->first();

            $tipoLancamento ??= TipoSeccao::factory()
                ->comDetalhes()
                ->create(['identificador' => 'lancamento']);

            if (! $tipoMusica->exige_detalhes || ! $tipoLancamento->exige_detalhes) {
                throw new RuntimeException('Tipos de seccao invalidos.');
            }

            $origem = OrigemGeografica::query()->first()
                ?? OrigemGeografica::factory()->create([
                    'nome' => 'Portugal',
                    'codigo' => 'PT',
                ]);

            $artista = Artista::factory()
                ->deOrigemGeografica($origem)
                ->create(['nome' => 'Artista favoritos '.$sufixo]);

            $comum = Musica::factory()->create(['titulo' => 'Musica comum '.$sufixo]);
            $faixa = Musica::factory()->create(['titulo' => 'Faixa exclusiva '.$sufixo]);
            $outra = Musica::factory()->create(['titulo' => 'Musica outra edicao '.$sufixo]);

            foreach ([$comum, $faixa, $outra] as $musica) {
                $musica->artistas()->attach($artista->id);
            }

            $lancamento = Lancamento::factory()->create([
                'titulo' => 'Lancamento favoritos '.$sufixo,
            ]);

            foreach ([$comum, $faixa] as $indice => $musica) {
                FaixaLancamento::factory()->create([
                    'lancamento_id' => $lancamento->id,
                    'musica_id' => $musica->id,
                    'ordem' => $indice + 1,
                ]);
            }

            $seccaoIndividual = SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipoMusica)
                ->paraMetalThursday($publicacaoA)
                ->create([
                    'musica_id' => $comum->id,
                    'titulo' => $comum->titulo,
                    'ordem' => 1,
                ]);

            $seccaoLancamento = SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipoLancamento)
                ->paraMetalThursday($publicacaoA)
                ->create([
                    'lancamento_id' => $lancamento->id,
                    'titulo' => $lancamento->titulo,
                    'ordem' => 2,
                ]);

            SeccaoMetalThursday::factory()
                ->comDetalhes($artista)
                ->doTipo($tipoMusica)
                ->paraMetalThursday($publicacaoB)
                ->create([
                    'musica_id' => $outra->id,
                    'titulo' => $outra->titulo,
                    'ordem' => 1,
                ]);

            return [
                'sufixo' => $sufixo,
                'email_lista' => $utilizador->email,
                'email_vazio' => $vazio->email,
                'edicao_a' => $edicaoA->id,
                'edicao_b' => $edicaoB->id,
                'publicacao_a' => $publicacaoA->id,
                'publicacao_b' => $publicacaoB->id,
                'seccao_individual' => $seccaoIndividual->id,
                'seccao_lancamento' => $seccaoLancamento->id,
                'musica_comum' => $comum->id,
                'musica_faixa' => $faixa->id,
                'musica_outra' => $outra->id,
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
