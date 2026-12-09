{{--
    Apresenta a ação pessoal de guardar um conteúdo para ouvir mais tarde.

    O estado e a identidade canónica são preparados pelo servidor.
    O componente não consulta a base de dados.

    A interação é ativada pelo respetivo gestor JavaScript.

    @since 2.0.0
--}}

@props([
    'estado' => null,
    'tipoOrigem',
    'identificadorOrigem',
    'nomeConteudo',
    'compacto' => false,
])

@if ($estado !== null)
    @php
        $guardado = $estado['guardado_para_ouvir_mais_tarde'];
    @endphp

    <button
        type="button"
        @class([
            'btn',
            'btn-sm',
            'btn-primary' => $guardado,
            'btn-secondary' => ! $guardado,
        ])
        data-botao-ouvir-mais-tarde
        data-tipo-origem="{{ $tipoOrigem }}"
        data-identificador-origem="{{ $identificadorOrigem }}"
        data-tipo-conteudo="{{ $estado['tipo_conteudo'] }}"
        data-identificador-conteudo="{{ $estado['identificador_conteudo'] }}"
        data-estado-ouvir-mais-tarde="{{ $guardado ? 'true' : 'false' }}"
        data-endereco-ouvir-mais-tarde="{{ route(
            'ouvir-mais-tarde.definir-estado',
            [
                'tipoOrigem' => $tipoOrigem,
                'identificadorOrigem' => $identificadorOrigem,
            ],
        ) }}"
        aria-label="Ouvir mais tarde: {{ $nomeConteudo }}"
        aria-pressed="{{ $guardado ? 'true' : 'false' }}"
        title="{{ $guardado ? 'Remover dos guardados' : 'Ouvir mais tarde' }}"
        disabled
    >
        <i
            @class([
                'bi',
                'bi-bookmark-fill' => $guardado,
                'bi-bookmark' => ! $guardado,
            ])
            data-icone-ouvir-mais-tarde
            aria-hidden="true"
        ></i>

        @unless ($compacto)
            <span data-texto-ouvir-mais-tarde>
                {{ $guardado ? 'Guardado' : 'Ouvir mais tarde' }}
            </span>
        @endunless
    </button>
@endif
