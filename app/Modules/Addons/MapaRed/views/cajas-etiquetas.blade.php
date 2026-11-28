<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Etiquetas de cajas — {{ $site }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; margin: 0; padding: 16px 20px; background: #f4f6f8; color: #1f2933; }
        .no-imprimir { background: #fff; border: 1px solid #d9e0e6; border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; }
        h1 { font-size: 18px; margin: 0 0 8px; color: #0b3d63; }
        .aviso-sin-codigo { background: #fff8e1; border-left: 4px solid #f59e0b; padding: 8px 12px; font-size: 13px; margin: 8px 0; }
        .aviso-sin-codigo code { background: #eee; padding: 1px 5px; border-radius: 3px; }
        button { background: #0b6bcb; color: #fff; border: 0; border-radius: 6px; padding: 8px 18px; font-size: 14px; cursor: pointer; }
        button:hover { background: #0956a3; }
        .rejilla { display: grid; grid-template-columns: repeat(auto-fill, 5.5cm); gap: 4mm; }
        .etiqueta { background: #fff; border: 1px dashed #8a96a3; border-radius: 4px; padding: 3mm; text-align: center; break-inside: avoid; }
        .etiqueta svg { width: 4cm; height: 4cm; display: block; margin: 0 auto 2mm; }
        .nombre { font-weight: bold; font-size: 12px; word-break: break-word; }
        .codigo { font-family: "Courier New", monospace; font-size: 13px; letter-spacing: 1px; margin-top: 1mm; }
        @media print { .no-imprimir { display: none; } body { margin: 0; padding: 0; background: #fff; } .etiqueta { border-color: #000; } }
    </style>
</head>
<body>
    <div class="no-imprimir">
        <h1>Etiquetas de cajas — {{ $site }} ({{ $etiquetas->count() }})</h1>
        @if($sinCodigo > 0)
            <p class="aviso-sin-codigo">{{ $sinCodigo }} {{ $sinCodigo === 1 ? 'caja de este site no tiene' : 'cajas de este site no tienen' }} código QR todavía. Para asignarlo: <code>php artisan mapared:cajas-qr --site={{ $siteId }} --aplicar</code></p>
        @endif
        <button onclick="window.print()">Imprimir</button>
        @if($etiquetas->isEmpty())<p class="aviso-sin-codigo">Este site no tiene cajas con código QR todavía; no hay etiquetas que imprimir. Para generarlas: <code>php artisan mapared:cajas-qr --site={{ $siteId }} --aplicar</code></p>@endif
    </div>
    <div class="rejilla">
        @foreach($etiquetas as $e)
            <div class="etiqueta">
                {!! $e['svg'] !!}
                <div class="nombre">{{ $e['nombre'] }}</div>
                <div class="codigo">{{ $e['codigo'] }}</div>
            </div>
        @endforeach
    </div>
</body>
</html>
