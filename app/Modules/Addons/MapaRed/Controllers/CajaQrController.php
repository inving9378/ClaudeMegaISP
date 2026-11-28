<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Support\CodigoCaja;
use Illuminate\Support\Facades\DB;

/** Item #1649 (cajas F-E) — resolución del código QR de una caja. Solo lectura, con login. */
class CajaQrController extends Controller
{
    private function buscar(string $codigo): ?object
    {
        $codigo = strtoupper($codigo);
        if (! CodigoCaja::esValido($codigo)) {
            return null;
        }

        return DB::table('mapared_layers')->where('codigo_qr', $codigo)->first(['id', 'dialog', 'text']);
    }

    /**
     * #1652 — ficha móvil (Blade + FichaCajaMovil.vue), con login. #1660: exige el permiso de mediciones (el QR
     * nunca abre nada sin sesión y sin ese permiso); los datos los pide la página a /mapa-red/api/qr/{codigo}/ficha.
     */
    public function ficha(string $codigo)
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoMedicion::puedeRegistrar(auth()->user()), 403, 'No tienes permiso para registrar mediciones de potencia.');
        $capa = $this->buscar($codigo);
        abort_if(! $capa, 404, 'Este código QR no corresponde a ninguna caja del mapa.');

        // #1659 + #1660: la página no lleva datos de la red; FichaCajaMovil los pide por el código a
        // /mapa-red/api/qr/{codigo}/ficha, que dice qué puede hacer el usuario (registrar, marcar dudosa, ver el mapa).
        return view('addon-mapa-red::caja-ficha-movil', ['cajaId' => (int) $capa->id, 'codigo' => strtoupper($codigo)]);
    }

    public function resolver(string $codigo)
    {
        $capa = $this->buscar($codigo);
        if (! $capa) {
            return response()->json(['message' => 'Este código QR no corresponde a ninguna caja del mapa.'], 404);
        }

        return response()->json([
            'layer_id' => (int) $capa->id,
            'tipo' => $capa->dialog,
            'nombre_caja' => $capa->text ?: null,
        ]);
    }

    /** #1652 — etiquetas imprimibles (QR + nombre + código) de las cajas con código de un site. */
    public function etiquetas(\Illuminate\Http\Request $request)
    {
        $data = $request->validate(['site' => 'required|integer|min:1']);
        $site = DB::table('mapared_layers')->where('id', $data['site'])->first(['id', 'text']);
        abort_if(! $site, 404, 'El site no existe.');

        $ids = $this->cajasDelSite((int) $site->id);
        $cajas = $ids === [] ? collect() : DB::table('mapared_layers')->whereIn('id', $ids)->whereNotNull('codigo_qr')
            ->orderBy('text')->orderBy('id')->get(['id', 'text', 'codigo_qr']);

        $opciones = new \chillerlan\QRCode\QROptions(['outputType' => \chillerlan\QRCode\Output\QRMarkupSVG::class, 'outputBase64' => false, 'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M]);
        $qr = new \chillerlan\QRCode\QRCode($opciones);
        $etiquetas = $cajas->map(fn ($c) => [
            'nombre' => $c->text ?: 'Caja #' . $c->id,
            'codigo' => $c->codigo_qr,
            'svg' => $qr->render(url('/mapa-red/c/' . $c->codigo_qr)),
        ]);

        // #1662 — cuántas cajas del site siguen sin código (solo se avisa; el código se asigna por comando, no desde la web).
        $sinCodigo = $ids === [] ? 0 : DB::table('mapared_layers')->whereIn('id', $ids)->whereNull('codigo_qr')->count();

        return view('addon-mapa-red::cajas-etiquetas', ['etiquetas' => $etiquetas, 'site' => $site->text ?: 'Site #' . $site->id, 'siteId' => (int) $site->id, 'sinCodigo' => $sinCodigo]);
    }

    /** Cajas del site = marcadores NAP/mufa del mismo proyecto que el site (no hay otro vínculo caja→site en el modelo viejo). */
    private function cajasDelSite(int $siteId): array
    {
        $proyecto = DB::table('mapared_layers')->where('id', $siteId)->value('project_id');
        if (! $proyecto) {
            return [];
        }

        return DB::table('mapared_layers')->where('type', 'marker')->whereIn('dialog', ['service_box', 'junction_box'])
            ->where('project_id', $proyecto)->pluck('id')->map(fn ($i) => (int) $i)->all();
    }
}
