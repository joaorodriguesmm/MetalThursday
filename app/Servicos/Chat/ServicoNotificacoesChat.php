<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use Illuminate\Support\Str;

/**
 * Persiste alertas individuais sem copiar o conteúdo das mensagens.
 */
final class ServicoNotificacoesChat
{
    private const TIPO = 'chat.mensagem';

    /**
     * Executado na transação de envio, apenas para mensagens novas.
     *
     * @param  list<array{utilizador_id: int, inicio: int, comprimento: int}>  $mencoes
     */
    public function notificar(
        Utilizador $autor,
        Conversa $conversa,
        Mensagem $mensagem,
        array $mencoes,
    ): void {
        $privada = $conversa->ePrivada();
        $destinatarios = $privada
            ? [$conversa->utilizador_inferior_id, $conversa->utilizador_superior_id]
            : array_values(array_unique(array_column($mencoes, 'utilizador_id')));

        if ($destinatarios === []) {
            return;
        }

        $membros = Utilizador::query()
            ->comAcessoAtivo()
            ->whereNotNull('email_verified_at')
            ->whereIn('id', $destinatarios)
            ->where('id', '<>', $autor->id)
            ->whereNotIn('id', ParticipanteConversa::query()
                ->select('utilizador_id')
                ->where('conversa_id', $conversa->id)
                ->where('silenciada', true))
            ->get();

        foreach ($membros as $membro) {
            $membro->notificacoes()->create([
                'id' => (string) Str::uuid(),
                'type' => self::TIPO,
                'data' => [
                    'icone' => 'bi-chat-dots',
                    'cor' => 'text-primary',
                    'titulo' => $privada ? 'Nova mensagem privada' : 'Menção no chat',
                    'mensagem' => $privada
                        ? 'Recebeste uma mensagem privada de '.$autor->nome.'.'
                        : $autor->nome.' mencionou-te na conversa Geral.',
                    'ligacao' => route('chat.indice', ['conversa' => $conversa->id], false),
                    'conversa_id' => $conversa->id,
                    'sequencia' => $mensagem->sequencia,
                ],
                'read_at' => null,
            ]);
        }
    }

    /**
     * Marca exclusivamente os alertas correspondentes às mensagens já lidas.
     */
    public function marcarLidas(Utilizador $utilizador, ParticipanteConversa $estado): void
    {
        $utilizador->notificacoesPorLer()
            ->where('type', self::TIPO)
            ->where('data->conversa_id', $estado->conversa_id)
            ->whereRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.sequencia')) AS UNSIGNED) <= ?", [
                $estado->ultima_sequencia_lida,
            ])
            ->update(['read_at' => now()]);
    }
}
