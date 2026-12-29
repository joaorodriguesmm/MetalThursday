<?php

declare(strict_types=1);

namespace App\Servicos\Utilizadores;

use InvalidArgumentException;

/**
 * Representa uma fotografia que não pode ser aceite pela aplicação.
 */
final class FotografiaInvalida extends InvalidArgumentException {}
