{{--
    Controlo de ajuda contextual comum aos formulários.
--}}

@props([
    'campo' => null,
    'texto',
    'rotulo' => null,
    'posicao' => null,
])

<button
    class="btn border-0 bg-transparent text-muted p-0 align-baseline"
    type="button"
    data-bs-toggle="tooltip"
    data-bs-title="{{ $texto }}"
    @if ($posicao !== null)
        data-bs-placement="{{ $posicao }}"
    @endif
    aria-label="{{ $rotulo ?? 'Ajuda sobre ' . $campo }}"
>
    <i class="bi bi-info-circle" aria-hidden="true"></i>
</button>
