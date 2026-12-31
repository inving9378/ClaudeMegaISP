@extends('core-layout::master')

@section('title')
    Embajadores Meganet · Video explicativo
@endsection

@section('content')
<Breadcrumb :list='[{"title":"Inicio"},{"title":"Embajadores Meganet"},{"title":"Video","active":"active"}]'></Breadcrumb>
<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-xl-10">

            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h4 class="mb-0"><i class="fas fa-play-circle me-2 text-primary"></i>Programa Embajadores Meganet</h4>
                    <small class="text-muted">Video explicativo del programa</small>
                </div>
                @if($videoExists)
                <a href="{{ $videoUrl }}" download="embajadores-meganet.mp4" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-download me-1"></i>Descargar ({{ $videoSize }} MB)
                </a>
                @endif
            </div>

            @if($videoExists)
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-0" style="background:#000; border-radius:inherit;">
                    <video
                        id="embajadores-video"
                        controls
                        preload="metadata"
                        style="width:100%; max-height:600px; border-radius:inherit; display:block;"
                    >
                        <source src="{{ $videoUrl }}" type="video/mp4">
                        Tu navegador no soporta reproducción de video HTML5.
                        <a href="{{ $videoUrl }}">Descargar el video</a>
                    </video>
                </div>
            </div>
            @else
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                El video aún no está disponible.
            </div>
            @endif

            {{-- Índice de secciones con timestamps --}}
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold">Índice del video</div>
                <div class="card-body p-0">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width:100px">Tiempo</th>
                                <th>Sección</th>
                                <th style="width:80px" class="text-center">Duración</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                            $sections = [
                                ['time' => 0,    'label' => 'Bienvenida',                          'for' => ''],
                                ['time' => 64,   'label' => 'Concepto del programa',               'for' => ''],
                                ['time' => 186,  'label' => 'Para el administrador de Meganet',    'for' => 'admin'],
                                ['time' => 413,  'label' => 'Para el cliente embajador',           'for' => 'cliente'],
                                ['time' => 654,  'label' => 'Ciclo de vida completo',              'for' => ''],
                                ['time' => 782,  'label' => 'Para desarrolladores',                'for' => 'dev'],
                                ['time' => 898,  'label' => 'Cierre y resumen',                    'for' => ''],
                            ];
                            @endphp
                            @foreach($sections as $i => $s)
                            @php
                                $fin = $sections[$i + 1]['time'] ?? null;
                                $dur = $fin === null ? '—' : sprintf('%d:%02d', floor(($fin - $s['time']) / 60), ($fin - $s['time']) % 60);
                            @endphp
                            <tr class="section-row" style="cursor:pointer;" data-time="{{ $s['time'] }}">
                                <td>
                                    <span class="badge bg-secondary font-monospace">
                                        {{ sprintf('%d:%02d', floor($s['time']/60), $s['time']%60) }}
                                    </span>
                                </td>
                                <td>
                                    {{ $s['label'] }}
                                    @if($s['for'] === 'admin')
                                        <span class="badge bg-info ms-1">Admin</span>
                                    @elseif($s['for'] === 'cliente')
                                        <span class="badge bg-success ms-1">Cliente</span>
                                    @elseif($s['for'] === 'dev')
                                        <span class="badge bg-warning text-dark ms-1">Dev</span>
                                    @endif
                                </td>
                                <td class="text-center text-muted">{{ $dur }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

{{-- Item #137: migrado a scripts-spa (piloto) — spa-nav.js lo re-ejecuta de forma
     controlada en cada navegación SPA; ya no requiere recarga completa. --}}
@push('scripts-spa')
<script>
document.querySelectorAll('.section-row').forEach(function(row) {
    row.addEventListener('click', function() {
        var video = document.getElementById('embajadores-video');
        if (!video) return;
        var t = parseInt(this.dataset.time);
        video.currentTime = t;
        video.play();
        video.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
});
</script>
@endpush
@endsection
