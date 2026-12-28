<?php

namespace App\Modules\Addons\CobranzaBlaster\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CobranzaCampana extends BaseModel
{
    // Eliminar (4-dic, pedido de Irving: toda campaña que no está activa) la quita de la lista y del
    // Dashboard; sus llamadas se quedan en la base y las grabaciones en VoIP.
    use SoftDeletes;

    protected $table = 'cobranza_campanas';

    /**
     * A quién se le llama (4-dic): «temporal» = por condiciones (estado, zona, caja, los que deben),
     * recalculadas cada día; «fija» = clientes elegidos uno por uno, sin importar su estado.
     */
    public const CLASES = ['temporal', 'fija'];

    /** Cuándo: un día, del día al día, o todos los días sin fin. */
    public const PERIODOS = ['dia', 'rango', 'diario'];

    /** Solo fijas: a cada cliente una vez en todo el periodo, o a toda la lista cada día. */
    public const REPETIR = ['una_vez', 'cada_dia'];

    /** Lugares de la paleta de campañas (el tono lo pone la pantalla, en claro y en oscuro). */
    public const COLORES = 8;

    protected $fillable = [
        'nombre', 'color', 'tipo', 'clase', 'periodo', 'repetir', 'max_canales_simultaneos', 'estado', 'fecha_inicio', 'fecha_fin',
        'hora_inicio', 'hora_fin', 'max_intentos', 'minutos_entre_intentos',
        'audio_mensaje', 'dias_vencimiento', 'notas', 'voz', 'voz_velocidad', 'voz_tono',
        'solo_deudores', 'audiencia', 'ultima_carga', 'conmutador', 'calificacion', 'calificacion_hasta',
    ];

    protected $casts = [
        'color'                 => 'integer',
        'fecha_inicio'          => 'date',
        'fecha_fin'             => 'date',
        'ultima_carga'          => 'date',
        'hora_inicio'           => 'string',
        'hora_fin'              => 'string',
        'dias_vencimiento'      => 'integer',
        'max_intentos'          => 'integer',
        'minutos_entre_intentos'=> 'integer',
        'voz_velocidad'         => 'float',
        'solo_deudores'         => 'boolean',
        'audiencia'             => 'array',
        // Las teclas que puede marcar el cliente al terminar el mensaje (6-dic): ConmutadorCampana.
        'conmutador'            => 'array',
        // Solo «Calificación de atención» (25-dic): a las cuántas horas llama y a quién no repite (CalificacionAtencion).
        'calificacion'          => 'array',
        'calificacion_hasta'    => 'datetime',
    ];

    protected $appends = ['total_llamadas', 'porcentaje_completado'];

    /**
     * Cada campaña tiene su color (4-dic, pedido de Irving): si no se eligió uno, toma el que menos
     * usan las campañas que siguen vivas o se movieron en el último mes, para que las que se ven
     * juntas en el Dashboard no se confundan.
     */
    protected static function booted(): void
    {
        static::creating(function (self $campana) {
            if (! $campana->color) {
                $campana->color = self::colorMenosUsado(
                    self::query()
                        ->where(fn ($q) => $q->where('estado', '!=', 'completada')->orWhere('updated_at', '>=', now()->subDays(30)))
                        ->whereNotNull('color')
                        ->pluck('color')
                        ->all()
                );
            }
        });
    }

    /**
     * El lugar de la paleta (1–8) que menos aparece en $usados; si empatan, el primero en el orden
     * de la paleta (el orden es el que la hace distinguible). Pura: probada en tests/Unit.
     *
     * @param array<int, int|string|null> $usados
     */
    public static function colorMenosUsado(array $usados): int
    {
        $cuenta = array_fill(1, self::COLORES, 0);
        foreach ($usados as $c) {
            if (isset($cuenta[(int) $c])) {
                $cuenta[(int) $c]++;
            }
        }

        return array_keys($cuenta, min($cuenta), true)[0];
    }

    /** Las llamadas de la campaña (sin las de prueba del Sandbox). */
    public function llamadas()
    {
        return $this->hasMany(CobranzaLlamada::class, 'campana_id')->where('cobranza_llamadas.prueba', false);
    }

    public function llamadasPendientes()
    {
        return $this->llamadas()->where('estado', 'pendiente');
    }

