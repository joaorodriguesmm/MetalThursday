<x-layout-aplicacao>
    <x-slot name="titulo">
        Verificação de e-mail
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            Verificação de e-mail
        </h1>
    </x-slot>

    <div class="card shadow-sm bg-dark mb-4">
        <div class="card-body">
            <h2 class="h5 text-white">
                Confirma o teu endereço de e-mail
            </h2>

            <p>
                É necessário verificares o teu endereço de e-mail
                antes de continuares a utilizar a aplicação.
            </p>

            <p>
                Para pedires uma nova ligação de verificação,
                termina a sessão através do botão abaixo.
            </p>

            <form method="POST"
                  action="{{ route('autenticacao.verificacao-email.recuperar') }}">
                @csrf

                <button type="submit" class="btn btn-primary">
                    Reenviar verificação
                </button>
            </form>
        </div>
    </div>
</x-layout-aplicacao>
