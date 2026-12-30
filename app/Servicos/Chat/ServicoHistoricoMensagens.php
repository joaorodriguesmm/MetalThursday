<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consulta o histórico e as alterações sem modificar o estado de leitura.
 *
 * A sequência representa a posição da mensagem; a versão representa a
 * última alteração. As mensagens eliminadas permanecem na sincronização.
 *
 * @since 2.0.0
 */
final class ServicoHistoricoMensagens
{
    public const LIMITE_PREDEFINIDO = 50;

    public const LIMITE_MAXIMO = 100;

    public function __construct(
        private readonly ServicoAcessoChat $acesso,
    ) {}

    /**
     * Obtém uma página do histórico por sequência, em ordem cronológica.
     *
     * A versão da conversa só deve inicializar o cursor incremental quando
     * se obtém a primeira página, nunca ao carregar mensagens mais antigas.
     *
     * @return array{mensagens: list<Mensagem>, tem_mais: bool, proxima_sequencia: int|null, versao_conversa: int}
     */
    public function obterHistorico(
        Utilizador $utilizador,
        Conversa $conversa,
        ?int $antesDe = null,
        int $limite = self::LIMITE_PREDEFINIDO,
    ): array {
        return DB::transaction(function () use ($utilizador, $conversa, $antesDe, $limite): array {
            $atual = $this->acesso->bloquearConversaConsultavel($utilizador, $conversa, partilhado: true);
            $this->validarLimite($limite);

            abort_if(
                $antesDe !== null && ($antesDe < 1 || $antesDe > $atual->ultima_versao),
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );

            $consulta = Mensagem::query()
                ->where('conversa_id', $atual->id)
                ->where('versao', '<=', $atual->ultima_versao);

            if ($antesDe !== null) {
                $consulta->where('sequencia', '<', $antesDe);
            }

            $registos = $consulta
                ->orderByDesc('sequencia')
                ->limit($limite + 1)
                ->sharedLock()
                ->get()
                ->all();

            $temMais = count($registos) > $limite;
            $mensagens = array_values(array_reverse(array_slice($registos, 0, $limite)));
            $primeira = $mensagens[0] ?? null;

            return [
                'mensagens' => $mensagens,
                'tem_mais' => $temMais,
                'proxima_sequencia' => $temMais && $primeira !== null ? $primeira->sequencia : null,
                'versao_conversa' => $atual->ultima_versao,
            ];
        }, 3);
    }

    /**
     * Obtém as alterações posteriores ao cursor, em ordem crescente de versão.
     *
     * As versões substituídas por edições ou eliminações criam intervalos.
     * O cliente deve avançar até ao cursor devolvido, não contar mensagens.
     *
     * @return array{mensagens: list<Mensagem>, tem_mais: bool, proxima_versao: int, versao_conversa: int}
     */
    public function sincronizar(
        Utilizador $utilizador,
        Conversa $conversa,
        int $aposVersao,
        int $limite = self::LIMITE_PREDEFINIDO,
    ): array {
        return DB::transaction(function () use ($utilizador, $conversa, $aposVersao, $limite): array {
            $atual = $this->acesso->bloquearConversaConsultavel($utilizador, $conversa, partilhado: true);
            $this->validarLimite($limite);

            abort_if(
                $aposVersao < 0 || $aposVersao > $atual->ultima_versao,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );

            if ($aposVersao === $atual->ultima_versao) {
                return [
                    'mensagens' => [],
                    'tem_mais' => false,
                    'proxima_versao' => $aposVersao,
                    'versao_conversa' => $atual->ultima_versao,
                ];
            }

            $registos = Mensagem::query()
                ->where('conversa_id', $atual->id)
                ->where('versao', '>', $aposVersao)
                ->where('versao', '<=', $atual->ultima_versao)
                ->orderBy('versao')
                ->limit($limite + 1)
                ->sharedLock()
                ->get()
                ->all();

            $temMais = count($registos) > $limite;
            $mensagens = array_values(array_slice($registos, 0, $limite));
            $ultima = $mensagens[$limite - 1] ?? null;

            return [
                'mensagens' => $mensagens,
                'tem_mais' => $temMais,
                'proxima_versao' => $temMais && $ultima !== null ? $ultima->versao : $atual->ultima_versao,
                'versao_conversa' => $atual->ultima_versao,
            ];
        }, 3);
    }

    private function validarLimite(int $limite): void
    {
        abort_if($limite < 1 || $limite > self::LIMITE_MAXIMO, Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
