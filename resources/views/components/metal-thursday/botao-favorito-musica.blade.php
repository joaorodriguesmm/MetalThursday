{{--
    Apresenta o estado pessoal de favorito de uma música.
    O componente não consulta a base de dados. A ação é ativada pelo gestor JavaScript.

    @since 2.0.0
--}}

@props([
    'estado' => null,
    'identificadorSeccao',
    'identificadorMusica',
    'nomeMusica',
    'compacto' => false,
])

@if ($estado !== null)
    <button
        type="button"
        @class([
            'btn',
            'btn-sm',
            'btn-primary' => $estado,
            'btn-secondary' => ! $estado,
        ])
        data-botao-favorito-musica
        data-identificador-seccao="{{ $identificadorSeccao }}"
        data-identificador-musica="{{ $identificadorMusica }}"
        data-estado-favorito="{{ $estado ? 'true' : 'false' }}"
        data-endereco-favorito="{{ route(
            'musicas-favoritas.definir-estado',
            ['identificadorSeccao' => $identificadorSeccao],
        ) }}"
        aria-label="Favoritos: {{ $nomeMusica }}"
        aria-pressed="{{ $estado ? 'true' : 'false' }}"
        title="{{ $estado ? 'Remover dos favoritos' : 'Adicionar aos favoritos' }}"
        disabled
    >
        <i
            @class([
                'bi',
                'bi-star-fill' => $estado,
                'bi-star' => ! $estado,
            ])
            data-icone-favorito-musica
            aria-hidden="true"
        ></i>

        @unless ($compacto)
            <span data-texto-favorito-musica>
                {{ $estado ? 'Nos favoritos' : 'Adicionar aos favoritos' }}
            </span>
        @endunless
    </button>
@endif
