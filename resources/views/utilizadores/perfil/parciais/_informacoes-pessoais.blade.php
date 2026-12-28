{{--
    Permite editar as informações comunitárias do próprio membro.

    Os dados da conta e as preferências privadas são geridos
    separadamente.

    @since 2.0.0
--}}

@php
    $errosPerfilMembro = $errors->getBag('perfilMembro');

    $valorFormulario = static fn ($campo, $predefinido) =>
        $errosPerfilMembro->any()
            ? old($campo, $predefinido)
            : $predefinido;

    $normalizarTexto = static fn ($valor) =>
        is_string($valor) ? $valor : '';

    $normalizarPreferencias = static fn ($valores) =>
        is_array($valores)
            ? array_values(array_filter(
                $valores,
                static fn ($valor) => is_string($valor) && $valor !== '',
            ))
            : [];

    $biografia = $normalizarTexto(
        $valorFormulario('biografia', $utilizador->biografia),
    );

    $localidade = $normalizarTexto(
        $valorFormulario('localidade', $utilizador->localidade),
    );

    $dataNascimento = $normalizarTexto(
        $valorFormulario(
            'data_nascimento',
            $utilizador->data_nascimento?->format('Y-m-d'),
        ),
    );

    $generosPreferidos = $normalizarPreferencias(
        $valorFormulario('generos', $dadosPerfilMembro['generos']),
    );

    $bandasPreferidas = $normalizarPreferencias(
        $valorFormulario('bandas', $dadosPerfilMembro['bandas']),
    );

    $ligacoesRecebidas = $valorFormulario(
        'ligacoes',
        $dadosPerfilMembro['ligacoes'],
    );

    $ligacoesFormulario = [];

    if (is_array($ligacoesRecebidas)) {
        foreach ($ligacoesRecebidas as $dadosLigacao) {
            if (! is_array($dadosLigacao)) {
                continue;
            }

            $ligacoesFormulario[] = [
                'titulo' => $normalizarTexto($dadosLigacao['titulo'] ?? null),
                'url' => $normalizarTexto($dadosLigacao['url'] ?? null),
            ];
        }
    }

    $erroGeneros =
        $errosPerfilMembro->first('generos')
        ?: $errosPerfilMembro->first('generos.*');

    $erroBandas =
        $errosPerfilMembro->first('bandas')
        ?: $errosPerfilMembro->first('bandas.*');
@endphp

<section class="card shadow-sm mb-4" aria-labelledby="titulo-informacoes-pessoais">
    <div class="card-header">
        <h2 id="titulo-informacoes-pessoais" class="h5 mb-0">
            Informações pessoais
        </h2>

        <p class="card-subtitle text-muted small mt-1 mb-0">
            Personaliza a forma como te apresentas à comunidade.
            Todos os campos são facultativos.
        </p>
    </div>

    <div class="card-body">
        <form
            id="formulario-perfil-membro"
            method="POST"
            action="{{ route('perfil.membro.atualizar') }}"
            data-formulario-perfil-membro
            autocomplete="off"
            data-maximo-ligacoes="{{ App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::MAXIMO_LIGACOES }}"
        >
            @csrf
            @method('PATCH')

            @if ($errosPerfilMembro->any())
                <div class="alert alert-danger" role="alert">
                    <p class="fw-semibold mb-2">
                        Verifica as informações introduzidas.
                    </p>

                    <ul class="mb-0">
                        @foreach ($errosPerfilMembro->all() as $erro)
                            <li>{{ $erro }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grupo-campo-formulario mb-3">
                <label for="biografia-membro" class="form-label">
                    Biografia
                </label>

                <textarea
                    id="biografia-membro"
                    class="form-control @error('biografia', 'perfilMembro') is-invalid @enderror"
                    name="biografia"
                    rows="2"
                    maxlength="{{ App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::COMPRIMENTO_MAXIMO_BIOGRAFIA }}"
                    aria-describedby="ajuda-biografia-membro"
                    data-altura-automatica
                    @error('biografia', 'perfilMembro')
                        aria-invalid="true"
                    @enderror
                >{{ $biografia }}</textarea>

                <div id="ajuda-biografia-membro" class="form-text">
                    Máximo de 2 000 caracteres.
                </div>

                @error('biografia', 'perfilMembro')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label for="localidade-membro" class="form-label">
                        Localidade
                    </label>

                    <input
                        id="localidade-membro"
                        class="form-control @error('localidade', 'perfilMembro') is-invalid @enderror"
                        type="text"
                        name="localidade"
                        value="{{ $localidade }}"
                        maxlength="{{ App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::COMPRIMENTO_MAXIMO_LOCALIDADE }}"
                        autocomplete="off"
                        @error('localidade', 'perfilMembro')
                            aria-invalid="true"
                        @enderror
                    >

                    @error('localidade', 'perfilMembro')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="data-nascimento-membro" class="form-label">
                        Data de nascimento
                    </label>

                    <input
                        id="data-nascimento-membro"
                        class="form-control @error('data_nascimento', 'perfilMembro') is-invalid @enderror"
                        type="date"
                        name="data_nascimento"
                        value="{{ $dataNascimento }}"
                        min="1000-01-01"
                        max="{{ now()->toDateString() }}"
                        autocomplete="off"

                        @error('data_nascimento', 'perfilMembro')
                            aria-invalid="true"
                        @enderror
                    >

                    @error('data_nascimento', 'perfilMembro')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            @include(
                'utilizadores.perfil.parciais._preferencias-musicais',
                [
                    'campoPreferencia' => 'generos',
                    'rotuloPreferencia' => 'Géneros preferidos',
                    'rotuloIndividual' => 'género',
                    'limitePreferencias' => App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::MAXIMO_GENEROS,
                    'valoresPreferencias' => $generosPreferidos,
                    'erroPreferencia' => $erroGeneros,
                ]
            )

            @include(
                'utilizadores.perfil.parciais._preferencias-musicais',
                [
                    'campoPreferencia' => 'bandas',
                    'rotuloPreferencia' => 'Bandas preferidas',
                    'rotuloIndividual' => 'banda',
                    'limitePreferencias' => App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest::MAXIMO_BANDAS,
                    'valoresPreferencias' => $bandasPreferidas,
                    'erroPreferencia' => $erroBandas,
                ]
            )

            <section
                class="border rounded-3 p-3 mb-4"
                aria-labelledby="titulo-ligacoes-membro"
            >
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h3 id="titulo-ligacoes-membro" class="h6 mb-0">
                        Ligações externas
                    </h3>

                    <button class="btn btn-secondary" type="button" data-adicionar-ligacao>
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        Adicionar ligação
                    </button>
                </div>

                <p class="small text-muted">
                    Adiciona até 10 ligações para os teus perfis em
                    plataformas musicais ou outras páginas relevantes.
                </p>

                <input type="hidden" name="ligacoes" value="">

                <div data-lista-ligacoes>
                    @foreach ($ligacoesFormulario as $indice => $ligacaoFormulario)
                        @include(
                            'utilizadores.perfil.parciais._ligacao-perfil-membro',
                            [
                                'indice' => $indice,
                                'ligacaoFormulario' => $ligacaoFormulario,
                            ]
                        )
                    @endforeach
                </div>

                <template data-modelo-ligacao>
                    @include(
                        'utilizadores.perfil.parciais._ligacao-perfil-membro',
                        [
                            'indice' => '__INDICE__',
                            'ligacaoFormulario' => [
                                'titulo' => '',
                                'url' => '',
                            ],
                        ]
                    )
                </template>
            </section>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary">
                    Guardar alterações
                </button>
            </div>
        </form>
    </div>
</section>
