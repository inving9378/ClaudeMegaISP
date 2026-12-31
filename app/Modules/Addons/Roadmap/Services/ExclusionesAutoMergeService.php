<?php

namespace App\Modules\Addons\Roadmap\Services;

use Symfony\Component\Process\Process;

/**
 * #3576 — Filtro de exclusiones del mezclador automático para items de nivel B.
 *
 * Servicio puro sobre `git diff main...rama`: devuelve el motivo por el que una rama B NO la toma el
 * mezclador (queda con una persona) o null si pasa. Fail-closed: si no se puede leer el diff, retiene.
 */
class ExclusionesAutoMergeService
{
    private const RUTAS_PERMISOS = ['config/route_permission.php'];

    private const PATRON_PERMISOS = '/Permission::create|Permission::firstOrCreate|Permission::updateOrCreate|givePermissionTo|revokePermissionTo|syncRoles|syncPermissions/';

    private const PATRON_RUTA_DINERO = '/Facturac|Billing|Payment|OpenPay|Domicilia|CobranzaBlaster|Liquidation|Invoice/i';

    private const PATRON_DESTRUCTIVO = '/\bdropIfExists\b|\bdropColumn\b|\bdrop\s*\(|\bdropForeign\b|\brenameColumn\b|->rename\b|Schema::rename|->change\s*\(/i';

    /** @param string|null $repo ruta del repo (default: el del proyecto) */
    public function motivo(string $rama, ?string $repo = null): ?string
    {
        if (! preg_match('#^[\w./-]+$#', $rama)) {
            return 'Rama con nombre no válido: fail-closed.';
        }
        $archivos = $this->git($repo, ['diff', '--name-only', '-z', 'main...' . $rama]);
        if ($archivos === null) {
            return 'No se pudo leer el diff de la rama: fail-closed.';
        }
        $archivos = array_values(array_filter(explode("\0", $archivos), fn ($f) => $f !== ''));
        $parche = $this->git($repo, ['diff', '-U0', 'main...' . $rama]);
        if ($parche === null) {
            return 'No se pudo leer el diff de la rama: fail-closed.';
        }
        $agregadas = $this->lineasAgregadasPorArchivo($parche);

        return $this->motivoDeDiff($archivos, $agregadas);
    }

    /**
     * @param string[] $archivos
     * @param array<string,string> $agregadas archivo => texto de sus líneas agregadas
     */
    public function motivoDeDiff(array $archivos, array $agregadas): ?string
    {
        foreach ($archivos as $f) {
            if (in_array($f, self::RUTAS_PERMISOS, true)) {
                return "Toca «{$f}» (permisos): lo integra una persona.";
            }
            if (preg_match('#(^|/)\.env#', $f) || $f === 'config/services.php') {
                return "Toca «{$f}» (llaves/credenciales): lo integra una persona.";
            }
            $esTest = str_starts_with($f, 'tests/');
            $esRuta = str_contains($f, 'routes/') || preg_match('#(^|/)routes\.php$#', $f);
            if ($esRuta && preg_match(self::PATRON_RUTA_DINERO, $f . "\n" . ($agregadas[$f] ?? ''))) {
                return "Toca rutas de dinero en «{$f}»: lo integra una persona.";
            }
            if (! $esTest && str_ends_with($f, '.php') && preg_match(self::PATRON_PERMISOS, $agregadas[$f] ?? '')) {
                return "«{$f}» crea o asigna permisos/roles: lo integra una persona.";
            }
            if (str_contains($f, 'migrations/') && preg_match(self::PATRON_DESTRUCTIVO, $this->soloUp($agregadas[$f] ?? ''))) {
                return "Migración no aditiva en «{$f}»: lo integra una persona.";
            }
        }

        return null;
    }

    /** Quita del texto agregado lo que viene después de `function down` (el rollback puede dropear). */
    private function soloUp(string $texto): string
    {
        $pos = preg_match('/function\s+down\s*\(/', $texto, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : null;

        return $pos === null ? $texto : substr($texto, 0, $pos);
    }

    private function lineasAgregadasPorArchivo(string $parche): array
    {
        $out = [];
        $actual = null;
        foreach (explode("\n", $parche) as $l) {
            if (str_starts_with($l, '+++ ')) {
                $actual = str_starts_with($l, '+++ b/') ? substr($l, 6) : null;
                continue;
            }
            if ($actual !== null && isset($l[0]) && $l[0] === '+') {
                $out[$actual] = ($out[$actual] ?? '') . substr($l, 1) . "\n";
            }
        }

        return $out;
    }

    private function git(?string $repo, array $args): ?string
    {
        $repo ??= base_path();
        $p = new Process(array_merge(['git'], $args), $repo, [
            'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
            'HOME' => '/root', 'LC_ALL' => 'C', 'LANG' => 'C',
            'GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'safe.directory', 'GIT_CONFIG_VALUE_0' => $repo,
        ]);
        $p->setTimeout(30);
        $p->run();

        return $p->isSuccessful() ? $p->getOutput() : null;
    }
}
