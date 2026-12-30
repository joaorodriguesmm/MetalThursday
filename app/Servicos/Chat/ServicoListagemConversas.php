<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prepara a listagem do chat sem conceder acesso através da participação.
 *
 * A Geral é apresentada separadamente; as conversas privadas são filtradas
 * pelos identificadores dos membros, paginadas e ordenadas por atividade.
 *
 * @since 2.0.0
 */
final class ServicoListagemConversas
{
    public const LIMITE_PREDEFINIDO = 30;

    public const LIMITE_MAXIMO = 100;

    public const PAGINA_MAXIMA = 1000;

    public function __construct(
        private readonly ServicoAcessoChat $acesso,
        private readonly ServicoConversas $conversas,
        private readonly SerializadorMensagensChat $serializador,
    ) {}

    /**
     * @return array{geral: array<string, mixed>, privadas: list<array<string, mixed>>, arquivadas: bool, proxima_pagina: int|null}
     */
    public function listar(
        Utilizador $utilizador,
        bool $arquivadas = false,
        int $pagina = 1,
        int $limite = self::LIMITE_PREDEFINIDO,
        ?int $conversaSelecionada = null,
    ): array {
        return DB::transaction(function () use ($utilizador, $arquivadas, $pagina, $limite, $conversaSelecionada): array {
            $autor = $this->acesso->bloquearMembroParaListagem($utilizador);

            abort_if(
                $pagina < 1 || $pagina > self::PAGINA_MAXIMA || $limite < 1 || $limite > self::LIMITE_MAXIMO,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );

            $geral = $this->conversas->obterGeral($autor);

            $consulta = Conversa::query()
                ->where('tipo', TipoConversa::Privada)
                ->where(static function ($par) use ($autor): void {
                    $par->where('utilizador_inferior_id', $autor->id)
                        ->orWhere('utilizador_superior_id', $autor->id);
                });

            if ($conversaSelecionada !== null) {
                $consulta->whereKey($conversaSelecionada);
            } elseif ($arquivadas) {
                $consulta->whereHas('participantes', static function ($estado) use ($autor): void {
                    $estado->where('utilizador_id', $autor->id)->whereNotNull('arquivada_em');
                });
            } else {
                $consulta->whereDoesntHave('participantes', static function ($estado) use ($autor): void {
                    $estado->where('utilizador_id', $autor->id)->whereNotNull('arquivada_em');
                });
            }

            $registos = $consulta
                ->orderByDesc('ultima_atividade_em')
                ->orderByDesc('id')
                ->offset(($pagina - 1) * $limite)
                ->limit($limite + 1)
                ->get()
                ->all();

            $temMais = count($registos) > $limite;
            $privadas = array_values(array_slice($registos, 0, $limite));
            $ids = [$geral->id, ...array_map(static fn (Conversa $conversa): int => $conversa->id, $privadas)];

            $estados = ParticipanteConversa::query()
                ->where('utilizador_id', $autor->id)
                ->whereIn('conversa_id', $ids)
                ->get()
                ->keyBy('conversa_id');

            $interlocutoresIds = [];

            foreach ($privadas as $conversa) {
                $id = $conversa->utilizador_inferior_id === $autor->id
                    ? $conversa->utilizador_superior_id
                    : $conversa->utilizador_inferior_id;

                if ($id === null) {
                    throw new LogicException('A conversa privada não possui interlocutor.');
                }

                $interlocutoresIds[$conversa->id] = $id;
            }

            $interlocutores = Utilizador::query()
                ->whereKey(array_values($interlocutoresIds))
                ->get()
                ->keyBy('id');

            $indicadores = $this->acesso->indicadoresEnvioPrivado($autor, array_values($interlocutores->all()));

            // Obtém apenas a mensagem mais recente de cada conversa da página.
            $maximas = Mensagem::query()
                ->select('conversa_id')
                ->selectRaw('MAX(sequencia) AS sequencia')
                ->whereIn('conversa_id', $ids)
                ->groupBy('conversa_id');

            $ultimas = Mensagem::query()
                ->joinSub($maximas, 'ultimas', static function (JoinClause $juncao): void {
                    $juncao->on('mensagens.conversa_id', '=', 'ultimas.conversa_id')
                        ->on('mensagens.sequencia', '=', 'ultimas.sequencia');
                })
                ->get(['mensagens.*'])
                ->keyBy('conversa_id');

            $ultimasSerializadas = array_column(
                $this->serializador->serializar(array_values($ultimas->all()), $autor),
                null,
                'conversa_id',
            );

            $estadoGeral = $estados->get($geral->id);
            $ultimaGeral = $ultimas->get($geral->id);
            $sequenciaInicial = $ultimaGeral === null ? 0 : $ultimaGeral->sequencia;

            // Sem estado persistido, a Geral começa na última sequência;
            // as privadas recuperadas começam em zero. Não se cria estado.
            $idsContagem = $estadoGeral === null
                ? array_values(array_filter($ids, static fn (int $id): bool => $id !== $geral->id))
                : $ids;

            $contagens = $this->contarNaoLidas($autor, $idsContagem);

            $geralResumo = $this->resumir(
                $geral,
                $estadoGeral,
                null,
                $ultimasSerializadas[$geral->id] ?? null,
                $contagens[$geral->id] ?? 0,
                true,
                $sequenciaInicial,
            );

            $resumos = [];

            foreach ($privadas as $conversa) {
                $interlocutor = $interlocutores->get($interlocutoresIds[$conversa->id]);

                if ($interlocutor === null) {
                    throw new LogicException('Não foi possível identificar o interlocutor da conversa.');
                }

                $resumos[] = $this->resumir(
                    $conversa,
                    $estados->get($conversa->id),
                    $interlocutor,
                    $ultimasSerializadas[$conversa->id] ?? null,
                    $contagens[$conversa->id] ?? 0,
                    $indicadores[$interlocutor->id] ?? false,
                );
            }

            return [
                'geral' => $geralResumo,
                'privadas' => $resumos,
                'arquivadas' => $arquivadas,
                'proxima_pagina' => $temMais && $pagina < self::PAGINA_MAXIMA ? $pagina + 1 : null,
            ];
        }, 3);
    }

