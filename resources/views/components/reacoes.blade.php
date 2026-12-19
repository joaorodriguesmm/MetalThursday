<div
    class="d-inline-flex align-items-center flex-wrap gap-1"
    data-reacoes
    @if ($identificadorComentario !== null)
        data-reacoes-comentario
    @else
        data-reacoes-conteudo
        data-tipo-reagivel="{{ $tipoReagivel }}"
        data-identificador-reagivel="{{ $identificadorReagivel }}"
    @endif
    data-label-reagir="{{ $labelReagir }}"
    data-tipo-reacao-atual="{{ $tipoReacaoAtual?->value ?? '' }}"
>
    <div class="dropdown">
        <button
            id="alternador-reacoes-{{ $identificadorGrupo }}"
            class="btn btn-sm {{ $tipoReacaoAtual === null ? 'btn-secondary' : 'btn-primary' }} dropdown-toggle"
            type="button"
            data-alternador-reacoes
            data-bs-toggle="dropdown"
            aria-expanded="false"
            aria-label="{{ $tipoReacaoAtual === null ? $labelReagir : 'Alterar reação: '.$tipoReacaoAtual->designacao() }}"
        >
            <span
                data-emoji-reacao-atual
                aria-hidden="true"
                @if ($tipoReacaoAtual === null) hidden @endif
            >{{ $tipoReacaoAtual?->emoji() ?? '' }}</span>
            <span data-designacao-reacao-atual>{{ $tipoReacaoAtual?->designacao() ?? 'Reagir' }}</span>
        </button>

        <ul
            class="dropdown-menu dropdown-menu-dark"
            aria-labelledby="alternador-reacoes-{{ $identificadorGrupo }}"
        >
            @foreach ($tiposReacao as $tipo)
                <li>
                    <button
                        class="dropdown-item {{ $tipoReacaoAtual === $tipo ? 'active' : '' }}"
                        type="button"
                        data-tipo-interacao="definir-reacao"
                        data-reacao="{{ $tipo->value }}"
                        data-designacao-reacao="{{ $tipo->designacao() }}"
                        data-emoji-reacao="{{ $tipo->emoji() }}"
                        data-endereco="{{ $enderecoReacao }}"
                        @if ($identificadorComentario !== null)
                            data-identificador-comentario="{{ $identificadorComentario }}"
                        @else
                            data-tipo-reagivel="{{ $tipoReagivel }}"
                            data-identificador-reagivel="{{ $identificadorReagivel }}"
                        @endif
                        aria-pressed="{{ $tipoReacaoAtual === $tipo ? 'true' : 'false' }}"
                    >
                        <span aria-hidden="true">{{ $tipo->emoji() }}</span>
                        {{ $tipo->designacao() }}
                    </button>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="dropdown">
        <button
            id="utilizadores-reacoes-{{ $identificadorGrupo }}"
            class="btn btn-sm btn-dark border-secondary dropdown-toggle"
            type="button"
            data-abrir-utilizadores-reacoes
            data-endereco-utilizadores-reacoes="{{ $enderecoUtilizadoresReacoes }}"
            data-bs-toggle="dropdown"
            aria-expanded="false"
            @if ($numeroReacoes === 0) hidden @endif
        >
            <span class="visually-hidden">Ver reações: </span>

            @foreach ($tiposReacao as $tipo)
                <span
                    class="text-nowrap"
                    data-contagem-reacao="{{ $tipo->value }}"
                    @if ($contagensReacoes[$tipo->value] === 0) hidden @endif
                >
                    <span aria-hidden="true">{{ $tipo->emoji() }}</span>
                    <span class="visually-hidden">{{ $tipo->designacao() }}: </span>
                    <span data-valor-contagem-reacao>{{ $contagensReacoes[$tipo->value] }}</span>
                </span>
            @endforeach
        </button>

        <div
            class="dropdown-menu dropdown-menu-dark p-2"
            aria-labelledby="utilizadores-reacoes-{{ $identificadorGrupo }}"
        >
            <div
                class="small text-break"
                data-lista-utilizadores-reacoes
                aria-live="polite"
            >A carregar...</div>
        </div>
    </div>
</div>
