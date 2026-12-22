<?php

namespace App\Http\Traits;

use App\Models\Module;
use Illuminate\Support\Str;

trait IncludeLibraryTrait {
    public function includeLibraryDinamic($model){

        $name_model = Str::after($model,'Models\\');
        $module = Module::where('name',$name_model)->first();
        if ($module){
            $this->data['packages']['css'] = [];
            $packages = $module->packages()->get();
            // Igual con las hojas de estilo de esas librerías (config/librerias.php → estilos_*).
            $estilosFuera = self::estilosFueraDePaquetes();
            foreach ($packages->where('type','css') as $package){
                if (! in_array(ltrim((string) $package->url, '/'), $estilosFuera, true)) {
                    $this->data['packages']['css'][] = $package;
                }
            }

            // Las librerías JS viejas de config/librerias.php ya no salen en cada pantalla: quien las usa
            // las pide con cargarLibreria() (resources/js/helpers/librerias.js) o nadie las usa.
            $fuera = self::libreriasFueraDePaquetes();
            $this->data['packages']['js'] = [];
            foreach ($packages->where('type','js') as $package){
                if (! in_array(ltrim((string) $package->url, '/'), $fuera, true)) {
                    $this->data['packages']['js'][] = $package;
                }
            }
        }
    }

    /** Rutas (sin «/» inicial) de las librerías JS que el layout ya no imprime. */
    public static function libreriasFueraDePaquetes(): array
    {
        $rutas = array_merge(
            array_merge([], ...array_values(config('librerias.bajo_demanda', []))),
            config('librerias.sin_uso', [])
        );

        return array_map(fn ($ruta) => ltrim($ruta, '/'), $rutas);
    }

    /** Rutas (sin «/» inicial) de las hojas de estilo de la tabla `packages` que el layout ya no imprime. */
    public static function estilosFueraDePaquetes(): array
    {
        $rutas = array_merge(
            array_merge([], ...array_values(config('librerias.estilos_bajo_demanda', []))),
            config('librerias.estilos_fuera', [])
        );

        return array_map(fn ($ruta) => ltrim($ruta, '/'), $rutas);
    }
}