    /**
     * Conta mensagens reais, não a diferença entre valores de sequência.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function contarNaoLidas(Utilizador $autor, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $contagens = DB::table('mensagens')
            ->leftJoin('participantes_conversas as estado', static function (JoinClause $juncao) use ($autor): void {
                $juncao->on('estado.conversa_id', '=', 'mensagens.conversa_id')
                    ->where('estado.utilizador_id', '=', $autor->id);
            })
            ->whereIn('mensagens.conversa_id', $ids)
            ->where('mensagens.utilizador_id', '<>', $autor->id)
            ->whereNull('mensagens.conteudo_eliminado_em')
            ->whereRaw('mensagens.sequencia > COALESCE(estado.ultima_sequencia_lida, 0)')
            ->groupBy('mensagens.conversa_id')
            ->selectRaw('mensagens.conversa_id, COUNT(*) AS quantidade')
            ->pluck('quantidade', 'conversa_id');

        $resultado = [];

        foreach ($ids as $id) {
            $quantidade = $contagens->get($id, 0);

            if (! is_int($quantidade) && ! is_string($quantidade)) {
                throw new LogicException('Contagem de mensagens inválida.');
            }

            $resultado[$id] = (int) $quantidade;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>|null  $ultimaMensagem
     * @return array<string, mixed>
     */
    private function resumir(
        Conversa $conversa,
        ?ParticipanteConversa $estado,
        ?Utilizador $interlocutor,
        ?array $ultimaMensagem,
        int $naoLidas,
        bool $podeEnviar,
        int $sequenciaInicial = 0,
    ): array {
        return [
            'id' => $conversa->id,
            'tipo' => $conversa->tipo->value,
            'nome' => $interlocutor === null ? $conversa->nome : $interlocutor->nome,
            'interlocutor' => $interlocutor === null ? null : [
                'id' => $interlocutor->id,
                'nome' => $interlocutor->nome,
                'url_fotografia' => $interlocutor->url_fotografia,
            ],
            'ultima_versao' => $conversa->ultima_versao,
            'ultima_atividade_em' => $conversa->ultima_atividade_em?->toIso8601String(),
            'ultima_mensagem' => $ultimaMensagem,
            'nao_lidas' => $naoLidas,
            'pode_enviar' => $podeEnviar,
            'estado' => [
                'conversa_id' => $conversa->id,
                'ultima_sequencia_lida' => $estado === null ? $sequenciaInicial : $estado->ultima_sequencia_lida,
                'silenciada' => $estado !== null && $estado->silenciada,
                'arquivada_em' => $estado?->arquivada_em?->toIso8601String(),
            ],
        ];
    }
}
