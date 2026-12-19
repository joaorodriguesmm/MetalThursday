@php
    $dadosReacao = $dadosReacoesConteudos[$tipoReagivel][$identificadorReagivel] ?? null;
@endphp

@if ($dadosReacao !== null)
    @include('components.reacoes', [
        'identificadorGrupo' => $tipoReagivel.'-'.$identificadorReagivel,
        'identificadorComentario' => null,
        'labelReagir' => $tipoReagivel === 'metal-thursday'
            ? 'Reagir à MetalThursday'
            : 'Reagir à secção',
        'tiposReacao' => \App\Enumeracoes\Interacoes\TipoReacao::cases(),
        'tipoReacaoAtual' => $dadosReacao['tipoReacaoAtual'],
        'contagensReacoes' => $dadosReacao['contagensReacoes'],
        'numeroReacoes' => array_sum($dadosReacao['contagensReacoes']),
        'enderecoReacao' => route('reacoes-conteudos.definir', [
            'tipoReagivel' => $tipoReagivel,
            'identificadorReagivel' => $identificadorReagivel,
        ]),
        'enderecoUtilizadoresReacoes' => route('reacoes-conteudos.utilizadores', [
            'tipoReagivel' => $tipoReagivel,
            'identificadorReagivel' => $identificadorReagivel,
        ]),
    ])
@endif
