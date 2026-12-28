{{--
    Permite configurar a visibilidade das informações pessoais
    perante os restantes membros.

    @since 2.0.0
--}}

@php
    $preferenciasPrivacidade = [
        [
            'campo' => 'partilhar_data_nascimento',
            'identificador' => 'partilhar-data-nascimento',
            'rotulo' => 'Partilhar data de nascimento',
            'descricao' => 'Permite que os outros membros vejam a tua data de nascimento.',
        ],
        [
            'campo' => 'partilhar_estatisticas_pessoais',
            'identificador' => 'partilhar-estatisticas-pessoais',
            'rotulo' => 'Partilhar estatísticas pessoais',
            'descricao' => 'Permite que os outros membros consultem as tuas estatísticas de participação.',
        ],
        [
            'campo' => 'partilhar_musicas_favoritas',
            'identificador' => 'partilhar-musicas-favoritas',
            'rotulo' => 'Partilhar músicas favoritas',
            'descricao' => 'Permite que os outros membros consultem a tua lista de músicas favoritas.',
        ],
    ];

    $errosPrivacidade = $errors->getBag('preferenciasPrivacidade');
@endphp

<section class="card shadow-sm mb-4" aria-labelledby="titulo-preferencias-privacidade">
    <div class="card-header">
        <h2 id="titulo-preferencias-privacidade" class="h5 mb-0">
            Preferências de privacidade
        </h2>

        <p class="card-subtitle text-muted small mt-1 mb-0">
            Escolhe as informações que pretendes partilhar com os outros membros.
        </p>
    </div>

    <div class="card-body">
        <form
            id="formulario-preferencias-privacidade"
            method="POST"
            action="{{ route('perfil.privacidade.atualizar') }}"
            autocomplete="off"
        >
            @csrf
            @method('PATCH')

            @error('utilizador_id', 'preferenciasPrivacidade')
                <div class="alert alert-danger" role="alert">
                    {{ $message }}
                </div>
            @enderror

            @foreach ($preferenciasPrivacidade as $preferencia)
                @php
                    $campo = $preferencia['campo'];
                    $identificador = $preferencia['identificador'];

                    $estado = $errosPrivacidade->any()
                        ? old($campo, $utilizador->{$campo})
                        : $utilizador->{$campo};
                @endphp

                <div @class(['mb-4' => ! $loop->last])>
                    <input type="hidden" name="{{ $campo }}" value="0">

                    <div class="form-check form-switch">
                        <input
                            type="checkbox"
                            role="switch"
                            @class([
                                'form-check-input',
                                'is-invalid' => $errosPrivacidade->has($campo),
                            ])
                            id="{{ $identificador }}"
                            name="{{ $campo }}"
                            value="1"
                            aria-describedby="{{ $identificador }}-descricao{{ $errosPrivacidade->has($campo) ? ' '.$identificador.'-erro' : '' }}"
                            @checked(in_array($estado, [true, 1, '1'], true))
                            @error($campo, 'preferenciasPrivacidade')
                                aria-invalid="true"
                            @enderror
                        >

                        <label
                            class="form-check-label"
                            for="{{ $identificador }}"
                        >
                            {{ $preferencia['rotulo'] }}
                        </label>

                        @error($campo, 'preferenciasPrivacidade')
                            <div
                                id="{{ $identificador }}-erro"
                                class="invalid-feedback d-block"
                                role="alert"
                            >
                                {{ $message }}
                            </div>
                        @enderror
                    </div>

                    <p
                        id="{{ $identificador }}-descricao"
                        class="small text-muted mt-2 mb-0"
                    >
                        {{ $preferencia['descricao'] }}
                    </p>
                </div>
            @endforeach

            <div class="d-flex justify-content-end mt-4">
                <button class="btn btn-primary" type="submit">
                    Guardar alterações
                </button>
            </div>
        </form>
    </div>
</section>
