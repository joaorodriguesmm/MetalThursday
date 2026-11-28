<?php

declare(strict_types=1);

namespace App\Servicos\Notificacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Despacha as menções pendentes de uma publicação com a autoria persistida.
 *
 * A publicação inicial substitui o aviso geral pela primeira menção enviada
 * a cada destinatário. A preferência de novas publicações continua a autorizar
 * o e-mail dessa primeira menção, mesmo sem a preferência de interações.
 *
 * @since 2.0.0
 */
final class NotificadorMencoesPublicacao
{
    public function __construct(
        private readonly NotificadorMencoes $notificador,
    ) {}

    /**
     * @param  list<int>  $excluirMencoes  Menções reservadas ao processamento inicial.
     * @return list<int> Destinatários cujas menções foram enfileiradas.
     */
    public function notificarPendentes(
        MetalThursday $publicacao,
        bool $publicacaoInicial = false,
        array $excluirMencoes = [],
    ): array {
        if (DB::transactionLevel() < 1 || ! $publicacao->exists) {
            throw new LogicException('O despacho de menções de uma publicação exige uma transação ativa.');
        }

        $publicacaoAtual = MetalThursday::query()->whereKey($publicacao->id)->lockForUpdate()->first();
        if (! $publicacaoAtual instanceof MetalThursday || ! $publicacaoAtual->estaPublicada()) {
            return [];
        }

        $mencoes = MencaoSeccao::query()
            ->whereIn('seccao_metal_thursday_id', SeccaoMetalThursday::query()
                ->where('metal_thursday_id', $publicacaoAtual->id)->select('id'))
            ->whereNotIn('id', $excluirMencoes)
            ->whereNull('removida_em')
            ->whereNull('notificada_em')
            ->whereNotNull('causador_id')
            ->with(['seccao:id,metal_thursday_id', 'causador:id,nome'])
            ->orderBy('seccao_metal_thursday_id')
            ->orderBy('causador_id')
            ->orderBy('utilizador_id')
            ->lockForUpdate()
            ->get();

        if ($mencoes->isEmpty()) {
            return [];
        }

        /** @var array<int, array<int, array{seccao: SeccaoMetalThursday, causador: Utilizador, destinatarios: list<int>}>> $grupos */
        $grupos = [];
        foreach ($mencoes as $mencao) {
            $seccao = $mencao->seccao;
            $causador = $mencao->causador;
            if (! $seccao instanceof SeccaoMetalThursday || ! $causador instanceof Utilizador) {
                continue;
            }

            $grupos[$seccao->id][$causador->id] ??= [
                'seccao' => $seccao,
                'causador' => $causador,
                'destinatarios' => [],
            ];
            $grupos[$seccao->id][$causador->id]['destinatarios'][] = $mencao->utilizador_id;
        }

        $destinatariosAvisoGeral = [];
        if ($publicacaoInicial) {
            // Mesmos critérios do aviso geral: exclui o criador e o nomeado.
            /** @var list<int> $destinatariosAvisoGeral */
            $destinatariosAvisoGeral = Utilizador::query()
                ->whereIn('id', $mencoes->pluck('utilizador_id')->all())
                ->whereNotIn('id', array_filter([$publicacaoAtual->criado_por_id, $publicacaoAtual->proximo_nomeado_id]))
                ->selecionaveis()
                ->pluck('id')->all();
        }

        $enfileirados = [];
        foreach ($grupos as $gruposSecao) {
            foreach ($gruposSecao as $grupo) {
                $novos = $this->notificador->notificarPendentes(
                    $grupo['seccao'],
                    $grupo['causador'],
                    $publicacaoAtual,
                    $grupo['destinatarios'],
                    array_values(array_diff($destinatariosAvisoGeral, $enfileirados)),
                );
                $enfileirados = array_values(array_unique([...$enfileirados, ...$novos]));
            }
        }

        return $enfileirados;
    }
}
