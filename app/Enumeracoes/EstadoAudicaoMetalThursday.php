<?php

declare(strict_types=1);

namespace App\Enumeracoes;

/**
 * Representa os estados de audição de uma MetalThursday.
 *
 * @since 2.0.0
 */
enum EstadoAudicaoMetalThursday: string
{
    case Todas = 'todas';
    case PorOuvir = 'por_ouvir';
    case Parcial = 'parcial';
    case Ouvidas = 'ouvidas';

    public static function tentarCriar(mixed $valor): ?self
    {
        if (! is_string($valor)) {
            return null;
        }

        return self::tryFrom(
            mb_strtolower(trim($valor)),
        );
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::Todas => 'Todas',
            self::PorOuvir => 'Por ouvir',
            self::Parcial => 'Parcialmente ouvidas',
            self::Ouvidas => 'Ouvidas',
        };
    }

    /**
     * @return list<array{identificador: string, nome: string}>
     */
    public static function opcoes(): array
    {
        return array_map(
            static fn (self $estado): array => [
                'identificador' => $estado->value,
                'nome' => $estado->rotulo(),
            ],
            self::cases(),
        );
    }
}
