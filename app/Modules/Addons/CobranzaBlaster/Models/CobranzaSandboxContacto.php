<?php

namespace App\Modules\Addons\CobranzaBlaster\Models;

use App\Models\BaseModel;

/**
 * Cliente de prueba del Sandbox (4-dic, pedido de Irving): un nombre y un teléfono para probar las
 * campañas sin llamar a clientes reales. NO se registra en Clientes (no tiene ficha ni client_id):
 * vive solo aquí. Su saldo y su número de cliente son de mentiras, para oír cómo suenan {saldo} y
 * {numero_cliente}.
 */
class CobranzaSandboxContacto extends BaseModel
{
    protected $table = 'cobranza_sandbox_contactos';

    protected $fillable = ['nombre', 'telefono', 'numero_cliente', 'saldo'];

    protected $casts = [
        'saldo' => 'decimal:2',
    ];

    public function llamadas()
    {
        return $this->hasMany(CobranzaLlamada::class, 'sandbox_contacto_id');
    }
}
