<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Helpdesk Unifrutti · Monitor en vivo</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@500;600;700&family=JetBrains+Mono:wght@400;600;700&display=swap">
    <style>
        /*
         | Monitor en vivo de la mesa de ayuda, pensado para la segunda TV de la
         | oficina. Misma piel que el muro de monitoreo. Todo se mide en rem y
         | el rem sale del tamaño de la pantalla (160 × 90 rem en 16:9), así se
         | ve igual en la TV que en un monitor, sin barras de desplazamiento.
         */
        :root {
            --bg:#11181d; --panel:#1c2228; --panel-2:#232b33; --line:#303946;
            --txt:#ffffff; --muted:#8a96a1; --tenue:#5b6670;
            --ok:#13d389; --warn:#ffd703; --crit:#c83232; --naranjo:#ff8400; --alarm:#ff3232; --azul:#3cc2ff; --violeta:#b9a3f0;
            --hud-rgb:19,211,137;
            --f-display:'Chakra Petch','Segoe UI',Roboto,system-ui,sans-serif;
            --f-mono:'JetBrains Mono',Consolas,'Courier New',monospace;
            /* Tramos de antigüedad: de frío a caliente. */
            --t-d1:#13d389; --t-d3:#3cc2ff; --t-d7:#ffd703; --t-d30:#ff8400; --t-mas:#e0413f;
        }
        * { margin:0; padding:0; box-sizing:border-box; }
        html { font-size:min(.625vw, 1.111vh); }
        html, body { height:100%; background:var(--bg); color:var(--txt); overflow:hidden;
                     font-family:Roboto,system-ui,-apple-system,'Segoe UI',sans-serif; -webkit-font-smoothing:antialiased; }
        button { font:inherit; color:inherit; cursor:pointer; }
        .mono { font-family:var(--f-mono); font-variant-numeric:tabular-nums; }

        .pantalla { width:160rem; height:90rem; margin:0 auto; display:flex; flex-direction:column; }

        /* ── Cabecera ─────────────────────────────────────────────────────── */
        .cab { height:4.6rem; flex:none; display:flex; align-items:center; gap:1.4rem; padding:0 1rem; border-bottom:1px solid var(--line); }
        .cab .marca { width:2.8rem; height:2.8rem; border-radius:.5rem; display:grid; place-items:center; background:rgba(var(--hud-rgb),.12);
                      border:1px solid rgba(var(--hud-rgb),.45); color:var(--ok); font-size:1.5rem; }
        .cab .logo { height:3rem; max-width:14rem; object-fit:contain; filter:drop-shadow(0 0 .8rem rgba(var(--hud-rgb),.25)); }
        .cab h1 { font-family:var(--f-display); font-size:1.75rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; line-height:1; }
        .cab .sub { font-size:.95rem; color:var(--muted); margin-top:.3rem; }
        .vivo { display:inline-flex; align-items:center; gap:.45rem; font-family:var(--f-display); font-weight:700; letter-spacing:.12em; font-size:.95rem;
                color:var(--alarm); border:1px solid rgba(255,50,50,.5); padding:.2rem .6rem; border-radius:3px; }
        .vivo i { width:.65rem; height:.65rem; border-radius:50%; background:var(--alarm); animation:latido 1.4s ease-in-out infinite; }
        @keyframes latido { 50% { opacity:.25; } }
        .cab .der { margin-left:auto; display:flex; align-items:center; gap:1.4rem; }
        .cab a { color:var(--muted); font-size:1rem; text-decoration:none; }
        .cab a:hover { color:var(--txt); }
        .estado-api { font-size:.95rem; color:var(--muted); display:flex; align-items:center; gap:.45rem; }
        .estado-api i { width:.65rem; height:.65rem; border-radius:50%; background:var(--ok); display:inline-block; }
        .estado-api.error { color:var(--alarm); } .estado-api.error i { background:var(--alarm); }
        .reloj { text-align:right; }
        .reloj b { display:block; font-family:var(--f-mono); font-size:2.1rem; font-weight:700; line-height:1; }
        .reloj span { font-size:.9rem; color:var(--muted); }
        .btn-sonido { border:1px solid var(--warn); background:transparent; border-radius:3px; padding:.35rem .8rem; font-size:1rem; color:var(--warn);
                      animation:atencion 1.6s ease-in-out infinite; }
        .btn-sonido.on { border-color:var(--line); color:var(--muted); animation:none; }
        @keyframes atencion { 50% { background:rgba(255,215,3,.15); } }

        /* ── Indicadores ──────────────────────────────────────────────────── */
        .kpis { flex:none; display:grid; grid-template-columns:repeat(8, 1fr); gap:.5rem; padding:.5rem .5rem 0; }
        .kpi { background:var(--panel); border:1px solid var(--line); border-top:3px solid var(--k, var(--line)); padding:.7rem .9rem .6rem; position:relative; overflow:hidden; }
        .kpi h3 { font-family:var(--f-display); font-size:.95rem; font-weight:600; color:var(--muted); text-transform:uppercase; letter-spacing:.06em; white-space:nowrap; }
        .kpi .v { font-family:var(--f-mono); font-size:3.7rem; font-weight:700; line-height:1.05; margin-top:.15rem; color:var(--kv, var(--txt)); }
        .kpi .v small { font-size:1.5rem; color:var(--muted); font-weight:600; margin-left:.2rem; }
        .kpi .d { font-size:.95rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; min-height:1.3rem; }
        .kpi .d b { color:var(--txt); font-family:var(--f-mono); }
        .kpi .d .sube { color:var(--naranjo); } .kpi .d .baja { color:var(--ok); }
        .kpi .d .bien { color:var(--ok); } .kpi .d .mal { color:var(--naranjo); }
        .kpi.destello { animation:destello 1.6s ease-out; }
        @keyframes destello { 0% { background:rgba(var(--hud-rgb),.35); } 100% { background:var(--panel); } }
        .kpi.alerta { --k:var(--alarm); }
        .kpi.alerta .v { color:var(--alarm); }

        /* ── Grilla principal ─────────────────────────────────────────────── */
        .grilla { flex:1; min-height:0; display:grid; gap:.5rem; padding:.5rem;
                  grid-template-columns:54fr 36fr 50fr; grid-template-rows:1fr 1fr 21rem;
                  grid-template-areas:"res tec cola" "coh tec act" "abajo1 temas abajo3"; }
        .panel { background:var(--panel); border:1px solid var(--line); display:flex; flex-direction:column; min-height:0; min-width:0; position:relative; }
        .panel > h2 { flex:none; display:flex; align-items:center; gap:.6rem; font-family:var(--f-display); font-size:1.1rem; font-weight:700;
                      text-transform:uppercase; letter-spacing:.06em; padding:.45rem .8rem; background:var(--panel-2); white-space:nowrap; }
        .panel > h2 .extra { margin-left:auto; font-family:Roboto,system-ui,sans-serif; font-size:.9rem; font-weight:400; letter-spacing:0; text-transform:none; color:var(--muted); }
        .panel > .cuerpo { flex:1; min-height:0; padding:.6rem .8rem; position:relative; overflow:hidden; }
        .doble { display:grid; grid-template-columns:1fr 1fr; gap:.5rem; min-height:0; }
        .leyenda { display:flex; gap:1rem; font-size:.85rem; color:var(--muted); font-weight:400; text-transform:none; letter-spacing:0; font-family:Roboto,system-ui,sans-serif; }
        .leyenda i { display:inline-block; width:.8rem; height:.8rem; border-radius:2px; margin-right:.35rem; vertical-align:-.1rem; }
        .leyenda i.linea { height:.18rem; vertical-align:.2rem; border-radius:0; }
        .vacio { color:var(--tenue); font-size:1.05rem; text-align:center; padding:2rem 0; }

        /* ── Carga por técnico ────────────────────────────────────────────── */
        .tec-cols { display:grid; grid-template-columns:1fr 1fr; gap:.9rem; height:100%; }
        .tec-col h4 { font-family:var(--f-display); font-size:1rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--muted);
                      display:flex; justify-content:space-between; border-bottom:1px solid var(--line); padding-bottom:.25rem; margin-bottom:.35rem; }
        .tec-col h4 b { color:var(--txt); font-family:var(--f-mono); }
        .tec-col h4.otro { margin-top:.9rem; }
        .tec { display:grid; grid-template-columns:8.6rem 1fr 2.4rem; gap:.45rem; align-items:center; height:1.8rem; font-size:.95rem; }
        .tec .n { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .tec .barra { display:flex; height:1.15rem; background:rgba(255,255,255,.04); border-radius:2px; overflow:hidden; }
        .tec .barra > u { display:block; height:100%; transition:width .8s ease; }
        .tec .t { text-align:right; font-family:var(--f-mono); font-weight:700; font-size:1.05rem; }
        .tec.cargado .t { color:var(--naranjo); }
        .t-d1 { background:var(--t-d1); } .t-d3 { background:var(--t-d3); } .t-d7 { background:var(--t-d7); } .t-d30 { background:var(--t-d30); } .t-mas { background:var(--t-mas); }

        /* ── Sin asignar ──────────────────────────────────────────────────── */
        .sa { display:grid; grid-template-columns:4.6rem 1fr 7.2rem; gap:.7rem; align-items:center; padding:.42rem 0; border-bottom:1px solid rgba(255,255,255,.05); }
        .sa .id { font-family:var(--f-mono); color:var(--muted); font-size:1rem; }
        .sa .ti { font-size:1.08rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .sa .me { font-size:.85rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-top:.1rem; }
        .sa .es { text-align:right; font-family:var(--f-mono); font-weight:700; font-size:1.2rem; }
        .sa .es small { display:block; font-size:.72rem; color:var(--muted); font-weight:400; font-family:Roboto,system-ui,sans-serif; }
        .sa[data-n="0"] .es { color:var(--ok); } .sa[data-n="1"] .es { color:var(--warn); }
        .sa[data-n="2"] .es { color:var(--naranjo); } .sa[data-n="3"] .es { color:var(--alarm); }
        .chip { display:inline-block; font-size:.72rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; padding:.05rem .35rem; border-radius:2px; margin-right:.35rem; vertical-align:.08rem; }
        .chip.incidente { background:rgba(224,65,63,.18); color:#ff8a88; } .chip.solicitud { background:rgba(60,194,255,.15); color:var(--azul); }
        .nuevo-in { animation:entra 1.2s cubic-bezier(.2,.8,.2,1); }
        @keyframes entra { 0% { transform:translateX(30%); opacity:0; background:rgba(var(--hud-rgb),.35); } 60% { transform:none; opacity:1; } 100% { background:transparent; } }

        /* ── Actividad ────────────────────────────────────────────────────── */
        .ev { display:grid; grid-template-columns:2.3rem 1fr 4.8rem; gap:.6rem; align-items:center; padding:.36rem 0; border-bottom:1px solid rgba(255,255,255,.05); }
        .ev .ic { width:2.1rem; height:2.1rem; border-radius:50%; display:grid; place-items:center; font-size:1rem; font-weight:700; }
        .ev[data-t="nuevo"] .ic { background:rgba(60,194,255,.16); color:var(--azul); }
        .ev[data-t="solucion"] .ic { background:rgba(19,211,137,.16); color:var(--ok); }
        .ev[data-t="seguimiento"] .ic { background:rgba(185,163,240,.14); color:var(--violeta); }
        .ev[data-t="tarea"] .ic { background:rgba(255,215,3,.12); color:var(--warn); }
        .ev .ti { font-size:1.02rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .ev .ti b { font-weight:600; }
        .ev .me { font-size:.85rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-top:.08rem; }
        .ev .cu { text-align:right; font-size:.9rem; color:var(--muted); font-family:var(--f-mono); }

        /* ── Áreas y antigüedad ───────────────────────────────────────────── */
        .area-f { margin-bottom:.75rem; }
        .area-f .cab-a { display:flex; justify-content:space-between; font-size:1rem; margin-bottom:.25rem; gap:.5rem; }
        .area-f .cab-a span { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .area-f .cab-a b { font-family:var(--f-mono); }
        .area-f .cab-a em { font-style:normal; color:var(--ok); font-family:var(--f-mono); font-size:.9rem; margin-left:.4rem; }
        /* Cuántos incidentes y solicitudes, no solo el total. */
        .area-f .cab-a .nums { flex:none; display:flex; align-items:baseline; gap:.55rem; font-family:var(--f-mono); }
        .area-f .cab-a .ni, .area-f .cab-a .ns { font-size:.9rem; font-weight:700; }
        .area-f .cab-a .ni { color:#ff8a88; } .area-f .cab-a .ns { color:var(--azul); }
        .area-f .cab-a .ni small, .area-f .cab-a .ns small { font-family:Roboto,system-ui,sans-serif; font-weight:400; font-size:.72rem; margin-left:.12rem; opacity:.85; }
        .area-f .cab-a .nums b { font-size:1.05rem; min-width:2.4rem; text-align:right; }
        .area-f .barra { display:flex; height:.9rem; background:rgba(255,255,255,.04); border-radius:2px; overflow:hidden; }
        .area-f .barra u { display:block; height:100%; transition:width .8s ease; }
        .u-inc { background:#e0413f; } .u-sol { background:var(--azul); }
        .antig { display:flex; align-items:flex-end; gap:.6rem; height:calc(100% - 2.6rem); }
        .antig .col { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:flex-end; height:100%; }
        .antig .col b { font-family:var(--f-mono); font-size:1.25rem; margin-bottom:.2rem; }
        .antig .col u { display:block; width:100%; border-radius:2px 2px 0 0; transition:height .8s ease; min-height:2px; }
        .antig .col span { font-size:.8rem; color:var(--muted); margin-top:.3rem; white-space:nowrap; }
        .pie-antig { font-size:.9rem; color:var(--muted); margin-top:.5rem; display:flex; justify-content:space-between; }
        .pie-antig b { color:var(--naranjo); font-family:var(--f-mono); }

        /* ── Resolución: mes contra mes anterior ───────────────────────────
           Cada tarjeta: el valor del mes, la diferencia y dos barras (este mes
           y el anterior) en la misma escala. En las tasas, una marca en 100 %. */
        .cmp { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); grid-template-rows:1fr 1fr; gap:.6rem; height:100%; }
        .cm { background:rgba(255,255,255,.025); border:1px solid rgba(255,255,255,.06); border-radius:.35rem; padding:.55rem .75rem .5rem;
              display:flex; flex-direction:column; min-width:0; min-height:0; }
        .cm h5 { font-size:.95rem; font-weight:600; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .cm .cm-v { display:flex; align-items:baseline; gap:.7rem; margin:.1rem 0 .35rem; }
        .cm .cm-v b { font-family:var(--f-mono); font-size:2.6rem; font-weight:700; line-height:1; }
        .cm .cm-v b small { font-size:1.1rem; color:var(--muted); margin-left:.15rem; }
        .cm .cm-v .dl { font-family:var(--f-mono); font-size:1rem; font-weight:700; white-space:nowrap; }
        .dl.bien { color:var(--ok); } .dl.mal { color:var(--naranjo); } .dl.igual { color:var(--muted); }
        .cm-b { display:grid; grid-template-columns:2.6rem 1fr 4.4rem; gap:.45rem; align-items:center; height:1.25rem; font-size:.82rem; }
        .cm-b span { color:var(--muted); text-transform:uppercase; letter-spacing:.04em; font-size:.72rem; }
        .cm-b i { position:relative; height:.7rem; background:rgba(255,255,255,.05); border-radius:1rem; overflow:visible; }
        .cm-b i u { position:absolute; inset:0 auto 0 0; border-radius:1rem; background:var(--azul); transition:width .9s cubic-bezier(.2,.8,.2,1); }
        .cm-b.ant i u { background:#55616c; }
        .cm-b i s { position:absolute; top:-.25rem; bottom:-.25rem; width:2px; margin-left:-1px; background:rgba(255,255,255,.55); }
        .cm-b em { font-style:normal; font-family:var(--f-mono); text-align:right; white-space:nowrap; }
        .cm-b.ant em { color:var(--muted); }
        .cm p { margin-top:auto; padding-top:.3rem; font-size:.8rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .cm p b { color:var(--txt); font-family:var(--f-mono); font-weight:600; }

        /* ── ¿Lo que entró ya se resolvió? ────────────────────────────────── */
        .coh-res { display:flex; align-items:baseline; gap:1.4rem; flex-wrap:nowrap; white-space:nowrap; overflow:hidden;
                   padding-bottom:.45rem; margin-bottom:.4rem; border-bottom:1px solid rgba(255,255,255,.06); font-size:.95rem; color:var(--muted); }
        .coh-res b { font-family:var(--f-mono); color:var(--txt); font-size:1.25rem; }
        .coh-res .ok b { color:var(--ok); } .coh-res .pe b { color:var(--naranjo); }
        .coh-res .tipo { margin-left:auto; display:flex; gap:1rem; font-size:.85rem; }
        .coh-res .tipo b { font-size:1rem; }
        .coh { display:grid; grid-template-columns:repeat(var(--n, 8), minmax(0, 1fr)); gap:.6rem; height:calc(100% - 3rem); }
        .coh .sem { display:flex; flex-direction:column; align-items:center; min-height:0; }
        .coh .pct { font-family:var(--f-mono); font-size:1.2rem; font-weight:700; line-height:1.2; }
        .coh .pct.bajo { color:var(--naranjo); }
        .coh .pila { flex:1; width:72%; display:flex; flex-direction:column; justify-content:flex-end; min-height:0; margin:.2rem 0 .3rem; }
        .coh .pila > u { display:flex; align-items:center; justify-content:center; font-family:var(--f-mono); font-size:.85rem; font-weight:700;
                         color:#0d1a14; text-decoration:none; overflow:hidden; transition:height .9s cubic-bezier(.2,.8,.2,1); }
        .coh .pila .pe { background:var(--naranjo); border-radius:3px 3px 0 0; }
        .coh .pila .ok { background:var(--ok); }
        .coh .pila .pe + .ok { border-radius:0; }
        .coh .pila .ok:first-child { border-radius:3px 3px 0 0; }
        .coh .et { font-size:.78rem; color:var(--muted); white-space:nowrap; }
        .coh .tot { font-size:.75rem; color:var(--tenue); font-family:var(--f-mono); }
        .coh .sem.actual .et { color:var(--warn); font-weight:700; }
        .coh .sem.actual .pila { outline:1px dashed rgba(255,215,3,.5); outline-offset:3px; }

        /* ── Temas del mes ────────────────────────────────────────────────── */
        .tm { display:grid; grid-template-columns:minmax(0, 1fr) 2.6rem 5.4rem; gap:.6rem; align-items:center; padding:.3rem 0;
              border-bottom:1px solid rgba(255,255,255,.05); }
        .tm .ti { font-size:.98rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .tm .me { font-size:.78rem; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-top:.05rem; }
        .tm .me b { color:var(--naranjo); font-weight:600; }
        .tm .n { font-family:var(--f-mono); font-size:1.35rem; font-weight:700; text-align:right; }
        .tm .dl { text-align:right; font-size:.9rem; }
        .tm .dl small { display:block; font-family:Roboto,system-ui,sans-serif; font-weight:400; font-size:.72rem; color:var(--muted); }
        .tm .dl.nuevo { color:var(--warn); }

        /* ── Mes y podio ──────────────────────────────────────────────────── */
        .mes { display:grid; grid-template-columns:repeat(3, 1fr); gap:1.1rem 1rem; }
        .mes .m h5 { font-size:.95rem; color:var(--muted); font-weight:400; white-space:nowrap; }
        .mes .m b { display:block; font-family:var(--f-mono); font-size:2.3rem; line-height:1.15; }
        .mes .m b small { font-size:.95rem; color:var(--muted); }
        .mes .m span { font-size:.8rem; color:var(--muted); font-family:var(--f-mono); }
        .mes .m span.bien { color:var(--ok); } .mes .m span.mal { color:var(--naranjo); }
        /* Podio de escalones por país: 2º · 1º · 3º, como en una premiación.
           Llena el alto del panel; el ancho lo gana quitándoselo al resumen del mes. */
        .doble.mes-podio { grid-template-columns:1fr 1.3fr; }
        .podio { display:grid; grid-template-columns:1fr 1fr; gap:1rem; height:100%; }
        .podio .pais { display:flex; flex-direction:column; min-width:0; }
        .podio h4 { font-family:var(--f-display); font-size:1rem; letter-spacing:.1em; text-transform:uppercase; color:var(--muted); margin-bottom:.2rem; }
        .escalones { flex:1; display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:.35rem; align-items:end; min-height:0; }
        .esc { display:flex; flex-direction:column; align-items:center; min-width:0; }
        .esc .av { width:3.6rem; height:3.6rem; border-radius:50%; display:grid; place-items:center; font-size:1.25rem; font-weight:700;
                   color:#fff; position:relative; box-shadow:0 .3rem .8rem rgba(0,0,0,.45); }
        .esc .n { margin:.35rem 0 .3rem; max-width:100%; font-size:1.05rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .esc .bloque { width:100%; border-radius:.35rem .35rem 0 0; display:flex; flex-direction:column; align-items:center; justify-content:flex-start;
                       padding-top:.45rem; gap:.1rem; border:1px solid var(--m-bd); border-bottom:0;
                       background:linear-gradient(180deg, var(--m-bg), rgba(255,255,255,.02)); transform-origin:bottom; }
        .esc .bloque .p { font-family:var(--f-display); font-size:1.35rem; font-weight:700; color:var(--m); line-height:1; }
        .esc .bloque .t { font-family:var(--f-mono); font-size:2.1rem; font-weight:700; line-height:1.05; }
        .esc .bloque small { font-size:.75rem; color:var(--muted); }
        .esc.s1 .bloque { height:7.6rem; } .esc.s2 .bloque { height:5.6rem; } .esc.s3 .bloque { height:4.2rem; }
        .esc.s1 .av { width:4.4rem; height:4.4rem; font-size:1.5rem; }
        .esc.oro    { --m:#ffd54a; --m-bg:rgba(255,213,74,.22);  --m-bd:rgba(255,213,74,.55); }
        .esc.plata  { --m:#cfd8dc; --m-bg:rgba(207,216,220,.16); --m-bd:rgba(207,216,220,.4); }
        .esc.bronce { --m:#d7925a; --m-bg:rgba(215,146,90,.18);  --m-bd:rgba(215,146,90,.45); }
        .esc.libre .bloque { --m-bd:var(--line); --m-bg:rgba(255,255,255,.03); }
        .esc.s3 .bloque .t { font-size:1.7rem; }
        .esc.s3 .bloque small { display:none; }

        /* ── Aviso de ticket nuevo ────────────────────────────────────────── */
        .aviso { position:fixed; left:50%; top:9rem; transform:translate(-50%, -150%); opacity:0; z-index:50; width:min(92vw, 78rem);
                 background:linear-gradient(180deg, #16303d, #11232d); border:2px solid var(--azul); border-radius:.6rem; padding:1.4rem 1.8rem;
                 box-shadow:0 1.5rem 4rem rgba(0,0,0,.6), 0 0 0 .4rem rgba(60,194,255,.12); display:grid; grid-template-columns:5rem 1fr; gap:1.4rem; align-items:center;
                 transition:transform .55s cubic-bezier(.2,.8,.2,1.1), opacity .4s; }
        .aviso.ver { transform:translate(-50%, 0); opacity:1; }
        .aviso.incidente { border-color:#e0413f; background:linear-gradient(180deg, #3a1b1d, #261315); box-shadow:0 1.5rem 4rem rgba(0,0,0,.6), 0 0 0 .4rem rgba(224,65,63,.15); }
        .aviso .ico { width:5rem; height:5rem; border-radius:50%; display:grid; place-items:center; font-size:2.6rem; background:rgba(60,194,255,.18); color:var(--azul); }
        .aviso.incidente .ico { background:rgba(224,65,63,.2); color:#ff8a88; }
        .aviso small { font-family:var(--f-display); font-size:1.1rem; letter-spacing:.12em; text-transform:uppercase; color:var(--muted); }
        .aviso h3 { font-size:2.3rem; font-weight:700; line-height:1.15; margin:.2rem 0 .35rem; }
        .aviso p { font-size:1.25rem; color:var(--muted); }
        .aviso p b { color:var(--txt); }

        /* ══ Capa de efectos ══════════════════════════════════════════════════
           Solo transform, opacity y fondos: la TV los anima con la GPU sin
           castigar el procesador. Se apagan si el sistema pide menos movimiento. */

        /* Fondo vivo: grilla técnica que se desliza y dos auroras que respiran. */
        body::before { content:''; position:fixed; inset:-4rem; z-index:-2; pointer-events:none;
            background-image:linear-gradient(rgba(var(--hud-rgb),.045) 1px, transparent 1px), linear-gradient(90deg, rgba(var(--hud-rgb),.045) 1px, transparent 1px);
            background-size:4rem 4rem; animation:grilla-fondo 40s linear infinite; }
        @keyframes grilla-fondo { to { transform:translate(4rem, 4rem); } }
        body::after { content:''; position:fixed; inset:0; z-index:-1; pointer-events:none;
            background:radial-gradient(60rem 40rem at 12% 8%, rgba(60,194,255,.10), transparent 70%),
                       radial-gradient(55rem 40rem at 88% 92%, rgba(var(--hud-rgb),.09), transparent 70%);
            animation:aurora 14s ease-in-out infinite alternate; }
        @keyframes aurora { 0% { opacity:.55; transform:scale(1); } 100% { opacity:1; transform:scale(1.08); } }
        html, body { background:transparent; } html { background:var(--bg); }

        /* Paneles de vidrio, con esquinas HUD que se encienden. */
        .panel, .kpi { background:linear-gradient(180deg, rgba(35,43,51,.94), rgba(24,30,36,.94)); }
        .panel::before, .panel::after { content:''; position:absolute; width:1.1rem; height:1.1rem; pointer-events:none; z-index:2;
            border:2px solid rgba(var(--hud-rgb),.55); animation:esquina 4s ease-in-out infinite; }
        .panel::before { top:-1px; left:-1px; border-right:none; border-bottom:none; }
        .panel::after { bottom:-1px; right:-1px; border-left:none; border-top:none; animation-delay:2s; }
        @keyframes esquina { 0%,100% { opacity:.35; } 50% { opacity:1; } }

        /* Título de panel con una línea de luz que lo recorre. */
        .panel > h2 { position:relative; overflow:hidden; background:linear-gradient(90deg, rgba(var(--hud-rgb),.10), var(--panel-2) 40%); }
        .panel > h2::after { content:''; position:absolute; left:0; bottom:0; height:2px; width:30%;
            background:linear-gradient(90deg, transparent, rgba(var(--hud-rgb),.9), transparent); animation:barrido 6s ease-in-out infinite; }
        @keyframes barrido { 0% { transform:translateX(-100%); } 60%,100% { transform:translateX(430%); } }

        /* Entrada escalonada al cargar. */
        .aparece { animation:aparece .8s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 70ms); }
        @keyframes aparece { from { opacity:0; transform:translateY(1.2rem) scale(.98); } to { opacity:1; transform:none; } }

        /* EN VIVO: onda de radar. */
        .vivo i { position:relative; }
        .vivo i::after { content:''; position:absolute; inset:0; border-radius:50%; border:2px solid var(--alarm); animation:radar 1.8s ease-out infinite; }
        @keyframes radar { from { transform:scale(1); opacity:.9; } to { transform:scale(3.2); opacity:0; } }
        .cab .marca { animation:marca 3s ease-in-out infinite; }
        @keyframes marca { 0%,100% { box-shadow:0 0 0 0 rgba(var(--hud-rgb),.0); } 50% { box-shadow:0 0 1.2rem .1rem rgba(var(--hud-rgb),.45); } }
        .reloj b { text-shadow:0 0 1rem rgba(var(--hud-rgb),.35); }
        .reloj .sep { animation:latido 1s steps(1) infinite; }

        /* Barra de próxima actualización, bajo la cabecera. */
        .refresco { height:2px; flex:none; background:rgba(255,255,255,.04); overflow:hidden; }
        .refresco i { display:block; height:100%; width:100%; transform-origin:left; transform:scaleX(0);
            background:linear-gradient(90deg, rgba(var(--hud-rgb),.2), var(--ok)); box-shadow:0 0 .6rem var(--ok); }
        .refresco i.corre { animation:refresco var(--dur, 30s) linear forwards; }
        @keyframes refresco { from { transform:scaleX(0); } to { transform:scaleX(1); } }

        /* Indicadores: brillo que pasa, borde que late y destello al cambiar. */
        .kpi::after { content:''; position:absolute; top:0; bottom:0; width:40%; left:0; pointer-events:none;
            background:linear-gradient(100deg, transparent, rgba(255,255,255,.06), transparent);
            transform:translateX(-120%); animation:brillo 9s ease-in-out infinite; animation-delay:calc(var(--i, 0) * .45s); }
        @keyframes brillo { 0%,70% { transform:translateX(-120%); } 100% { transform:translateX(320%); } }
        .kpi::before { content:''; position:absolute; left:0; right:0; top:0; height:2px; background:var(--k, var(--line));
            box-shadow:0 0 1rem var(--k, transparent); opacity:.8; animation:borde-kpi 3s ease-in-out infinite; animation-delay:calc(var(--i, 0) * .3s); }
        @keyframes borde-kpi { 50% { opacity:.35; } }
        .kpi .v { transition:transform .3s; }
        .kpi.destello .v { animation:salto .7s cubic-bezier(.3,1.6,.5,1); }
        @keyframes salto { 30% { transform:scale(1.12); } }
        .kpi.destello { animation:destello 1.6s ease-out; }
        .kpi.alerta { animation:alerta-kpi 1.8s ease-in-out infinite; }
        @keyframes alerta-kpi { 0%,100% { box-shadow:inset 0 0 0 1px rgba(255,50,50,.25), 0 0 0 0 rgba(255,50,50,0); }
                                50% { box-shadow:inset 0 0 0 1px rgba(255,50,50,.7), 0 0 1.6rem .1rem rgba(255,50,50,.35); } }
        .kpi.alerta .v { text-shadow:0 0 1.2rem rgba(255,50,50,.55); }
        .kpi .flecha { display:inline-block; animation:flota 1.6s ease-in-out infinite; }
        @keyframes flota { 50% { transform:translateY(-.2rem); } }

        /* Barras con reflejo que corre y crecimiento al entrar. */
        .inicio .tec .barra > u, .inicio .area-f .barra u { animation:crece-x 1.1s cubic-bezier(.2,.8,.2,1) both; transform-origin:left; }
        @keyframes crece-x { from { transform:scaleX(0); } }
        .tec .barra::after, .area-f .barra::after { content:''; position:absolute; inset:0; pointer-events:none;
            background:linear-gradient(90deg, transparent, rgba(255,255,255,.13), transparent); width:30%; transform:translateX(-100%);
            animation:reflejo 5s ease-in-out infinite; animation-delay:calc(var(--i, 0) * 120ms); }
        .tec .barra, .area-f .barra { position:relative; }
        @keyframes reflejo { 0%,55% { transform:translateX(-100%); } 100% { transform:translateX(400%); } }
        .inicio .tec { animation:aparece .7s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 35ms); border-radius:3px; }
        .tec.cargado .t { animation:latido-txt 2.2s ease-in-out infinite; }
        @keyframes latido-txt { 50% { text-shadow:0 0 .8rem rgba(255,132,0,.8); } }
        .tec.cambio { animation:fila-cambio 1.6s ease-out; }
        @keyframes fila-cambio { 0% { background:rgba(var(--hud-rgb),.3); } 100% { background:transparent; } }

        /* Esperando técnico: lo que lleva más de un día respira en rojo. */
        .inicio .sa { animation:aparece .6s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 60ms); }
        .sa[data-n="3"] .es { animation:respira-rojo 2s ease-in-out infinite; }
        @keyframes respira-rojo { 50% { text-shadow:0 0 1rem rgba(255,50,50,.9); opacity:.75; } }
        .sa[data-n="0"] { background:linear-gradient(90deg, rgba(19,211,137,.08), transparent 60%); }
        .sa[data-n="0"] .id { color:var(--ok); }

        /* Actividad: el evento más reciente tiene un halo que late. */
        .inicio .ev { animation:aparece .6s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 45ms); }
        .ev .ic { position:relative; }
        .ev.reciente .ic::after { content:''; position:absolute; inset:0; border-radius:50%; border:2px solid currentColor; animation:radar 2s ease-out infinite; }

        /* Antigüedad: columnas que suben; la de más de 30 días con brillo de alerta. */
        .inicio .antig .col u { animation:crece-y 1.2s cubic-bezier(.2,.8,.2,1) both; transform-origin:bottom; }
        .inicio .antig .col:nth-child(2) u { animation-delay:.08s; } .inicio .antig .col:nth-child(3) u { animation-delay:.16s; }
        .inicio .antig .col:nth-child(4) u { animation-delay:.24s; } .inicio .antig .col:nth-child(5) u { animation-delay:.32s; }
        @keyframes crece-y { from { transform:scaleY(0); } }
        .antig .col:last-child u { box-shadow:0 0 1.4rem rgba(224,65,63,.55); animation:brillo-rojo 2.4s ease-in-out infinite; }
        .inicio .antig .col:last-child u { animation:crece-y 1.2s cubic-bezier(.2,.8,.2,1) .32s both, brillo-rojo 2.4s ease-in-out 1.6s infinite; }
        @keyframes brillo-rojo { 50% { box-shadow:0 0 2.4rem rgba(224,65,63,.9); filter:brightness(1.2); } }

        /* Análisis: las tarjetas y las columnas entran en cascada; las barras crecen. */
        .inicio .cm, .inicio .tm { animation:aparece .7s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 70ms); }
        .inicio .cm-b i u { animation:crece-x 1.1s cubic-bezier(.2,.8,.2,1) both; transform-origin:left; animation-delay:calc(var(--i, 0) * 70ms + 200ms); }
        .inicio .coh .pila { animation:crece-y 1.1s cubic-bezier(.2,.8,.2,1) both; transform-origin:bottom; animation-delay:calc(var(--i, 0) * 60ms); }
        .coh .sem.actual .pe { animation:pendiente-late 2.4s ease-in-out infinite; }
        @keyframes pendiente-late { 50% { opacity:.6; } }

        /* Podio: el primer lugar con aro dorado que gira. */
        .inicio .esc .bloque { animation:sube .8s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 120ms); }
        .inicio .esc .av, .inicio .esc .n { animation:aparece .7s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 120ms + 350ms); }
        @keyframes sube { from { transform:scaleY(0); opacity:0; } to { transform:none; opacity:1; } }
        .esc.primero .av::before { content:''; position:absolute; inset:-.3rem; border-radius:50%; z-index:-1;
            background:conic-gradient(#ffd54a, transparent 30%, #ffd54a 50%, transparent 80%, #ffd54a); animation:gira 3s linear infinite; }
        @keyframes gira { to { transform:rotate(360deg); } }
        .esc.primero .bloque .t { color:#ffd54a; text-shadow:0 0 .8rem rgba(255,213,74,.5); }

        /* Mes: los números entran contando. */
        .inicio .mes .m { animation:aparece .7s cubic-bezier(.2,.8,.2,1) both; animation-delay:calc(var(--i, 0) * 80ms); }

        /* Aviso: onda expansiva, borde de pantalla que destella y entrada con rebote. */
        .aviso .ico { position:relative; }
        .aviso.ver .ico::before, .aviso.ver .ico::after { content:''; position:absolute; inset:0; border-radius:50%; border:3px solid currentColor; animation:onda 1.6s ease-out infinite; }
        .aviso.ver .ico::after { animation-delay:.8s; }
        @keyframes onda { from { transform:scale(1); opacity:.9; } to { transform:scale(2.4); opacity:0; } }
        .aviso.ver { animation:aviso-late 1.2s ease-in-out infinite; }
        @keyframes aviso-late { 50% { box-shadow:0 1.5rem 4rem rgba(0,0,0,.6), 0 0 0 .8rem rgba(60,194,255,.18); } }
        .aviso.incidente.ver { animation-name:aviso-late-rojo; }
        @keyframes aviso-late-rojo { 50% { box-shadow:0 1.5rem 4rem rgba(0,0,0,.6), 0 0 0 .8rem rgba(224,65,63,.28); } }
        .marco-alerta { position:fixed; inset:0; pointer-events:none; z-index:49; opacity:0; box-shadow:inset 0 0 6rem 1rem rgba(60,194,255,.55); }
        .marco-alerta.incidente { box-shadow:inset 0 0 6rem 1rem rgba(224,65,63,.6); }
        .marco-alerta.ver { animation:marco 1.1s ease-in-out 4; }
        @keyframes marco { 50% { opacity:1; } }

        /* Confeti sobrio cuando el balance del día se pone positivo. */
        .chispa { position:fixed; width:.5rem; height:.9rem; z-index:60; pointer-events:none; border-radius:1px; animation:chispa 1.8s cubic-bezier(.2,.6,.4,1) forwards; }
        @keyframes chispa { to { transform:translate(var(--dx), var(--dy)) rotate(var(--r)); opacity:0; } }

        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation:none !important; transition:none !important; } }
    </style>
</head>
<body class="inicio">
<div class="pantalla">
    <header class="cab">
        {{-- Logo de Admin → Configuración; sin logo, el ícono de respaldo. --}}
        @if(!empty($appLogo))
            <img class="logo" src="{{ $appLogo }}" alt="Logo" onerror="this.replaceWith(Object.assign(document.createElement('div'), {className:'marca', innerHTML:'&#9742;'}))">
        @else
            <div class="marca">&#9742;</div>
        @endif
        <div>
            <h1>Helpdesk Unifrutti</h1>
            <div class="sub">Mesa de ayuda · Asistencia GLPI</div>
        </div>
        <span class="vivo"><i></i>EN VIVO</span>
        <div class="der">
            @unless($modoTv)
                <a href="{{ route('asistencia.ranking') }}">&larr; Volver</a>
                @if($urlTv)<a href="{{ $urlTv }}" target="_blank" rel="noopener">Enlace TV</a>@endif
            @endunless
            <div class="estado-api" id="estado-api"><i></i><span>conectando…</span></div>
            <button type="button" class="btn-sonido" id="btn-sonido">Activar sonido</button>
            <div class="reloj"><b id="reloj">--:--:--</b><span id="fecha"></span></div>
        </div>
    </header>
    <div class="refresco"><i id="refresco"></i></div>

    <section class="kpis">
        <div class="kpi" id="k-cola" style="--k:var(--azul)"><h3>En cola</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-sin" style="--k:var(--warn)"><h3>Sin asignar</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-curso" style="--k:var(--violeta)"><h3>En curso</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-creados" style="--k:var(--azul)"><h3>Entraron hoy</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-soluc" style="--k:var(--ok)"><h3>Solucionados hoy</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-balance" style="--k:var(--line)"><h3>Balance del día</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-estanc" style="--k:var(--naranjo)"><h3>Sin movimiento 7 d</h3><div class="v mono">–</div><div class="d"></div></div>
        <div class="kpi" id="k-resol" style="--k:var(--line)"><h3>Resolución media</h3><div class="v mono">–</div><div class="d"></div></div>
    </section>

    <main class="grilla">
        <section class="panel" style="grid-area:res">
            <h2>Resolución · <span id="res-mes">mes</span> <span class="extra" id="res-extra">vs. mismo tramo del mes anterior</span></h2>
            <div class="cuerpo"><div class="cmp" id="cmp"></div></div>
        </section>

        <section class="panel" style="grid-area:coh">
            <h2>¿Lo que entró ya se resolvió?
                <span class="extra leyenda">
                    <span>por semana de llegada</span>
                    <span><i style="background:var(--ok)"></i>Resueltos</span>
                    <span><i style="background:var(--naranjo)"></i>Pendientes</span>
                </span>
            </h2>
            <div class="cuerpo"><div class="coh-res" id="coh-res"></div><div class="coh" id="coh"></div></div>
        </section>

        <section class="panel" style="grid-area:tec">
            <h2>Carga por técnico
                <span class="extra leyenda">
                    <span><i class="t-d1"></i>&lt;1 d</span><span><i class="t-d3"></i>1–3 d</span><span><i class="t-d7"></i>3–7 d</span>
                    <span><i class="t-d30"></i>7–30 d</span><span><i class="t-mas"></i>&gt;30 d</span>
                </span>
            </h2>
            <div class="cuerpo"><div class="tec-cols" id="tecnicos"></div></div>
        </section>

        <section class="panel" style="grid-area:cola">
            <h2>Esperando técnico <span class="extra" id="sa-extra"></span></h2>
            <div class="cuerpo" id="sin-asignar"></div>
        </section>

        <section class="panel" style="grid-area:act">
            <h2>Actividad reciente <span class="extra">últimas 24 h</span></h2>
            <div class="cuerpo" id="actividad"></div>
        </section>

        <div class="doble" style="grid-area:abajo1">
            <section class="panel">
                <h2>Cola por área
                    <span class="extra leyenda"><span><i class="u-inc"></i>Incid.</span><span><i class="u-sol"></i>Solic.</span></span>
                </h2>
                <div class="cuerpo" id="areas"></div>
            </section>
            <section class="panel">
                <h2>Antigüedad de la cola</h2>
                <div class="cuerpo"><div class="antig" id="antig"></div><div class="pie-antig" id="pie-antig"></div></div>
            </section>
        </div>

        <section class="panel" style="grid-area:temas">
            <h2>Temas del mes <span class="extra">vs. mismo tramo del mes anterior</span></h2>
            <div class="cuerpo" id="temas"></div>
        </section>

        <div class="doble mes-podio" style="grid-area:abajo3">
            <section class="panel">
                <h2><span id="mes-nombre">Mes</span> <span class="extra">vs. mismo tramo mes anterior</span></h2>
                <div class="cuerpo"><div class="mes" id="mes"></div></div>
            </section>
            <section class="panel">
                <h2>Podio del mes</h2>
                <div class="cuerpo"><div class="podio" id="podio"></div></div>
            </section>
        </div>
    </main>
</div>

<div class="marco-alerta" id="marco-alerta"></div>
<div class="aviso" id="aviso">
    <div class="ico" id="aviso-ico">+</div>
    <div>
        <small id="aviso-sup">Nuevo ticket</small>
        <h3 id="aviso-tit"></h3>
        <p id="aviso-det"></p>
    </div>
</div>

<script>
(() => {
    const URL_ESTADO = @json($urlEstado);
    const INTERVALO  = 30000;
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
    const fmt = n => Number(n ?? 0).toLocaleString('es-CL');
    const ahoraS = () => Math.floor(Date.now() / 1000);
    const DIAS = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];
    const TRAMOS = { d1:'< 1 d', d3:'1–3 d', d7:'3–7 d', d30:'7–30 d', mas:'> 30 d' };

    /* ── Reloj ────────────────────────────────────────────────────────────── */
    function reloj() {
        const d = new Date();
        $('reloj').textContent = d.toLocaleTimeString('es-CL', { hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false });
        const f = d.toLocaleDateString('es-CL', { weekday:'long', day:'numeric', month:'long' });
        $('fecha').textContent = f.charAt(0).toUpperCase() + f.slice(1);
    }
    reloj(); setInterval(reloj, 1000);

    /* ── Tiempos ──────────────────────────────────────────────────────────── */
    function duracion(seg) {
        seg = Math.max(0, seg);
        const d = Math.floor(seg / 86400), h = Math.floor(seg % 86400 / 3600), m = Math.floor(seg % 3600 / 60);
        if (d > 0) return `${d} d ${h} h`;
        if (h > 0) return `${h} h ${String(m).padStart(2, '0')} m`;
        return `${m} min`;
    }
    function hace(ts) {
        const s = ahoraS() - ts;
        if (s < 60) return 'ahora';
        if (s < 3600) return `${Math.floor(s / 60)} min`;
        if (s < 86400) return `${Math.floor(s / 3600)} h`;
        return `${Math.floor(s / 86400)} d`;
    }
    // Semáforo de espera sin técnico: < 1 h, < 4 h, < 1 día, más.
    const nivelEspera = s => s < 3600 ? 0 : s < 14400 ? 1 : s < 86400 ? 2 : 3;

    /* ── Indicadores ──────────────────────────────────────────────────────── */
    // Los números enteros cuentan desde su valor anterior (desde cero al abrir).
    const suave = t => 1 - Math.pow(1 - t, 3);
    function contar(nodo, desde, hasta, conSigno) {
        const ini = performance.now(), dur = 1100;
        const escribir = n => nodo.textContent = (conSigno && n > 0 ? '+' : '') + n.toLocaleString('es-CL');
        cancelAnimationFrame(nodo._raf);
        const paso = ahora => {
            const t = Math.min(1, (ahora - ini) / dur);
            escribir(Math.round(desde + (hasta - desde) * suave(t)));
            if (t < 1) nodo._raf = requestAnimationFrame(paso);
        };
        nodo._raf = requestAnimationFrame(paso);
    }
    function kpi(id, valor, detalle, opciones = {}) {
        const el = $(id);
        const texto = String(valor);
        const v = el.querySelector('.v');
        const antes = v.dataset.valor;
        if (antes !== undefined && antes !== texto && opciones.destello !== false) {
            el.classList.remove('destello'); void el.offsetWidth; el.classList.add('destello');
        }
        v.dataset.valor = texto;
        const num = Number(texto.replace(/\./g, '').replace('+', ''));
        if (opciones.html === undefined && /^[+-]?[\d.]+$/.test(texto) && !isNaN(num)) {
            const previo = antes !== undefined ? Number(antes.replace(/\./g, '').replace('+', '')) : 0;
            if (previo !== num || antes === undefined) contar(v, isNaN(previo) ? 0 : previo, num, texto.startsWith('+'));
        } else {
            v.innerHTML = opciones.html ?? esc(texto);
        }
        el.querySelector('.d').innerHTML = detalle;
        el.classList.toggle('alerta', !!opciones.alerta);
    }
    function comparar(hoy, ayer, mayorEsMalo) {
        const dif = hoy - ayer;
        if (dif === 0) return `igual que ayer <b>${ayer}</b>`;
        const clase = (dif > 0) === mayorEsMalo ? 'sube' : 'baja';
        return `<span class="${clase}"><span class="flecha">${dif > 0 ? '▲' : '▼'}</span> ${Math.abs(dif)}</span> vs ayer a esta hora (<b>${ayer}</b>)`;
    }

    // Lluvia breve de chispas desde un elemento (el balance del día pasa a positivo).
    function chispas(el) {
        const r = el.getBoundingClientRect();
        const colores = ['#13d389', '#3cc2ff', '#ffd703', '#ffffff'];
        for (let i = 0; i < 36; i++) {
            const c = document.createElement('i');
            c.className = 'chispa';
            c.style.left = `${r.left + r.width / 2}px`; c.style.top = `${r.top + r.height / 2}px`;
            c.style.background = colores[i % colores.length];
            const ang = Math.random() * Math.PI * 2, dist = 80 + Math.random() * 220;
            c.style.setProperty('--dx', `${Math.cos(ang) * dist}px`);
            c.style.setProperty('--dy', `${Math.sin(ang) * dist + 120}px`);
            c.style.setProperty('--r', `${Math.random() * 720 - 360}deg`);
            document.body.appendChild(c);
            setTimeout(() => c.remove(), 1900);
        }
    }
    let balanceAntes = null;

    function pintarKpis(v, h) {
        const c = v.cola, hoy = v.hoy;
        kpi('k-cola', fmt(c.total), `Chile <b>${c.por_pais.chile}</b> · Perú <b>${c.por_pais.peru}</b>`);

        const masViejo = c.sin_tecnico_desde;
        const espera = masViejo ? ahoraS() - masViejo : 0;
        kpi('k-sin', fmt(c.sin_tecnico), masViejo ? `el más antiguo espera <b>${duracion(espera)}</b>` : 'todo tiene técnico',
            { alerta: c.sin_tecnico > 0 && espera > 14400 });

        kpi('k-curso', fmt(c.en_curso), `en espera <b>${c.espera}</b> · por cerrar <b>${c.por_cerrar}</b>`);
        kpi('k-creados', fmt(hoy.creados), comparar(hoy.creados, hoy.creados_ayer, true));
        kpi('k-soluc', fmt(hoy.solucionados), comparar(hoy.solucionados, hoy.solucionados_ayer, false));

        const bal = hoy.solucionados - hoy.creados;
        const elBal = $('k-balance');
        elBal.style.setProperty('--k', bal > 0 ? 'var(--ok)' : bal < 0 ? 'var(--naranjo)' : 'var(--line)');
        elBal.style.setProperty('--kv', bal > 0 ? 'var(--ok)' : bal < 0 ? 'var(--naranjo)' : 'var(--txt)');
        kpi('k-balance', (bal > 0 ? '+' : '') + bal, bal > 0 ? '<span class="bien"><span class="flecha">▼</span> la cola baja</span>' : bal < 0 ? '<span class="mal"><span class="flecha">▲</span> la cola crece</span>' : 'la cola se mantiene', { destello:false });
        if (balanceAntes !== null && balanceAntes <= 0 && bal > 0) chispas(elBal);
        balanceAntes = bal;

        const pct = c.total ? Math.round(c.estancados * 100 / c.total) : 0;
        kpi('k-estanc', fmt(c.estancados), `<b>${pct} %</b> de la cola sin cambios`);

        if (h && h.ok) {
            const a = h.mes.actual, b = h.mes.anterior;
            const dias = x => x == null ? '–' : (x >= 48 ? (x / 24).toFixed(1).replace('.', ',') : Math.round(x));
            const unidad = x => x == null ? '' : (x >= 48 ? 'd' : 'h');
            let det = 'sin datos del mes anterior';
            if (a.horas_resolucion != null && b.horas_resolucion != null) {
                const peor = a.horas_resolucion > b.horas_resolucion;
                det = `<span class="${peor ? 'mal' : 'bien'}">${peor ? '▲' : '▼'}</span> antes <b>${dias(b.horas_resolucion)} ${unidad(b.horas_resolucion)}</b> · ${h.mes.nombre.toLowerCase()}`;
            }
            kpi('k-resol', dias(a.horas_resolucion), det, { html: `${dias(a.horas_resolucion)}<small>${unidad(a.horas_resolucion)}</small>`, destello:false });
        }
    }

    /* ── Análisis ─────────────────────────────────────────────────────────── */
    // Horas → «18 h» o, desde 48 h, «6,1 d».
    const tiempo = x => x == null ? { v:'–', u:'' } : x >= 48 ? { v:(x / 24).toFixed(1).replace('.', ','), u:'d' } : { v:String(Math.round(x)), u:'h' };
    const pct = (a, b) => b ? Math.round(a * 100 / b) : null;
    // Diferencia entre este mes y el anterior: verde si mejora, naranjo si empeora.
    function diferencia(x, y, mayorEsBueno, unidad) {
        if (x == null || y == null) return '<span class="dl igual">sin comparación</span>';
        const dif = Math.round((x - y) * 10) / 10;
        if (!dif) return '<span class="dl igual">= mes anterior</span>';
        const bien = (dif > 0) === mayorEsBueno;
        return `<span class="dl ${bien ? 'bien' : 'mal'}">${dif > 0 ? '▲' : '▼'} ${Math.abs(dif).toLocaleString('es-CL')}${unidad}</span>`;
    }
    // Lo mismo para tiempos (menos es mejor), en horas o días según el tamaño.
    function diferenciaTiempo(x, y) {
        if (x == null || y == null) return '<span class="dl igual">sin comparación</span>';
        const dif = x - y, t = tiempo(Math.abs(dif));
        if (Math.abs(dif) < 1) return '<span class="dl igual">= mes anterior</span>';
        return `<span class="dl ${dif < 0 ? 'bien' : 'mal'}">${dif > 0 ? '▲' : '▼'} ${t.v} ${t.u}</span>`;
    }

    /* Resolución: el mes contra el mismo tramo del anterior, en seis tarjetas. */
    function pintarResolucion(h) {
        if (!h || !h.ok) return;
        const M = h.mes, a = M.actual, b = M.anterior;
        const ab = s => s.slice(0, 3);
        $('res-mes').textContent = `${M.nombre} vs. ${M.nombre_anterior}`;
        $('res-extra').textContent = `del 1 al ${M.dia} de cada mes`;
        let n = 0;
        // tipo 'pct': tasa con marca en 100 %; tipo 'h': tiempo, menos es mejor.
        const tarjeta = (titulo, x, y, tipo, pie) => {
            const esPct = tipo === 'pct';
            const tope = Math.max(esPct ? 100 : 1, x ?? 0, y ?? 0) * (esPct ? 1.08 : 1.05);
            const ancho = v => v == null ? 0 : Math.max(1.5, v * 100 / tope);
            const valor = v => esPct ? (v == null ? '–' : `${v} %`) : (t => `${t.v} ${t.u}`)(tiempo(v));
            const marca = esPct ? `<s style="left:${100 * 100 / tope}%"></s>` : '';
            const grande = esPct ? (x == null ? '–' : `${x}<small>%</small>`) : (t => `${t.v}<small>${t.u}</small>`)(tiempo(x));
            const dif = esPct ? diferencia(x, y, true, ' pts') : diferenciaTiempo(x, y);
            return `<div class="cm" style="--i:${n++}">
                <h5>${titulo}</h5>
                <div class="cm-v"><b>${grande}</b>${dif}</div>
                <div class="cm-b" style="--i:${n}"><span>${ab(M.nombre)}</span><i><u style="width:${ancho(x)}%"></u>${marca}</i><em>${valor(x)}</em></div>
                <div class="cm-b ant" style="--i:${n}"><span>${ab(M.nombre_anterior)}</span><i><u style="width:${ancho(y)}%"></u>${marca}</i><em>${valor(y)}</em></div>
                <p>${pie}</p></div>`;
        };
        $('cmp').innerHTML =
            tarjeta('Tasa de resolución', a.tasa, b.tasa, 'pct', `<b>${fmt(a.solucionados)}</b> resueltos · <b>${fmt(a.creados)}</b> entraron`) +
            tarjeta('Incidentes resueltos', a.tasa_inc, b.tasa_inc, 'pct', `<b>${fmt(a.sol_incidentes)}</b> de <b>${fmt(a.incidentes)}</b> que entraron`) +
            tarjeta('Solicitudes resueltas', a.tasa_sol, b.tasa_sol, 'pct', `<b>${fmt(a.sol_solicitudes)}</b> de <b>${fmt(a.solicitudes)}</b> que entraron`) +
            tarjeta('Dentro de plazo', a.pct_plazo, b.pct_plazo, 'pct', 'de los solucionados con fecha límite') +
            tarjeta('Tiempo de resolución · incidentes', a.horas_inc, b.horas_inc, 'h', 'promedio, de la apertura a la solución') +
            tarjeta('Tiempo de resolución · solicitudes', a.horas_sol, b.horas_sol, 'h', 'promedio, de la apertura a la solución');
    }

    /* ¿Lo que entró ya se resolvió? Cada semana de llegada, resueltos y pendientes. */
    function pintarCohortes(h) {
        if (!h || !h.ok) return;
        const C = h.cohortes, m = C.mes;
        const pend = m.total - m.resueltos;
        $('coh-res').innerHTML = `<span>${esc(h.mes.nombre)}: entraron <b>${fmt(m.total)}</b></span>
            <span class="ok">resueltos <b>${fmt(m.resueltos)}</b> (${pct(m.resueltos, m.total) ?? 0} %)</span>
            <span class="pe">pendientes <b>${fmt(pend)}</b></span>
            <span class="tipo"><span>Incidentes <b>${pct(m.incidentes.resueltos, m.incidentes.total) ?? '–'} %</b></span>
                               <span>Solicitudes <b>${pct(m.solicitudes.resueltos, m.solicitudes.total) ?? '–'} %</b></span></span>`;
        const max = Math.max(1, ...C.semanas.map(s => s.total));
        const cont = $('coh');
        cont.style.setProperty('--n', C.semanas.length);
        cont.innerHTML = C.semanas.map((s, i) => {
            const p = s.total - s.resueltos, porc = pct(s.resueltos, s.total);
            const alto = v => v * 100 / max;
            // El número va dentro del tramo solo si cabe.
            const dentro = (v, cls) => v ? `<u class="${cls}" style="height:${alto(v)}%">${alto(v) >= 9 ? v : ''}</u>` : '';
            return `<div class="sem ${s.actual ? 'actual' : ''}" style="--i:${i}" title="${s.total} entraron · ${s.resueltos} resueltos · ${p} pendientes">
                <span class="pct ${porc != null && porc < 70 && !s.actual ? 'bajo' : ''}">${porc == null ? '–' : porc + ' %'}</span>
                <div class="pila">${dentro(p, 'pe')}${dentro(s.resueltos, 'ok')}</div>
                <span class="et">${s.actual ? 'esta semana' : esc(s.etiqueta)}</span>
                <span class="tot">${s.total} entraron</span></div>`;
        }).join('');
    }

    /* Temas del mes: las categorías que más traen, contra el mes anterior. */
    function pintarTemas(h) {
        if (!h || !h.ok) return;
        const lista = h.temas || [];
        if (!lista.length) { $('temas').innerHTML = '<div class="vacio">Sin tickets este mes</div>'; return; }
        $('temas').innerHTML = lista.map((t, i) => {
            const tipo = t.incidentes * 2 >= t.actual ? 'incidente' : 'solicitud';
            const dif = t.actual - t.anterior;
            // Más tickets que el mes anterior es más demanda: en naranjo.
            const dl = !t.anterior ? `<span class="dl nuevo">nuevo<small>antes 0</small></span>`
                : !dif ? `<span class="dl igual">=<small>antes ${t.anterior}</small></span>`
                : `<span class="dl ${dif > 0 ? 'mal' : 'bien'}">${dif > 0 ? '▲' : '▼'} ${Math.abs(dif)}<small>antes ${t.anterior}</small></span>`;
            return `<div class="tm" style="--i:${i}" title="${esc(t.completa)}">
                <div style="min-width:0"><div class="ti"><span class="chip ${tipo}">${tipo === 'incidente' ? 'Inc' : 'Sol'}</span>${esc(t.categoria)}</div>
                     <div class="me">${t.abiertos ? `<b>${t.abiertos} abiertos</b>` : 'todos resueltos'}</div></div>
                <span class="n">${t.actual}</span>${dl}</div>`;
        }).join('');
        recortar($('temas'));
    }
    /* ── Carga por técnico ────────────────────────────────────────────────── */
    function pintarTecnicos(lista) {
        const max = Math.max(1, ...lista.map(t => t.total));
        let n = 0;
        const fila = t => {
            const partes = Object.keys(TRAMOS).map(k => t.tramos[k] ? `<u class="t-${k}" style="width:${t.tramos[k] * 100 / max}%"></u>` : '').join('');
            const viejo = t.mas_viejo ? `más antiguo: hace ${duracion(ahoraS() - t.mas_viejo)}` : '';
            // Fila que destella cuando a ese técnico le cambia la carga.
            const cambio = cargaAntes && cargaAntes[t.id] !== undefined && cargaAntes[t.id] !== t.total;
            return `<div class="tec ${t.total >= 30 ? 'cargado' : ''} ${cambio ? 'cambio' : ''}" style="--i:${n++}" title="${esc(viejo)}">
                        <span class="n">${esc(t.nombre)}</span><span class="barra">${partes}</span><span class="t">${t.total}</span></div>`;
        };
        const grupo = (titulo, ts, clase = '') => ts.length
            ? `<h4 class="${clase}">${titulo}<b>${ts.reduce((s, t) => s + t.total, 0)}</b></h4>${ts.map(fila).join('')}` : '';
        const chile = lista.filter(t => t.pais === 'chile'), peru = lista.filter(t => t.pais === 'peru'), otros = lista.filter(t => !t.pais);
        // Los sin ubicación van bajo la columna más corta.
        const otrosHtml = grupo('Sin ubicación', otros, 'otro');
        const aChile = chile.length <= peru.length;
        $('tecnicos').innerHTML =
            `<div class="tec-col">${grupo('Chile', chile)}${aChile ? otrosHtml : ''}</div>` +
            `<div class="tec-col">${grupo('Perú', peru)}${aChile ? '' : otrosHtml}</div>`;
        cargaAntes = Object.fromEntries(lista.map(t => [t.id, t.total]));
    }
    let cargaAntes = null;

    /* ── Sin asignar ──────────────────────────────────────────────────────── */
    let vistosSa = null;
    function pintarSinAsignar(v) {
        const lista = v.sin_asignar;
        const total = v.cola.sin_tecnico;
        $('sa-extra').textContent = total > lista.length ? `${lista.length} más antiguos de ${total}` : `${total} en total`;
        if (!lista.length) { $('sin-asignar').innerHTML = '<div class="vacio">Todos los tickets tienen técnico ✓</div>'; vistosSa = new Set(); return; }
        const antes = vistosSa;
        $('sin-asignar').innerHTML = lista.map((t, i) => {
            const espera = ahoraS() - t.fecha;
            const nuevo = antes && !antes.has(t.id);
            return `<div class="sa ${nuevo ? 'nuevo-in' : ''}" style="--i:${i}" data-n="${nivelEspera(espera)}" data-fecha="${t.fecha}">
                <span class="id">#${t.id}</span>
                <div style="min-width:0"><div class="ti"><span class="chip ${t.tipo}">${t.tipo === 'incidente' ? 'Inc' : 'Sol'}</span>${esc(t.titulo)}</div>
                     <div class="me">${esc(t.categoria || 'Sin categoría')}${t.solicitante ? ' · ' + esc(t.solicitante) : ''}</div></div>
                <span class="es">${duracion(espera)}<small>esperando</small></span></div>`;
        }).join('');
        vistosSa = new Set(lista.map(t => t.id));
        const visibles = recortar($('sin-asignar'));
        $('sa-extra').textContent = total > visibles ? `los ${visibles} más recientes de ${total}` : `${total} en total`;
    }
    // Oculta las filas que no caben enteras en su panel: mejor una fila menos que una cortada.
    function recortar(cont) {
        // Con offsetTop y no getBoundingClientRect: este último incluye el
        // desplazamiento de la animación de entrada y recortaría de más.
        const fondo = cont.clientHeight - parseFloat(getComputedStyle(cont).paddingBottom);
        let visibles = 0;
        [...cont.children].forEach(el => { el.style.display = ''; });
        [...cont.children].forEach(el => {
            const cabe = el.offsetTop + el.offsetHeight <= fondo + 1;
            el.style.display = cabe ? '' : 'none';
            if (cabe) visibles++;
        });
        return visibles;
    }
    // El tiempo de espera corre en pantalla entre lecturas.
    setInterval(() => document.querySelectorAll('.sa[data-fecha]').forEach(el => {
        const espera = ahoraS() - el.dataset.fecha;
        el.dataset.n = nivelEspera(espera);
        el.querySelector('.es').firstChild.textContent = duracion(espera);
    }), 15000);

    /* ── Actividad ────────────────────────────────────────────────────────── */
    const ICONOS = { nuevo:'+', solucion:'✓', seguimiento:'✎', tarea:'⚙' };
    const VERBOS = { nuevo:'Nuevo', solucion:'Solucionado', seguimiento:'Seguimiento', tarea:'Tarea' };
    let vistosAct = null;
    function pintarActividad(lista) {
        if (!lista.length) { $('actividad').innerHTML = '<div class="vacio">Sin movimiento en las últimas 24 horas</div>'; vistosAct = new Set(); return; }
        const antes = vistosAct;
        $('actividad').innerHTML = lista.map((e, i) => {
            const nuevo = antes && !antes.has(e.clave);
            const quien = e.quien ? (e.tipo === 'nuevo' ? `de ${esc(e.quien)}` : `por ${esc(e.quien)}`) : '';
            // Lo de los últimos 10 minutos lleva un halo que late.
            const reciente = ahoraS() - e.fecha < 600;
            return `<div class="ev ${nuevo ? 'nuevo-in' : ''} ${reciente ? 'reciente' : ''}" style="--i:${i}" data-t="${e.tipo}" data-fecha="${e.fecha}">
                <span class="ic">${ICONOS[e.tipo]}</span>
                <div style="min-width:0"><div class="ti"><b>${VERBOS[e.tipo]}</b> · #${e.ticket} ${esc(e.titulo)}</div>
                     <div class="me">${quien}${quien && e.categoria ? ' · ' : ''}${esc(e.categoria || '')}</div></div>
                <span class="cu">${hace(e.fecha)}</span></div>`;
        }).join('');
        vistosAct = new Set(lista.map(e => e.clave));
        recortar($('actividad'));
    }
    setInterval(() => document.querySelectorAll('.ev[data-fecha]').forEach(el => el.querySelector('.cu').textContent = hace(+el.dataset.fecha)), 20000);

    /* ── Áreas y antigüedad ───────────────────────────────────────────────── */
    function pintarAreas(areas) {
        const max = Math.max(1, ...areas.map(a => a.total));
        $('areas').innerHTML = areas.map((a, i) => `<div class="area-f" style="--i:${i}">
            <div class="cab-a"><span>${esc(a.area)}${a.hoy ? `<em>+${a.hoy} hoy</em>` : ''}</span>
                <span class="nums"><span class="ni">${a.incidentes}<small>inc</small></span><span class="ns">${a.solicitudes}<small>sol</small></span><b>${a.total}</b></span></div>
            <div class="barra"><u class="u-inc" style="width:${a.incidentes * 100 / max}%"></u><u class="u-sol" style="width:${a.solicitudes * 100 / max}%"></u></div></div>`).join('')
            || '<div class="vacio">Cola vacía</div>';
    }
    function pintarAntiguedad(c) {
        const max = Math.max(1, ...Object.values(c.tramos));
        $('antig').innerHTML = Object.entries(TRAMOS).map(([k, txt]) => `<div class="col">
            <b>${c.tramos[k]}</b><u class="t-${k}" style="height:${c.tramos[k] * 78 / max}%"></u><span>${txt}</span></div>`).join('');
        const viejos = c.tramos.mas + c.tramos.d30;
        $('pie-antig').innerHTML = `<span>Más de 7 días: <b>${viejos}</b></span><span>${c.total ? Math.round(viejos * 100 / c.total) : 0} % de la cola</span>`;
    }

    /* ── Mes y podio ──────────────────────────────────────────────────────── */
    function pintarMes(h) {
        if (!h || !h.ok) return;
        const a = h.mes.actual, b = h.mes.anterior;
        $('mes-nombre').textContent = h.mes.nombre;
        const delta = (x, y, mayorEsBueno, sufijo = '') => {
            if (x == null || y == null) return '<span>–</span>';
            const dif = Math.round((x - y) * 10) / 10;
            if (!dif) return '<span>= mes anterior</span>';
            const bien = (dif > 0) === mayorEsBueno;
            return `<span class="${bien ? 'bien' : 'mal'}">${dif > 0 ? '▲' : '▼'} ${Math.abs(dif).toLocaleString('es-CL')}${sufijo}</span> <span>(${y.toLocaleString('es-CL')}${sufijo})</span>`;
        };
        let n = 0;
        const m = (t, v, d) => `<div class="m" style="--i:${n++}"><h5>${t}</h5><b>${v}</b>${d}</div>`;
        $('mes').innerHTML =
            m('Entraron', fmt(a.creados), delta(a.creados, b.creados, false)) +
            m('Solucionados', fmt(a.solucionados), delta(a.solucionados, b.solucionados, true)) +
            m('Resueltos en 24 h', a.pct_24h == null ? '–' : `${a.pct_24h}<small>%</small>`, delta(a.pct_24h, b.pct_24h, true, ' %')) +
            m('Incidentes', fmt(a.incidentes), delta(a.incidentes, b.incidentes, false)) +
            m('Solicitudes', fmt(a.solicitudes), delta(a.solicitudes, b.solicitudes, false)) +
            m('Balance', (a.solucionados - a.creados > 0 ? '+' : '') + (a.solucionados - a.creados), delta(a.solucionados - a.creados, b.solucionados - b.creados, true));
    }
    function pintarPodio(h) {
        if (!h || !h.ok) return;
        const clases = ['', 'oro', 'plata', 'bronce'];
        // Cada escalón es angosto: solo el nombre de pila. Las iniciales del
        // avatar distinguen a dos con el mismo nombre; el completo va en el title.
        const nombrePodio = n => String(n).split(' ')[0];
        // Escalones en orden de premiación: 2º a la izquierda, 1º al centro, 3º a la derecha.
        // La altura sale de la posición (s1, s2, s3); el color, del puesto, que respeta los empates.
        const escalon = (t, slot, i) => t
            ? `<div class="esc s${slot} ${clases[t.puesto] || ''} ${t.puesto === 1 ? 'primero' : ''}" style="--i:${i}">
                <span class="av" style="background:${t.color}">${esc(t.iniciales)}</span>
                <span class="n" title="${esc(t.nombre)}">${esc(nombrePodio(t.nombre))}</span>
                <div class="bloque"><span class="p">${t.puesto}º</span><span class="t">${t.total}</span><small>tickets</small></div></div>`
            : `<div class="esc s${slot} libre"><div class="bloque"></div></div>`;
        const col = (titulo, ts) => `<div class="pais"><h4>${titulo}</h4>${ts.length
            ? `<div class="escalones">${escalon(ts[1], 2, 1)}${escalon(ts[0], 1, 0)}${escalon(ts[2], 3, 2)}</div>`
            : '<div class="vacio">Sin datos</div>'}</div>`;
        $('podio').innerHTML = col('Chile', h.podio.chile || []) + col('Perú', h.podio.peru || []);
    }

    /* ── Aviso y sonido ───────────────────────────────────────────────────────
       Un ticket que entra se anuncia una sola vez (se recuerda en el
       navegador, para no repetirlo al recargar), y solo si es reciente: al
       abrir la pantalla no se anuncia todo lo que entró en el día. */
    const RECIENTE_S = 180;
    const anunciados = new Set((() => { try { return JSON.parse(localStorage.getItem('asis-anunciados') || '[]'); } catch (e) { return []; } })());
    const guardarAnunciados = () => { try { localStorage.setItem('asis-anunciados', JSON.stringify([...anunciados].slice(-300))); } catch (e) {} };

    let audio = null;
    function tono(f, t, dur, tipo, vol) {
        const o = audio.createOscillator(), g = audio.createGain();
        o.type = tipo; o.frequency.value = f;
        g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(vol, t + .02); g.gain.exponentialRampToValueAtTime(.001, t + dur);
        o.connect(g).connect(audio.destination); o.start(t); o.stop(t + dur + .05);
    }
    // Campanilla ascendente; un incidente suena con una nota más.
    function sonidoNuevo(incidente) {
        if (!audio || audio.state !== 'running') return;
        const t = audio.currentTime;
        const notas = incidente ? [659, 784, 988, 1319] : [784, 988, 1319];
        notas.forEach((f, i) => tono(f, t + i * .14, .5, 'sine', .3));
    }
    function sonidoSolucion() {
        if (!audio || audio.state !== 'running') return;
        const t = audio.currentTime;
        [1047, 1568].forEach((f, i) => tono(f, t + i * .09, .35, 'triangle', .12));
    }
    function activarSonido() {
        try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) { return; }
        $('btn-sonido').classList.add('on'); $('btn-sonido').textContent = 'Sonido activo';
    }
    $('btn-sonido').addEventListener('click', activarSonido);
    try {
        const prueba = new (window.AudioContext || window.webkitAudioContext)();
        if (prueba.state === 'running') { audio = prueba; activarSonido(); } else prueba.close();
    } catch (e) {}
    document.addEventListener('click', () => { if (!audio) activarSonido(); }, { once:true });

    let colaAvisos = [], mostrando = false;
    function avisar(e) { colaAvisos.push(e); if (!mostrando) siguienteAviso(); }
    function siguienteAviso() {
        const e = colaAvisos.shift();
        if (!e) { mostrando = false; return; }
        mostrando = true;
        const inc = e.clase === 'incidente';
        $('aviso').classList.toggle('incidente', inc);
        $('aviso-ico').textContent = inc ? '!' : '+';
        $('aviso-sup').textContent = `Nuevo ${inc ? 'incidente' : 'requerimiento'} · #${e.ticket}`;
        $('aviso-tit').textContent = e.titulo;
        $('aviso-det').innerHTML = [e.quien ? `de <b>${esc(e.quien)}</b>` : '', e.categoria ? esc(e.categoria) : '',
            new Date(e.fecha * 1000).toLocaleTimeString('es-CL', { hour:'2-digit', minute:'2-digit' })].filter(Boolean).join(' · ');
        $('aviso').classList.add('ver');
        const marco = $('marco-alerta');
        marco.classList.toggle('incidente', inc);
        marco.classList.remove('ver'); void marco.offsetWidth; marco.classList.add('ver');
        sonidoNuevo(inc);
        setTimeout(() => { $('aviso').classList.remove('ver'); setTimeout(siguienteAviso, 700); }, 10000);
    }
    function detectar(v) {
        let solucion = false;
        v.actividad.slice().reverse().forEach(e => {
            if (anunciados.has(e.clave)) return;
            anunciados.add(e.clave);
            if (ahoraS() - e.fecha > RECIENTE_S) return;
            if (e.tipo === 'nuevo') avisar(e);
            else if (e.tipo === 'solucion') solucion = true;
        });
        if (solucion && !mostrando) sonidoSolucion();
        guardarAnunciados();
    }

    /* ── Sondeo ───────────────────────────────────────────────────────────── */
    let historico = null, primeraVez = true;
    // Barra fina bajo la cabecera que se llena hasta la próxima lectura.
    function correrRefresco() {
        const b = $('refresco');
        b.style.setProperty('--dur', `${INTERVALO}ms`);
        b.classList.remove('corre'); void b.offsetWidth; b.classList.add('corre');
    }
    // Entrada escalonada de indicadores y paneles al abrir la pantalla.
    document.querySelectorAll('.kpi, .panel').forEach((el, i) => { el.classList.add('aparece'); el.style.setProperty('--i', i); });

    async function sondear() {
        correrRefresco();
        try {
            const r = await fetch(URL_ESTADO, { headers:{ Accept:'application/json' }, cache:'no-store' });
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const d = await r.json();
            if (d.historico && d.historico.ok) historico = d.historico;
            const v = d.vivo;
            if (!v.ok) throw new Error(v.error || 'GLPI no responde');

            pintarKpis(v, historico);
            pintarResolucion(historico);
            pintarCohortes(historico);
            pintarTecnicos(v.tecnicos);
            pintarSinAsignar(v);
            pintarActividad(v.actividad);
            pintarAreas(v.areas);
            pintarAntiguedad(v.cola);
            pintarTemas(historico);
            pintarMes(historico);
            pintarPodio(historico);
            detectar(v);
            // Las animaciones de entrada son solo para la primera carga: después
            // las listas se repintan cada 30 s y no deben volver a entrar.
            if (primeraVez) { primeraVez = false; setTimeout(() => document.body.classList.remove('inicio'), 3500); }

            $('estado-api').classList.remove('error');
            $('estado-api').querySelector('span').textContent = 'GLPI · ' + new Date(v.generado * 1000).toLocaleTimeString('es-CL', { hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false });
        } catch (e) {
            $('estado-api').classList.add('error');
            $('estado-api').querySelector('span').textContent = 'sin conexión con GLPI';
            console.error(e);
        }
    }
    sondear();
    setInterval(sondear, INTERVALO);

    // Una recarga completa cada 6 horas: toma los cambios desplegados y libera memoria en la TV.
    setTimeout(() => location.reload(), 6 * 3600 * 1000);
})();
</script>
@include('partials._recarga_version')
</body>
</html>
