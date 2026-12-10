<?php

namespace App\Modules\Addons\IA\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Una ficha de la base de conocimiento. El nivel decide qué hijas la ven: cada hija ve las de
 * su nivel y las de abajo (publico < clientes < interno < confidencial).
 */
class IAConocimiento extends Model
{
    use SoftDeletes;

    protected $table = 'ia_conocimiento';

    public const NIVELES = ['publico' => 1, 'clientes' => 2, 'interno' => 3, 'confidencial' => 4];

    public const ETIQUETAS_NIVEL = [
        'publico' => 'Público',
        'clientes' => 'Clientes',
        'interno' => 'Interno',
        'confidencial' => 'Confidencial',
    ];

    public const ORIGENES = [
        'fabrica' => 'De fábrica',
        'manual' => 'Manual',
        'entrenamiento' => 'Entrenamiento',
        'aprendido' => 'Aprendido por la IA',
        'documentacion' => 'Documentación del sistema',
    ];

    protected $fillable = [
        'tema', 'titulo', 'contenido', 'palabras', 'nivel', 'siempre', 'activo', 'origen', 'fuente',
        'version', 'created_by', 'updated_by',
    ];

    protected $casts = ['siempre' => 'boolean', 'activo' => 'boolean', 'version' => 'integer'];

    /** Niveles que ve quien tiene $nivel (el suyo y los de abajo). */
    public static function nivelesHasta(string $nivel): array
    {
        $tope = self::NIVELES[$nivel] ?? 1;

        return array_keys(array_filter(self::NIVELES, fn ($n) => $n <= $tope));
    }

    public function scopeVisiblePara(Builder $q, string $nivel): Builder
    {
        return $q->where('activo', true)->whereIn('nivel', self::nivelesHasta($nivel));
    }

    public function versiones()
    {
        return $this->hasMany(IAConocimientoVersion::class, 'conocimiento_id')->orderByDesc('version');
    }
}
