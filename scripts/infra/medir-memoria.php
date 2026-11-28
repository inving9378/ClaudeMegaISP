<?php
/**
 * Item #2106 — mide la memoria pico de UNA operación pesada, en su propio proceso.
 *
 *   php -d memory_limit=1024M scripts/infra/medir-memoria.php <operacion> [argumento]
 *
 * Solo lectura: toda conexión MySQL se abre con SESSION TRANSACTION READ ONLY, así que una
 * operación que intente escribir en la base falla en vez de escribir. Correo, caché y colas van
 * a memoria. No usar contra producción.
 *
 * `pico_php_mb` es lo que cuenta contra memory_limit; `pico_rss_mb` es lo que ocupa el proceso
 * entero (incluye GD y libxml, que NO cuentan contra memory_limit).
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$raiz = dirname(__DIR__, 2);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('app.env') !== 'local') {
    fwrite(STDERR, "Solo en dev.\n");
    exit(1);
}

foreach (config('database.connections') as $nombre => $c) {
    if (($c['driver'] ?? '') === 'mysql') {
        config(["database.connections.$nombre.options" => ($c['options'] ?? [])
            + [PDO::MYSQL_ATTR_INIT_COMMAND => 'SET SESSION TRANSACTION READ ONLY']]);
        Illuminate\Support\Facades\DB::purge($nombre);
    }
}
config(['cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null',
    'queue.connections.null' => ['driver' => 'null'], 'debugbar.enabled' => false]);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

[$op, $arg] = [$argv[1] ?? 'base', $argv[2] ?? null];
$limite = ini_get('memory_limit');
$inicio = microtime(true);
$salida = storage_path('app/item2106');
@mkdir($salida, 0775, true);
$reserva = str_repeat('x', 2 * 1048576); // para poder informar aun tras agotar la memoria

$informar = function (string $resultado) use ($op, $arg, $limite, $inicio) {
    preg_match('/VmHWM:\s+(\d+)/', file_get_contents('/proc/self/status'), $m);
    printf("%-22s %-12s limite=%-6s pico_php_mb=%-6.0f pico_rss_mb=%-6.0f seg=%-6.1f %s\n",
        $op, (string) $arg, $limite, memory_get_peak_usage(true) / 1048576, ($m[1] ?? 0) / 1024,
        microtime(true) - $inicio, $resultado);
};
$hecho = false;
register_shutdown_function(function () use (&$hecho, &$reserva, $informar) {
    $reserva = null;
    if (!$hecho) {
        $e = error_get_last();
        $informar('FALLO: ' . substr(preg_replace('/\s+/', ' ', $e['message'] ?? 'sin detalle'), 0, 160));
    }
});

$usuario = App\Models\User::role('DESARROLLADOR')->orderBy('id')->first();
auth()->guard('web')->setUser($usuario);

$tabla = function (string $controlador, string $modulo, int $limits) {
    $id = DB::table('modules')->where('name', $modulo)->value('id');
    $cols = DB::table('column_datatable_modules')->where('module_id', $id)->orderBy('order')
        ->pluck('name')->map(fn ($n) => ['data' => $n])->all();
    $req = Request::create('/x', 'POST', ['data' => ['columns' => $cols, 'search' => ''],
        'limits' => $limits, 'start' => 0, 'order' => 'id', 'dir' => true]);
    app()->instance('request', $req);
    $r = app($controlador)->table($req);
    $json = $r instanceof Symfony\Component\HttpFoundation\Response ? $r->getContent() : json_encode($r);

    return 'respuesta_mb=' . round(strlen($json) / 1048576, 1);
};
$pdf = function (string $html) {
    $b = Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output();

    return 'pdf_kb=' . round(strlen($b) / 1024);
};
$respuesta = function ($r) {
    if ($r instanceof Symfony\Component\HttpFoundation\BinaryFileResponse) {
        return 'archivo_kb=' . round($r->getFile()->getSize() / 1024);
    }
    if ($r instanceof Symfony\Component\HttpFoundation\StreamedResponse) {
        $n = 0;
        ob_start(function ($b) use (&$n) { $n += strlen($b); return ''; }, 65536);
        $r->sendContent();
        ob_end_clean();

        return 'stream_kb=' . round($n / 1024);
    }
    $c = $r instanceof Symfony\Component\HttpFoundation\Response ? $r->getContent()
        : ($r instanceof Illuminate\Contracts\View\View ? $r->render() : json_encode($r));

    return 'bytes_kb=' . round(strlen((string) $c) / 1024);
};

try {
    $n = (int) ($arg ?? 0);
    $res = match ($op) {
        'base' => 'solo arranque',
        'clientes' => $tabla(App\Modules\Core\Clientes\Controllers\ClientController::class, 'Client', $n),
        'transacciones' => $tabla(App\Modules\Addons\Finanzas\Controllers\Transaction\FinanceTransactionController::class, 'FinanceTransaction', $n),
        'pagos' => $tabla(App\Modules\Addons\Finanzas\Controllers\Payment\FinancePaymentController::class, 'FinancePayment', $n),
        'facturas' => $tabla(App\Modules\Addons\Finanzas\Controllers\Invoice\FinanceInvoiceController::class, 'FinanceInvoice', $n),
        'export_xlsx', 'export_json', 'export_sql' => (function () use ($op, $arg, $salida) {
            $s = app(App\Modules\Addons\SmartImportExport\Services\SmartExportService::class);
            if ($op === 'export_xlsx') {
                $s->exportToExcel([$arg], true, "$salida/export.xlsx");

                return 'archivo_kb=' . round(filesize("$salida/export.xlsx") / 1024);
            }
            $t = $op === 'export_json' ? $s->exportToJSON([$arg]) : $s->exportToSQL([$arg]);

            return 'texto_mb=' . round(strlen($t) / 1048576, 1);
        })(),
        'mapa_rutas' => $respuesta(app(App\Modules\Addons\MapaRed\Controllers\LayersController::class)->avaiablesRoutes(new Request())),
        'mapa_capas' => (function () {
            $ids = DB::table('mapared_layers')->pluck('id')->all();
            $r = app(App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository::class)->getLayersFromIds($ids);

            return 'capas=' . count($ids) . ' json_mb=' . round(strlen(json_encode($r)) / 1048576, 1);
        })(),
        'mapa_kml', 'mapa_geojson', 'mapa_bom' => (function () use ($op, $respuesta) {
            $c = app(App\Modules\Addons\MapaRed\Controllers\ProyectExportController::class);
            $metodo = substr($op, 5);
            $ids = App\Modules\Addons\MapaRed\Models\MapaRedProyect::pluck('id');
            $mayor = 0;
            foreach ($ids as $id) {
                $r = $respuesta(app()->call([$c, $metodo], ['id' => $id]));
                $mayor = max($mayor, (int) preg_replace('/\D/', '', $r));
            }

            return 'proyectos=' . count($ids) . ' mayor_kb=' . $mayor;
        })(),
        'pdf_plantillas' => (function () use ($pdf) {
            $h = DB::table('document_templates')->orderByRaw('length(html) desc')->value('html');

            return $pdf(App\Support\ContractPdfTemplate::wrap($h ?? '')) . ' html_kb=' . round(strlen($h ?? '') / 1024);
        })(),
        // HTML sintético de N filas: mide cuánto cuesta cada página en dompdf.
        'pdf_filas' => $pdf('<table border=1 width=100%>' . str_repeat('<tr><td>2026-01-01</td><td>Concepto de ejemplo</td><td>Referencia</td><td>$ 123.45</td><td>$ 999.00</td></tr>', $n) . '</table>') . " filas=$n",
        'estado_cuenta' => (function () {
            $id = DB::table('transactions')->selectRaw('client_id, count(*) c')->groupBy('client_id')->orderByDesc('c')->first();
            $s = app(App\Services\Finance\Billing\EstadoCuentaService::class);
            $d = $s->datos((int) $id->client_id);

            return 'movimientos=' . $id->c . ' datos_kb=' . round(strlen(json_encode($d)) / 1024);
        })(),
        'informacion' => 'claves=' . count(app(App\Services\InformationService::class)->getInformation()),
        // GD: foto de N megapíxeles. El pico PHP casi no se mueve; el del proceso sí.
        'foto_gd' => (function () use ($n) {
            $i = imagecreatetruecolor((int) sqrt($n * 1e6 * 4 / 3), (int) sqrt($n * 1e6 * 3 / 4));
            $m = imagescale($i, 1600);

            return "megapixeles=$n ancho=" . imagesx($m);
        })(),
        // SmartImport: analiza un dump (.zip/.sql) igual que `smart-import:analyze` y calcula lo que
        // después pesa en caché, que es lo que la web vuelve a cargar en la vista previa.
        'smart_import' => (function () use ($arg, $salida) {
            $s = app(App\Modules\Addons\SmartImportExport\Services\SmartImportService::class);
            $metodo = new ReflectionMethod($s, str_ends_with($arg, '.zip') ? 'parseZip' : 'parseSql');
            $metodo->setAccessible(true);
            $datos = $metodo->invoke($s, $arg);
            $filas = array_sum(array_map('count', $datos));
            file_put_contents("$salida/analisis.ser", serialize($datos));

            return 'filas_en_memoria=' . $filas . ' serializado_mb=' . round(filesize("$salida/analisis.ser") / 1048576);
        })(),
        'smart_import_cache' => 'filas=' . array_sum(array_map('count', unserialize(file_get_contents("$salida/analisis.ser")))),
        // Excel sintético de N filas x 20 columnas: escribirlo (exportes) y leerlo (importaciones web).
        'excel_escribir' => (function () use ($n, $salida) {
            $x = new PhpOffice\PhpSpreadsheet\Spreadsheet();
            $h = $x->getActiveSheet();
            for ($f = 1; $f <= $n; $f++) {
                $h->fromArray(array_fill(0, 20, "dato de ejemplo $f"), null, "A$f");
            }
            PhpOffice\PhpSpreadsheet\IOFactory::createWriter($x, 'Xlsx')->save("$salida/filas_$n.xlsx");

            return "filas=$n";
        })(),
        'excel_leer' => 'filas=' . count(PhpOffice\PhpSpreadsheet\IOFactory::load("$salida/filas_$n.xlsx")->getSheet(0)->toArray()),
        'kml_leer' => (function () use ($n) {
            $p = '<Placemark><name>Punto</name><description>Ejemplo</description><LineString><coordinates>'
                . str_repeat('-99.100000,19.400000,0 ', 20) . '</coordinates></LineString></Placemark>';
            $r = App\Modules\Addons\MapaRed\Services\KmlParserService::parseKmlToJson(
                '<?xml version="1.0"?><kml><Document>' . str_repeat($p, $n) . '</Document></kml>');

            return "placemarks=$n json_mb=" . round(strlen(json_encode($r)) / 1048576, 1);
        })(),
        default => throw new InvalidArgumentException('operación desconocida'),
    };
    $informar('OK ' . $res);
} catch (Throwable $e) {
    $informar('ERROR ' . get_class($e) . ': ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160));
}
$hecho = true;
