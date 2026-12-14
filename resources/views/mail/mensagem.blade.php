{{-- Mensagem simples: titulo, saudacao, linhas, dados (rótulo => valor), botao (texto, url), avisos --}}
@extends('mail.layout')
@section('titulo', $titulo)
@section('conteudo')
<p style="margin:0 0 14px;">{{ $saudacao }}</p>
@foreach ($linhas as $linha)
<p style="margin:0 0 14px;">{!! nl2br(e($linha)) !!}</p>
@endforeach
@if (! empty($dados))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f8fafc;border-left:3px solid #2563eb;margin:4px 0 18px;">
  <tr>
    <td style="padding:12px 18px;font-size:14px;">
      @foreach ($dados as $rotulo => $valor)
      <p style="margin:2px 0;"><strong>{{ $rotulo }}:</strong> {{ $valor }}</p>
      @endforeach
    </td>
  </tr>
</table>
@endif
@if (! empty($botao))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:22px auto;">
  <tr>
    <td style="background:#2563eb;border-radius:6px;text-align:center;">
      <a href="{{ $botao['url'] }}" style="display:inline-block;padding:12px 28px;color:#ffffff;font-weight:bold;text-decoration:none;">{{ $botao['texto'] }}</a>
    </td>
  </tr>
</table>
@endif
@foreach ($avisos ?? [] as $aviso)
<p style="margin:0 0 10px;font-size:14px;color:#475569;">{{ $aviso }}</p>
@endforeach
@if (! empty($botao))
<p style="margin:20px 0 0;padding-top:14px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
  Se o botão não funcionar, copie este endereço e cole no navegador:<br>
  <a href="{{ $botao['url'] }}" style="color:#2563eb;word-break:break-all;">{{ $botao['url'] }}</a>
</p>
@endif
@endsection
