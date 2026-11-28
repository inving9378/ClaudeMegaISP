<?php

/**
 * Inventario de permisos por módulo del sidebar (#2223, Fase 0). SOLO LECTURA.
 *
 *   php scripts/auditoria/inventario-permisos-modulo.php [carpeta_salida]
 *
 * La sesión de MySQL queda en READ ONLY y caché/sesión en memoria: no puede escribir en la base ni
 * tiene opción de aplicar nada. Solo deja archivos en la carpeta de salida (por defecto
 * storage/app/inventario-permisos, fuera de git).
 */

use App\Models\User;
use App\Modules\Core\Layout\ViewComposers\SidebarComposer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array']);
DB::statement('SET SESSION TRANSACTION READ ONLY');

$out = rtrim($argv[1] ?? storage_path('app/inventario-permisos'), '/');
is_dir($out) || mkdir($out, 0775, true);

const NOMBRE = '/^[A-Za-z][A-Za-z0-9]*(?:[._\-][A-Za-z0-9]+)+$/';
// Valores que ocupan el lugar de un permiso en module.json o en el código pero no lo son.
const NO_SON_PERMISOS = '/^(admin_only|sanctum_|mcp_|roadmap_externo_|jarvis_estado$|cache-reset$)/';

// ── 1. Base de datos ────────────────────────────────────────────────────────
$db = DB::table('permissions')->orderBy('name')->get(['id', 'name', 'guard_name', 'context']);
$nombres = $db->pluck('name')->all();
$enBase = array_flip($nombres);

// ── 2. Sidebar real: se pinta con un usuario en memoria que lo puede todo ────
$fantasma = new User();
$fantasma->setRelation('roles', collect(['DESARROLLADOR', 'super-administrator', 'Administrador'])
    ->map(fn ($n) => new Role(['name' => $n, 'guard_name' => 'web'])));
$fantasma->setRelation('permissions', collect());
Gate::before(fn () => true);
auth()->setUser($fantasma);

$vista = view()->file($base . '/app/Modules/Core/Layout/views/sidebar.blade.php');
(new SidebarComposer())->compose($vista);
$html = $vista->render();

$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8">' . $html);
$xp = new DOMXPath($dom);
$limpia = fn (string $s) => trim(preg_replace('/\s+/u', ' ', $s));
$ruta = fn (string $u) => str_starts_with($u, 'javascript') ? null : ('/' . trim((string) parse_url($u, PHP_URL_PATH), '/'));
$sidebar = [];
$seccion = '';
foreach ($xp->query('//ul[@id="side-menu"]/li') as $li) {
    if (str_contains($li->getAttribute('class'), 'menu-title')) {
        $seccion = $limpia($li->textContent);
        continue;
    }
    $a = $xp->query('./a', $li)->item(0);
    if (! $a) {
        continue;
    }
    $span = $xp->query('./span[not(contains(@class,"badge"))]', $a)->item(0);
    $etiqueta = $limpia($span ? $span->textContent : $a->textContent);
    $hijos = [];
    $urls = array_filter([$ruta($a->getAttribute('href'))]);
    foreach ($xp->query('./ul//a', $li) as $h) {
        $u = $ruta($h->getAttribute('href'));
        $hijos[] = ['label' => $limpia($h->textContent), 'url' => $u];
        $u && $urls[] = $u;
    }
    $sidebar[] = ['orden' => count($sidebar) + 1, 'seccion' => $seccion, 'modulo' => $etiqueta,
        'urls' => array_values(array_unique($urls)), 'hijos' => $hijos];
}
$etiquetas = array_column($sidebar, 'modulo');

// ── 3. Archivos: verificaciones, menciones y declaraciones ───────────────────
$archivos = [];
foreach (['app', 'resources', 'routes', 'config', 'database'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$base/$dir", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = substr($f->getPathname(), strlen($base) + 1);
        if (preg_match('/\.(php|vue|js|json)$/', $p) && ! preg_match('#(^|/)(node_modules|tests|lang)/|\.min\.js$#', $p)) {
            $archivos[] = $p;
        }
    }
}
sort($archivos);

$sinComentarios = function (string $codigo): string {
    $s = '';
    foreach (token_get_all($codigo) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $s .= str_repeat("\n", substr_count($t[1], "\n"));
            continue;
        }
        $s .= is_array($t) ? $t[1] : $t;
    }

    return $s;
};

