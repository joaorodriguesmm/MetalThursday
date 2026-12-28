<div class="row g-2 align-items-end mb-3" data-ligacao>
    <div class="col-md-4">
        <label class="form-label fw-bold d-block mb-0">
            Título <span class="text-danger" aria-hidden="true">*</span>

            <input
                class="form-control mt-1"
                type="text"
                name="ligacoes[{{ $indice }}][titulo]"
                value="{{ $ligacaoFormulario['titulo'] }}"
                maxlength="{{ App\Models\Comum\Ligacao::COMPRIMENTO_MAXIMO_TITULO }}"
                data-campo-ligacao="titulo"
                required
            >
        </label>
    </div>

    <div class="col-md-7">
        <label class="form-label fw-bold d-block mb-0">
            Endereço <span class="text-danger" aria-hidden="true">*</span>

            <input
                class="form-control mt-1"
                type="url"
                name="ligacoes[{{ $indice }}][url]"
                value="{{ $ligacaoFormulario['url'] }}"
                maxlength="{{ App\Models\Comum\Ligacao::COMPRIMENTO_MAXIMO_URL }}"
                inputmode="url"
                data-campo-ligacao="url"
                required
            >
        </label>
    </div>

    <div class="col-md-1 d-grid">
        <button
            class="btn btn-danger"
            type="button"
            data-remover-ligacao
            aria-label="Remover ligação"
        >
            <i class="bi bi-trash" aria-hidden="true"></i>
        </button>
    </div>
</div>