    /** Los motivos de una campaña. */
    public const TIPOS = ['cobranza', 'aviso', 'anuncio', 'corte', 'calificacion'];

    /**
     * ¿Es de «Calificación de atención» (25-dic)? No tiene lista ni condiciones: le llama a quien habló con Mostrador
     * (CalificacionAtencion). Se guarda como fija de una vez, que es lo que no arma listas por día.
     */
    public function esCalificacion(): bool
    {
        return $this->tipo === 'calificacion';
    }

    /** Los clientes de una campaña fija (ids). */
    public function idsFijos(): array
    {
        return DB::table('cobranza_campana_clientes')->where('campana_id', $this->id)
            ->orderBy('client_id')->pluck('client_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Guarda la lista de una fija tal cual (los que ya no vienen se quitan). */
    public function guardarFijos(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
        DB::transaction(function () use ($ids) {
            DB::table('cobranza_campana_clientes')->where('campana_id', $this->id)->delete();
            $existen = $ids ? DB::table('clients')->whereIn('id', $ids)->pluck('id')->all() : [];
            foreach (array_chunk($existen, 1000) as $lote) {
                DB::table('cobranza_campana_clientes')->insert(array_map(
                    fn ($id) => ['campana_id' => $this->id, 'client_id' => (int) $id, 'created_at' => now()], $lote
                ));
            }
        });
    }

    /**
     * ¿Se carga una lista nueva cada día que llama? Las temporales siempre (quien cumpla ese día);
     * las fijas solo con «cada día». Las fijas «una vez» se cargan una sola vez, al activarlas.
     */
    public function cargaCadaDia(): bool
    {
        return ! $this->esCalificacion() && self::cargaCadaDiaPara((string) $this->clase, (string) $this->repetir);
    }

    public static function cargaCadaDiaPara(string $clase, string $repetir): bool
    {
        return $clase !== 'fija' || $repetir === 'cada_dia';
    }

    /** ¿Toca llamar hoy? 'si', 'no_empieza' o 'termino' (ver diaDeLlamada). */
    public function hoyLlama(?Carbon $hoy = null): string
    {
        return self::diaDeLlamada((string) $this->periodo, $this->fecha_inicio, $this->fecha_fin, $hoy ?? now());
    }

    /**
     * ¿Toca llamar este día? 'si', 'no_empieza' (antes de que empiece) o 'termino' (ya pasó su
     * último día). Un día y rango terminan al pasar su fecha fin; diario no termina. Sin fecha
     * inicio empieza el día que se activa. Pura: probada en tests/Unit.
     */
    public static function diaDeLlamada(string $periodo, ?Carbon $inicio, ?Carbon $fin, Carbon $hoy): string
    {
        $dia = $hoy->toDateString();
        if ($periodo === 'dia') {
            $fin = $inicio ?? $fin;
            $inicio = $fin;
        } elseif ($periodo === 'diario') {
            $fin = null;
        }

        if ($fin && $dia > $fin->toDateString()) {
            return 'termino';
        }
        if ($inicio && $dia < $inicio->toDateString()) {
            return 'no_empieza';
        }

        return 'si';
    }

    /**
     * Desde el 24-nov la voz, la velocidad y el tono son de cada campaña y lo que se lee es la
     * nota. Las campañas creadas antes no tienen voz y siguen con su mensaje de siempre.
     */
    public function hablaLaNota(): bool
    {
        return $this->voz !== null;
    }

    /** Opciones de voz para CobranzaTtsService (vacío = las de siempre). */
    public function opcionesVoz(): array
    {
        return array_filter([
            'voz'       => $this->voz,
            'velocidad' => $this->voz_velocidad,
            'tono'      => $this->voz_tono,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function scopeActiva($query)
    {
        return $query->where('estado', 'activa');
    }

    public function getTotalLlamadasAttribute(): int
    {
        return $this->llamadas()->count();
    }

    public function getPorcentajeCompletadoAttribute(): float
    {
        $total = $this->llamadas()->count();
        if ($total === 0) {
            return 0.0;
        }
        $completadas = $this->llamadas()->where('estado', '!=', 'pendiente')->count();
        return round(($completadas / $total) * 100, 1);
    }
}
