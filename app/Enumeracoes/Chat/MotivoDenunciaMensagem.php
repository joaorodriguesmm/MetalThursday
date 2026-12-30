<?php

declare(strict_types=1);

namespace App\Enumeracoes\Chat;

/**
 * Identifica os motivos válidos para denunciar uma mensagem.
 */
enum MotivoDenunciaMensagem: string
{
    case Spam = 'spam';
    case Ofensivo = 'ofensivo';
    case Assedio = 'assedio';
    case Outro = 'outro';

    public function designacao(): string
    {
        return match ($this) {
            self::Spam => 'Spam',
            self::Ofensivo => 'Conteúdo ofensivo',
            self::Assedio => 'Assédio',
            self::Outro => 'Outro',
        };
    }

    public function exigeDetalhes(): bool
    {
        return $this === self::Outro;
    }
}
