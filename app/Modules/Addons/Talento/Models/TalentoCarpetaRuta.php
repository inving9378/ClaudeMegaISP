<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

/**
 * Una ruta que el jefe dibuja en una carpeta para que su gente la siga (4-dic-2026, jefe de planta externa: «varias
 * rutas dentro de la misma carpeta»). Cada una con lo que mide y su propia orden (`tarea_id`). Quitarla la borra
 * suave: su orden sigue sabiendo de qué carpeta salió. Antes había una sola por carpeta, en `talento_recorridos`.
 */
class TalentoCarpetaRuta extends BaseModel
{
    use SoftDeletes;

    protected $table = 'talento_carpeta_rutas';

    protected $fillable = ['recorrido_id', 'numero', 'nombre', 'puntos', 'metros', 'tarea_id', 'created_by', 'updated_by'];

    protected $casts = [
        'recorrido_id' => 'integer',
        'numero'       => 'integer',
        'puntos'       => 'array',
        'metros'       => 'integer',
        'tarea_id'     => 'integer',
    ];

    private static ?bool $hayTabla = null;

    /**
     * La tabla ya existe. En el despliegue el código nuevo llega antes que la migración (entre el checkout y el
     * migrate se compila la web): mientras, las carpetas salen sin rutas en vez de fallar.
     */
    public static function disponible(): bool
    {
        return self::$hayTabla ??= Schema::hasTable('talento_carpeta_rutas');
    }

    /** Para las pruebas, que crean la tabla después de cargar la clase. */
    public static function olvidarTabla(): void
    {
        self::$hayTabla = null;
    }

    public function carpeta()
    {
        return $this->belongsTo(TalentoRecorrido::class, 'recorrido_id');
    }

    /** «Ruta 2», o el nombre que se le puso. */
    public function etiqueta(): string
    {
        return trim((string) $this->nombre) !== '' ? trim($this->nombre) : "Ruta {$this->numero}";
    }
}
