<?php

namespace Tests\Feature\Embajadores;

use App\Modules\Addons\Embajadores\Controllers\Api\EmbajadorApiController;
use App\Modules\Addons\MegaFamilia\Controllers\ApiController as MegaFamiliaApiController;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\CreatesApplication;

/**
 * #3578: fija quién es el dueño real de cada ruta de la API móvil de Embajadores. MegaFamilia/routes.php
 * (bloque `embajadores`) se registra después y pisa a Embajadores/routes.php. No toca la base de datos.
 * Correr SOLO por nombre de archivo.
 */
class DuenoRutasApiMovilTest extends TestCase
{
    use CreatesApplication;

    private const BASE = '/api/megafamilia/embajadores';

    public static function rutas(): array
    {
        $e = EmbajadorApiController::class;
        $m = MegaFamiliaApiController::class;

        return [
            ['GET', '/terms', $e . '@terms'],
            ['GET', '/status', $e . '@status'],
            ['POST', '/activate', $e . '@activate'],
            ['GET', '/link', $e . '@link'],
            ['POST', '/share-log', $e . '@shareLog'],
            ['GET', '/dashboard', $e . '@dashboard'],
            ['GET', '/notifications-log', $m . '@embajadorNotificationsLog'],
            ['GET', '/red', $m . '@embajadorRed'],
            ['GET', '/recompensas', $m . '@embajadorRecompensas'],
            ['POST', '/recompensas/5/aplicar', $m . '@embajadorAplicarRecompensa'],
            ['GET', '/comisiones', $m . '@embajadorComisiones'],
            ['POST', '/share-masivo', $m . '@embajadorShareMasivo'],
            ['POST', '/prospects/import', $m . '@embajadorImportProspectos'],
            ['GET', '/prospects', $m . '@embajadorProspectos'],
            ['POST', '/prospects', $m . '@embajadorStoreProspecto'],
            ['GET', '/prospects/5', $m . '@embajadorGetProspecto'],
            ['PUT', '/prospects/5', $m . '@embajadorUpdateProspecto'],
            ['DELETE', '/prospects/5', $m . '@embajadorDeleteProspecto'],
            ['GET', '/prospects/5/followups', $m . '@embajadorFollowups'],
            ['POST', '/prospects/5/followups', $m . '@embajadorAddFollowup'],
        ];
    }

    public function test_cada_ruta_tiene_su_dueno_real(): void
    {
        $this->assertCount(20, self::rutas());
        foreach (self::rutas() as [$metodo, $uri, $esperado]) {
            $ruta = Route::getRoutes()->match(Request::create(self::BASE . $uri, $metodo));
            $this->assertSame($esperado, $ruta->getActionName(), "$metodo $uri");
        }
    }
}
