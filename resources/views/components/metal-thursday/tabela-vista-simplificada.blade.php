{{--
    Apresenta as secções de MetalThursday numa tabela simplificada.

    Os valores das relações, contagens, médias e descrições dos tooltips são
    preparados pela classe
    App\View\Components\MetalThursday\TabelaVistaSimplificada.

    @since 1.0.0
--}}



<div
    {{
        $attributes->class([
            'card',
            'shadow-sm',
            'bg-dark',
        ])
    }}
>
    <div class="table-responsive">
        <table
            class="table table-sm table-dark table-striped table-hover mb-0 align-middle tabela-vista-simplificada"
        >
            <caption class="visually-hidden">
                Secções de MetalThursday apresentadas na vista simplificada
            </caption>

            <thead class="align-middle">
                <tr>
                    <th scope="col">
                        Data
                    </th>

                    <th scope="col">
                        Autor
                    </th>

                    <th scope="col">
                        Artista
                    </th>

                    <th scope="col">
                        Título
                    </th>

                    <th scope="col">
                        Ano
                    </th>

                    <th scope="col">
                        Géneros
                    </th>

                    <th
                        class="text-center"
                        scope="col"
                    >
                        Ligações
                    </th>

                    <th
                        class="text-center"
                        scope="col"
                    >
                        Avaliação
                    </th>

                    <th
                        class="text-center"
                        scope="col"
                    >
                        Ouvido
                    </th>

                    <th
                        class="text-center text-nowrap"
                        scope="col"
                        data-bs-toggle="tooltip"
                        data-bs-title="Ouvir mais tarde"
                    >
                        <i
                            class="bi bi-bookmark-fill"
                            aria-hidden="true"
                        ></i>

                        <span class="visually-hidden">
                            Ouvir mais tarde
                        </span>
                    </th>
                </tr>
            </thead>

            <tbody>
                @forelse ($linhas as $linha)
                    <tr id="seccao-simplificada-{{ $linha['identificador'] }}">
                        <td class="text-nowrap">
                            @if ($linha['dataIso'] !== null)
                                <time datetime="{{ $linha['dataIso'] }}">
                                    {{ $linha['dataApresentacao'] }}
                                </time>
                            @else
                                <span class="text-white-50">
                                    {{ $linha['dataApresentacao'] }}
                                </span>
                            @endif
                        </td>

                        <td>
                            <x-ligacao-perfil-membro
                                :nome="$linha['nomeAutor']"
                                :endereco="$linha['enderecoPerfilAutor']"
                            />
                        </td>

                        <td>
                            @include('components.metal-thursday._nomes-artistas', ['artistas' => $linha['artistas']])
                        </td>

                        <th scope="row">
                            {{ $linha['titulo'] }}

                            @if ($linha['nomeTipoSeccao'] !== null)
                                <span class="d-block small fw-normal text-white-50">
                                    {{ $linha['nomeTipoSeccao'] }}
                                </span>
                            @endif
                        </th>

                        <td>
                            {{ $linha['ano'] }}
                        </td>

                        <td>
                            {{ $linha['nomesGeneros'] }}
                        </td>

                        <td class="text-center">
                            @if ($linha['ligacoes'] !== [])
                                <div
                                    class="d-flex flex-wrap justify-content-center gap-1"
                                    aria-label="Ligações de {{ $linha['titulo'] }}"
                                >
                                    @foreach ($linha['ligacoes'] as $ligacao)
                                        <a
                                            class="btn btn-sm btn-secondary px-1 lh-sm"
                                            href="{{ $ligacao['url'] }}"
                                            target="_blank"
                                            rel="noopener noreferrer external"
                                            aria-label="Abrir {{ $ligacao['etiqueta'] }} de {{ $linha['titulo'] }} num novo separador"
                                        >
                                            {{ $ligacao['etiqueta'] }}
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <span aria-label="Sem ligações">
                                    —
                                </span>
                            @endif
                        </td>

                        <td class="text-center">
                            <button
                                class="apresentacao-avaliacoes border-0 bg-transparent text-white text-nowrap p-0"
                                type="button"
                                data-bs-toggle="tooltip"
                                data-bs-html="true"
                                data-bs-title="{!!
                                    $linha['avaliacao']['descricao']->toHtml()
                                !!}"
                                aria-label="Consultar detalhes das avaliações. {{
                                    $linha['avaliacao']['descricaoAcessivel']
                                }}."
                            >
                                <i
                                    class="bi bi-star-fill text-warning"
                                    aria-hidden="true"
                                ></i>

                                <strong class="media-avaliacoes">
                                    {{ $linha['avaliacao']['media'] }}
                                </strong>

                                <span class="text-white-50">
                                    ({{ $linha['avaliacao']['quantidade'] }})
                                </span>
                            </button>
                        </td>

                        <td class="text-center">
                            <button
                                class="apresentacao-audicoes border-0 bg-transparent text-white text-nowrap p-0"
                                type="button"
                                data-bs-toggle="tooltip"
                                data-bs-html="true"
                                data-bs-title="{!!
                                    $linha['audicoes']['descricao']->toHtml()
                                !!}"
                                aria-label="Consultar detalhes das audições. {{
                                    $linha['audicoes']['descricaoAcessivel']
                                }}."
                            >
                                <i
                                    class="bi bi-headphones"
                                    aria-hidden="true"
                                ></i>

                                <span class="quantidade-audicoes">
                                    {{ $linha['audicoes']['quantidade'] }}
                                </span>
                            </button>
                        </td>

                        <td class="text-center">
                            @php
                                $estadoGuardado = $estadosOuvirMaisTarde['seccao-metal-thursday'][$linha['identificador']] ?? null;
                            @endphp

                            @if ($estadoGuardado !== null)
                                <x-metal-thursday.botao-ouvir-mais-tarde
                                    :estado="$estadoGuardado"
                                    tipo-origem="seccao-metal-thursday"
                                    :identificador-origem="$linha['identificador']"
                                    :nome-conteudo="$linha['titulo']"
                                    :compacto="true"
                                />
                            @else
                                <span aria-label="Indisponível">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td
                            class="text-center py-4"
                            colspan="10"
                        >
                            Nenhum resultado encontrado.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($seccoesSimplificadas->hasPages())
    <nav
        class="mt-4"
        aria-label="Paginação das secções"
    >
        {{
            $seccoesSimplificadas->links(
                'vendor.pagination.bootstrap-5',
                ['mostrarResumo' => false],
            )
        }}
    </nav>
@endif