$verificados = [];   // nombre => [archivo:línea]
$dinamicos = [];     // prefijo => [archivo:línea]
$menciones = [];     // nombre => [archivo]
$declarados = [];    // nombre => [archivo]
$enMigracion = [];   // nombre => true
$moduloJson = [];    // permiso => carpeta del módulo
$llamadas = [
    '/(?:->|::)(?:can|cannot|cant|canAny|canany|hasPermissionTo|checkPermissionTo|hasAnyPermission|hasAllPermissions|hasDirectPermission|authorize)\(\s*(\[[^\]]*\]|\'[^\'\n]*\'|"[^"\n]*")/',
    '/Gate::(?:allows|denies|check|any|authorize|inspect)\(\s*(\[[^\]]*\]|\'[^\'\n]*\'|"[^"\n]*")/',
    '/@(?:can|cannot|canany|elsecan|elsecanany)\(\s*(\[[^\]]*\]|\'[^\'\n]*\'|"[^"\n]*")/',
    '/[\'"](?:permission|can|role_or_permission):([^\'"\n]+)[\'"]/',
    '/\bPERMISOS?(?:_[A-Z_]+)?\s*=\s*(\'[^\'\n]*\'|"[^"\n]*")/',
    '/(?:hasPermission|hasPermissionTo|tienePermiso|\bpuede|\$can|\.can)\(\s*(\'[^\'\n]*\'|"[^"\n]*"|`[^`\n]*`)/',
    '/v-has-?[Pp]ermission="\s*(\'[^\'"\n]*\')/',
    '/permissions?(?:\.value)?(?:\.includes\(|\[)\s*(\'[^\'\n]*\'|"[^"\n]*")/',
];

foreach ($archivos as $p) {
    $c = file_get_contents("$base/$p");
    $php = str_ends_with($p, '.php');
    if ($php && ! str_ends_with($p, '.blade.php')) {
        $c = $sinComentarios($c);
    }
    $migracion = (bool) preg_match('#(^|/)(migrations|migrations_old|seeders|seeds)/#', $p);
    $esModulo = str_ends_with($p, 'module.json');
    $soloDeclara = $migracion || str_ends_with($p, 'rol/helper/constants.js') || str_ends_with($p, 'user/helper/constants.js');
    preg_match_all('/[\'"`]([A-Za-z][A-Za-z0-9_.\-]*)[\'"`]/', $c, $m);
    $literales = array_unique($m[1]);

    if ($esModulo) {
        $j = json_decode($c, true) ?: [];
        foreach ($j['permissions'] ?? [] as $d) {
            $n = is_array($d) ? ($d['name'] ?? null) : $d;
            if ($n) {
                $moduloJson[$n] ??= basename(dirname($p));
                $declarados[$n][] = $p;
            }
        }
        preg_match_all('/"(?:permission|scope)"\s*:\s*"([^"]+)"/', $c, $mm, PREG_OFFSET_CAPTURE);
        foreach ($mm[1] as [$n, $off]) {
            preg_match(NOMBRE, $n) && $verificados[$n][] = $p . ':' . (substr_count($c, "\n", 0, $off) + 1);
        }
        continue;
    }

    foreach ($literales as $l) {
        if (isset($enBase[$l])) {
            if ($soloDeclara) {
                $declarados[$l][] = $p;
                $migracion && $enMigracion[$l] = true;
            } elseif ($p !== 'config/route_permission.php') {
                $menciones[$l][] = $p;
            }
        }
    }
    if ($soloDeclara) {
        continue;
    }
    foreach ($llamadas as $re) {
        preg_match_all($re, $c, $mm, PREG_OFFSET_CAPTURE);
        foreach ($mm[1] as [$arg, $off]) {
            $donde = $p . ':' . (substr_count($c, "\n", 0, $off) + 1);
            if (preg_match_all('/[\'"`]([^\'"`]*)[\'"`]/', $arg, $q)) {
                $vals = $q[1];
            } else {
                $vals = preg_split('/[|,]/', $arg);
            }
            foreach ($vals as $v) {
                $v = trim($v);
                if (preg_match('/^([A-Za-z][A-Za-z0-9_.\-]*[._\-])(?:\{?\$|$)/', $v, $d)) {
                    $dinamicos[$d[1]][] = $donde;
                } elseif (preg_match(NOMBRE, $v)) {
                    // puede('x') de la caja del mapa significa mapa_red.caja.x
                    str_contains($p, 'mapared/components/caja-servicio') && ! str_starts_with($v, 'mapa_red') && $v = "mapa_red.caja.$v";
                    $verificados[$v][] = $donde;
                }
            }
        }
    }
}

