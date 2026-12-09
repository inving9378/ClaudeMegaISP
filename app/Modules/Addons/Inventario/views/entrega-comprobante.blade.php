<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:12px} table{width:100%;border-collapse:collapse;margin:12px 0}
th,td{border:1px solid #888;padding:5px;text-align:left} .firmas td{border:0;padding-top:50px;text-align:center}
</style></head><body>
<h2>{{ $e['tipo'] === 'ENT' ? 'Entrega' : 'Devolución' }} de material — {{ $e['folio'] }}</h2>
<p>Fecha: {{ $e['fecha'] }} · Estado: {{ $e['estado'] }}<br>Almacén: {{ $e['almacen'] }}<br>
{{ $e['tipo'] === 'ENT' ? 'Entrega' : 'Recibe (operador)' }}: {{ $e['entrega'] }}<br>
{{ $e['tipo'] === 'ENT' ? 'Recibe' : 'Devuelve' }} (técnico): {{ $e['tecnico'] }}</p>
<table><thead><tr><th>Artículo</th><th>Cantidad</th></tr></thead><tbody>
@foreach($e['lineas'] as $l)<tr><td>{{ $l['articulo'] }}</td><td>{{ $l['cantidad'] }}</td></tr>@endforeach
</tbody></table>
@if($e['nota'])<p>Nota: {{ $e['nota'] }}</p>@endif
@if($e['nota_diferencia'])<p>Diferencia reportada: {{ $e['nota_diferencia'] }}</p>@endif
<table class="firmas"><tr><td>______________________<br>Firma de quien entrega</td><td>______________________<br>Firma de quien recibe</td></tr></table>
</body></html>
