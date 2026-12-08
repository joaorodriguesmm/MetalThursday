{{--
    Permite configurar a remoção automática dos conteúdos guardados.

    @since 2.0.0
--}}

<section class="card shadow-sm mb-4" aria-labelledby="titulo-preferencias-audicao">
    <div class="card-header">
        <h2 id="titulo-preferencias-audicao" class="h5 mb-0">
            Preferências de audição
        </h2>

        <p class="card-subtitle text-muted small mt-1 mb-0">
            Personaliza o comportamento da tua lista de conteúdos guardados.
        </p>
    </div>

    <div class="card-body">
        <form
            id="formulario-preferencias-audicao"
            method="POST"
            action="{{ route('perfil.audicao.atualizar') }}"
        >
            @csrf
            @method('PATCH')

            @error('utilizador_id', 'preferenciasAudicao')
                <div class="alert alert-danger" role="alert">
                    {{ $message }}
                </div>
            @enderror

            @php
                $preferenciaRemocao = old(
                    'remover_guardados_ao_ouvir',
                    $utilizador->remover_guardados_ao_ouvir,
                );
            @endphp

            <input
                type="hidden"
                name="remover_guardados_ao_ouvir"
                value="0"
            >

            <div class="form-check form-switch">
                <input
                    type="checkbox"
                    role="switch"
                    class="form-check-input @error('remover_guardados_ao_ouvir', 'preferenciasAudicao') is-invalid @enderror"
                    id="remover-guardados-ao-ouvir"
                    name="remover_guardados_ao_ouvir"
                    value="1"
                    aria-describedby="descricao-remocao-guardados @error('remover_guardados_ao_ouvir', 'preferenciasAudicao') erro-remocao-guardados @enderror"
                    @checked(in_array($preferenciaRemocao, [true, 1, '1'], true))
                    @error('remover_guardados_ao_ouvir', 'preferenciasAudicao') aria-invalid="true" @enderror
                >

                <label
                    class="form-check-label"
                    for="remover-guardados-ao-ouvir"
                >
                    Remover automaticamente dos guardados os conteúdos marcados como ouvidos
                </label>

                @error('remover_guardados_ao_ouvir', 'preferenciasAudicao')
                    <div
                        id="erro-remocao-guardados"
                        class="invalid-feedback d-block"
                        role="alert"
                    >
                        {{ $message }}
                    </div>
                @enderror
            </div>

            <p id="descricao-remocao-guardados" class="small text-muted mt-3 mb-0">
                Os conteúdos que voltares a guardar depois de os ouvires
                permanecerão na tua lista. Alterar esta preferência não remove
                conteúdos anteriormente guardados.
            </p>

            <div class="d-flex justify-content-end mt-4">
                <button class="btn btn-primary" type="submit">
                    Guardar preferências
                </button>
            </div>
        </form>
    </div>
</section>
