<?php

declare(strict_types=1);

namespace App\Enumeracoes\Chat;

/**
 * Identifica o estado de moderação de uma denúncia de mensagem.
 */
enum EstadoDenunciaMensagem: string
{
    case Pendente = 'pendente';
    case Aceite = 'aceite';
    case Rejeitada = 'rejeitada';

    public function designacao(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Aceite => 'Aceite',
            self::Rejeitada => 'Rejeitada',
        };
    }

    public function estaPendente(): bool
    {
        return $this === self::Pendente;
    }
}
