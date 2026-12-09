{{-- Estilos compartidos de las pantallas de incidencias (prefijo ei-). --}}
<style>
    .ei-cat { display:inline-flex; align-items:center; gap:.3rem; padding:.12rem .5rem; border-radius:999px; font-size:.74rem; font-weight:600; white-space:nowrap; border:1px solid transparent; }
    .ei-cat-rojo    { background:var(--vti-p-rojo, #fee2e2);       color:var(--vti-p-rojo-tx, #b91c1c);    border-color:var(--vti-p-rojo-bd, #fecaca); }
    .ei-cat-ambar   { background:var(--vti-p-ambar, #fef3c7);      color:var(--vti-p-ambar-tx, #92400e);   border-color:var(--vti-p-ambar-bd, #fde68a); }
    .ei-cat-azul    { background:var(--vti-p-azul, #dbeafe);       color:var(--vti-p-azul-tx, #1e40af);    border-color:var(--vti-p-azul-bd, #bfdbfe); }
    .ei-cat-violeta { background:var(--vti-p-violeta, #ede9fe);    color:var(--vti-p-violeta-tx, #5b21b6); border-color:var(--vti-p-violeta-bd, #ddd6fe); }
    .ei-cat-naranja { background:var(--vti-p-naranja, #ffedd5);    color:var(--vti-p-naranja-tx, #9a3412); border-color:var(--vti-p-naranja-bd, #fed7aa); }
    .ei-cat-gris    { background:var(--vti-superficie-2, #f1f5f9); color:var(--vti-suave, #475569);        border-color:var(--vti-borde, #e2e8f0); }

    .ei-est { display:inline-flex; align-items:center; gap:.3rem; font-size:.78rem; font-weight:600; white-space:nowrap; }
    .ei-est-abierta { color:var(--vti-coral, #e8590c); }
    .ei-est-abierta::before { content:''; width:.5rem; height:.5rem; border-radius:50%; background:currentColor; animation:ei-late 1.6s ease-in-out infinite; }
    .ei-est-cerrada { color:var(--vti-marca, #00695a); }
    @keyframes ei-late { 50% { opacity:.3; } }
    .ei-sub { display:block; font-size:.72rem; color:var(--vti-suave, #64748b); font-weight:400; }
    .ei-reit { display:inline-flex; align-items:center; gap:.2rem; margin-left:.3rem; padding:0 .35rem; border-radius:4px; font-size:.66rem; font-weight:700;
        background:var(--vti-p-violeta, #ede9fe); color:var(--vti-p-violeta-tx, #5b21b6); vertical-align:middle; }
    .ei-ticket { font-family:var(--bs-font-monospace); font-size:.84rem; }
</style>
