@extends('layouts.app')

@section('content')
<style>
    .ads-wrap { max-width: 900px; margin: 0 auto; padding: 2.5rem 0 3rem; }
    .ads-head { text-align:center; margin-bottom: 2rem; }
    .ads-head i  { font-size: 2.4rem; color:var(--vti-suave, #94a3b8); }
    .ads-head h4 { font-weight: 700; margin: .7rem 0 .3rem; }
    .ads-head p  { color:var(--vti-suave, #64748b); font-size:.88rem; margin:0; }
    .ads-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:1.1rem; }
    .ads-card {
        background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, #e2e8f0); border-radius:14px;
        padding:1.6rem 1.4rem; text-decoration:none; color:inherit;
        display:flex; flex-direction:column; align-items:center; gap:.65rem; text-align:center;
        transition:transform .12s, box-shadow .15s, border-color .15s;
    }
    .ads-card:hover { color:inherit; transform:translateY(-2px); box-shadow:0 8px 24px rgba(0,0,0,.10); border-color:var(--vti-marca-borde, #9fd1c2); }
    .ads-icono { width:58px; height:58px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.5rem; color:#fff; }
    .ads-label   { font-size:1.02rem; font-weight:700; color:var(--vti-tinta, #1e293b); }
    .ads-detalle { font-size:.8rem; color:var(--vti-suave, #64748b); }
    .ads-ir      { font-size:.78rem; color:var(--vti-suave, #64748b); margin-top:.15rem; }
</style>

<div class="container-fluid vti-page">
    <div class="ads-wrap">
        <div class="ads-head">
            <i class="bi bi-diagram-3-fill"></i>
            <h4>Active Directory</h4>
            <p>Elige el dominio que quieres revisar. Dentro puedes cambiar de dominio con las pestañas.</p>
        </div>
        <div class="ads-grid">
            @foreach($dominios as $d)
            <a href="{{ route($d['ruta']) }}" class="ads-card">
                <div class="ads-icono" style="background:{{ $d['color'] }}"><i class="bi {{ $d['icono'] }}"></i></div>
                <div>
                    <div class="ads-label">{{ $d['texto'] }}</div>
                    <div class="ads-detalle">{{ $d['detalle'] }}</div>
                </div>
                <div class="ads-ir">Entrar <i class="bi bi-arrow-right"></i></div>
            </a>
            @endforeach
        </div>
    </div>
</div>
@endsection
