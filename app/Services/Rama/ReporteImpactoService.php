<?php

namespace App\Services\Rama;

use Symfony\Component\Process\Process;

/**
 * Item #2799 — reporte de impacto de una rama contra main (solo lectura sobre git).
 *
 * Lo usa `php artisan rama:reporte-impacto <rama>` para que Irving revise la rama de Henry antes de
 * mezclarla por partes. Seis apartados: archivos/módulos, migraciones, permisos, rutas, choques y
 * lo que puede afectar a producción. Nunca escribe en el repo ni en la base.
 */
class ReporteImpactoService
{
    /** Palabras que vuelven destructiva a una migración (se buscan solo dentro de up()). */
    private const DESTRUCTIVAS = '/(Schema::(drop|dropIfExists|rename|dropColumns)\b|->(drop\w*|renameColumn|rename|change)\s*\(|\btruncate\s*\(|DB::table\([^)]*\)->(delete|truncate)\s*\(|DB::statement\(\s*[\'"]\s*(DROP|TRUNCATE|DELETE|RENAME|ALTER\s+TABLE\s+\S+\s+(DROP|MODIFY|CHANGE|RENAME)))/i';

    public function __construct(private readonly string $repo)
    {
    }

    /** @return string[] líneas de salida de git (vacío si falla). */
    public function git(array $args, ?int &$codigo = null): string
    {
        $p = new Process(array_merge(['git', '-C', $this->repo], $args));
        $p->setTimeout(120);
        $p->run();
        $codigo = $p->getExitCode();
        return $p->getOutput();
    }

    public function existeRama(string $rama): bool
    {
        $this->git(['rev-parse', '--verify', '--quiet', $rama . '^{commit}'], $c);
        return $c === 0;
    }

    /** Arma el reporte completo como arreglo (el comando lo pinta en Markdown o HTML). */
    public function generar(string $rama, string $base = 'main'): array
    {
        $rango = "{$base}...{$rama}";
        $estado = $this->parsearEstado($this->git(['diff', '--name-status', '--no-renames', $rango]));
        $commits = array_values(array_filter(explode("\n", $this->git(['log', '--format=%h %s', "{$base}..{$rama}"]))));

        return [
            'rama'       => $rama,
            'base'       => $base,
            'commits'    => $commits,
            'archivos'   => $this->archivos($estado),
            'migraciones' => $this->migraciones($estado, $rama),
            'permisos'   => $this->permisos($rango),
            'rutas'      => $this->rutas($rango),
            'choques'    => $this->choques($rama, $base, array_keys($estado)),
            'produccion' => $this->produccion($rango, $estado, $base, $rama),
        ];
    }

    /** @return array<string,string> ruta => A|M|D */
    public function parsearEstado(string $salida): array
    {
        $r = [];
        foreach (array_filter(explode("\n", $salida)) as $l) {
            [$e, $ruta] = array_pad(explode("\t", $l, 2), 2, '');
            if ($ruta !== '') {
                $r[$ruta] = $e[0];
            }
        }
        return $r;
    }

    /** 1) Archivos y módulos tocados. */
    public function archivos(array $estado): array
    {
        $modulos = [];
        foreach ($estado as $ruta => $e) {
            $m = $this->modulo($ruta);
            $modulos[$m][$e] = ($modulos[$m][$e] ?? 0) + 1;
        }
        ksort($modulos);
        return ['total' => count($estado), 'por_modulo' => $modulos, 'lista' => $estado];
    }

    public function modulo(string $ruta): string
    {
        if (preg_match('#^app/Modules/(Core|Addons)/([^/]+)/#', $ruta, $m)) {
            return "app/Modules/{$m[1]}/{$m[2]}";
        }
        if (preg_match('#^resources/js/components/module/([^/]+)/#', $ruta, $m)) {
            return "resources/js/components/module/{$m[1]}";
        }
        $partes = explode('/', $ruta);
        return count($partes) > 1 ? $partes[0] . '/' . ($partes[1] ?? '') : '(raíz)';
    }

