{{--
    Página de error mínima y autónoma: sin layout, sin Vite ni base de datos,
    porque se muestra justo cuando algo de eso puede estar caído (despliegue,
    error del servidor). Con $refresco (segundos) la página se recarga sola:
    una TV que cae aquí vuelve a su pantalla apenas el sitio responde, en vez
    de quedarse con el error hasta que alguien la toque.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if(!empty($refresco))<meta http-equiv="refresh" content="{{ (int) $refresco }}">@endif
    <title>{{ $titulo }} · VTI</title>
    <style>
        html, body { height:100%; margin:0; }
        body { display:grid; place-items:center; background:#0f1a1d; color:#e6f1ef;
               font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
        .caja { max-width:34rem; padding:2rem; text-align:center; }
        .cod { font:700 .85rem/1 ui-monospace,Consolas,monospace; letter-spacing:.2em; color:#13d389; }
        h1 { margin:.6rem 0 .4rem; font-size:1.7rem; }
        p { margin:0; color:#9fb3b0; }
        .re { margin-top:1.4rem; display:inline-flex; align-items:center; gap:.5rem; font-size:.85rem; color:#9fb3b0; }
        .re i { width:.6rem; height:.6rem; border-radius:50%; background:#13d389; animation:l 1.4s ease-in-out infinite; }
        @keyframes l { 50% { opacity:.25; } }
        a { color:#13d389; }
    </style>
</head>
<body>
    <div class="caja">
        <div class="cod">{{ $codigo }}</div>
        <h1>{{ $titulo }}</h1>
        <p>{{ $mensaje }}</p>
        @if(!empty($refresco))
            <div class="re"><i></i>Se reintenta sola en <span id="seg">{{ (int) $refresco }}</span> s</div>
            <script>
                (() => { let s = {{ (int) $refresco }}; const el = document.getElementById('seg');
                         setInterval(() => { if (s > 0) el.textContent = --s; }, 1000); })();
            </script>
        @else
            <p style="margin-top:1.2rem"><a href="{{ url('/') }}">Volver al inicio</a></p>
        @endif
    </div>
</body>
</html>
