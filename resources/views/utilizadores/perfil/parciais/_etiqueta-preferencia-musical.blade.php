<span
    class="d-inline-flex align-items-center gap-2 rounded border px-2 py-1"
    data-preferencia
>
    <span data-texto-preferencia>{{ $valorPreferencia }}</span>

    <input
        type="hidden"
        name="{{ $campoPreferencia }}[]"
        value="{{ $valorPreferencia }}"
        data-valor-preferencia
    >

    <button
        type="button"
        class="btn btn-sm btn-secondary py-0 px-1"
        aria-label="Remover {{ $valorPreferencia }}"
        data-remover-preferencia
    >
        <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
</span>
