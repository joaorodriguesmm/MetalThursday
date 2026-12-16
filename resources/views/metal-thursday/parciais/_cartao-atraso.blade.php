{{--
    Apresenta uma reserva em atraso sem expor conteúdo não publicado.
--}}

@php
    $podePreparar = ! $utilizadorESuperAdministrador
        && $reservaAtrasada->responsavel_id === $identificadorUtilizador;

    $podeConsultarEstadoPreparacao =
        $podePreparar || $utilizadorESuperAdministrador;

    $temRascunho = $podeConsultarEstadoPreparacao
        && $reservaAtrasada->relationLoaded('rascunho')
        && $reservaAtrasada->rascunho !== null;

    $diasAtraso = (int) \Carbon\CarbonImmutable::parse(
        $reservaAtrasada->data->toDateString(),
        'UTC',
    )->diffInDays(
        \Carbon\CarbonImmutable::parse(
            now()->toDateString(),
            'UTC',
        ),
    );
@endphp

<article
    id="reserva-metal-thursday-{{ $reservaAtrasada->id }}"
    class="card mb-4 shadow-sm border-danger"
>
    <header class="card-header bg-dark text-white">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h4 card-title mb-0">
                MetalThursday de {{ $reservaAtrasada->data->format('d/m/Y') }}
            </h2>

            <div class="d-flex flex-wrap gap-2">
                <span class="badge text-bg-danger">
                    Em atraso
                </span>

                @if ($podeConsultarEstadoPreparacao)
                    <span class="badge {{ $temRascunho ? 'text-bg-warning' : 'text-bg-secondary' }}">
                        {{ $temRascunho ? 'Rascunho' : 'Por preparar' }}
                    </span>
                @endif
            </div>
        </div>
    </header>

    <div class="card-body">
        <p class="mb-2">
            <strong>Responsável:</strong>
            {{ $reservaAtrasada->responsavel?->nome ?? 'Por atribuir' }}
        </p>

        <p class="mb-2">
            <i class="bi bi-clock me-1" aria-hidden="true"></i>
            {{ $diasAtraso }} {{ $diasAtraso === 1 ? 'dia de atraso' : 'dias de atraso' }}
        </p>

        <p class="text-muted mb-0">
            A MetalThursday ainda não foi publicada.
        </p>

        @if ($podePreparar)
            <a
                class="btn btn-primary mt-3"
                href="{{ route('metal-thursday.reservas.preparar', $reservaAtrasada) }}"
            >
                <i class="bi bi-pencil-square me-2" aria-hidden="true"></i>

                {{ $temRascunho ? 'Continuar preparação' : 'Preparar MetalThursday' }}
            </a>
        @endif
    </div>
</article>
