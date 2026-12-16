{{--
    Apresenta o formulário de criação ou preparação de uma MetalThursday.

    O formulário permite criar dinamicamente secções, edições, artistas
    e géneros sem abandonar a página.

    Quando a página é aberta através de uma reserva explícita, a data e o
    autor são determinados pela própria reserva e não podem ser alterados.

    As secções anteriores e a configuração necessária ao JavaScript são
    preparadas pelo
    App\Http\Controllers\MetalThursday\ControladorMetalThursday.

    @since 1.0.0
--}}

@php
    $tituloFormulario =
        $modoPreparacaoReserva
            ? 'Preparar MetalThursday'
            : 'Criar MetalThursday';
@endphp

<x-layout-aplicacao>
    <x-slot name="titulo">
        {{ $tituloFormulario }}
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            {{ $tituloFormulario }}
        </h1>
    </x-slot>

    <x-estado-sessao class="mb-4" />

    <div class="card shadow-sm">
        <div class="card-body p-4">
            <form
                id="formulario-criar-metal-thursday"
                method="POST"
                action="{{
                    $modoPreparacaoReserva
                        ? route(
                            'metal-thursday.reservas.guardar',
                            $reservaPendente,
                        )
                        : route(
                            'metal-thursday.guardar',
                        )
                }}"
                data-endereco-historico-artista="{{
                    route(
                        'artistas.aparicoes-metal-thursday',
                        [
                            'identificadorArtista' =>
                                '__IDENTIFICADOR_ARTISTA__',
                        ],
                    )
                }}"
                autocomplete="off"
                novalidate
            >
                @csrf

                @include(
                    'metal-thursday.parciais._campos-principais-formulario'
                )

                <hr class="my-4">

                <section aria-labelledby="titulo-seccoes-metal-thursday">
                    <h2
                        id="titulo-seccoes-metal-thursday"
                        class="h5"
                    >
                        Secções da MetalThursday
                    </h2>

                    <p class="text-muted">
                        Adiciona as secções que constituem esta
                        MetalThursday.
                    </p>

                    <div
                        id="contentor-seccoes"
                        aria-describedby="erro-seccoes"
                    >
                        @foreach (
                            $seccoesFormulario
                            as $indice => $seccao
                        )
                            <x-metal-thursday.item-seccao-formulario
                                :indice="$indice"
                                :seccao="$seccao"
                                :tipos-seccao="$tiposSeccao"
                                :artistas="$artistas"
                            />
                        @endforeach
                    </div>

                    <div
                        id="erro-seccoes"
                        @class([
                            'invalid-feedback',
                            'd-block' =>
                                $errors->has('seccoes')
                                || $errors->has('seccoes.*'),
                        ])
                        aria-live="assertive"
                    >
                        {{
                            $errors->first('seccoes')
                            ?: $errors->first('seccoes.*')
                        }}
                    </div>

                    <button
                        id="botao-adicionar-seccao"
                        class="btn btn-secondary mt-2"
                        type="button"
                        aria-controls="contentor-seccoes"
                    >
                        <i
                            class="bi bi-plus-lg"
                            aria-hidden="true"
                        ></i>

                        Adicionar secção
                    </button>

                    <p
                        class="visually-hidden"
                        data-estado-seccoes
                        aria-live="polite"
                        aria-atomic="true"
                    ></p>
                </section>

                @include('metal-thursday.parciais._resumo-validacao-formulario')

                <p
                    class="small text-muted mt-3 mb-0"
                    data-estado-alteracoes-metal-thursday
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                >Sem alterações por guardar</p>

                <div
                    class="d-flex justify-content-end gap-2 mt-4"
                >
                    <a
                        class="btn btn-secondary btn-lg"
                        href="{{ route('inicio') }}"
                    >
                        Cancelar
                    </a>

                    @if ($modoPreparacaoReserva)
                        <button
                            class="btn btn-primary btn-lg"
                            type="submit"
                        >
                            {{
                                $reservaPendente->data->toDateString()
                                    <= now()->toDateString()
                                    ? 'Publicar MetalThursday'
                                    : 'Marcar como preparada'
                            }}
                        </button>

                        <button
                            class="btn btn-secondary btn-lg"
                            type="submit"
                            formaction="{{
                                route(
                                    'metal-thursday.reservas.rascunho.guardar',
                                    $reservaPendente,
                                )
                            }}"
                            formnovalidate
                        >
                            Guardar rascunho
                        </button>
                    @else
                        <button
                            class="btn btn-primary btn-lg"
                            type="submit"
                        >
                            {{ $tituloFormulario }}
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <template id="modelo-item-seccao">
        <x-metal-thursday.item-seccao-formulario
            indice="__INDICE_SECCAO__"
            :tipos-seccao="$tiposSeccao"
            :artistas="$artistas"
        />
    </template>

    @include(
        'metal-thursday.parciais._modal-criar-edicao'
    )

    <x-metal-thursday.modal-criar-artista
        :origens-geograficas="$origensGeograficas"
        :generos="$generos"
    />

    @include(
        'musica.generos._modal-criar'
    )

    @push('scripts-pagina')
        <script
            nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"
            id="configuracao-formulario-metal-thursday"
            type="application/json"
        >
            {!! Js::encode($configuracaoFormularioMetalThursday) !!}
        </script>

        @vite(
            'resources/js/paginas/criarMetalThursday.js'
        )
    @endpush
</x-layout-aplicacao>
