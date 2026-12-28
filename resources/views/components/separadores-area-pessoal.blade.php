@php
    $separadores = [
        'ouvir-mais-tarde.indice' => 'Ouvir mais tarde',
        'musicas-favoritas.indice' => 'Músicas favoritas',
    ];
@endphp

<nav
    class="nav nav-pills flex-wrap gap-2 mb-4"
    aria-label="Secções da área pessoal"
>
    @foreach ($separadores as $rota => $nome)
        <a
            @class([
                'nav-link text-nowrap',
                'active' => request()->routeIs($rota),
            ])
            href="{{ route($rota) }}"
            @if (request()->routeIs($rota))
                aria-current="page"
            @endif
        >
            {{ $nome }}
        </a>
    @endforeach
</nav>
