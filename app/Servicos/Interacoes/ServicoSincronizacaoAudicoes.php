<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Interacoes\Audicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Servicos\MetalThursday\ServicoProgressoAudicao;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Sincroniza as audições individuais e globais de uma MetalThursday.
 *
 * O chamador deve possuir uma transação ativa, ter bloqueado a
 * publicação e validado o acesso do utilizador.
 *
 * @phpstan-type ResultadoAudicao array{
 *     marcado_como_ouvido: bool,
 *     audicao_adicionada: bool,
 *     guardados_sincronizados: list<array{
 *         tipo_conteudo: string,
 *         identificador_conteudo: int,
 *         guardado_para_ouvir_mais_tarde: false
 *     }>
 * }
 */
final class ServicoSincronizacaoAudicoes
{
    public function __construct(
        private readonly ServicoRemocaoAutomaticaOuvirMaisTarde $remocaoAutomatica = new ServicoRemocaoAutomaticaOuvirMaisTarde,
    ) {}

    public function alternar(
        MetalThursday $publicacao,
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
        ?bool $estadoDesejado,
    ): bool {
        return $this->alternarComResultado(
            $publicacao,
            $audivel,
            $identificadorUtilizador,
            $estadoDesejado,
        )['marcado_como_ouvido'];
    }

    /**
     * Altera as audicoes e devolve os estados confirmados dos guardados.
     *
     * @return array{
     *     marcado_como_ouvido: bool,
     *     guardados_sincronizados: list<array{
     *         tipo_conteudo: string,
     *         identificador_conteudo: int,
     *         guardado_para_ouvir_mais_tarde: false
     *     }>
     * }
     */
    public function alternarComResultado(
        MetalThursday $publicacao,
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
        ?bool $estadoDesejado,
    ): array {
        $resultado = $this->sincronizar(
            $publicacao,
            $audivel,
            $identificadorUtilizador,
            $estadoDesejado,
            false,
        ) ?? throw new LogicException('Resultado de audição indisponível.');

        return [
            'marcado_como_ouvido' => $resultado['marcado_como_ouvido'],
            'guardados_sincronizados' => $resultado['guardados_sincronizados'],
        ];
    }

    /**
     * Marca como ouvida uma publicação ou secção musical após avaliação.
     *
     * As secções excluídas do progresso não sofrem alterações.
     *
     * @return ResultadoAudicao|null
     */
    public function marcarAposAvaliacao(
        MetalThursday $publicacao,
        MetalThursday|SeccaoMetalThursday $avaliavel,
        int $identificadorUtilizador,
    ): ?array {
        return $this->sincronizar(
            $publicacao,
            $avaliavel,
            $identificadorUtilizador,
            true,
            true,
        );
    }

    /**
     * @return ResultadoAudicao|null
     */
    private function sincronizar(
        MetalThursday $publicacao,
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
        ?bool $estadoDesejado,
        bool $apenasMusicais,
    ): ?array {
        if (
            DB::transactionLevel() < 1
            || ! $publicacao->exists
            || $publicacao->trashed()
            || ! $publicacao->estaPublicada()
            || ! $audivel->exists
            || $audivel->trashed()
            || $identificadorUtilizador < 1
        ) {
            throw new LogicException(
                'Contexto inválido para sincronizar audições.',
            );
        }

        $identificadorPublicacao = $audivel instanceof MetalThursday
            ? $audivel->id
            : $audivel->metal_thursday_id;

        if ($identificadorPublicacao !== $publicacao->id) {
            throw new LogicException(
                'A entidade audível não pertence à publicação.',
            );
        }

        $identificadores = $this->obterSeccoesMusicais($publicacao);

        // Apenas secções que suportam interações podem ter audições
        // independentes, mesmo quando não contribuem para o progresso.
        if (
            $audivel instanceof SeccaoMetalThursday
            && ! in_array($audivel->id, $identificadores, true)
        ) {
            app(ServicoDisponibilidadeInteracoes::class)
                ->garantirSuporteAvaliacaoEAudicao($audivel);

            if ($apenasMusicais) {
                return null;
            }

            $audicao = $this->obterAudicao(
                $audivel,
                $identificadorUtilizador,
            );

            $estado = $estadoDesejado ?? ($audicao === null);

            $this->definirAudicao(
                $audivel,
                $identificadorUtilizador,
                $audicao,
                $estado,
            );

            return [
                'marcado_como_ouvido' => $estado,
                'audicao_adicionada' => $estado && $audicao === null,
                'guardados_sincronizados' => [],
            ];
        }

        $audicaoGlobal = $this->obterAudicao(
            $publicacao,
            $identificadorUtilizador,
        );

        $ouvidas = $this->obterSeccoesOuvidas(
            $identificadores,
            $identificadorUtilizador,
        );

        if ($audivel instanceof MetalThursday) {
            $estado = $estadoDesejado ?? ($audicaoGlobal === null);

            $pretendidas = $estado ? $identificadores : [];
        } else {
            $estado = $estadoDesejado
                ?? ! in_array($audivel->id, $ouvidas, true);

            $pretendidas = $estado
                ? array_values(array_unique([...$ouvidas, $audivel->id]))
                : array_values(array_diff($ouvidas, [$audivel->id]));
        }

        $this->sincronizarSeccoes(
            $ouvidas,
            $pretendidas,
            $identificadorUtilizador,
        );

        $estadoGlobal = $audivel instanceof MetalThursday
            ? $estado
            : $identificadores !== []
                && count($pretendidas) === count($identificadores);

        $this->definirAudicao(
            $publicacao,
            $identificadorUtilizador,
            $audicaoGlobal,
            $estadoGlobal,
        );

        $seccoesOuvidasAgora = array_values(array_diff($pretendidas, $ouvidas));
        $publicacaoOuvidaAgora = $estadoGlobal && $audicaoGlobal === null;

        $guardadosSincronizados = $this->remocaoAutomatica->removerAposAudicao(
            $publicacao,
            $identificadorUtilizador,
            $seccoesOuvidasAgora,
            $publicacaoOuvidaAgora,
        );

        return [
            'marcado_como_ouvido' => $estado,
            'audicao_adicionada' => $publicacaoOuvidaAgora || $seccoesOuvidasAgora !== [],
            'guardados_sincronizados' => $guardadosSincronizados,
        ];
    }

