@include('components.reacoes', [
    'identificadorGrupo' => $identificadorComentario,
    'labelReagir' => 'Reagir ao comentário',
    'enderecoReacao' => route('gostos.alternar', $comentario),
    'enderecoUtilizadoresReacoes' => route('comentarios.utilizadores-gosto', $comentario),
])
