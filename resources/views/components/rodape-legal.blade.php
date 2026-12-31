@props(['nomeAplicacao', 'anoAtual'])

<footer class="py-3 text-center text-muted small bg-dark">
    <div class="container">
        <nav aria-label="Informação legal">
            <ul class="list-unstyled d-flex flex-wrap justify-content-center gap-2 gap-md-3 mb-2">
                @foreach ([
                    'termos-e-condicoes' => 'Termos e condições',
                    'politica-de-privacidade' => 'Política de privacidade',
                    'politica-de-cookies' => 'Política de cookies',
                    'normas-da-comunidade' => 'Normas da comunidade',
                ] as $rota => $etiqueta)
                    <li>
                        <a
                            href="{{ route('legal.'.$rota) }}"
                            class="link-light link-offset-2"
                            @if (request()->routeIs('legal.'.$rota))
                                aria-current="page"
                            @endif
                        >{{ $etiqueta }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <p class="mb-0">
            &copy; {{ $anoAtual }} {{ $nomeAplicacao }}. Todos os direitos reservados.
        </p>
    </div>
</footer>
