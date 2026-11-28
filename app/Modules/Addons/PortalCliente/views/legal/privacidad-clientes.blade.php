<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aviso de privacidad para clientes — Meganet Telecomunicaciones</title>
    <style>
        :root { --pcolor: #1565C0; --pcolor-dark: #0c1830; --ink: #1a1a1a; --muted: #555; --bg: #f5f6f8; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, 'Segoe UI', Roboto, system-ui, sans-serif; background: var(--bg); color: var(--ink); line-height: 1.65; }
        header { background: linear-gradient(135deg, var(--pcolor) 0%, var(--pcolor-dark) 100%); color: #fff; padding: 2.5rem 1.5rem; text-align: center; }
        header h1 { font-size: 1.5rem; font-weight: 700; margin-bottom: .35rem; }
        header p { opacity: .9; font-size: .95rem; }
        main { max-width: 720px; margin: -1.5rem auto 3rem; background: #fff; border-radius: 14px; box-shadow: 0 12px 40px rgba(0,0,0,.08); padding: 2.25rem 2rem; }
        h2 { font-size: 1.05rem; color: var(--pcolor); margin: 1.75rem 0 .6rem; padding-bottom: .4rem; border-bottom: 2px solid #eee; scroll-margin-top: 1rem; }
        h2:first-of-type { margin-top: 0; }
        p, li { font-size: .92rem; color: #333; margin-bottom: .6rem; }
        ul, ol { padding-left: 1.3rem; margin-bottom: .6rem; }
        strong { color: var(--ink); }
        table { width: 100%; border-collapse: collapse; margin: .75rem 0 1rem; font-size: .88rem; }
        th, td { text-align: left; padding: .55rem .6rem; border-bottom: 1px solid #eee; vertical-align: top; }
        th { color: var(--pcolor); font-weight: 600; }
        td:first-child { width: 32%; }
        .fecha { color: #777; font-size: .82rem; margin-bottom: 1.25rem; }
        .destacado { background: #eef4fc; border-radius: 10px; padding: 1.1rem 1.3rem; margin: .5rem 0 .8rem; }
        .contacto { background: #eef4fc; border-radius: 10px; padding: 1.1rem 1.3rem; margin-top: .5rem; font-size: .9rem; }
        .contacto a, .destacado a { color: var(--pcolor); font-weight: 600; text-decoration: none; }
        footer { text-align: center; padding: 1.5rem; font-size: .78rem; color: var(--muted); }
        @media (max-width: 560px) { main { padding: 1.6rem 1.2rem; margin-top: -1rem; } }
    </style>
</head>
<body>
    <header>
        <h1>Aviso de privacidad para clientes</h1>
        <p>Portal Cliente y app «Mi Meganet» — Meganet Telecomunicaciones</p>
    </header>

    <main>
        <p class="fecha">Última actualización: {{ $actualizado }}</p>

        <h2>¿Quién es responsable de tus datos?</h2>
        <p>
            <strong>Meganet Telecomunicaciones</strong> (RFC {{ $rfc ?? 'MTE1709083F3' }}), con domicilio en
            {{ $municipio ?? 'Nextlalpan, Estado de México' }}, C.P. {{ $cp ?? '55796' }}, es responsable de los datos
            personales de sus clientes que se usan en el <strong>Portal Cliente</strong> y en la app
            <strong>«Mi Meganet»</strong>.
        </p>

        <h2>¿Qué datos usamos y para qué?</h2>
        <table>
            <tr><th>Dato</th><th>Para qué se usa</th></tr>
            <tr>
                <td><strong>Identificación y contacto</strong></td>
                <td>Nombre, correo, teléfonos y domicilio del servicio: para identificarte, darte acceso a tu cuenta y
                    avisarte de tu servicio, tus pagos y tus reportes.</td>
            </tr>
            <tr>
                <td><strong>Tu servicio</strong></td>
                <td>Número de cliente, paquete contratado, equipos instalados, consumo y reportes de fallas: para
                    mostrarte tu servicio y atender tus reportes.</td>
            </tr>
            <tr>
                <td><strong>Facturación y pagos</strong></td>
                <td>Facturas, pagos, saldo y, si pides factura, tus datos fiscales: para cobrar el servicio y emitir
                    tus comprobantes fiscales.</td>
            </tr>
            <tr>
                <td><strong>Tarjeta</strong></td>
                <td>Cuando pagas con tarjeta, sus datos se capturan en el formulario seguro de <strong>OpenPay</strong>,
                    nuestro procesador de pagos; el número de tu tarjeta nunca llega a nuestros servidores. Si activas el
                    cargo automático, OpenPay guarda tu tarjeta y nosotros solo la marca y los últimos 4 dígitos.</td>
            </tr>
            <tr>
                <td><strong>Acceso</strong></td>
                <td>Tu usuario, tu contraseña (guardada de forma que nadie la puede leer) y la fecha de tus ingresos:
                    para tu sesión y para proteger tu cuenta.</td>
            </tr>
            <tr>
                <td><strong>Servicios adicionales</strong></td>
                <td>Si contratas MegaFamilia o Flotas, los perfiles, dispositivos, vehículos y zonas que configuras:
                    solo para darte ese servicio.</td>
            </tr>
        </table>
        <p>
            La app «Mi Meganet» <strong>no usa tu ubicación, tu cámara, tus contactos ni tu micrófono</strong> y no
            muestra anuncios. En teléfonos con Android 9 o anterior pide permiso de almacenamiento solo para guardar las
            facturas que descargas.
        </p>

        <h2>¿Con quién se comparten?</h2>
        <p>
            Tus datos <strong>no se venden</strong>. Solo los reciben, para lo que se indica: OpenPay, para procesar tus
            pagos con tarjeta; el proveedor autorizado que timbra tus facturas ante el SAT; y las autoridades, cuando una
            ley lo exige.
        </p>

        <h2>¿Cuánto tiempo se conservan?</h2>
        <p>
            Mientras tengas servicio con nosotros. Las facturas y los pagos se conservan el tiempo que exigen las leyes
            fiscales en México (al menos 5 años), aunque cancele el servicio o borres tu cuenta.
        </p>

        <h2>Tus derechos</h2>
        <p>
            Puedes pedir acceder a tus datos, corregirlos, cancelarlos u oponerte a su uso, y retirar tu consentimiento,
            escribiendo al correo de contacto con tu número de cliente. Te respondemos en un máximo de 20 días hábiles.
        </p>

        <h2 id="eliminar-cuenta">Cómo borrar tu cuenta del portal y de la app</h2>
        <div class="destacado">
            <ol>
                <li>Escribe a <a href="mailto:{{ $email ?? 'soporte@meganett.com.mx' }}">{{ $email ?? 'soporte@meganett.com.mx' }}</a>
                    o llama al {{ $telefono ?? '55 4210 6277' }} desde el correo o el teléfono que tienes registrados,
                    con tu número de cliente y la frase «Quiero borrar mi cuenta del portal».</li>
                <li>Confirmamos que eres el titular del servicio.</li>
                <li>En un máximo de 20 días hábiles borramos tu acceso: tu usuario y tu contraseña del portal y de la
                    app, y el registro de tus ingresos.</li>
            </ol>
        </div>
        <p>
            <strong>Qué se conserva:</strong> si sigues con servicio, tu contrato y los datos de tu servicio, porque los
            necesitamos para darte internet; y las facturas y los pagos, el tiempo que exigen las leyes fiscales.
            Borrar tu cuenta no cancela tu servicio de internet: para cancelarlo, comunícate con nosotros. Desinstalar
            la app tampoco borra tu cuenta.
        </p>

        <h2>Cambios a este aviso</h2>
        <p>Si este aviso cambia, lo publicamos en esta misma página con su nueva fecha.</p>

        <h2>Contacto</h2>
        <div class="contacto">
            <p><strong>Meganet Telecomunicaciones</strong></p>
            <p>Correo: <a href="mailto:{{ $email ?? 'soporte@meganett.com.mx' }}">{{ $email ?? 'soporte@meganett.com.mx' }}</a></p>
            <p>Teléfono: {{ $telefono ?? '55 4210 6277' }}</p>
        </div>
    </main>

    <footer>&copy; {{ now()->year }} Meganet Telecomunicaciones.</footer>
</body>
</html>
