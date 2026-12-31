@if(!empty($historialPrecio))
    <div class="card mt-3" id="planes-historial-precio">
        <div class="card-body">
            <h6 class="mb-2">Últimos cambios de precio</h6>
            <table class="table table-sm mb-0">
                <thead><tr><th>Fecha</th><th>Anterior</th><th>Nuevo</th><th>Usuario</th></tr></thead>
                <tbody>
                @foreach($historialPrecio as $c)
                    <tr><td>{{ $c['fecha'] }}</td><td>${{ $c['anterior'] }}</td><td>${{ $c['nuevo'] }}</td><td>{{ $c['usuario'] ?? '—' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
