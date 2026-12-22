{{--
    Apresenta uma aparição de um artista numa MetalThursday.

    Todos os valores são preparados pela classe
    App\View\Components\Musica\Artistas\CartaoAparicaoMetalThursday.

    @since 2.0.0
--}}

<article
    id="aparicao-artista-{{ $dados['identificador'] }}"
    {{
        $attributes
            ->except([
                'id',
            ])
            ->class([
                'card',
                'shadow-sm',
                'mb-3',
            ])
    }}
>
    <div class="card-body">
        <h3 class="h5 card-title text-white">
            {{ $dados['titulo'] }}

            @if ($dados['ano'] !== null)
                ({{ $dados['ano'] }})
            @endif
        </h3>

        <p class="card-subtitle mb-2 text-muted">
            {{ $dados['nomeTipoSeccao'] }}

            na

            @if ($dados['enderecoMetalThursday'] !== null)
                <a href="{{ $dados['enderecoMetalThursday'] }}">
                    MetalThursday de {{ $dados['nomeAutor'] }}
                </a>
            @else
                <span>
                    MetalThursday de {{ $dados['nomeAutor'] }}
                    (eliminada)
                </span>
            @endif

            <time datetime="{{ $dados['dataIso'] }}">
                ({{ $dados['dataApresentacao'] }})
            </time>
        </p>

        @if ($dados['descricao'] !== null)
            <p class="card-text small fst-italic texto-justificado">
                “{!! $dados['descricao']->toHtml() !!}”
            </p>
        @endif

        @if ($dados['ligacoes'] !== [])
            <div
                class="d-flex flex-wrap gap-2"
                aria-label="Ligações de {{ $dados['titulo'] }}"
            >
                @foreach (collect($dados['ligacoes'])->sortBy('etiqueta', SORT_NATURAL | SORT_FLAG_CASE) as $ligacao)
                    <a
                        class="btn btn-sm btn-secondary"
                        href="{{ $ligacao['url'] }}"
                        target="_blank"
                        rel="noopener noreferrer external"
                        aria-label="Abrir {{ $ligacao['etiqueta'] }} de {{ $dados['titulo'] }} num novo separador"
                    >
                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>
                        {{ $ligacao['etiqueta'] }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</article>