    /** 2) Migraciones nuevas, aditivas o destructivas (solo se mira up()). */
    public function migraciones(array $estado, string $rama): array
    {
        $r = [];
        foreach ($estado as $ruta => $e) {
            if ($e !== 'A' || !preg_match('#(^|/)database/migrations/.+\.php$|/migrations/.+\.php$#', $ruta)) {
                continue;
            }
            $codigo = $this->git(['show', "{$rama}:{$ruta}"]);
            $hallazgos = $this->hallazgosDestructivos($this->cuerpoUp($codigo));
            $r[] = ['archivo' => $ruta, 'tipo' => $hallazgos ? 'destructiva' : 'aditiva', 'hallazgos' => $hallazgos];
        }
        return $r;
    }

    public function cuerpoUp(string $codigo): string
    {
        if (!preg_match('/function\s+up\s*\([^)]*\)[^{]*\{/', $codigo, $m, PREG_OFFSET_CAPTURE)) {
            return $codigo;
        }
        $ini = $m[0][1] + strlen($m[0][0]);
        $nivel = 1;
        for ($i = $ini, $n = strlen($codigo); $i < $n && $nivel > 0; $i++) {
            $nivel += $codigo[$i] === '{' ? 1 : ($codigo[$i] === '}' ? -1 : 0);
        }
        return substr($codigo, $ini, $i - $ini - 1);
    }

    /** @return string[] fragmentos destructivos hallados. */
    public function hallazgosDestructivos(string $up): array
    {
        preg_match_all(self::DESTRUCTIVAS, $up, $m);
        return array_values(array_unique(array_map('trim', $m[0])));
    }

    /** Líneas agregadas (+) del diff, de los archivos que cumplan el filtro. */
    private function lineasAgregadas(string $rango, array $pathspec): array
    {
        $diff = $this->git(array_merge(['diff', '-U0', '--no-renames', $rango, '--'], $pathspec));
        $arch = '';
        $r = [];
        foreach (explode("\n", $diff) as $l) {
            if (str_starts_with($l, '+++ b/')) {
                $arch = substr($l, 6);
            } elseif (str_starts_with($l, '+') && !str_starts_with($l, '+++')) {
                $r[] = [$arch, substr($l, 1)];
            }
        }
        return $r;
    }

    /** 3) Permisos: route_permission, Permission::create, givePermissionTo y alerta de sync*. */
    public function permisos(string $rango): array
    {
        $out = ['route_permission' => [], 'crean' => [], 'asignan' => [], 'alertas' => []];
        foreach ($this->lineasAgregadas($rango, ['*.php']) as [$f, $l]) {
            if (str_contains($f, 'route_permission') && preg_match('/[\'"][^\'"]+[\'"]\s*=>/', $l)) {
                $out['route_permission'][] = "$f: " . trim($l);
            }
            if (preg_match('/Permission::(create|firstOrCreate|updateOrCreate)\b/', $l)) {
                $out['crean'][] = "$f: " . trim($l);
            }
            if (preg_match('/givePermissionTo\s*\(/', $l)) {
                $out['asignan'][] = "$f: " . trim($l);
            }
            if (preg_match('/->(syncRoles|syncPermissions)\s*\(/', $l)) {
                $out['alertas'][] = "ALERTA destructivo — $f: " . trim($l);
            }
        }
        return $out;
    }

    /** 4) Rutas nuevas o quitadas (diff de los archivos de rutas). */
    public function rutas(string $rango): array
    {
        $diff = $this->git(['diff', '-U0', '--no-renames', $rango, '--', 'routes/*.php', 'app/Modules/*/routes.php', 'app/Modules/*/*/routes.php', 'app/Modules/*/*/routes/*.php']);
        $r = ['nuevas' => [], 'quitadas' => []];
        $arch = '';
        foreach (explode("\n", $diff) as $l) {
            if (str_starts_with($l, '+++ b/')) {
                $arch = substr($l, 6);
            } elseif (preg_match('/^([+-])(?!\1\1)\s*(Route::|\$router->)/', $l, $m)) {
                $r[$m[1] === '+' ? 'nuevas' : 'quitadas'][] = "$arch: " . trim(substr($l, 1));
            }
        }
        // Una ruta editada aparece como quitada + nueva: se deja tal cual, Irving la lee como «cambiada».
        return $r;
    }

