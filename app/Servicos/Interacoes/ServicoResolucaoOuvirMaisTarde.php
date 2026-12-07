<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolve o conteúdo do catálogo associado a uma origem publicada.
 *
 * A identidade guardada é independente da ocorrência do conteúdo
 * numa determinada MetalThursday.
 *
 * @since 2.0.0
 */
final class ServicoResolucaoOuvirMaisTarde
{
    public function __construct(
        private readonly ServicoDisponibilidadeInteracoes $disponibilidade,
    ) {}

    /**
     * Resolve e bloqueia o conteúdo dentro de uma transação ativa.
     *
     * Não efetua alterações nem substitui a autorização do utilizador.
     *
     * @throws LogicException
     * @throws NotFoundHttpException
     */
    public function resolverComBloqueio(
        MetalThursday|SeccaoMetalThursday $origem,
    ): MetalThursday|Lancamento|Musica {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'A resolução do conteúdo exige uma transação ativa.',
            );
        }

        if (! $origem->exists) {
            throw new NotFoundHttpException;
        }

        $publicacao = $this->disponibilidade
            ->obterMetalThursdayPublicadaComBloqueio($origem);

        if ($origem instanceof MetalThursday) {
            return $publicacao;
        }

        $seccao = SeccaoMetalThursday::query()
            ->whereKey($origem->id)
            ->where('metal_thursday_id', $publicacao->id)
            ->lockForUpdate()
            ->first();

        if ($seccao === null) {
            throw new NotFoundHttpException;
        }

        $tipo = TipoSeccao::query()
            ->whereKey($seccao->tipo_seccao_id)
            ->lockForUpdate()
            ->first();

        if ($tipo === null || ! $tipo->exige_detalhes) {
            throw new NotFoundHttpException;
        }

        $conteudo = match ($tipo->identificador) {
            'lancamento' => $seccao->lancamento_id === null
                ? null
                : Lancamento::query()
                    ->whereKey($seccao->lancamento_id)
                    ->lockForUpdate()
                    ->first(),

            'musica' => $seccao->musica_id === null
                ? null
                : Musica::query()
                    ->whereKey($seccao->musica_id)
                    ->lockForUpdate()
                    ->first(),

            default => null,
        };

        if ($conteudo === null) {
            throw new NotFoundHttpException;
        }

        return $conteudo;
    }
}
