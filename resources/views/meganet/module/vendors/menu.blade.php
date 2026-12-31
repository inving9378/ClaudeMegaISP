@extends('core-layout::master')

@section('title')
    @lang('translation.Dashboard')
@endsection

@section('content')
    <div>
        <menu-seller :seller_id="{{ $seller_id }}" :user_id="{{ $user_id }}" :sucursal_id="{{ $sucursal_id }}"
            :is_counter="{{ $is_counter }}" :mediums_of_sales="{{ $mediums_of_sales }}"
            seller_nombre="{{ $seller_nombre ?? '' }}" seller_estado="{{ $seller_estado ?? '' }}"
            :seller_activo="{{ ($seller_activo ?? true) ? 'true' : 'false' }}"></menu-seller>
        <div class="container-fluid mt-3" id="historial-vendedor">
            <h6>Historial de estatus y tipo</h6>
            @if (empty($historial_vendedor))
                <p class="text-muted">Sin cambios registrados</p>
            @else
                <table class="table table-sm">
                    <thead><tr><th>Fecha</th><th>Usuario</th><th>Campo</th><th>Anterior</th><th>Nuevo</th></tr></thead>
                    <tbody>
                        @foreach ($historial_vendedor as $f)
                            <tr><td>{{ $f['fecha'] }}</td><td>{{ $f['usuario'] }}</td><td>{{ $f['campo'] }}</td><td>{{ $f['anterior'] }}</td><td>{{ $f['nuevo'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
