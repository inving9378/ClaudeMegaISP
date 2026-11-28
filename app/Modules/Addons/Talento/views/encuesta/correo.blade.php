<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:10px;overflow:hidden;">
            <tr><td style="background:#00897B;color:#ffffff;padding:20px 24px;font-size:18px;font-weight:bold;">{{ $empresa }}</td></tr>
            <tr><td style="padding:24px;font-size:15px;line-height:1.55;">
                <p style="margin:0 0 12px;">Hola {{ $nombre }}:</p>
                <p style="margin:0 0 12px;">
                    El {{ $fecha->locale('es')->isoFormat('D [de] MMMM') }} nos contactaste por
                    «{{ $tema !== '' ? $tema : 'una solicitud' }}». Queremos saber cómo te atendimos.
                </p>
                <p style="margin:0 0 20px;">Son tres preguntas y no toma más de un minuto.</p>
                <p style="margin:0 0 20px;text-align:center;">
                    <a href="{{ $liga }}" style="display:inline-block;background:#00897B;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:8px;">Contestar la encuesta</a>
                </p>
                <p style="margin:0;font-size:13px;color:#6b7280;">Si el botón no abre, copia esta dirección en tu navegador:<br>{{ $liga }}</p>
            </td></tr>
            <tr><td style="padding:14px 24px;font-size:12px;color:#9ca3af;border-top:1px solid #eef0f2;">Gracias por tu tiempo. Tus respuestas nos ayudan a atenderte mejor.</td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
