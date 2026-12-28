@props([
    'alvo',
    'descricao',
])

<button
    type="button"
    class="btn btn-secondary botao-alternar-palavra-passe"
    data-alvo-palavra-passe="{{ $alvo }}"
    data-descricao-palavra-passe="{{ $descricao }}"
    aria-label="Mostrar {{ $descricao }}"
    aria-controls="{{ $alvo }}"
>
    <i
        class="bi bi-eye-fill"
        data-icone-palavra-passe
        aria-hidden="true"
    ></i>
</button>
