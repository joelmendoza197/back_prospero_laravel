<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:24px;background:#f4f1ea;font-family:Arial,Helvetica,sans-serif;color:#1a1614;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;">
    <tr><td style="padding:32px;">
      <p style="margin:0 0 24px;font-size:18px;font-weight:bold;color:#4a7c59;">Próspero</p>
      <h1 style="margin:0 0 16px;font-size:22px;">
        @if ($tipo === 'cambio') Confirma tu nuevo correo @else ¡Bienvenido, {{ $nombre }}! @endif
      </h1>
      <p style="margin:0 0 24px;font-size:15px;line-height:1.5;color:#52514e;">
        @if ($tipo === 'cambio')
          Hola {{ $nombre }}, pediste usar esta dirección en tu cuenta. Confírmala para aplicar el cambio.
          Hasta entonces seguirás entrando con tu correo anterior.
        @else
          Confirma tu correo para activar tu cuenta y empezar a administrar las finanzas de tu hogar.
        @endif
      </p>
      <p style="margin:0 0 24px;">
        <a href="{{ $enlace }}" style="display:inline-block;background:#4a7c59;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:12px;">
          {{ $tipo === 'cambio' ? 'Confirmar nuevo correo' : 'Confirmar mi cuenta' }}
        </a>
      </p>
      <p style="margin:0 0 8px;font-size:13px;color:#8a8984;">El enlace vence en {{ $horas }} horas. Si el botón no funciona, copia esta dirección en tu navegador:</p>
      <p style="margin:0 0 24px;font-size:12px;word-break:break-all;color:#4a7c59;">{{ $enlace }}</p>
      <p style="margin:0;font-size:12px;color:#8a8984;">Si no fuiste tú, ignora este mensaje: no se hará ningún cambio.</p>
    </td></tr>
  </table>
</body>
</html>
