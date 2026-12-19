<?php

declare(strict_types=1);

namespace App\Enumeracoes\Interacoes;

/**
 * Define as reações disponíveis nas interações dos utilizadores.
 */
enum TipoReacao: string
{
    case Gosto = 'gosto';
    case Adoro = 'adoro';
    case Metal = 'metal';
    case Excelente = 'excelente';
    case Divertido = 'divertido';
    case Surpresa = 'surpresa';
    case NaoGosto = 'nao_gosto';

    public function emoji(): string
    {
        return match ($this) {
            self::Gosto => '👍',
            self::Adoro => '❤️',
            self::Metal => '🤘',
            self::Excelente => '🔥',
            self::Divertido => '😂',
            self::Surpresa => '😮',
            self::NaoGosto => '👎',
        };
    }

    public function designacao(): string
    {
        return match ($this) {
            self::Gosto => 'Gosto',
            self::Adoro => 'Adoro',
            self::Metal => 'Metal',
            self::Excelente => 'Excelente',
            self::Divertido => 'Divertido',
            self::Surpresa => 'Surpresa',
            self::NaoGosto => 'Não gosto',
        };
    }

    public function ePositiva(): bool
    {
        return $this !== self::NaoGosto;
    }
}
