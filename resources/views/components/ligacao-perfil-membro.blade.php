{{-- Apresenta o nome de um membro com ligação ao perfil quando disponível. --}}

@props([
    'nome',
    'endereco' => null,
])

@if ($endereco !== null)
    <a href="{{ $endereco }}">{{ $nome }}</a>
@else
    {{ $nome }}
@endif
