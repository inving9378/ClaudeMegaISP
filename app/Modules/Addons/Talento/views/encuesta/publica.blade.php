<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>¿Cómo te atendimos? — {{ $empresa }}</title>
    <style>
        :root { --p: #00897B; --pd: #00695C; --ink: #1f2937; --muted: #6b7280; --line: #e5e7eb; --bg: #f4f6f8; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink); font: 16px/1.5 -apple-system, 'Segoe UI', Roboto, system-ui, sans-serif; }
        header { background: var(--p); color: #fff; padding: 22px 16px 40px; text-align: center; }
        header h1 { margin: 0; font-size: 20px; }
        main { max-width: 520px; margin: -24px auto 32px; background: #fff; border-radius: 12px; padding: 22px 18px; box-shadow: 0 8px 28px rgba(0,0,0,.07); }
        .contexto { color: var(--muted); font-size: 14px; margin: 0 0 18px; }
        fieldset { border: 0; margin: 0 0 20px; padding: 0; }
        legend { font-weight: 600; margin-bottom: 10px; }
        .estrellas { display: flex; flex-direction: row-reverse; justify-content: flex-end; gap: 6px; }
        .estrellas input { position: absolute; opacity: 0; pointer-events: none; }
        .estrellas label { font-size: 38px; line-height: 1; color: #d1d5db; cursor: pointer; }
        .estrellas input:checked ~ label, .estrellas label:hover, .estrellas label:hover ~ label { color: #f59e0b; }
        .estrellas input:focus-visible + label { outline: 2px solid var(--p); border-radius: 4px; }
        .guia { display: flex; justify-content: space-between; font-size: 12px; color: var(--muted); max-width: 230px; margin-top: 4px; }
        .opciones { display: flex; gap: 8px; flex-wrap: wrap; }
        .opciones input { position: absolute; opacity: 0; pointer-events: none; }
        .opciones label { border: 1px solid var(--line); border-radius: 999px; padding: 8px 16px; cursor: pointer; }
        .opciones input:checked + label { background: var(--p); border-color: var(--p); color: #fff; }
        .opciones input:focus-visible + label { outline: 2px solid var(--pd); }
        textarea { width: 100%; min-height: 90px; border: 1px solid var(--line); border-radius: 8px; padding: 10px; font: inherit; }
        button { width: 100%; background: var(--p); color: #fff; border: 0; border-radius: 8px; padding: 13px; font-size: 16px; font-weight: 600; cursor: pointer; }
        button:hover { background: var(--pd); }
        .error { background: #fef2f2; color: #b91c1c; border-radius: 8px; padding: 10px 12px; margin-bottom: 16px; font-size: 14px; }
        .fin { text-align: center; padding: 12px 0; }
        .fin p { color: var(--muted); }
    </style>
</head>
<body>
<header><h1>{{ $empresa }}</h1></header>
<main>
    @if ($estado === 'respondida')
        <div class="fin">
            <h2>¡Gracias!</h2>
            <p>Ya recibimos tus respuestas. Nos ayudan a atenderte mejor.</p>
        </div>
    @elseif ($estado === 'cerrada')
        <div class="fin">
            <h2>Esta encuesta ya cerró</h2>
            <p>Gracias por tu interés. Si necesitas algo, comunícate con nosotros{{ $telefono ? ' al ' . $telefono : '' }}.</p>
        </div>
    @else
        <h2 style="margin:0 0 6px;font-size:19px;">¿Cómo te atendimos?</h2>
        <p class="contexto">Sobre tu solicitud del {{ $fecha->locale('es')->isoFormat('D [de] MMMM') }}@if ($tema !== ''): «{{ $tema }}»@endif.</p>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ url('/encuesta/' . $token) }}">
            @csrf
            <fieldset>
                <legend>1. ¿Qué tan bien te atendimos?</legend>
                <div class="estrellas">
                    @for ($i = 5; $i >= 1; $i--)
                        <input type="radio" name="calificacion" id="cal{{ $i }}" value="{{ $i }}" @checked((int) old('calificacion') === $i) required>
                        <label for="cal{{ $i }}" title="{{ $i }} de 5">★</label>
                    @endfor
                </div>
                <div class="guia"><span>Muy mal</span><span>Excelente</span></div>
            </fieldset>

            <fieldset>
                <legend>2. ¿Se resolvió lo que necesitabas?</legend>
                <div class="opciones">
                    @foreach ($opciones as $valor => $texto)
                        <input type="radio" name="resuelto" id="res-{{ $valor }}" value="{{ $valor }}" @checked(old('resuelto') === $valor) required>
                        <label for="res-{{ $valor }}">{{ $texto }}</label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend>3. ¿Algo que quieras contarnos? <span style="font-weight:400;color:var(--muted);">(opcional)</span></legend>
                <textarea name="comentario" maxlength="1000" aria-label="Comentario">{{ old('comentario') }}</textarea>
            </fieldset>

            <button type="submit">Enviar</button>
        </form>
    @endif
</main>
</body>
</html>
