<div
    class="grupo-campo-formulario mb-3"
    data-editor-preferencias
    data-maximo-preferencias="{{ $limitePreferencias }}"
    data-comprimento-maximo="{{ App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::COMPRIMENTO_MAXIMO_PREFERENCIA }}"
>
    <label for="{{ $campoPreferencia }}-preferidos" class="form-label">
        {{ $rotuloPreferencia }}
    </label>

    <input type="hidden" name="{{ $campoPreferencia }}" value="">

    <div
        class="d-flex flex-wrap gap-2 mb-2"
        data-lista-preferencias
    >
        @foreach ($valoresPreferencias as $valorPreferencia)
            @include(
                'utilizadores.perfil.parciais._etiqueta-preferencia-musical',
                [
                    'campoPreferencia' => $campoPreferencia,
                    'valorPreferencia' => $valorPreferencia,
                ]
            )
        @endforeach
    </div>

    <div class="input-group">
        <input
            id="{{ $campoPreferencia }}-preferidos"
            type="text"
            class="form-control {{ $erroPreferencia ? 'is-invalid' : '' }}"
            maxlength="{{ App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::COMPRIMENTO_MAXIMO_PREFERENCIA }}"
            autocomplete="off"
            aria-describedby="ajuda-{{ $campoPreferencia }} erro-{{ $campoPreferencia }} estado-{{ $campoPreferencia }}"
            data-entrada-preferencia
            @if ($erroPreferencia)
                aria-invalid="true"
            @endif
        >

        <button
            type="button"
            class="btn btn-secondary"
            data-adicionar-preferencia
            aria-label="Adicionar {{ $rotuloIndividual }}"
        >
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            Adicionar
        </button>
    </div>

    <div id="ajuda-{{ $campoPreferencia }}" class="form-text">
        Escreve um nome e carrega em Enter para o adicionar.
        Até {{ $limitePreferencias }} {{ $campoPreferencia === 'generos' ? 'géneros' : 'bandas' }}.
    </div>

    <div
        id="estado-{{ $campoPreferencia }}"
        class="form-text"
        role="status"
        data-estado-preferencias
    ></div>

    <div
        id="erro-{{ $campoPreferencia }}"
        class="invalid-feedback {{ $erroPreferencia ? 'd-block' : '' }}"
        data-erro-preferencia
    >{{ $erroPreferencia }}</div>

    <template data-modelo-preferencia>
        @include(
            'utilizadores.perfil.parciais._etiqueta-preferencia-musical',
            [
                'campoPreferencia' => $campoPreferencia,
                'valorPreferencia' => '',
            ]
        )
    </template>
</div>
