<?php

namespace App\Modules\Addons\IA\Models;

use App\Models\BaseModel;
use App\Models\Core\ApiIntegration;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una IA del sistema (hija de la IA padre): hereda el conocimiento hasta su nivel y tiene su
 * propia personalidad, instrucciones, proveedor y modelo. Cada sección que usa IA tiene una;
 * sin hija la sección no funciona.
 *
 * usar_conocimiento es el interruptor: apagado, la sección sigue con sus instrucciones de antes;
 * encendido, el Orquestador le arma padre + personalidad + conocimiento.
 * capacidades null = puede todo lo de su catálogo (config ia_hijas.capacidades).
 */
class IAHija extends BaseModel
{
    protected $table = 'ia_hijas';

    public const CANALES = [
        'chat_interno' => 'Chat con el personal',
        'whatsapp' => 'WhatsApp',
        'voz' => 'Llamadas',
        'interno' => 'Trabajo interno (no conversa)',
    ];

    protected $fillable = [
        'slug', 'nombre', 'descripcion', 'canal', 'nivel', 'personalidad', 'instrucciones', 'usar_conocimiento',
        'api_integration_id', 'modelo', 'voz_api_integration_id', 'modelo_oido', 'modelo_voz', 'capacidades', 'modulos',
        'activa', 'de_fabrica', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'usar_conocimiento' => 'boolean',
        'activa' => 'boolean',
        'de_fabrica' => 'boolean',
        'capacidades' => 'array',
        'modulos' => 'array',
    ];

    public function integracion(): BelongsTo
    {
        return $this->belongsTo(ApiIntegration::class, 'api_integration_id');
    }

    public function integracionVoz(): BelongsTo
    {
        return $this->belongsTo(ApiIntegration::class, 'voz_api_integration_id');
    }

    public function secciones(): HasMany
    {
        return $this->hasMany(IAHijaSeccion::class, 'ia_hija_id');
    }

    /** ¿La hija tiene permitida esta capacidad? Sin lista guardada puede todo su catálogo. */
    public function puede(string $capacidad): bool
    {
        return !is_array($this->capacidades) || in_array($capacidad, $this->capacidades, true);
    }
}
