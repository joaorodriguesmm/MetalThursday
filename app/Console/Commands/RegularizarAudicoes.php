<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MetalThursday\MetalThursday;
use App\Servicos\Interacoes\ServicoSincronizacaoAudicoes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RegularizarAudicoes extends Command
{
    protected $signature = 'audicoes:regularizar
        {--aplicar : Aplicar efetivamente a regularização}';

    protected $description = 'Regulariza as audições anteriores à sincronização automática.';

    public function handle(
        ServicoSincronizacaoAudicoes $servico,
    ): int {
        $aplicar = (bool) $this->option('aplicar');

        if (
            $aplicar
            && ! app()->environment(['local', 'testing'])
            && ! app()->isDownForMaintenance()
        ) {
            $this->error(
                'A aplicação deve estar em modo de manutenção.',
            );

            return self::FAILURE;
        }

        $this->info(
            $aplicar
                ? 'Modo: aplicação'
                : 'Modo: simulação',
        );

        $publicacoes = 0;
        $globais = 0;
        $individuais = 0;

        foreach (
            MetalThursday::query()
                ->publicadas()
                ->lazyById(100) as $registo
        ) {
            $resultado = DB::transaction(
                function () use (
                    $registo,
                    $servico,
                    $aplicar,
                ): ?array {
                    $publicacao = MetalThursday::query()
                        ->whereKey($registo->id)
                        ->lockForUpdate()
                        ->first();

                    if (
                        $publicacao === null
                        || ! $publicacao->estaPublicada()
                    ) {
                        return null;
                    }

                    return $servico->regularizarHistorico(
                        $publicacao,
                        $aplicar,
                    );
                },
                3,
            );

            if ($resultado === null) {
                continue;
            }

            $publicacoes++;
            $globais += $resultado['globais'];
            $individuais += $resultado['individuais'];
        }

        $this->line("Publicações analisadas: {$publicacoes}");
        $this->line("Audições globais: {$globais}");
        $this->line("Audições individuais: {$individuais}");

        $this->info(
            $aplicar
                ? 'Regularização concluída.'
                : 'Simulação concluída. Nenhuma audição alterada.',
        );

        return self::SUCCESS;
    }
}