$mapaRutas = config('route_permission', []);
foreach (DB::table('module_sidebar_config')->whereNotNull('permission')->pluck('permission') as $n) {
    $verificados[$n][] = 'BD:module_sidebar_config';
}

// Llaves repetidas en config/route_permission.php (PHP se queda con la última, sin avisar).
preg_match_all('/^ {4}[\'"]([^\'"]+)[\'"]\s*=>/m', $sinComentarios(file_get_contents("$base/config/route_permission.php")), $m);
$llavesRepetidas = array_filter(array_count_values($m[1]), fn ($n) => $n > 1);

// ── 4. Pantalla de roles: lo curado en constants.js ──────────────────────────
$constantes = "$base/resources/js/components/module/adminstration/rol/helper/constants.js";
$js = 'const fs=require("fs");let s=fs.readFileSync(process.argv[1],"utf8").replace(/^import[^;]*;/gm,"").replace(/^export /gm,"");'
    . 'const f=new Function("ref",s+";return fieldsJson;")((v)=>({value:v}));'
    . 'process.stdout.write(JSON.stringify(Object.entries(f).flatMap(([t,l])=>l.map(x=>[t,x.field]))))';
$proc = new Symfony\Component\Process\Process(['node', '-e', $js, $constantes]);
$proc->mustRun();
$pestanas = [];
foreach (json_decode($proc->getOutput(), true) as [$tab, $campo]) {
    $pestanas[$campo][] = $tab;
}

// ── 5. Permiso → módulo del sidebar ──────────────────────────────────────────
// Puente entre nombres internos y la etiqueta que pinta el sidebar. «~X» = el módulo no tiene
// entrada propia en el sidebar (se llega por Administración / Configuración o por otra pantalla).
$porCarpeta = [
    'DevTools' => 'Desarrollador', 'Dashboard' => 'Dashboard', 'Planes' => 'Planes', 'CRM' => 'Clientes potenciales',
    'Clientes' => 'Clientes', 'GestionRed' => 'Gestión de red', 'Finanzas' => 'Finanzas', 'Inventario' => 'Inventario',
    'Mapas' => 'Mapas', 'CobranzaBlaster' => 'Campañas/Blaster', 'MegaFamilia' => 'MegaFamilia',
    'Scheduling' => 'Scheduling', 'Embajadores' => 'Embajadores', 'Flotas' => 'Flotas', 'Talento' => 'Talento',
    'Marketing' => 'Marketing', 'WhatsAppAgent' => 'WhatsApp', 'VoIP' => 'VoIP', 'CentroProyecto' => 'Centro de Proyecto',
    'PortalPago' => 'Portal de Pago', 'Configuracion' => 'Configuración', 'Usuarios' => 'Administración',
    'Roadmap' => 'Desarrollador', 'Release' => 'Desarrollador', 'Empresa' => 'Manual Operativo de Meganet',
    'MapaRed' => 'MAPA DE RED', 'DocumentacionCorporativa' => 'Doc. Corporativa', 'IA' => 'Asistente IA',
    'Mensajes' => 'Mensajes', 'Tickets' => 'Tickets', 'Vendedores' => 'Vendedores', 'Inversiones' => 'Inversiones',
    'MonitoreoOficial' => 'Monitoreo Oficial',
];
$porTab = [
    'dashboard' => 'Dashboard', 'plan' => 'Planes', 'crm' => 'Clientes potenciales', 'client' => 'Clientes',
    'seller' => 'Vendedores', 'ticket' => 'Tickets', 'finance' => 'Finanzas', 'maps' => 'Mapas', 'olts' => 'OLTs',
    'scheduling' => 'Scheduling', 'network' => 'Gestión de red', 'inventory' => 'Inventario',
    'administration' => 'Administración', 'configuration' => 'Configuración', 'message' => 'Mensajes',
    'releases' => 'Desarrollador', 'marketing' => 'Marketing', 'embajadores' => 'Embajadores', 'fleet' => 'Flotas',
    'cobranza' => 'Campañas/Blaster', 'whatsapp' => 'WhatsApp', 'ia' => 'Asistente IA', 'asistente_flotante' => 'Asistente IA',
    'warroom' => '~WarRoom', 'evaluador' => '~EvaluadorEmpresarial', 'payments' => '~Payments', 'partners' => 'Administración',
    'megafamilia' => 'MegaFamilia', 'roadmap' => 'Desarrollador', 'app' => 'Talento',
];
$porPrefijo = [
    'dashboard' => 'Dashboard', 'plan' => 'Planes', 'contratables' => 'Planes', 'crm' => 'Clientes potenciales',
    'client' => 'Clientes', 'router' => 'Gestión de red', 'ipv4' => 'Gestión de red', 'ipv6' => 'Gestión de red',
    'network' => 'Gestión de red', 'red' => 'Gestión de red', 'mikrotik' => 'Gestión de red', 'finance' => 'Finanzas',
    'finanzas' => 'Finanzas', 'inventory' => 'Inventario', 'olt' => 'OLTs', 'maps' => 'Mapas',
    'cobranza' => 'Campañas/Blaster', 'megafamilia' => 'MegaFamilia', 'scheduling' => 'Scheduling',
    'templatetask' => 'Scheduling', 'embajadores' => 'Embajadores', 'fleet' => 'Flotas', 'talento' => 'Talento',
    'marketing' => 'Marketing', 'whatsapp' => 'WhatsApp', 'voip' => 'VoIP', 'pagos' => 'Portal de Pago',
    'roadmap' => 'Desarrollador', 'release' => 'Desarrollador', 'releases' => 'Desarrollador',
    'devtools' => 'Desarrollador', 'config' => 'Configuración', 'admin' => 'Administración',
    'mapa_red' => 'MAPA DE RED', 'documentacion-corporativa' => 'Doc. Corporativa', 'ia' => 'Asistente IA',
    'inbox' => 'Mensajes', 'ticket' => 'Tickets', 'seller' => 'Vendedores', 'inversiones' => 'Inversiones',
];
$normal = fn (?string $m) => $m === null ? null : (in_array(ltrim($m, '~'), $etiquetas, true) ? ltrim($m, '~') : '~' . ltrim($m, '~'));

