<?php

declare(strict_types=1);

namespace App\Enumeracoes\Chat;

/**
 * Identifica o tipo de conversa.
 */
enum TipoConversa: string
{
    case Coletiva = 'coletiva';
    case Privada = 'privada';

    public function designacao(): string
    {
        return match ($this) {
            self::Coletiva => 'Coletiva',
            self::Privada => 'Privada',
        };
    }
}
