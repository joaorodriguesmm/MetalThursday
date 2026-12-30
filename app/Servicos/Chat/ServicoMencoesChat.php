<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Valida identidades e posições Unicode das menções de uma conversa.
 */
final class ServicoMencoesChat
{
    public const MAXIMO_OCORRENCIAS = 50;

    public const MAXIMO_PESQUISA = 100;

    /**
     * @return Builder<Utilizador>
     */
    private function consulta(Utilizador $autor, Conversa $conversa): Builder
    {
        $consulta = Utilizador::query()
            ->comAcessoAtivo()
            ->whereNotNull('email_verified_at')
            ->where('id', '<>', $autor->id);

        if ($conversa->ePrivada()) {
            $consulta->whereIn('id', [$conversa->utilizador_inferior_id, $conversa->utilizador_superior_id]);
        }

        return $consulta;
    }

    /**
     * @return list<array{id: int, nome: string}>
     */
    public function pesquisar(Utilizador $autor, Conversa $conversa, string $pesquisa): array
    {
        $consulta = $this->consulta($autor, $conversa);

        if ($pesquisa !== '') {
            $termo = strtr($pesquisa, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $consulta->whereRaw("nome LIKE ? ESCAPE '!'", ['%'.$termo.'%']);
        }

        $sugestoes = [];

        foreach ($consulta->orderBy('nome')->orderBy('id')->limit(10)->get(['id', 'nome']) as $membro) {
            $sugestoes[] = ['id' => $membro->id, 'nome' => $membro->nome];
        }

        return $sugestoes;
    }

    /**
     * Canonicaliza as ocorrências sem depender do estado atual dos destinatários.
     * Uma repetição idempotente pode assim ser reconhecida mesmo após mudança de nome.
     *
     * @param  array<mixed>  $ocorrencias
     * @return list<array{utilizador_id: int, inicio: int, comprimento: int}>
     */
    public function normalizar(string $conteudo, array $ocorrencias): array
    {
        abort_unless(array_is_list($ocorrencias) && count($ocorrencias) <= self::MAXIMO_OCORRENCIAS, Response::HTTP_UNPROCESSABLE_ENTITY);
        $tamanho = mb_strlen($conteudo);
        $normalizadas = [];

        foreach ($ocorrencias as $ocorrencia) {
            abort_unless(is_array($ocorrencia), Response::HTTP_UNPROCESSABLE_ENTITY);

            $id = $this->inteiro($ocorrencia['utilizador_id'] ?? null, 1);
            $inicio = $this->inteiro($ocorrencia['inicio'] ?? null, 0);
            $comprimento = $this->inteiro($ocorrencia['comprimento'] ?? null, 2);

            abort_if(
                $inicio >= $tamanho || $comprimento > $tamanho - $inicio,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );

            $anterior = $inicio > 0 ? mb_substr($conteudo, $inicio - 1, 1) : '';
            $seguinte = mb_substr($conteudo, $inicio + $comprimento, 1);

            abort_unless(
                mb_substr($conteudo, $inicio, 1) === '@'
                    && preg_match('/[\p{L}\p{N}\p{M}_@]/u', $anterior) === 0
                    && preg_match('/[\p{L}\p{N}\p{M}_@]/u', $seguinte) === 0,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );

            $normalizadas[] = ['utilizador_id' => $id, 'inicio' => $inicio, 'comprimento' => $comprimento];
        }

        usort($normalizadas, static fn (array $a, array $b): int => $a['inicio'] <=> $b['inicio']);
        $fim = 0;

        foreach ($normalizadas as $mencao) {
            abort_if($mencao['inicio'] < $fim, Response::HTTP_UNPROCESSABLE_ENTITY);
            $fim = $mencao['inicio'] + $mencao['comprimento'];
        }

        return $normalizadas;
    }

    /**
     * Revalida todos os destinatários e o texto antes de uma nova inserção.
     *
     * @param  list<array{utilizador_id: int, inicio: int, comprimento: int}>  $mencoes
     */
    public function validar(Utilizador $autor, Conversa $conversa, string $conteudo, array $mencoes): void
    {
        if ($mencoes === []) {
            return;
        }

        $ids = array_values(array_unique(array_column($mencoes, 'utilizador_id')));
        $membros = $this->consulta($autor, $conversa)->whereKey($ids)->get(['id', 'nome'])->keyBy('id');

        foreach ($mencoes as $mencao) {
            $membro = $membros->get($mencao['utilizador_id']);

            abort_unless(
                $membro !== null
                    && mb_substr($conteudo, $mencao['inicio'], $mencao['comprimento']) === '@'.$membro->nome,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
    }

    private function inteiro(mixed $valor, int $minimo): int
    {
        abort_unless(is_int($valor) || is_string($valor), Response::HTTP_UNPROCESSABLE_ENTITY);

        $inteiro = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimo]]);

        abort_if($inteiro === false, Response::HTTP_UNPROCESSABLE_ENTITY);

        return $inteiro;
    }
}
