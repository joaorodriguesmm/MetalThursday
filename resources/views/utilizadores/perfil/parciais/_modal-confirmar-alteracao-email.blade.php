{{--
    Solicita a confirmação da palavra-passe atual antes de alterar
    o endereço de e-mail.

    A janela integra o formulário dos dados gerais, pelo que a
    confirmação preserva os restantes campos e a fotografia selecionada.
--}}

<div
    id="modal-confirmar-alteracao-email"
    class="modal fade"
    tabindex="-1"
    aria-labelledby="titulo-modal-confirmar-alteracao-email"
    aria-describedby="descricao-modal-confirmar-alteracao-email"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark text-white">
            <div class="modal-header border-secondary">
                <h2
                    id="titulo-modal-confirmar-alteracao-email"
                    class="h5 modal-title"
                >
                    Confirmar alteração do e-mail
                </h2>

                <button
                    class="btn-close btn-close-white"
                    type="button"
                    data-bs-dismiss="modal"
                    aria-label="Fechar"
                ></button>
            </div>

            <div class="modal-body">
                <p id="descricao-modal-confirmar-alteracao-email">
                    A alteração do endereço de e-mail termina a sessão
                    e exige uma nova verificação. Para continuar,
                    confirma a tua palavra-passe atual.
                </p>

                <div class="grupo-campo-formulario">
                    <label class="form-label fw-bold" for="palavra-passe-atual-email">
                        Palavra-passe atual <span class="text-danger" aria-hidden="true">*</span>
                    </label>

                    <div class="input-group">
                        <input
                            id="palavra-passe-atual-email"
                            class="form-control @error('palavra_passe_atual', 'perfil') is-invalid @enderror"
                            type="password"
                            name="palavra_passe_atual"
                            autocomplete="current-password"
                            maxlength="{{ App\Regras\Autenticacao\RequisitosPalavraPasse::comprimentoMaximo() }}"
                            aria-describedby="erro-palavra-passe-email"
                            disabled
                            @error('palavra_passe_atual', 'perfil')
                                aria-invalid="true"
                            @enderror
                        >

                        <x-alternador-palavra-passe alvo="palavra-passe-atual-email" descricao="a palavra-passe atual" />
                    </div>

                    <div
                        id="erro-palavra-passe-email"
                        class="invalid-feedback @error('palavra_passe_atual', 'perfil') d-block @enderror"
                        aria-live="polite"
                    >
                        @error('palavra_passe_atual', 'perfil')
                            {{ $message }}
                        @enderror
                    </div>
                </div>
            </div>

            <div class="modal-footer border-secondary">
                <button
                    class="btn btn-secondary"
                    type="button"
                    data-bs-dismiss="modal"
                >
                    Cancelar
                </button>

                <button
                    class="btn btn-primary"
                    type="submit"
                    data-confirmar-alteracao-email
                >
                    Confirmar alteração
                </button>
            </div>
        </div>
    </div>
</div>

<noscript>
    <div class="grupo-campo-formulario mt-3">
        <label
            for="palavra-passe-atual-email-sem-javascript"
            class="form-label"
        >
            Palavra-passe atual
        </label>

        <input
            id="palavra-passe-atual-email-sem-javascript"
            class="form-control"
            type="password"
            name="palavra_passe_atual"
            autocomplete="current-password"
            maxlength="{{ App\Regras\Autenticacao\RequisitosPalavraPasse::comprimentoMaximo() }}"
        >

        <div class="form-text">
            Necessária apenas quando alteras o endereço de e-mail.
        </div>

        @error('palavra_passe_atual', 'perfil')
            <div class="invalid-feedback d-block">
                {{ $message }}
            </div>
        @enderror
    </div>
</noscript>
