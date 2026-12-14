@extends('mail.layout')
@section('titulo', 'Relato de erro no portal')
@section('selo', $municipio)
@section('conteudo')
@foreach (array_filter([
    'Enviado por' => trim($nomeRemetente . ($emailRemetente ? " <{$emailRemetente}>" : '')),
    'Página com erro' => $pagina,
    'Descrição do problema' => $descricao,
    'Recebido em' => now('America/Sao_Paulo')->format('d/m/Y H:i'),
]) as $rotulo => $valor)
<p style="margin:0 0 4px;font-size:12px;font-weight:bold;color:#64748b;">{{ $rotulo }}</p>
<div style="margin:0 0 18px;background:#f1f5f9;border-radius:6px;padding:10px 14px;font-size:14px;color:#0f172a;word-break:break-word;">{!! nl2br(e($valor)) !!}</div>
@endforeach
@endsection
