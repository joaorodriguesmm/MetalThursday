<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\BloqueioUtilizador;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pesquisa os membros disponíveis para iniciar conversas privadas.
 *
 * A pesquisa é indicativa: a criação continua sujeita à autorização
 * transacional do serviço de conversas.
 *
 * @since 2.0.0
 */
final class ServicoPesquisaMembrosChat
{
    public const LIMITE_PREDEFINIDO = 20;

    public const LIMITE_MAXIMO = 50;

    public const PAGINA_MAXIMA = 1000;

    public const COMPRIMENTO_MAXIMO_PESQUISA = 100;

    public function __construct(
        private readonly ServicoAcessoChat $acesso,
    ) {}

    /**
     * @return array{membros: list<array{id: int, nome: string, url_fotografia: string|null}>, proxima_pagina: int|null}
     */
    public function pesquisar(
        Utilizador $utilizador,
        string $pesquisa = '',
        int $pagina = 1,
        int $limite = self::LIMITE_PREDEFINIDO,
    ): array {
        return DB::transaction(function () use ($utilizador, $pesquisa, $pagina, $limite): array {
            $autor = $this->acesso->bloquearMembroParaListagem($utilizador);
            $termo = trim($pesquisa);

            abort_if(
                $pagina < 1 || $pagina > self::PAGINA_MAXIMA
                    || $limite < 1 || $limite > self::LIMITE_MAXIMO
                    || mb_strlen($termo) > self::COMPRIMENTO_MAXIMO_PESQUISA,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );

            if (! $autor->permitir_mensagens_privadas) {
                return ['membros' => [], 'proxima_pagina' => null];
            }

            // Filtra antes de paginar; exclui bloqueios em ambos os sentidos.
            $consulta = Utilizador::query()
                ->comAcessoAtivo()
                ->whereNotNull('email_verified_at')
                ->where('id', '<>', $autor->id)
                ->where('papel', '<>', PapelUtilizador::SuperAdministrador->value)
                ->where('permitir_mensagens_privadas', true)
                ->whereNotIn('id', BloqueioUtilizador::query()
                    ->select('bloqueado_id')
                    ->where('bloqueador_id', $autor->id))
                ->whereNotIn('id', BloqueioUtilizador::query()
                    ->select('bloqueador_id')
                    ->where('bloqueado_id', $autor->id));

            if ($termo !== '') {
                $literal = strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']);
                $consulta->whereRaw("nome LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
            }

            $registos = $consulta
                ->orderBy('nome')
                ->orderBy('id')
                ->offset(($pagina - 1) * $limite)
                ->limit($limite + 1)
                ->get(['id', 'nome', 'fotografia'])
                ->all();

            $temMais = count($registos) > $limite;

            $membros = [];

            foreach (array_slice($registos, 0, $limite) as $membro) {
                $membros[] = [
                    'id' => $membro->id,
                    'nome' => $membro->nome,
                    'url_fotografia' => $membro->url_fotografia,
                ];
            }

            return [
                'membros' => $membros,
                'proxima_pagina' => $temMais && $pagina < self::PAGINA_MAXIMA ? $pagina + 1 : null,
            ];
        }, 3);
    }
}
