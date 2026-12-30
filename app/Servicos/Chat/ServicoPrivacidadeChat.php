<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gere preferências e bloqueios respeitando a ordem de bloqueio do envio.
 */
final class ServicoPrivacidadeChat
{
    public function __construct(private readonly ServicoAcessoChat $acesso) {}

    /** @return array{permitir_mensagens_privadas: bool, bloqueados: list<array{id: int, nome: string}>} */
    public function consultar(Utilizador $utilizador): array
    {
        return DB::transaction(function () use ($utilizador): array {
            $autor = $this->acesso->bloquearMembroParaListagem($utilizador);
            $bloqueios = BloqueioUtilizador::query()
                ->where('bloqueador_id', $autor->id)
                ->with('bloqueado:id,nome')
                ->orderBy('id')
                ->get();

            $bloqueados = [];

            foreach ($bloqueios as $bloqueio) {
                $membro = $bloqueio->bloqueado;
                if ($membro !== null) {
                    $bloqueados[] = ['id' => $membro->id, 'nome' => $membro->nome];
                }
            }

            return [
                'permitir_mensagens_privadas' => $autor->permitir_mensagens_privadas,
                'bloqueados' => $bloqueados,
            ];
        }, 3);
    }

    public function definirPreferencia(Utilizador $utilizador, bool $permitir): void
    {
        DB::transaction(function () use ($utilizador, $permitir): void {
            $autor = Utilizador::query()->whereKey($utilizador->id)->lockForUpdate()->first();
            abort_unless($autor !== null && $autor->temAcessoAtivo() && $autor->hasVerifiedEmail(), Response::HTTP_FORBIDDEN);

            $autor->permitir_mensagens_privadas = $permitir;
            $autor->save();
        }, 3);
    }

    public function definirBloqueio(Utilizador $utilizador, Utilizador $destinatario, bool $bloquear): void
    {
        DB::transaction(function () use ($utilizador, $destinatario, $bloquear): void {
            $par = $this->acesso->bloquearParPrivado($utilizador, $destinatario);

            $registo = BloqueioUtilizador::query()
                ->where('bloqueador_id', $par['autor']->id)
                ->where('bloqueado_id', $par['destinatario']->id)
                ->lockForUpdate()
                ->first();

            if ($bloquear && $registo === null) {
                $registo = new BloqueioUtilizador;
                $registo->bloqueador_id = $par['autor']->id;
                $registo->bloqueado_id = $par['destinatario']->id;
                $registo->save();
            } elseif (! $bloquear && $registo !== null) {
                $registo->delete();
            }
        }, 3);
    }
}
