{!! $titulo !!}

{!! $saudacao !!}

{!! implode("\n\n", $linhas) !!}

@foreach ($dados ?? [] as $rotulo => $valor)
{!! $rotulo !!}: {!! $valor !!}
@endforeach
@if (! empty($botao))
{!! $botao['texto'] !!}: {!! $botao['url'] !!}

@endif
{!! implode("\n\n", $avisos ?? []) !!}

--
Mensagem automática do {!! config('app.name') !!}.