// Prefijo de URL → módulo(s) del sidebar que enlazan ahí.
$urlModulo = [];
foreach ($sidebar as $s) {
    foreach ($s['urls'] as $u) {
        $seg = explode('/', trim($u, '/'))[0] ?? '';
        $seg !== '' && $urlModulo[$seg][$s['modulo']] = true;
    }
}
// Verificaciones escritas en el propio sidebar → módulo.
$gate = [];
foreach (glob("$base/resources/views/module-sidebar/*.blade.php") as $f) {
    $clave = basename($f, '.blade.php');
    $item = DB::table('module_sidebar_config')->where('module_key', $clave)->value('sidebar_label');
    $etq = collect($etiquetas)->first(fn ($e) => $e === $item || mb_strtolower($e) === str_replace('-', ' ', $clave));
    if (! $etq) {
        continue;
    }
    preg_match_all('/(?:can\(|canany\(\[)\s*[\'"]([^\'"]+)[\'"]/', file_get_contents($f), $m);
    foreach ($m[1] as $perm) {
        $gate[$perm][$etq] = true;
    }
}
foreach (['whatsapp_manage_instances' => 'WhatsApp', 'whatsapp_manage_functions' => 'WhatsApp',
    'whatsapp_view_conversations' => 'WhatsApp', 'empresa_manual_view' => 'Manual Operativo de Meganet'] as $p => $e) {
    $gate[$p][$e] = true;
}

