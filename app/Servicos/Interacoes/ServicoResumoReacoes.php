<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Utilizadores\ServicoLigacaoPerfilMembro;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Prepara o resumo comum das reações aos conteúdos e comentários.
 *
 * @since 2.0.0
 */
final class ServicoResumoReacoes
{
    /**
     * Obtém os nomes agrupados por reação numa única consulta.
     *
     * @param  'gostos'|'reacoes_conteudos'  $tabela
     * @return array{
     *     nomes: list<string>,
     *     utilizadores_por_reacao: array<string, list<string>>,
     *     perfis_por_reacao: array<string, list<array{nome: string, endereco: string|null}>>
     * }
     */
    public function obterUtilizadores(
        Builder $consulta,
        string $tabela,
    ): array {
        $registos = $consulta
            ->join(
                'utilizadores',
                'utilizadores.id',
                '=',
                "{$tabela}.utilizador_id",
            )
            ->orderBy('utilizadores.nome')
            ->orderBy('utilizadores.id')
            ->get([
                'utilizadores.id',
                'utilizadores.nome',
                'utilizadores.suspenso_em',
                'utilizadores.email_verified_at',
                "{$tabela}.tipo_reacao",
            ]);

        $nomes = [];
        $utilizadoresPorReacao = [];
        $perfisPorReacao = [];

        foreach (TipoReacao::cases() as $tipo) {
            $utilizadoresPorReacao[$tipo->value] = [];
            $perfisPorReacao[$tipo->value] = [];
        }

        foreach ($registos as $registo) {
            $nome = $registo->nome;
            $tipo = $registo->tipo_reacao;

            if (! is_string($tipo) || ! isset($utilizadoresPorReacao[$tipo])) {
                throw new LogicException('Tipo de reação persistido inválido.');
            }

            if (! is_string($nome) || trim($nome) === '') {
                throw new LogicException('Nome de utilizador persistido inválido.');
            }

            $nomes[] = trim($nome);
            $utilizadoresPorReacao[$tipo][] = trim($nome);

            $utilizador = new Utilizador;
            $utilizador->setRawAttributes([
                'id' => $registo->id,
                'suspenso_em' => $registo->suspenso_em,
                'email_verified_at' => $registo->email_verified_at,
            ]);

            $perfisPorReacao[$tipo][] = [
                'nome' => trim($nome),
                'endereco' => ServicoLigacaoPerfilMembro::obterEndereco(
                    $utilizador,
                ),
            ];
        }

        return [
            'nomes' => $nomes,
            'utilizadores_por_reacao' => $utilizadoresPorReacao,
            'perfis_por_reacao' => $perfisPorReacao,
        ];
    }

    /**
     * Obtém os contadores numa única consulta, sem carregar utilizadores.
     *
     * @return array<string, int>
     */
    public function obterContagens(Builder $consulta): array
    {
        $contagens = [];

        foreach (TipoReacao::cases() as $tipo) {
            $contagens[$tipo->value] = 0;
        }

        $registos = $consulta
            ->selectRaw('tipo_reacao, COUNT(*) AS quantidade')
            ->groupBy('tipo_reacao')
            ->pluck('quantidade', 'tipo_reacao');

        foreach ($registos as $tipo => $quantidade) {
            if (
                ! is_string($tipo)
                || ! isset($contagens[$tipo])
                || ! is_numeric($quantidade)
            ) {
                throw new LogicException('Contagem de reações inválida.');
            }

            $contagens[$tipo] = (int) $quantidade;
        }

        return $contagens;
    }

    /**
     * @return array{
     *     adicionado: bool,
     *     tipo_reacao: string|null,
     *     numero_reacoes: int,
     *     numero_reacoes_positivas: int,
     *     contagens_reacoes: array<string, int>,
     *     mensagem: string
     * }
     */
    public function obterResumo(
        Builder $consulta,
        ?TipoReacao $tipoReacao,
    ): array {
        $contagens = $this->obterContagens($consulta);

        $numeroPositivas = 0;

        foreach (TipoReacao::cases() as $tipo) {
            if ($tipo->ePositiva()) {
                $numeroPositivas += $contagens[$tipo->value];
            }
        }

        return [
            'adicionado' => $tipoReacao !== null,
            'tipo_reacao' => $tipoReacao?->value,
            'numero_reacoes' => array_sum($contagens),
            'numero_reacoes_positivas' => $numeroPositivas,
            'contagens_reacoes' => $contagens,
            'mensagem' => $tipoReacao === null
                ? 'Reação removida.'
                : 'Reação definida.',
        ];
    }
}
