<section class="card shadow-sm mt-4" aria-labelledby="estatisticas-membro">
    <div class="card-header">
        <h2 id="estatisticas-membro" class="h5 mb-0">
            Estatísticas pessoais
        </h2>
    </div>

    <div class="card-body">
        @if ($perfilProprio && ! $estatisticasPartilhadas)
            <p class="text-muted mb-3">
                Só tu podes ver estas estatísticas.
            </p>
        @endif

        <dl class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-0">
            @foreach ([
                'publicacoes' => 'MetalThursdays publicadas',
                'metal_thursdays_ouvidas' => 'MetalThursdays ouvidas',
                'seccoes_ouvidas' => 'Secções ouvidas',
                'avaliacoes' => 'Avaliações atribuídas',
                'comentarios' => 'Comentários publicados',
            ] as $chave => $descricao)
                <div class="col text-center">
                    <div class="border rounded p-3 h-100 d-flex flex-column justify-content-center">
                        <dt class="fw-normal text-muted order-2 mb-0">
                            {{ $descricao }}
                        </dt>

                        <dd class="fs-2 fw-bold order-1 mb-2">
                            {{ number_format($estatisticas[$chave], 0, ',', ' ') }}
                        </dd>
                    </div>
                </div>
            @endforeach
        </dl>
    </div>
</section>