$mapa = [];
foreach ($nombres as $n) {
    $v = [];
    if (isset($gate[$n])) {
        $v['menu'] = array_keys($gate[$n]);
    }
    if (isset($moduloJson[$n])) {
        $v['modulo'] = [$normal($porCarpeta[$moduloJson[$n]] ?? '~' . $moduloJson[$n])];
    }
    $porUrl = [];
    foreach ((array) ($mapaRutas[$n] ?? []) as $r) {
        $seg = explode('/', trim((string) $r, '/'))[0] ?? '';
        if ($seg !== '' && count($urlModulo[$seg] ?? []) === 1) {
            $porUrl[array_key_first($urlModulo[$seg])] = true;
        }
    }
    $porUrl && $v['ruta'] = array_keys($porUrl);
    $tabs = array_values(array_unique(array_filter(array_map(fn ($t) => $normal($porTab[$t] ?? null), $pestanas[$n] ?? []))));
    $tabs && $v['pestana'] = $tabs;
    $pref = str_starts_with($n, 'mapa_red') ? 'mapa_red' : (str_starts_with($n, 'documentacion-corporativa') ? 'documentacion-corporativa' : preg_split('/[._\-]/', $n)[0]);
    isset($porPrefijo[$pref]) && $v['prefijo'] = [$normal($porPrefijo[$pref])];

    $modulo = null;
    $criterio = '';
    if (isset($v['menu']) && count($v['menu']) === 1) {
        [$modulo, $criterio] = [$v['menu'][0], 'menu'];
    } else {
        $fuertes = array_intersect_key($v, array_flip(['menu', 'modulo', 'ruta', 'pestana']));
        $cand = array_values(array_unique(array_merge([], ...array_values($fuertes))));
        if (count($cand) === 1) {
            [$modulo, $criterio] = [$cand[0], implode('+', array_keys($fuertes))];
        } elseif (! $cand && isset($v['prefijo'])) {
            [$modulo, $criterio] = [$v['prefijo'][0], 'prefijo'];
        }
    }
    $mapa[$n] = ['modulo' => $modulo, 'criterio' => $criterio, 'votos' => $v];
}

// ── 6. Estados ───────────────────────────────────────────────────────────────
$estado = [];
foreach ($nombres as $n) {
    $dyn = array_filter(array_keys($dinamicos), fn ($p) => str_starts_with($n, $p));
    $estado[$n] = isset($verificados[$n]) ? 'verificado'
        : (isset($menciones[$n]) ? 'mencionado'
        : (isset($mapaRutas[$n]) ? 'solo_mapa_rutas'
        : ($dyn ? 'posible_dinamico' : 'huerfano')));
}
$faltantes = array_filter(array_diff_key($verificados, $enBase), fn ($n) => ! preg_match(NO_SON_PERMISOS, $n), ARRAY_FILTER_USE_KEY);
$faltantesRutas = array_values(array_diff(array_keys($mapaRutas), $nombres));
$faltantesModulo = array_values(array_diff(array_keys($moduloJson), $nombres));
$sinCurar = array_values(array_filter($nombres, fn ($n) => ! isset($pestanas[$n])));
$fantasmasUi = array_values(array_diff(array_keys($pestanas), $nombres));
$curadoDoble = array_filter($pestanas, fn ($t) => count($t) > 1);
$similares = [];
foreach ($nombres as $n) {
    $t = preg_split('/[._\-]/', strtolower($n));
    sort($t);
    $similares[implode(' ', $t)][] = $n;
}
$similares = array_values(array_filter($similares, fn ($g) => count($g) > 1));

