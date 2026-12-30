<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Obtém a conversa Geral e gere a identidade das conversas privadas.
 *
 * As escritas relativas a privacidade e bloqueios devem respeitar a mesma
 * ordem de bloqueio dos membros: identificador inferior, superior, conversa.
 *
 * @since 2.0.0
 */
final class ServicoConversas
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
        private readonly ServicoParticipantesConversas $participantes,
    ) {}

    public function obterGeral(Utilizador $utilizador): Conversa
    {
        abort_unless($this->acesso->podeAcederChat($utilizador), Response::HTTP_FORBIDDEN);

        return Conversa::query()
            ->where('chave', 'geral')
            ->where('tipo', TipoConversa::Coletiva)
            ->firstOrFail();
    }

    /**
     * Assegura uma única conversa por par de membros.
     *
     * Uma conversa existente é devolvida para consulta do histórico, mesmo
     * quando a criação de novas conversas ou o envio deixou de ser permitido.
     * A nova conversa e os seus dois estados são criados atomicamente.
     * A reutilização não reinicializa leitura, arquivo ou atividade.
     */
    public function obterOuCriarPrivada(
        Utilizador $utilizador,
        Utilizador $destinatario,
    ): Conversa {
        return DB::transaction(function () use ($utilizador, $destinatario): Conversa {
            $par = $this->acesso->bloquearParPrivado($utilizador, $destinatario);

            $autor = $par['autor'];
            $destinatarioAtual = $par['destinatario'];
            $inferiorId = min($autor->id, $destinatarioAtual->id);
            $superiorId = max($autor->id, $destinatarioAtual->id);
            $chave = "privada:{$inferiorId}:{$superiorId}";

            $conversa = Conversa::query()
                ->where('chave', $chave)
                ->lockForUpdate()
                ->first();

            if ($conversa !== null) {
                return $conversa;
            }

            $this->acesso->garantirInicioConversaPrivadaComBloqueio($autor, $destinatarioAtual);

            $conversa = new Conversa;
            $conversa->tipo = TipoConversa::Privada;
            $conversa->chave = $chave;
            $conversa->utilizador_inferior_id = $inferiorId;
            $conversa->utilizador_superior_id = $superiorId;
            $conversa->save();

            // Ambos os estados fazem parte da transação de criação.
            $this->participantes->obterOuCriar($autor, $conversa);
            $this->participantes->obterOuCriar($destinatarioAtual, $conversa);

            return $conversa;
        }, 3);
    }
}
