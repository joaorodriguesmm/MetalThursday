<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Mensagem;
use Illuminate\Database\Eloquent\Collection;

/**
 * Prepara apenas os dados públicos necessários à apresentação de mensagens.
 *
 * O conteúdo é texto, não HTML. A consulta dos autores é feita em conjunto,
 * sem devolver os seus modelos completos ou dados pessoais reservados.
 *
 * @since 2.0.0
 */
final class SerializadorMensagensChat
{
    /**
     * @param  list<Mensagem>  $mensagens
     * @return list<array<string, mixed>>
     */
    public function serializar(array $mensagens, Utilizador $utilizador): array
    {
        if ($mensagens === []) {
            return [];
        }

        (new Collection($mensagens))->load('autor:id,nome,fotografia');

        return array_map(static function (Mensagem $mensagem) use ($utilizador): array {
            $autor = $mensagem->autor;

            return [
                'id' => $mensagem->id,
                'conversa_id' => $mensagem->conversa_id,
                'utilizador_id' => $mensagem->utilizador_id,
                'autor' => $autor === null ? null : [
                    'id' => $autor->id,
                    'nome' => $autor->nome,
                    'url_fotografia' => $autor->url_fotografia,
                ],
                'propria' => $mensagem->utilizador_id === $utilizador->id,
                'conteudo' => $mensagem->conteudo,
                'mencoes' => $mensagem->temConteudoEliminado() ? [] : ($mensagem->mencoes ?? []),
                'mensagem_resposta_id' => $mensagem->mensagem_resposta_id,
                'sequencia' => $mensagem->sequencia,
                'versao' => $mensagem->versao,
                'criado_em' => $mensagem->created_at?->toIso8601String(),
                'editado_em' => $mensagem->editado_em?->toIso8601String(),
                'conteudo_eliminado_em' => $mensagem->conteudo_eliminado_em?->toIso8601String(),
            ];
        }, $mensagens);
    }
}
