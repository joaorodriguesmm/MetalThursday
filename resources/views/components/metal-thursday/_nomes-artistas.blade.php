@foreach ($artistas as $artista)
    @if ($artista['identificador'] !== null)
        <a class="text-reset" href="{{ route('artistas.detalhes', $artista['identificador']) }}">{{ $artista['nome'] }}</a>@unless ($loop->last), @endunless
    @else
        {{ $artista['nome'] }}@unless ($loop->last), @endunless
    @endif
@endforeach
