<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Enumeracoes\EstadoAudicaoMetalThursday;
use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Models\Interacoes\Audicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Prepara os estados sincronizados das audições.
 *
 * @phpstan-type EstadoAudicao array{
 *     tipo_audivel: string,
 *     identificador_audivel: int,
 *     marcado_como_ouvido: bool,
 *     numero_audicoes: int,
 *     conteudo_indicador_html: string
 * }
 */
final class ServicoEstadosAudicao
{
    public function __construct(
        private readonly ServicoSincronizacaoAudicoes $servicoSincronizacaoAudicoes,
    ) {}

    /**
     * Obtém os estados de audição enquanto a publicação permanece bloqueada.
     *
     * As audições são consultadas em lote, por tipo, com leituras atuais.
     * Os nomes são obtidos separadamente para evitar bloquear utilizadores
     * que não são responsáveis pelo pedido.
     *
     * @return array{
     *     estados: array<string, EstadoAudicao>,
     *     estado_publicacao: EstadoAudicaoMetalThursday
     * }
     */
    public function obterEstadosSincronizados(
        MetalThursday $publicacao,
        MetalThursday|SeccaoMetalThursday $audivel,
        int $identificadorUtilizador,
    ): array {
        $seccoesMusicais = $this->servicoSincronizacaoAudicoes
            ->obterSeccoesMusicais($publicacao);

        $seccoes = $seccoesMusicais;

        // Mantém a resposta da entidade acionada nos pedidos antigos
        // relativos a secções excluídas do progresso.
        if (
            $audivel instanceof SeccaoMetalThursday
            && ! in_array($audivel->id, $seccoes, true)
        ) {
            $seccoes[] = $audivel->id;
            sort($seccoes, SORT_NUMERIC);
        }

        $tipoGlobal = $publicacao->getMorphClass();
        $tipoSeccao = (new SeccaoMetalThursday)->getMorphClass();

        $grupos = [
            $tipoGlobal => [$publicacao->id],
            $tipoSeccao => $seccoes,
        ];

        $registos = [];
        $identificadoresUtilizadores = [];

        foreach ($grupos as $tipo => $identificadores) {
            if ($identificadores === []) {
                continue;
            }

            $audicoes = Audicao::query()
                ->where('tipo_audivel', $tipo)
                ->whereIn('audivel_id', $identificadores)
                ->orderBy('audivel_id')
                ->orderBy('utilizador_id')
                ->lockForUpdate()
                ->get(['audivel_id', 'utilizador_id']);

            foreach ($audicoes as $audicao) {
                if ($audicao->utilizador_id < 1) {
                    throw new LogicException('Identificador de utilizador inválido.');
                }

                $registos[$tipo][$audicao->audivel_id][] = $audicao->utilizador_id;
                $identificadoresUtilizadores[$audicao->utilizador_id] = true;
            }
        }

        $nomes = DB::table('utilizadores')
            ->whereIn('id', array_keys($identificadoresUtilizadores))
            ->pluck('nome', 'id');

        $estados = [];

        foreach ($grupos as $tipo => $identificadores) {
            $global = $tipo === $tipoGlobal;
            $slug = $global
                ? TipoEntidadeInteracao::MetalThursday->value
                : TipoEntidadeInteracao::SeccaoMetalThursday->value;

            foreach ($identificadores as $identificador) {
                $ouvintes = $registos[$tipo][$identificador] ?? [];
                $utilizadores = [];

                foreach ($ouvintes as $ouvinte) {
                    $nome = $nomes->get($ouvinte);

                    if (! is_string($nome) || trim($nome) === '') {
                        throw new LogicException(
                            'Foi encontrada uma audição associada a um utilizador sem nome válido.',
                        );
                    }

                    $utilizadores[] = [
                        'identificador' => $ouvinte,
                        'nome' => trim($nome),
                    ];
                }

                usort(
                    $utilizadores,
                    static fn (array $primeiro, array $segundo): int => strnatcasecmp($primeiro['nome'], $segundo['nome'])
                        ?: $primeiro['identificador'] <=> $segundo['identificador'],
                );

                $conteudo = $utilizadores === []
                    ? ($global
                        ? 'Ninguém marcou esta MetalThursday como ouvida.'
                        : 'Ninguém marcou esta secção como ouvida.')
                    : implode('<br>', array_map(
                        static fn (array $utilizador): string => e($utilizador['nome']),
                        $utilizadores,
                    ));

                $estados[$slug.':'.$identificador] = [
                    'tipo_audivel' => $slug,
                    'identificador_audivel' => $identificador,
                    'marcado_como_ouvido' => in_array($identificadorUtilizador, $ouvintes, true),
                    'numero_audicoes' => count($ouvintes),
                    'conteudo_indicador_html' => $conteudo,
                ];
            }
        }

        $totalMusicais = count($seccoesMusicais);
        $numeroOuvidas = 0;

        foreach ($seccoesMusicais as $identificador) {
            if (in_array(
                $identificadorUtilizador,
                $registos[$tipoSeccao][$identificador] ?? [],
                true,
            )) {
                $numeroOuvidas++;
            }
        }

        $audicaoGlobal = in_array(
            $identificadorUtilizador,
            $registos[$tipoGlobal][$publicacao->id] ?? [],
            true,
        );

        $estadoPublicacao = match (true) {
            $totalMusicais === 0 => $audicaoGlobal
                ? EstadoAudicaoMetalThursday::Ouvidas
                : EstadoAudicaoMetalThursday::PorOuvir,

            $numeroOuvidas === 0 => EstadoAudicaoMetalThursday::PorOuvir,

            $numeroOuvidas === $totalMusicais => EstadoAudicaoMetalThursday::Ouvidas,

            default => EstadoAudicaoMetalThursday::Parcial,
        };

        return [
            'estados' => $estados,
            'estado_publicacao' => $estadoPublicacao,
        ];
    }
}
