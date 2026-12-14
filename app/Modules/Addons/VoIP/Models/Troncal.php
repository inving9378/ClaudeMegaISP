<?php

namespace App\Modules\Addons\VoIP\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class Troncal extends Model
{
    protected $table = 'voip_troncales';

    protected $fillable = [
        'nombre', 'proveedor', 'tipo', 'direccion', 'proposito',
        'host', 'puerto', 'usuario', 'secret',
        'contexto', 'did', 'grupo_entrante_id', 'codecs', 'transporte',
        'activo', 'provisionado_at',
    ];

    protected $casts = [
        'activo'          => 'boolean',
        'provisionado_at' => 'datetime',
        'puerto'          => 'integer',
    ];

    protected $hidden = ['secret'];

    // ── Mutators de cifrado ──────────────────────────────────────────────────

    public function setSecretAttribute(?string $value): void
    {
        $this->attributes['secret'] = $value ? Crypt::encryptString($value) : null;
    }

    public function getSecretPlainAttribute(): ?string
    {
        if (empty($this->attributes['secret'])) {
            return null;
        }
        try {
            return Crypt::decryptString($this->attributes['secret']);
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Relaciones ───────────────────────────────────────────────────────────

    public function grupoEntrante(): BelongsTo
    {
        return $this->belongsTo(GrupoTimbrado::class, 'grupo_entrante_id');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function endpointId(): string
    {
        return "trunk_{$this->id}";
    }

    /**
     * Contexto del plan de marcado al que Asterisk manda las llamadas que entran por
     * esta troncal. Con grupo de entrada, el que genera el plan (inbound-trunk-N →
     * el grupo); sin grupo, el configurado. Es el único lugar que lo decide: antes el
     * alta, la edición y «Provisionar» ponían `contexto` (from-trunk, que no existe en
     * el plan, o vacío al crear) encima del que había dejado el plan, y las llamadas
     * de entrada se perdían aunque la troncal estuviera registrada.
     */
    public function contextoEntrante(?array $gruposActivos = null): string
    {
        if ($this->grupo_entrante_id) {
            return "inbound-trunk-{$this->id}";
        }

        $contexto = trim((string) $this->contexto);

        // Auditoría 11-dic: la llamada de la calle nunca cae en un contexto desde el que se marca
        // hacia afuera (from-internal…): sería llamar a costa de la cuenta desde cualquier teléfono.
        if (! self::contextoPermitido($contexto)) {
            return 'from-trunk';
        }

        // 12-dic: un grupo apagado o borrado no tiene contexto en el plan y Asterisk rechazaba la llamada;
        // from-trunk la pasa al primer grupo activo (o avisa y cuelga). $gruposActivos: ids de los grupos
        // activos, si ya se tienen (el plan de marcado); si no, se leen.
        if (preg_match('/^grupo-(\d+)$/D', $contexto, $m)) {
            $activos = $gruposActivos ?? GrupoTimbrado::where('activo', true)->pluck('id')->all();
            if (! in_array((int) $m[1], array_map('intval', $activos), true)) {
                return 'from-trunk';
            }
        }

        return $contexto;
    }

    /**
     * Contextos a los que puede mandar sus llamadas una troncal sin grupo de entrada: el de
     * siempre, el de la línea de Campañas o un grupo de timbrado. Nunca uno de los internos.
     */
    public static function contextoPermitido(?string $contexto): bool
    {
        $contexto = trim((string) $contexto);

        return in_array($contexto, ['from-trunk', (string) config('voip.trunk_context', 'from-servnet')], true)
            // Sin ceros a la izquierda (revisión 2, 12-dic): el plan define «grupo-7», no «grupo-07»; con ese
            // texto Asterisk no encontraba el contexto y rechazaba todas las llamadas de la troncal.
            || preg_match('/^grupo-[1-9]\d*$/D', $contexto) === 1;
    }

    public function estiProvisionada(): bool
    {
        return $this->provisionado_at !== null;
    }
}
