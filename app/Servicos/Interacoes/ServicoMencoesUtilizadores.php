<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Sincroniza as menções com o texto já normalizado e persistido.
 *
 * O chamador deve guardar o conteúdo e sincronizar as menções na mesma
 * transação. As posições são índices de pontos de código Unicode, não bytes
 * nem unidades UTF-16. Nenhuma notificação é enviada por este serviço.
 *
 * @phpstan-type Ocorrencia array{inicio: int, comprimento: int, texto: string}
 *
 * @since 2.0.0
 */
final class ServicoMencoesUtilizadores
{
    public const MAXIMO_OCORRENCIAS = 50;

    /**
     * Recebe a lista completa das menções do conteúdo, incluindo as mantidas.
     * Uma lista vazia remove as menções atuais sem apagar o histórico.
     *
     * @param  array<mixed>  $mencoes
     * @return list<int> Identificadores de destinatários atuais cujo envio ainda não foi registado.
     */
    public function sincronizar(
        Comentario|SeccaoMetalThursday $conteudo,
        Utilizador $causador,
        array $mencoes,
    ): array {
        if (DB::transactionLevel() < 1 || ! $conteudo->exists || ! $causador->exists) {
            throw new LogicException('A sincronização exige conteúdo persistido e uma transação ativa.');
        }

        if (! array_is_list($mencoes) || count($mencoes) > self::MAXIMO_OCORRENCIAS) {
            $this->rejeitar();
        }

        $comentario = $conteudo instanceof Comentario;
        $tabela = $comentario ? 'mencoes_comentarios' : 'mencoes_seccoes';
        $chave = $comentario ? 'comentario_id' : 'seccao_metal_thursday_id';
        $campoTexto = $comentario ? 'conteudo' : 'descricao';
        $consultaConteudo = DB::table($conteudo->getTable())
            ->where('id', $conteudo->getKey())
            ->whereNull('deleted_at');

        if ($comentario) {
            $consultaConteudo->whereNull('conteudo_eliminado_em');
        }

        $texto = $consultaConteudo->lockForUpdate()->value($campoTexto);

        if (! is_string($texto) || ! mb_check_encoding($texto, 'UTF-8')) {
            throw new LogicException('Não foi encontrado conteúdo ativo válido para sincronizar.');
        }

        $consulta = DB::table($tabela)->where($chave, $conteudo->getKey());
        $anteriores = (clone $consulta)->lockForUpdate()->get()->keyBy('utilizador_id');
        $comprimentoTexto = mb_strlen($texto, 'UTF-8');

        /** @var array<int, list<Ocorrencia>> $agrupadas */
        $agrupadas = [];
        /** @var list<array{inicio: int, fim: int}> $intervalos */
        $intervalos = [];

        foreach ($mencoes as $mencao) {
            if (! is_array($mencao)
                || ! is_int($id = $mencao['utilizador_id'] ?? null) || $id < 1
                || ! is_int($inicio = $mencao['inicio'] ?? null) || $inicio < 0
                || ! is_int($comprimento = $mencao['comprimento'] ?? null) || $comprimento < 2
                || $inicio > $comprimentoTexto || $comprimento > $comprimentoTexto - $inicio) {
                $this->rejeitar();
            }

            $fim = $inicio + $comprimento;
            $fragmento = mb_substr($texto, $inicio, $comprimento, 'UTF-8');
            $antes = $inicio > 0 ? mb_substr($texto, $inicio - 1, 1, 'UTF-8') : '';
            $depois = mb_substr($texto, $fim, 1, 'UTF-8');

            if (! str_starts_with($fragmento, '@')
                || preg_match('/[\\p{L}\\p{N}\\p{M}_@]/u', $antes) === 1
                || preg_match('/[\\p{L}\\p{N}\\p{M}_@]/u', $depois) === 1) {
                $this->rejeitar();
            }

            $intervalos[] = ['inicio' => $inicio, 'fim' => $fim];
            $agrupadas[$id][] = ['inicio' => $inicio, 'comprimento' => $comprimento, 'texto' => $fragmento];
        }

        usort($intervalos, static fn (array $a, array $b): int => $a['inicio'] <=> $b['inicio']);
        $fimAnterior = 0;
        foreach ($intervalos as $intervalo) {
            if ($intervalo['inicio'] < $fimAnterior) {
                $this->rejeitar();
            }
            $fimAnterior = $intervalo['fim'];
        }

        ksort($agrupadas);
        $destinatarios = Utilizador::query()
            ->whereIn('id', array_keys($agrupadas))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // Validar tudo antes de efetuar qualquer alteração relacional.
        foreach ($agrupadas as $id => &$ocorrencias) {
            $destinatario = $destinatarios->get($id);
            if (! $destinatario instanceof Utilizador) {
                $this->rejeitar();
            }

            $anterior = $anteriores->get($id);
            $textosAnteriores = $anterior !== null && $anterior->removida_em === null
                ? $this->obterTextosAnteriores($anterior->ocorrencias)
                : [];

            foreach ($ocorrencias as $ocorrencia) {
                $fragmento = $ocorrencia['texto'];
                // Uma menção já existente pode manter o nome antigo mesmo
                // depois de uma alteração de nome ou suspensão da conta.
                $posicaoAnterior = array_search($fragmento, $textosAnteriores, true);
                if ($posicaoAnterior !== false) {
                    unset($textosAnteriores[$posicaoAnterior]);

                    continue;
                }

                if ($id === $causador->id
                    || ! $destinatario->temAcessoAtivo()
                    || ! $destinatario->hasVerifiedEmail()
                    || $fragmento !== '@'.$destinatario->nome) {
                    $this->rejeitar();
                }
            }

            usort($ocorrencias, static fn (array $a, array $b): int => $a['inicio'] <=> $b['inicio']);
        }
        unset($ocorrencias);

        $agora = now();
        $pendentes = [];
        foreach ($agrupadas as $id => $ocorrencias) {
            $anterior = $anteriores->get($id);
            $json = json_encode($ocorrencias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            if ($anterior === null) {
                DB::table($tabela)->insert([
                    $chave => $conteudo->getKey(),
                    'utilizador_id' => $id,
                    'causador_id' => $causador->id,
                    'ocorrencias' => $json,
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ]);
            } elseif ($anterior->removida_em !== null || $anterior->ocorrencias !== $json) {
                (clone $consulta)->where('utilizador_id', $id)->update([
                    'ocorrencias' => $json,
                    'removida_em' => null,
                    // Uma reposição ainda não notificada tem um novo causador.
                    // Menções mantidas ou já despachadas conservam a autoria.
                    ...($anterior->removida_em !== null && $anterior->notificada_em === null
                        ? ['causador_id' => $causador->id]
                        : []),
                    'updated_at' => $agora,
                ]);
            }

            if ($anterior === null || $anterior->notificada_em === null) {
                $pendentes[] = $id;
            }
        }

        (clone $consulta)->whereNull('removida_em')
            ->whereNotIn('utilizador_id', array_keys($agrupadas))
            ->update([
                'ocorrencias' => '[]',
                'removida_em' => $agora,
                'updated_at' => $agora,
            ]);

        return $pendentes;
    }

    /** @return list<string> */
    private function obterTextosAnteriores(mixed $json): array
    {
        if (! is_string($json)) {
            throw new LogicException('As ocorrências persistidas não são válidas.');
        }

        $ocorrencias = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($ocorrencias) || ! array_is_list($ocorrencias)) {
            throw new LogicException('As ocorrências persistidas não são uma lista.');
        }

        $textos = [];
        foreach ($ocorrencias as $ocorrencia) {
            if (! is_array($ocorrencia) || ! is_string($ocorrencia['texto'] ?? null)) {
                throw new LogicException('A ocorrência persistida não possui texto válido.');
            }
            $textos[] = $ocorrencia['texto'];
        }

        return $textos;
    }

    private function rejeitar(): never
    {
        throw ValidationException::withMessages([
            'mencoes' => 'As menções selecionadas não correspondem ao conteúdo ou aos utilizadores disponíveis.',
        ]);
    }
}