    /**
     * @return list<int>
     */
    public function obterSeccoesMusicais(
        MetalThursday $publicacao,
    ): array {
        return array_values(SeccaoMetalThursday::query()
            ->where('metal_thursday_id', $publicacao->id)
            ->whereIn(
                'tipo_seccao_id',
                TipoSeccao::query()
                    ->whereIn(
                        'identificador',
                        ServicoProgressoAudicao::TIPOS_MUSICAIS,
                    )
                    ->where('exige_detalhes', true)
                    ->select('id'),
            )
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id'])
            ->map(static fn (SeccaoMetalThursday $seccao): int => $seccao->id)
            ->all());
    }

    private function obterAudicao(
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
    ): ?Audicao {
        return $audivel->audicoes()
            ->where('utilizador_id', $identificadorUtilizador)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  list<int>  $identificadores
     * @return list<int>
     */
    private function obterSeccoesOuvidas(
        array $identificadores,
        int $identificadorUtilizador,
    ): array {
        if ($identificadores === []) {
            return [];
        }

        return array_values(Audicao::query()
            ->where('utilizador_id', $identificadorUtilizador)
            ->where('tipo_audivel', (new SeccaoMetalThursday)->getMorphClass())
            ->whereIn('audivel_id', $identificadores)
            ->orderBy('audivel_id')
            ->lockForUpdate()
            ->get(['audivel_id'])
            ->map(static fn (Audicao $audicao): int => $audicao->audivel_id)
            ->all());
    }

    /**
     * @param  list<int>  $atuais
     * @param  list<int>  $pretendidas
     */
    private function sincronizarSeccoes(
        array $atuais,
        array $pretendidas,
        int $identificadorUtilizador,
    ): void {
        $tipo = (new SeccaoMetalThursday)->getMorphClass();

        $remover = array_values(array_diff($atuais, $pretendidas));
        $adicionar = array_values(array_diff($pretendidas, $atuais));

        if ($remover !== []) {
            Audicao::query()
                ->where('utilizador_id', $identificadorUtilizador)
                ->where('tipo_audivel', $tipo)
                ->whereIn('audivel_id', $remover)
                ->delete();
        }

        if ($adicionar === []) {
            return;
        }

        $data = now();
        $registos = [];

        foreach ($adicionar as $identificador) {
            $registos[] = [
                'utilizador_id' => $identificadorUtilizador,
                'tipo_audivel' => $tipo,
                'audivel_id' => $identificador,
                'created_at' => $data,
                'updated_at' => $data,
            ];
        }

        foreach (array_chunk($registos, 500) as $lote) {
            DB::table('audicoes')->insert($lote);
        }
    }

    /**
     * Recalcula as audições globais após alterar as secções.
     *
     * A publicação deve permanecer bloqueada na transação de edição.
     * Os registos individuais existentes não são alterados.
     *
     * @param  list<int>  $seccoesAnteriores
     */
    public function recalcularAposEdicao(
        MetalThursday $publicacao,
        array $seccoesAnteriores,
    ): void {
        if (
            DB::transactionLevel() < 1
            || ! $publicacao->exists
            || $publicacao->trashed()
        ) {
            throw new LogicException(
                'Contexto inválido para recalcular audições.',
            );
        }

        $seccoesAtuais = $this->obterSeccoesMusicais($publicacao);

        if ($seccoesAnteriores === $seccoesAtuais) {
            return;
        }

        $globais = [];

        $audicoesGlobais = $publicacao->audicoes()
            ->orderBy('utilizador_id')
            ->lockForUpdate()
            ->get(['id', 'utilizador_id']);

        foreach ($audicoesGlobais as $audicao) {
            $globais[$audicao->utilizador_id] = $audicao->id;
        }

        $contagens = [];

        if ($seccoesAtuais !== []) {
            $audicoesIndividuais = Audicao::query()
                ->where('tipo_audivel', (new SeccaoMetalThursday)->getMorphClass())
                ->whereIn('audivel_id', $seccoesAtuais)
                ->orderBy('utilizador_id')
                ->orderBy('audivel_id')
                ->lockForUpdate()
                ->get(['utilizador_id', 'audivel_id']);

            foreach ($audicoesIndividuais as $audicao) {
                $identificador = $audicao->utilizador_id;

                $contagens[$identificador] =
                    ($contagens[$identificador] ?? 0) + 1;
            }
        }

        $concluidas = [];
        $total = count($seccoesAtuais);

        foreach ($contagens as $identificador => $quantidade) {
            if ($total > 0 && $quantidade === $total) {
                $concluidas[$identificador] = true;
            }
        }

        $remover = array_values(array_diff_key($globais, $concluidas));

        foreach (array_chunk($remover, 500) as $lote) {
            Audicao::query()->whereKey($lote)->delete();
        }

        $adicionar = array_keys(array_diff_key($concluidas, $globais));
        $data = now();

        foreach (array_chunk($adicionar, 500) as $lote) {
            $registos = [];

            foreach ($lote as $identificador) {
                $registos[] = [
                    'utilizador_id' => $identificador,
                    'tipo_audivel' => $publicacao->getMorphClass(),
                    'audivel_id' => $publicacao->id,
                    'created_at' => $data,
                    'updated_at' => $data,
                ];
            }

            DB::table('audicoes')->insert($registos);
        }
    }

    /**
     * Regulariza audições anteriores à sincronização automática.
     *
     * A publicação deve estar bloqueada numa transação ativa.
     * Por omissão, apenas calcula as alterações necessárias.
     *
     * @return array{globais: int, individuais: int}
     */
    public function regularizarHistorico(
        MetalThursday $publicacao,
        bool $aplicar = false,
    ): array {
        if (
            DB::transactionLevel() < 1
            || ! $publicacao->exists
            || $publicacao->trashed()
        ) {
            throw new LogicException(
                'Contexto inválido para regularizar audições.',
            );
        }

        $resultado = [
            'globais' => 0,
            'individuais' => 0,
        ];

        $seccoes = $this->obterSeccoesMusicais($publicacao);

        if ($seccoes === []) {
            return $resultado;
        }

        $tipoSeccao = (new SeccaoMetalThursday)->getMorphClass();

        $globais = [];
        $individuais = [];

        foreach (
            $publicacao->audicoes()
                ->orderBy('utilizador_id')
                ->lockForUpdate()
                ->get(['utilizador_id']) as $audicao
        ) {
            $globais[$audicao->utilizador_id] = true;
        }

        foreach (
            Audicao::query()
                ->where('tipo_audivel', $tipoSeccao)
                ->whereIn('audivel_id', $seccoes)
                ->orderBy('utilizador_id')
                ->orderBy('audivel_id')
                ->lockForUpdate()
                ->get(['utilizador_id', 'audivel_id']) as $audicao
        ) {
            $individuais[$audicao->utilizador_id][$audicao->audivel_id] = true;
        }

        $utilizadores = array_keys($globais + $individuais);

        sort($utilizadores, SORT_NUMERIC);

        $registos = [];
        $data = now();

        foreach ($utilizadores as $utilizador) {
            $ouvidas = $individuais[$utilizador] ?? [];

            if (isset($globais[$utilizador])) {
                foreach ($seccoes as $seccao) {
                    if (isset($ouvidas[$seccao])) {
                        continue;
                    }

                    $resultado['individuais']++;

                    if ($aplicar) {
                        $registos[] = [
                            'utilizador_id' => $utilizador,
                            'tipo_audivel' => $tipoSeccao,
                            'audivel_id' => $seccao,
                            'created_at' => $data,
                            'updated_at' => $data,
                        ];
                    }
                }
            } elseif (count($ouvidas) === count($seccoes)) {
                $resultado['globais']++;

                if ($aplicar) {
                    $registos[] = [
                        'utilizador_id' => $utilizador,
                        'tipo_audivel' => $publicacao->getMorphClass(),
                        'audivel_id' => $publicacao->id,
                        'created_at' => $data,
                        'updated_at' => $data,
                    ];
                }
            }
        }

        foreach (array_chunk($registos, 500) as $lote) {
            DB::table('audicoes')->insert($lote);
        }

        return $resultado;
    }

    private function definirAudicao(
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
        ?Audicao $audicao,
        bool $estado,
    ): void {
        if ($estado && $audicao === null) {
            $audivel->audicoes()->create([
                'utilizador_id' => $identificadorUtilizador,
            ]);
        } elseif (! $estado && $audicao !== null) {
            $audicao->deleteOrFail();
        }
    }
}
