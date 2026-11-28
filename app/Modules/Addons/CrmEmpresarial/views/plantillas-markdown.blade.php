@extends('core-layout::master')

@section('title')
    CRM Empresarial — Plantillas Markdown
@endsection

@section('content')
<div class="container-fluid py-3" data-spa-skip v-pre>
    <h4>Plantillas de propuesta y contrato (Markdown)</h4>
    <p class="text-muted">Toda plantilla importada queda como <b>BORRADOR SUJETO A REVISIÓN JURÍDICA</b>. Las emisiones usan un cliente ficticio de prueba (demo).</p>
    @if (session('ok')) <div class="alert alert-success">{{ session('ok') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

    <form method="POST" action="{{ route('crme.plantillas-md.importar') }}" enctype="multipart/form-data" data-spa-skip class="mb-4 border p-3">
        @csrf
        <b>Importar plantilla (.md con variables @{{grupo.campo}})</b>
        <div class="my-2"><input name="nombre" placeholder="Nombre" required maxlength="200" class="form-control" style="max-width:420px"></div>
        <div class="my-2"><select name="tipo" class="form-control" style="max-width:200px"><option value="propuesta">Propuesta</option><option value="contrato">Contrato</option></select></div>
        <div class="my-2"><input type="file" name="archivo" accept=".md,.markdown,.txt" required></div>
        <button class="btn btn-primary btn-sm">Importar</button>
    </form>

    <h5>Plantillas</h5>
    <table class="table table-sm">
        <thead><tr><th>Plantilla</th><th>Tipo</th><th>Versión</th><th>Estado</th><th>Variables</th><th></th></tr></thead>
        <tbody>
        @forelse ($versiones as $v)
            <tr>
                <td>{{ $v->plantilla }}</td><td>{{ str_replace('_dedicado_md', '', $v->tipo_documento) }}</td>
                <td>v{{ $v->version }}</td><td>{{ $v->estado }} — {{ $v->nota }}</td>
                <td>{{ count($v->variables_requeridas ?? []) }}</td>
                <td>
                    <a class="btn btn-outline-secondary btn-sm" target="_blank" href="{{ route('crme.plantillas-md.vista-previa', $v->id) }}">Vista previa</a>
                    <form method="POST" action="{{ route('crme.plantillas-md.emitir', $v->id) }}" style="display:inline" data-spa-skip>@csrf
                        <button class="btn btn-outline-primary btn-sm">Emitir demo (PDF)</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">Sin plantillas. Importa una o corre <code>php artisan crme:importar-plantillas-genericas</code>.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h5>Historial de emisiones</h5>
    <table class="table table-sm">
        <thead><tr><th>Folio</th><th>Fecha</th><th>Plantilla</th><th>Versión</th><th></th></tr></thead>
        <tbody>
        @forelse ($historial as $e)
            <tr>
                <td>{{ $e->folio }} @if(($e->datos_snapshot['demo'] ?? false)) <span class="badge bg-warning text-dark">demo</span> @endif</td>
                <td>{{ $e->emitido_at }}</td>
                <td>{{ $e->datos_snapshot['tipo'] ?? '' }}</td>
                <td>v{{ $e->datos_snapshot['plantilla']['version'] ?? '?' }}</td>
                <td><a href="{{ url('crm-empresarial/api/emisiones/' . $e->uuid . '/pdf') }}">PDF</a></td>
            </tr>
        @empty
            <tr><td colspan="5">Aún no hay emisiones.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
