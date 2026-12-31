<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;

/**
 * Apresenta a informação legal sem exigir autenticação.
 */
final class LayoutLegal extends LayoutBase
{
    public function render(): View
    {
        return view('layouts.legal');
    }
}