    /** 5) Choques con main (merge-tree) y archivos en común con cada rama viva circuito/item-*. */
    public function choques(string $rama, string $base, array $archivos): array
    {
        $arbol = $this->git(['merge-tree', '--write-tree', '--name-only', '--no-messages', $base, $rama], $codigo);
        $conflictos = [];
        if ($codigo === 1) {
            $lineas = array_values(array_filter(explode("\n", trim($arbol))));
            array_shift($lineas); // primera línea = id del árbol
            $conflictos = $lineas;
        }
        $enComun = [];
        foreach (array_filter(explode("\n", $this->git(['for-each-ref', '--format=%(refname:short)', 'refs/heads/circuito/item-*']))) as $otra) {
            if ($otra === $rama) {
                continue;
            }
            $comunes = array_values(array_intersect($archivos, array_filter(explode("\n", $this->git(['diff', '--name-only', '--no-renames', "{$base}...{$otra}"])))));
            if ($comunes) {
                $enComun[$otra] = $comunes;
            }
        }
        return ['conflictos_main' => $conflictos, 'motor' => $codigo === null || $codigo > 1 ? 'merge-tree no disponible en este git' : 'merge-tree', 'ramas_vivas' => $enComun];
    }

    /** 6) Lo que podría afectar a producción. */
    public function produccion(string $rango, array $estado, string $base, string $rama): array
    {
        $envNuevas = $envFuera = $schedule = $integraciones = $tablasGrandes = [];
        $patronInt = '/(WhatsApp|Evolution|MikroTik|Mikrotik|RouterOS|Olt|OLT|SmartOlt|Openpay|OpenPay|Medussa|Stripe|CFDI|Factura|Billing|Domiciliacion|Asterisk|AMI)/';
        foreach ($this->lineasAgregadas($rango, ['*.php', '*.blade.php']) as [$f, $l]) {
            if (str_starts_with($f, 'config/') && preg_match_all('/env\(\s*[\'"]([A-Z0-9_]+)[\'"]/', $l, $m)) {
                foreach ($m[1] as $k) {
                    $envNuevas[$k] = $f;
                }
            }
            if (!str_starts_with($f, 'config/') && !str_starts_with($f, 'database/') && !str_contains($f, '/migrations/')
                && preg_match('/(?<![\w>:$])env\(\s*[\'"]/', $l)) {
                $envFuera[] = "$f: " . trim($l);
            }
            if (str_contains($f, 'Console/Kernel.php') && preg_match('/->(command|job|call|exec)\s*\(|->(cron|daily|hourly|everyMinute|weekly)/', $l)) {
                $schedule[] = trim($l);
            }
            if (preg_match('/ShouldQueue|Queue::|dispatch(Sync)?\(/', $l)) {
                $schedule[] = "cola — $f: " . trim($l);
            }
        }
        foreach ($estado as $ruta => $e) {
            if (preg_match($patronInt, $ruta)) {
                $integraciones[] = "$e $ruta";
            }
        }
        foreach (array_keys($estado) as $ruta) {
            if (preg_match('#/migrations/.+\.php$#', $ruta) && ($estado[$ruta] ?? '') === 'A') {
                $cod = $this->git(['show', "{$rama}:{$ruta}"]);
                if (preg_match('/(clients|client_invoices|invoices|payments|transactions|activity_log|client_main_information)\b/', $cod)
                    && preg_match('/->(change|index|unique|foreign|dropColumn|renameColumn)\s*\(|ALTER\s+TABLE/i', $this->cuerpoUp($cod))) {
                    $tablasGrandes[] = $ruta;
                }
            }
        }
        $retenidos = [];
        $lista = $this->git(['show', "{$base}:deploy/release-retenidos.txt"]);
        $commitsRama = array_filter(explode("\n", $this->git(['rev-list', "{$base}..{$rama}"])));
        foreach (array_filter(explode("\n", $lista)) as $l) {
            if ($l[0] === '#') {
                continue;
            }
            $h = strtok($l, ' ');
            if (in_array($h, $commitsRama, true)) {
                $retenidos[] = $l;
            }
        }
        return [
            'env_nuevas' => $envNuevas, 'env_fuera_de_config' => $envFuera, 'schedule_y_colas' => array_values(array_unique($schedule)),
            'integraciones' => $integraciones, 'retenidos' => $retenidos, 'migraciones_sobre_tablas_grandes' => $tablasGrandes,
        ];
    }

