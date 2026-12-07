<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:24px;background:#f4f1ea;font-family:Arial,Helvetica,sans-serif;color:#1a1614;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;">
    <tr><td style="padding:32px;">
      <p style="margin:0 0 24px;font-size:18px;font-weight:bold;color:#4a7c59;">Próspero</p>
      <h1 style="margin:0 0 16px;font-size:22px;">Tu contraseña cambió</h1>
      <p style="margin:0 0 16px;font-size:15px;line-height:1.5;color:#52514e;">
        Hola {{ $nombre }}, te avisamos que la contraseña de tu cuenta se cambió el {{ now()->format('d/m/Y \a \l\a\s H:i') }}.
        Por seguridad cerramos tus sesiones en los otros dispositivos.
      </p>
      <p style="margin:0 0 24px;font-size:15px;line-height:1.5;color:#52514e;">
        <strong>Si no fuiste tú</strong>, restablece tu contraseña de inmediato:
      </p>
      <p style="margin:0 0 24px;">
        <a href="{{ $enlaceRecuperar }}" style="display:inline-block;background:#4a7c59;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:12px;">
          Restablecer contraseña
        </a>
      </p>
      <p style="margin:0;font-size:12px;color:#8a8984;">Si fuiste tú, no necesitas hacer nada.</p>
    </td></tr>
  </table>
</body>
</html>
