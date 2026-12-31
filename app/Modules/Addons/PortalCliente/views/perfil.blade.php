@extends('addon-portal-cliente::layouts.portal')
@section('title', 'Mi Perfil')

@section('content')
<div class="page-header">
    <h1>👤 Mi Perfil</h1>
</div>

{{-- Alertas globales --}}
@if(session('success'))
    <div class="alert alert-success" style="margin-bottom:1rem">✅ {{ session('success') }}</div>
@endif
@if(session('info'))
    <div class="alert alert-info" style="margin-bottom:1rem">ℹ️ {{ session('info') }}</div>
@endif

{{-- Datos del cliente --}}
<div class="card">
    <div class="card-title">📋 Datos de mi cuenta</div>
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px,1fr)); gap:1.25rem">
        <div>
            <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Nombre</div>
            <div style="font-size:1rem; font-weight:500; margin-top:.25rem">{{ $cmi->nombre_completo }}</div>
        </div>
        <div>
            <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Número de cliente</div>
            <div style="font-size:1rem; font-weight:500; margin-top:.25rem; font-family:monospace">#{{ $cmi->client_id }}</div>
        </div>
        <div>
            <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Email</div>
            <div style="font-size:1rem; font-weight:500; margin-top:.25rem">{{ $cmi->email ?: '—' }}</div>
        </div>
        <div>
            <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Teléfono</div>
            <div style="font-size:1rem; font-weight:500; margin-top:.25rem">{{ $cmi->phone ?: '—' }}</div>
        </div>
        <div>
            <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Estado</div>
            @php
                $estBadge = match($cmi->estado ?? '') {
                    'Activo' => 'badge-success', 'Bloqueado' => 'badge-warning', default => 'badge-secondary'
                };
            @endphp
            <div style="margin-top:.5rem"><span class="badge {{ $estBadge }}">{{ $cmi->estado ?? '—' }}</span></div>
        </div>
        <div>
            <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Miembro desde</div>
            <div style="font-size:1rem; font-weight:500; margin-top:.25rem">
                {{ $cmi->portal_registered_at ? $cmi->portal_registered_at->format('d/m/Y') : '—' }}
            </div>
        </div>
    </div>
    @if($cmi->street || $cmi->external_number)
    <div style="margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border)">
        <div style="font-size:.75rem; color:var(--text-muted); text-transform:uppercase; font-weight:600">Dirección</div>
        <div style="font-size:1rem; margin-top:.25rem">
            {{ trim(($cmi->street ?? '') . ' ' . ($cmi->external_number ?? '') . ($cmi->internal_number ? ' Int. ' . $cmi->internal_number : '')) ?: '—' }}
        </div>
    </div>
    @endif
</div>

{{-- Datos de contacto: SOLO LECTURA. La edición la controla únicamente el admin
     desde la ficha del cliente (Fase Mi Perfil → solo lectura). --}}

{{-- Pedir cambio de datos: no edita la ficha; crea un ticket para que el personal lo valide. --}}
<div class="card">
    <div class="card-title">✏️ Pedir cambio de mis datos</div>
    <form method="POST" action="{{ route('portal.perfil.pedir-cambio') }}" style="max-width:400px">
        @csrf
        <div class="form-group">
            <label>¿Qué dato quieres corregir?</label>
            <select name="dato" class="form-control" required>
                @foreach(['Teléfono','Correo','Domicilio'] as $op)
                    <option value="{{ $op }}" @selected(old('dato') === $op)>{{ $op }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label>Valor correcto</label>
            <input type="text" name="nuevo_valor" value="{{ old('nuevo_valor') }}" maxlength="500"
                class="form-control @error('nuevo_valor') is-invalid @enderror" required>
            @error('nuevo_valor')
                <div class="invalid-feedback" style="color:var(--danger); font-size:.82rem; margin-top:.25rem">{{ $message }}</div>
            @enderror
        </div>
        <div class="form-group">
            <label>Comentario (opcional)</label>
            <textarea name="comentario" rows="2" maxlength="2000" class="form-control">{{ old('comentario') }}</textarea>
        </div>
        <button type="submit" class="btn btn-primary">Enviar solicitud</button>
        <div style="font-size:.8rem; color:var(--text-muted); margin-top:.5rem">Nuestro equipo lo revisa y lo actualiza por ti.</div>
    </form>
</div>

{{-- Cambiar contraseña --}}
<div class="card">
    <div class="card-title">🔒 Cambiar contraseña del portal</div>
    <form method="POST" action="{{ route('portal.perfil.password') }}" style="max-width:400px">
        @csrf
        <div class="form-group">
            <label>Contraseña actual</label>
            <input type="password" name="contrasena_actual"
                class="form-control @error('contrasena_actual') is-invalid @enderror" required>
            @error('contrasena_actual')
                <div class="invalid-feedback" style="color:var(--danger); font-size:.82rem; margin-top:.25rem">{{ $message }}</div>
            @enderror
        </div>
        <div class="form-group">
            <label>Nueva contraseña</label>
            <input type="password" name="nueva_contrasena" class="form-control"
                placeholder="Mínimo 8 caracteres" required>
        </div>
        <div class="form-group">
            <label>Confirmar nueva contraseña</label>
            <input type="password" name="nueva_contrasena_confirmation" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary">Cambiar contraseña</button>
    </form>
</div>
@endsection
