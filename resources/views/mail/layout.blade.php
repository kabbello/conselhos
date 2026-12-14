{{-- Modelo único dos e-mails do sistema. Estilo embutido nas tags: vários leitores de e-mail ignoram <style>.
     Uso: @extends('mail.layout') com as seções titulo, selo (opcional), conteudo e rodape (opcional). Cor: $cor. --}}
@php($cor = $cor ?? '#2563eb')
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('titulo')</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#334155;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f1f5f9;">
  <tr>
    <td align="center" style="padding:24px 12px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;">
        <tr>
          <td style="background:{{ $cor }};border-radius:7px 7px 0 0;padding:16px 32px;color:#ffffff;font-size:16px;font-weight:bold;">
            {{ config('app.name') }}
          </td>
        </tr>
        <tr>
          <td style="padding:28px 32px;">
            @hasSection('selo')
            <p style="margin:0 0 4px;font-size:12px;font-weight:bold;text-transform:uppercase;letter-spacing:.5px;color:{{ $cor }};">@yield('selo')</p>
            @endif
            <h1 style="margin:0 0 18px;font-size:20px;line-height:1.3;color:#0f172a;">@yield('titulo')</h1>
            @yield('conteudo')
          </td>
        </tr>
        <tr>
          <td style="background:#f8fafc;border-top:1px solid #e2e8f0;border-radius:0 0 7px 7px;padding:16px 32px;text-align:center;font-size:12px;color:#64748b;">
            @hasSection('rodape')
            @yield('rodape')<br>
            @endif
            Mensagem automática do {{ config('app.name') }}.
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
