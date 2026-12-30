<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use App\Models\Chat\Conversa;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Centraliza as decisões de acesso ao chat.
 *
 * As consultas de autorização não substituem a revalidação com bloqueio
 * na mesma transação das operações de escrita.
 *
 * @since 2.0.0
 */
final class ServicoAcessoChat
{
    public function podeAcederChat(Utilizador $utilizador): bool
    {
        $utilizadorAtual = $this->obterUtilizadorAtual($utilizador);

        return $utilizadorAtual !== null && $this->eMembroElegivel($utilizadorAtual);
    }

    /**
     * Revalida o membro para uma listagem exclusivamente de leitura.
     * Não bloqueia as conversas nem modifica o estado de participação.
     */
    public function bloquearMembroParaListagem(Utilizador $utilizador): Utilizador
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A listagem do chat exige uma transação ativa.');
        }

        abort_unless($utilizador->exists, Response::HTTP_FORBIDDEN);

        $atual = Utilizador::query()->whereKey($utilizador->id)->sharedLock()->first();

        abort_unless($atual !== null && $this->eMembroElegivel($atual), Response::HTTP_FORBIDDEN);

        return $atual;
    }

    /**
     * Calcula indicadores de apresentação para membros já consultados.
     * A decisão de autorização de escrita continua a exigir revalidação.
     *
     * @param  list<Utilizador>  $destinatarios
     * @return array<int, bool>
     */
    public function indicadoresEnvioPrivado(Utilizador $autor, array $destinatarios): array
    {
        if ($destinatarios === []) {
            return [];
        }

        $ids = array_map(static fn (Utilizador $destinatario): int => $destinatario->id, $destinatarios);

        $efetuados = BloqueioUtilizador::query()
            ->where('bloqueador_id', $autor->id)
            ->whereIn('bloqueado_id', $ids)
            ->get(['bloqueado_id']);

        $recebidos = BloqueioUtilizador::query()
            ->where('bloqueado_id', $autor->id)
            ->whereIn('bloqueador_id', $ids)
            ->get(['bloqueador_id']);

        $bloqueados = [];

        foreach ($efetuados as $bloqueio) {
            $bloqueados[$bloqueio->bloqueado_id] = true;
        }

        foreach ($recebidos as $bloqueio) {
            $bloqueados[$bloqueio->bloqueador_id] = true;
        }
        $indicadores = [];

        foreach ($destinatarios as $destinatario) {
            $indicadores[$destinatario->id] = $this->membrosPermitemMensagensPrivadas($autor, $destinatario)
                && ! isset($bloqueados[$destinatario->id]);
        }

        return $indicadores;
    }

    public function podeConsultarConversa(
        Utilizador $utilizador,
        Conversa $conversa,
    ): bool {
        return $this->obterContextoConversa($utilizador, $conversa) !== null;
    }

    public function podeEnviarMensagem(
        Utilizador $utilizador,
        Conversa $conversa,
    ): bool {
        $contexto = $this->obterContextoConversa($utilizador, $conversa);

        if ($contexto === null) {
            return false;
        }

        $autor = $contexto['utilizador'];
        $conversaAtual = $contexto['conversa'];

        if ($conversaAtual->eColetiva()) {
            return true;
        }

        $destinatarioId = $conversaAtual->utilizador_inferior_id === $autor->id
            ? $conversaAtual->utilizador_superior_id
            : $conversaAtual->utilizador_inferior_id;

        if ($destinatarioId === null) {
            return false;
        }

        $destinatario = Utilizador::query()->find($destinatarioId);

        return $destinatario !== null
            && $this->podemTrocarMensagensPrivadas($autor, $destinatario);
    }

    /**
     * Avalia a elegibilidade para iniciar uma nova conversa privada.
     *
     * Uma conversa já existente não é uma nova iniciativa: o seu acesso
     * e o envio de mensagens obedecem às respetivas regras.
     */
    public function podeIniciarConversaPrivada(
        Utilizador $utilizador,
        Utilizador $destinatario,
    ): bool {
        $autorAtual = $this->obterUtilizadorAtual($utilizador);
        $destinatarioAtual = $this->obterUtilizadorAtual($destinatario);

        return $autorAtual !== null
            && $destinatarioAtual !== null
            && ! $destinatarioAtual->eSuperAdministrador()
            && $this->podemTrocarMensagensPrivadas($autorAtual, $destinatarioAtual);
    }

    /**
     * Bloqueia os dois membros em ordem crescente antes de bloquear a conversa.
     * O autor tem de estar elegível, mesmo para consultar uma conversa já criada.
     *
     * @return array{autor: Utilizador, destinatario: Utilizador}
     */
    public function bloquearParPrivado(
        Utilizador $utilizador,
        Utilizador $destinatario,
    ): array {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('O bloqueio dos membros exige uma transação ativa.');
        }

        abort_unless($utilizador->exists, Response::HTTP_FORBIDDEN);
        abort_unless($destinatario->exists, Response::HTTP_NOT_FOUND);
        abort_if($utilizador->id === $destinatario->id, Response::HTTP_UNPROCESSABLE_ENTITY);

        $inferiorId = min($utilizador->id, $destinatario->id);
        $superiorId = max($utilizador->id, $destinatario->id);

        $inferior = Utilizador::query()->whereKey($inferiorId)->lockForUpdate()->first();
        $superior = Utilizador::query()->whereKey($superiorId)->lockForUpdate()->first();

        $autorAtual = $utilizador->id === $inferiorId ? $inferior : $superior;
        $destinatarioAtual = $utilizador->id === $inferiorId ? $superior : $inferior;

        abort_unless($autorAtual !== null && $this->eMembroElegivel($autorAtual), Response::HTTP_FORBIDDEN);
        abort_unless($destinatarioAtual !== null, Response::HTTP_NOT_FOUND);

        return [
            'autor' => $autorAtual,
            'destinatario' => $destinatarioAtual,
        ];
    }

    /**
     * Revalida a criação de uma conversa nova com leituras bloqueantes.
     * Pode ser chamada após bloquear o mesmo par na transação exterior.
     */
    public function garantirInicioConversaPrivadaComBloqueio(
        Utilizador $utilizador,
        Utilizador $destinatario,
    ): void {
        $par = $this->bloquearParPrivado($utilizador, $destinatario);

        abort_unless(
            ! $par['destinatario']->eSuperAdministrador()
                && $this->podemTrocarMensagensPrivadas($par['autor'], $par['destinatario'], true),
            Response::HTTP_FORBIDDEN,
        );
    }

    /**
     * Bloqueia o membro e a conversa, revalidando a consulta dentro da transação.
     * O estado individual de participação nunca concede autorização.
     * As operações exclusivamente de leitura podem usar bloqueios partilhados.
     */
    public function bloquearConversaConsultavel(
        Utilizador $utilizador,
        Conversa $conversa,
        bool $partilhado = false,
    ): Conversa {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('O bloqueio da conversa exige uma transação ativa.');
        }

        abort_unless($utilizador->exists && $conversa->exists, Response::HTTP_NOT_FOUND);

        $consultaUtilizador = Utilizador::query()->whereKey($utilizador->id);
        $utilizadorAtual = ($partilhado ? $consultaUtilizador->sharedLock() : $consultaUtilizador->lockForUpdate())->first();

        abort_unless(
            $utilizadorAtual !== null && $this->eMembroElegivel($utilizadorAtual),
            Response::HTTP_NOT_FOUND,
        );

        $consultaConversa = Conversa::query()->whereKey($conversa->id);
        $conversaAtual = ($partilhado ? $consultaConversa->sharedLock() : $consultaConversa->lockForUpdate())->first();

        abort_unless(
            $conversaAtual !== null && $this->conversaPermiteConsulta($utilizadorAtual, $conversaAtual),
            Response::HTTP_NOT_FOUND,
        );

        return $conversaAtual;
    }

    /**
     * Revalida o envio após bloquear os membros e a conversa.
     * Nas privadas, a ordem dos bloqueios é a mesma da criação.
     */
    public function bloquearConversaParaEnvio(
        Utilizador $utilizador,
        Conversa $conversa,
    ): Conversa {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('O envio exige uma transação ativa.');
        }

        abort_unless($utilizador->exists && $conversa->exists, Response::HTTP_NOT_FOUND);

        // A leitura inicial identifica os membros; não autoriza a escrita.
        $referencia = Conversa::query()->find($conversa->id);

        abort_unless(
            $referencia !== null && $this->conversaPermiteConsulta($utilizador, $referencia),
            Response::HTTP_NOT_FOUND,
        );

        if ($referencia->eColetiva()) {
            $atual = $this->bloquearConversaConsultavel($utilizador, $conversa);

            abort_unless($atual->eColetiva(), Response::HTTP_NOT_FOUND);

            return $atual;
        }

        $destinatarioId = $referencia->utilizador_inferior_id === $utilizador->id
            ? $referencia->utilizador_superior_id
            : $referencia->utilizador_inferior_id;

        abort_if($destinatarioId === null, Response::HTTP_NOT_FOUND);

        $destinatario = Utilizador::query()->find($destinatarioId);

        abort_unless($destinatario !== null, Response::HTTP_NOT_FOUND);

        $par = $this->bloquearParPrivado($utilizador, $destinatario);
        $atual = Conversa::query()->whereKey($referencia->id)->lockForUpdate()->first();

        abort_unless(
            $atual !== null
                && $atual->ePrivada()
                && $atual->chave === $referencia->chave
                && $atual->utilizador_inferior_id === $referencia->utilizador_inferior_id
                && $atual->utilizador_superior_id === $referencia->utilizador_superior_id
                && $this->conversaPermiteConsulta($par['autor'], $atual),
            Response::HTTP_NOT_FOUND,
        );

        abort_unless(
            $this->podemTrocarMensagensPrivadas($par['autor'], $par['destinatario'], true),
            Response::HTTP_FORBIDDEN,
        );

        return $atual;
    }

    /**
     * @return array{utilizador: Utilizador, conversa: Conversa}|null
     */
    private function obterContextoConversa(
        Utilizador $utilizador,
        Conversa $conversa,
    ): ?array {
        if (! $conversa->exists) {
            return null;
        }

        $utilizadorAtual = $this->obterUtilizadorAtual($utilizador);

        if ($utilizadorAtual === null || ! $this->eMembroElegivel($utilizadorAtual)) {
            return null;
        }

        $conversaAtual = Conversa::query()->find($conversa->id);

        if ($conversaAtual === null || ! $this->conversaPermiteConsulta($utilizadorAtual, $conversaAtual)) {
            return null;
        }

        return [
            'utilizador' => $utilizadorAtual,
            'conversa' => $conversaAtual,
        ];
    }

    private function conversaPermiteConsulta(
        Utilizador $utilizador,
        Conversa $conversa,
    ): bool {
        if ($conversa->eColetiva()) {
            return $conversa->chave === 'geral';
        }

        return $conversa->ePrivada()
            && in_array($utilizador->id, [
                $conversa->utilizador_inferior_id,
                $conversa->utilizador_superior_id,
            ], true);
    }

    private function obterUtilizadorAtual(Utilizador $utilizador): ?Utilizador
    {
        if (! $utilizador->exists) {
            return null;
        }

        return Utilizador::query()->find($utilizador->id);
    }

    private function eMembroElegivel(Utilizador $utilizador): bool
    {
        return $utilizador->temAcessoAtivo() && $utilizador->hasVerifiedEmail();
    }

    private function membrosPermitemMensagensPrivadas(Utilizador $primeiro, Utilizador $segundo): bool
    {
        return $primeiro->id !== $segundo->id
            && $this->eMembroElegivel($primeiro)
            && $this->eMembroElegivel($segundo)
            && $primeiro->permitir_mensagens_privadas
            && $segundo->permitir_mensagens_privadas;
    }

    private function podemTrocarMensagensPrivadas(
        Utilizador $primeiro,
        Utilizador $segundo,
        bool $bloquearConsulta = false,
    ): bool {
        if (! $this->membrosPermitemMensagensPrivadas($primeiro, $segundo)) {
            return false;
        }

        $identificadores = [$primeiro->id, $segundo->id];

        // Um bloqueio em qualquer sentido impede o envio.
        // A base de dados impede que um utilizador se bloqueie a si próprio.
        $consulta = BloqueioUtilizador::query()
            ->whereIn('bloqueador_id', $identificadores)
            ->whereIn('bloqueado_id', $identificadores);

        return $bloquearConsulta
            ? $consulta->lockForUpdate()->first() === null
            : ! $consulta->exists();
    }
}
