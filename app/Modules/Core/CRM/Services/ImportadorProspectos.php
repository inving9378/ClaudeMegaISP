<?php

namespace App\Modules\Core\CRM\Services;

use App\Models\User;
use App\Support\PersonaMoralCrm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * #4239: previsualiza un CSV de prospectos. SOLO LEE: no escribe en BD.
 * #4240: marca como rechazadas las filas duplicadas por teléfono (solo dígitos, mismo criterio que
 * ProspectImportApiController de Embajadores) o correo (sin mayúsculas), dentro del CSV y contra
 * crm_main_information (phone, phone2, email), consultando por lotes.
 * Columnas: nombre, telefono, correo, dueno (login_user del dueño; nunca un id).
 * Usa las mismas reglas de nombre, teléfono y correo que CrmCreateRequest (sin sus reglas de duplicado,
 * ni apellidos/estatus/colonia, que el CSV no trae).
 */
class ImportadorProspectos
{
    public const TOPE_FILAS = 500;

    private const ALIAS = [
        'nombre' => 'nombre', 'name' => 'nombre',
        'telefono' => 'telefono', 'teléfono' => 'telefono', 'phone' => 'telefono',
        'correo' => 'correo', 'email' => 'correo',
        'dueno' => 'dueno', 'dueño' => 'dueno', 'login_user' => 'dueno', 'owner' => 'dueno',
    ];

    /** @return array{validas: array<int,array>, rechazadas: array<int,array{fila:int,motivo:string}>} */
    public function previsualizar(string $rutaCsv): array
    {
        $validas = [];
        $rechazadas = [];

        if (! is_file($rutaCsv) || ! is_readable($rutaCsv) || ($fh = fopen($rutaCsv, 'r')) === false) {
            return ['validas' => [], 'rechazadas' => [['fila' => 0, 'motivo' => 'No se pudo leer el archivo']]];
        }

        $encabezado = fgetcsv($fh, 0, ',', '"', '');
        if ($encabezado === false) {
            fclose($fh);
            return ['validas' => [], 'rechazadas' => [['fila' => 0, 'motivo' => 'El archivo está vacío']]];
        }
        $columnas = array_map(function ($c) {
            $c = mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)));
            return self::ALIAS[$c] ?? $c;
        }, $encabezado);

        $faltan = array_diff(['nombre', 'telefono', 'correo', 'dueno'], $columnas);
        if ($faltan) {
            fclose($fh);
            return ['validas' => [], 'rechazadas' => [['fila' => 1, 'motivo' => 'Faltan columnas: ' . implode(', ', $faltan)]]];
        }

        $duenos = [];
        $fila = 1;
        $leidas = 0;
        while (($celdas = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $fila++;
            if ($celdas === [null]) {
                continue; // línea en blanco
            }
            if (++$leidas > self::TOPE_FILAS) {
                $rechazadas[] = ['fila' => $fila, 'motivo' => 'Excede el tope de ' . self::TOPE_FILAS . ' filas'];
                continue;
            }
            $datos = [];
            foreach ($columnas as $i => $col) {
                $datos[$col] = trim((string) ($celdas[$i] ?? ''));
            }

            $v = Validator::make($datos, [
                'nombre' => ['required', 'regex:' . PersonaMoralCrm::regexNombre(new Request())],
                'telefono' => ['required'],
                'correo' => ['nullable', 'email'],
                'dueno' => ['required'],
            ], [], ['nombre' => 'nombre', 'telefono' => 'teléfono', 'correo' => 'correo', 'dueno' => 'dueño']);
            if ($v->fails()) {
                $rechazadas[] = ['fila' => $fila, 'motivo' => implode('; ', $v->errors()->all())];
                continue;
            }

            $login = $datos['dueno'];
            $duenos[$login] ??= User::where('login_user', $login)->value('id');
            if (! $duenos[$login]) {
                $rechazadas[] = ['fila' => $fila, 'motivo' => 'El dueño no existe (login_user)'];
                continue;
            }

            $validas[] = [
                'fila' => $fila,
                'nombre' => $datos['nombre'],
                'telefono' => $datos['telefono'],
                'correo' => $datos['correo'] !== '' ? $datos['correo'] : null,
                'dueno_login' => $login,
                'owner_id' => $duenos[$login],
            ];
        }
        fclose($fh);

        [$validas, $dups] = $this->separarDuplicados($validas);
        $rechazadas = array_merge($rechazadas, $dups);
        usort($rechazadas, fn ($a, $b) => $a['fila'] <=> $b['fila']);

        return ['validas' => $validas, 'rechazadas' => $rechazadas];
    }

    private static function soloDigitos(string $t): string
    {
        return preg_replace('/\D/', '', $t);
    }

    /** @return array{0: array<int,array>, 1: array<int,array{fila:int,motivo:string}>} */
    private function separarDuplicados(array $validas): array
    {
        if (! $validas) {
            return [[], []];
        }
        $tels = array_values(array_unique(array_filter(array_map(fn ($v) => self::soloDigitos($v['telefono']), $validas))));
        $correos = array_values(array_unique(array_filter(array_map(fn ($v) => $v['correo'] ? mb_strtolower($v['correo']) : '', $validas))));

        $telsBd = [];
        $correosBd = [];
        $norm = fn ($c) => "REGEXP_REPLACE(COALESCE($c,''),'[^0-9]','')";
        foreach (array_chunk($tels, 500) as $lote) {
            $in = implode(',', array_fill(0, count($lote), '?'));
            foreach (['phone', 'phone2'] as $col) {
                $q = DB::table('crm_main_information')->whereRaw($norm($col) . " IN ($in)", $lote)
                    ->selectRaw($norm($col) . ' as t')->pluck('t');
                foreach ($q as $t) {
                    $telsBd[$t] = true;
                }
            }
        }
        foreach (array_chunk($correos, 500) as $lote) {
            foreach (DB::table('crm_main_information')->whereIn('email', $lote)->pluck('email') as $e) {
                $correosBd[mb_strtolower($e)] = true;
            }
        }

        $ok = [];
        $dups = [];
        $telsVistos = [];
        $correosVistos = [];
        foreach ($validas as $v) {
            $t = self::soloDigitos($v['telefono']);
            $c = $v['correo'] ? mb_strtolower($v['correo']) : '';
            $motivo = null;
            if ($t !== '' && isset($telsVistos[$t])) {
                $motivo = 'Teléfono duplicado en el archivo (fila ' . $telsVistos[$t] . ')';
            } elseif ($c !== '' && isset($correosVistos[$c])) {
                $motivo = 'Correo duplicado en el archivo (fila ' . $correosVistos[$c] . ')';
            } elseif ($t !== '' && isset($telsBd[$t])) {
                $motivo = 'Ya existe un prospecto con ese teléfono';
            } elseif ($c !== '' && isset($correosBd[$c])) {
                $motivo = 'Ya existe un prospecto con ese correo';
            }
            if ($motivo) {
                $dups[] = ['fila' => $v['fila'], 'motivo' => $motivo];
                continue;
            }
            if ($t !== '') {
                $telsVistos[$t] = $v['fila'];
            }
            if ($c !== '') {
                $correosVistos[$c] = $v['fila'];
            }
            $ok[] = $v;
        }

        return [$ok, $dups];
    }
}