    // ------------------------------------------------------------------ salida

    public function markdown(array $r): string
    {
        $o = "# Reporte de impacto — `{$r['rama']}` contra `{$r['base']}`\n\n";
        $o .= count($r['commits']) . " commit(s):\n" . implode("\n", array_map(fn ($c) => "- $c", array_slice($r['commits'], 0, 50))) . "\n\n";
        $o .= "## 1. Archivos y módulos tocados ({$r['archivos']['total']} archivos)\n\n| Módulo | Agregados | Modificados | Borrados |\n|---|---|---|---|\n";
        foreach ($r['archivos']['por_modulo'] as $m => $c) {
            $o .= "| `$m` | " . ($c['A'] ?? 0) . ' | ' . ($c['M'] ?? 0) . ' | ' . ($c['D'] ?? 0) . " |\n";
        }
        $o .= "\n## 2. Migraciones nuevas\n\n";
        $o .= $r['migraciones'] ? implode("\n", array_map(fn ($m) => "- **{$m['tipo']}** `{$m['archivo']}`" . ($m['hallazgos'] ? ' — ' . implode('; ', array_map(fn ($h) => "`$h`", $m['hallazgos'])) : ''), $r['migraciones'])) : '_Ninguna._';
        $o .= "\n\n## 3. Permisos\n\n" . $this->lista('route_permission', $r['permisos']['route_permission'])
            . $this->lista('Permisos que se crean', $r['permisos']['crean']) . $this->lista('givePermissionTo', $r['permisos']['asignan'])
            . ($r['permisos']['alertas'] ? $this->lista('⚠️ ALERTAS', $r['permisos']['alertas']) : '');
        $o .= "\n## 4. Rutas y APIs\n\n" . $this->lista('Nuevas (o editadas: aparecen también en quitadas)', $r['rutas']['nuevas']) . $this->lista('Quitadas', $r['rutas']['quitadas']);
        $o .= "\n## 5. Choques\n\n" . ($r['choques']['conflictos_main'] ? $this->lista('Conflictos al mezclar con main', $r['choques']['conflictos_main']) : "Sin conflictos con main ({$r['choques']['motor']}).\n");
        foreach ($r['choques']['ramas_vivas'] as $otra => $arch) {
            $o .= "- `$otra` toca " . count($arch) . ' archivo(s) en común: ' . implode(', ', array_map(fn ($a) => "`$a`", array_slice($arch, 0, 8))) . "\n";
        }
        $p = $r['produccion'];
        $o .= "\n## 6. Lo que podría afectar a producción\n\n"
            . $this->lista('Claves .env nuevas en config/', array_map(fn ($k, $f) => "$k ($f)", array_keys($p['env_nuevas']), $p['env_nuevas']))
            . $this->lista('env() fuera de config/ (rompe con config:cache)', $p['env_fuera_de_config'])
            . $this->lista('Schedule / colas', $p['schedule_y_colas']) . $this->lista('Archivos de integraciones o dinero', $p['integraciones'])
            . $this->lista('Migraciones sobre tablas grandes', $p['migraciones_sobre_tablas_grandes'])
            . $this->lista('⛔ Commits de release-retenidos.txt', $p['retenidos']);
        return $o;
    }

    private function lista(string $titulo, array $items): string
    {
        return "**$titulo:** " . ($items ? "\n" . implode("\n", array_map(fn ($i) => '- ' . (str_contains($i, '`') ? $i : "`$i`"), array_slice($items, 0, 60))) . (count($items) > 60 ? "\n- … y " . (count($items) - 60) . ' más' : '') : 'ninguno') . "\n\n";
    }

    public function html(array $r): string
    {
        $md = e($this->markdown($r));
        return '<!doctype html><meta charset="utf-8"><title>Reporte de impacto ' . e($r['rama']) . '</title>'
            . '<style>body{font:14px/1.5 system-ui;max-width:980px;margin:2rem auto;padding:0 1rem}pre{white-space:pre-wrap;background:#f6f8fa;padding:1rem;border-radius:6px}</style>'
            . '<pre>' . $md . '</pre>';
    }
}