// ── 7. Foto de permisos efectivos (para comparar antes/después) ──────────────
$foto = [];
foreach (DB::table('roles')->orderBy('name')->get() as $r) {
    $l = DB::table('role_has_permissions as x')->join('permissions as p', 'p.id', '=', 'x.permission_id')
        ->where('x.role_id', $r->id)->orderBy('p.name')->pluck('p.name')->all();
    $colgando = DB::table('role_has_permissions as x')->leftJoin('permissions as p', 'p.id', '=', 'x.permission_id')
        ->where('x.role_id', $r->id)->whereNull('p.id')->count();
    $foto[$r->name] = ['n' => count($l), 'sha1' => sha1(implode("\n", $l)), 'colgando' => $colgando, 'permisos' => $l];
}
$cuentas = [];
foreach (DB::select('SELECT u.model_id id, p.name n FROM model_has_permissions u JOIN permissions p ON p.id=u.permission_id WHERE u.model_type LIKE ?
        UNION SELECT m.model_id, p.name FROM model_has_roles m JOIN role_has_permissions r ON r.role_id=m.role_id JOIN permissions p ON p.id=r.permission_id WHERE m.model_type LIKE ?
        ORDER BY 1, 2', ['%User', '%User']) as $f) {
    $cuentas[$f->id][] = $f->n;
}
$cuentas = array_map(fn ($l) => ['n' => count($l), 'sha1' => sha1(implode("\n", $l))], $cuentas);

// ── 8. Salida ────────────────────────────────────────────────────────────────
$cnt = fn (array $a) => array_count_values($a);
$dudosos = array_filter($mapa, fn ($m) => $m['modulo'] === null);
$resumen = [];
foreach ($mapa as $n => $m) {
    $k = $m['modulo'] ?? '(dudoso)';
    $resumen[$k] ??= ['total' => 0, 'curados' => 0, 'sin_curar' => 0, 'huerfanos' => 0, 'faltantes' => 0];
    $resumen[$k]['total']++;
    $resumen[$k][isset($pestanas[$n]) ? 'curados' : 'sin_curar']++;
    $estado[$n] === 'huerfano' && $resumen[$k]['huerfanos']++;
}
foreach (array_keys($faltantes) as $n) {
    $pref = preg_split('/[._\-]/', $n)[0];
    $k = $normal($porPrefijo[$pref] ?? null) ?? '(dudoso)';
    $resumen[$k] ??= ['total' => 0, 'curados' => 0, 'sin_curar' => 0, 'huerfanos' => 0, 'faltantes' => 0];
    $resumen[$k]['faltantes']++;
}
$orden = array_flip($etiquetas);
uksort($resumen, fn ($a, $b) => [$orden[$a] ?? 900, $a] <=> [$orden[$b] ?? 900, $b]);

$commit = trim((string) shell_exec('git -C ' . escapeshellarg($base) . ' rev-parse --short HEAD'));
$md = "Generado " . date('Y-m-d H:i') . " · commit `$commit` · base `" . DB::getDatabaseName() . "`\n\n";
$md .= "### A. Cifras\n\n| Medida | Total |\n|---|---|\n";
$cifras = [
    'Permisos en la base' => count($nombres),
    'por guard' => json_encode($cnt($db->pluck('guard_name')->all())),
    'por context' => json_encode($cnt($db->pluck('context')->all())),
    'Llaves en config/route_permission.php' => count($mapaRutas),
    'Llaves repetidas en ese archivo' => count($llavesRepetidas),
    'Permisos de la base nombrados en migraciones/seeders' => count($enMigracion),
    'Nombres declarados en algún module.json (incluye los que no existen en la base)' => count($moduloJson),
    'Nombres distintos que el código verifica' => count($verificados),
    'Marcas de autenticación que no son permisos (excluidas de faltantes)' => count(preg_grep(NO_SON_PERMISOS, array_keys($verificados))),
    'Estado: verificado en código' => $cnt($estado)['verificado'] ?? 0,
    'Estado: solo mencionado como texto' => $cnt($estado)['mencionado'] ?? 0,
    'Estado: solo en el mapa de rutas' => $cnt($estado)['solo_mapa_rutas'] ?? 0,
    'Estado: posible uso dinámico' => $cnt($estado)['posible_dinamico'] ?? 0,
    'Estado: huérfano (solo declarado o nada)' => $cnt($estado)['huerfano'] ?? 0,
    'Faltantes: verificados en código y no están en la base' => count($faltantes),
    'Faltantes: en el mapa de rutas y no en la base' => count($faltantesRutas),
    'Faltantes: en module.json y no en la base' => count($faltantesModulo),
    'Curados en alguna pestaña de la pantalla de roles' => count($nombres) - count($sinCurar),
    'Sin curar (caen en «Otros / Sin categorizar»)' => count($sinCurar),
    'Casillas de la pantalla sin permiso en la base' => count($fantasmasUi),
    'Casillas repetidas en la pantalla' => count($curadoDoble),
    'Grupos de nombres casi iguales' => count($similares),
    'Con módulo propuesto' => count($nombres) - count($dudosos),
    '… de ellos, en módulo sin entrada propia en el sidebar (~)' => count(array_filter($mapa, fn ($m) => str_starts_with((string) $m['modulo'], '~'))),
    'Dudosos' => count($dudosos),
];
foreach ($cifras as $k => $v) {
    $md .= "| $k | $v |\n";
}
$md .= "\n### B. Sidebar tal como se pinta (orden)\n\n";
foreach ($sidebar as $s) {
    $md .= "{$s['orden']}. **{$s['modulo']}** ({$s['seccion']})" . ($s['hijos'] ? ': ' . implode(' · ', array_column($s['hijos'], 'label')) : '') . "\n";
}
$md .= "\n### C. Resumen por módulo\n\n«~» = sin entrada propia en el sidebar. Faltantes se atribuyen solo por prefijo.\n\n| Módulo | Total | En pestaña | Sin pestaña | Huérfanos | Faltantes |\n|---|---|---|---|---|---|\n";
foreach ($resumen as $k => $r) {
    $md .= "| $k | " . implode(' | ', $r) . " |\n";
}
$lista = fn (array $l) => $l ? implode(', ', array_map(fn ($x) => "`$x`", $l)) : '—';
$md .= "\n### D. Faltantes (verificados en código, no existen en la base)\n\n";
ksort($faltantes);
foreach ($faltantes as $n => $d) {
    $md .= "- `$n` — {$d[0]}" . (count($d) > 1 ? ' (+' . (count($d) - 1) . ')' : '') . "\n";
}
$md .= "\nEn el mapa de rutas sin existir: " . $lista($faltantesRutas) . "\n\nEn module.json sin existir: " . $lista($faltantesModulo) . "\n";
$md .= "\n### E. Huérfanos\n\n" . $lista(array_keys($estado, 'huerfano')) . "\n";
$md .= "\nPosible uso dinámico: " . $lista(array_keys($estado, 'posible_dinamico')) . "\n";
$md .= "\nSolo en el mapa de rutas (autorizan por URL): " . count(array_keys($estado, 'solo_mapa_rutas')) . " (detalle en permisos.csv).\n";
$md .= "\n### F. Duplicados\n\nLlaves repetidas en route_permission: " . $lista(array_keys($llavesRepetidas)) . "\n\n";
foreach ($similares as $g) {
    $md .= '- ' . $lista($g) . "\n";
}
$md .= "\nCasillas repetidas: " . $lista(array_keys($curadoDoble)) . "\n\nCasillas sin permiso en la base: " . $lista($fantasmasUi) . "\n";
$md .= "\n### G. Mapa permiso → módulo (agrupado por módulo y criterio)\n\nCriterios: `menu` = lo pide el propio sidebar; `modulo` = module.json de origen; `ruta` = URL del mapa de rutas; `pestana` = pestaña actual de roles; `prefijo` = solo el nombre (el más débil).\n";
foreach (array_keys($resumen) as $k) {
    $grupo = [];
    foreach ($mapa as $n => $m) {
        $m['modulo'] === $k && $grupo[$m['criterio']][] = $n;
    }
    if (! $grupo) {
        continue;
    }
    $md .= "\n**$k**\n\n";
    foreach ($grupo as $c => $l) {
        $md .= "- _{$c}_: " . $lista($l) . "\n";
    }
}
$md .= "\n### H. Dudosos (sin asignar a propósito)\n\n";
$porConflicto = [];
foreach ($dudosos as $n => $m) {
    $t = [];
    foreach ($m['votos'] as $c => $l) {
        $t[] = "$c=" . implode('/', $l);
    }
    $porConflicto[$t ? implode(' · ', $t) : 'sin ninguna señal'][] = $n;
}
ksort($porConflicto);
foreach ($porConflicto as $c => $l) {
    $md .= "- **$c**: " . $lista($l) . "\n";
}
$md .= "\n### I. Foto de permisos por rol (línea base antes/después)\n\n| Rol | Permisos vigentes | Filas colgando | sha1 de la lista |\n|---|---|---|---|\n";
foreach ($foto as $r => $f) {
    $md .= "| $r | {$f['n']} | {$f['colgando']} | `" . substr($f['sha1'], 0, 12) . "` |\n";
}
$md .= "\nCuentas con permisos efectivos (rol ∪ directos): " . count($cuentas) . "; con permisos directos: "
    . DB::table('model_has_permissions')->distinct()->count('model_id') . ".\n";

file_put_contents("$out/inventario.md", $md);
file_put_contents("$out/foto-efectivos.json", json_encode(['commit' => $commit, 'roles' => $foto, 'cuentas' => $cuentas], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$fh = fopen("$out/permisos.csv", 'w');
fputcsv($fh, ['permiso', 'guard', 'context', 'estado', 'modulo_propuesto', 'criterio', 'pestanas', 'declarado_en', 'donde_se_verifica']);
foreach ($db as $p) {
    fputcsv($fh, [$p->name, $p->guard_name, $p->context, $estado[$p->name], $mapa[$p->name]['modulo'], $mapa[$p->name]['criterio'],
        implode('|', $pestanas[$p->name] ?? []), $moduloJson[$p->name] ?? '', implode('|', array_slice($verificados[$p->name] ?? [], 0, 5))]);
}
fclose($fh);

echo $md;
echo "\nArchivos en $out\n";
