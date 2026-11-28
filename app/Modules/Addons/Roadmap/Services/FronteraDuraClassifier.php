<?php

namespace App\Modules\Addons\Roadmap\Services;

/**
 * Clasificador aditivo de frontera dura (#1802): rutas del diff + texto del item.
 * Determinista, sin BD ni red. Solo añade motivos de escalación; no relaja ningún gate existente.
 * Ante la duda (entrada vacía/ilegible) = frontera dura.
 */
class FronteraDuraClassifier
{
    /** Fragmentos de ruta (minúsculas) que tocan dinero, credenciales, prod o .env. */
    private const RUTAS = [
        'pago' => 'dinero/pagos', 'payment' => 'dinero/pagos', 'factura' => 'facturación',
        'billing' => 'facturación', 'invoice' => 'facturación', 'cobro' => 'cobros',
        'domiciliacion' => 'cobros', 'openpay' => 'pagos', 'conciliacion' => 'pagos',
        'credencial' => 'credenciales', 'secret' => 'credenciales', 'password' => 'credenciales',
        'passwordservice' => 'credenciales', 'security/' => 'seguridad', 'prod' => 'producción',
        'deploy/' => 'despliegue', 'remotedeploy' => 'despliegue',
    ];

    /** Términos del texto, anclados a palabra. */
    private const PALABRAS = [
        'dinero', 'cobro', 'pago', 'factura', 'credencial', 'clave', 'password', 'token',
        'producción', 'produccion', 'prod', 'borrar', 'drop', 'datos de clientes',
    ];

    /** @return array{frontera:bool,motivos:array<int,string>} */
    public function clasificar(array $rutasDiff, string $textoItem): array
    {
        $motivos = [];

        foreach ($rutasDiff as $ruta) {
            $r = strtolower(str_replace('\\', '/', (string) $ruta));
            $base = basename($r);

            if ($base === '.env' || str_starts_with($base, '.env.')) {
                $motivos[] = "ruta: {$ruta} (.env)";
                continue;
            }
            foreach (self::RUTAS as $frag => $cat) {
                if (str_contains($r, $frag)) {
                    $motivos[] = "ruta: {$ruta} ({$cat})";
                    continue 2;
                }
            }
            if (str_contains($r, 'migrations/') && $this->migracionDestructiva($ruta)) {
                $motivos[] = "ruta: {$ruta} (migración destructiva)";
            }
        }

        $t = mb_strtolower($textoItem);
        foreach (self::PALABRAS as $p) {
            if (preg_match('/(?<![\p{L}\p{N}_])' . preg_quote($p, '/') . '(?![\p{L}\p{N}_])/u', $t)) {
                $motivos[] = "texto: «{$p}»";
            }
        }

        if (trim($textoItem) === '' && $rutasDiff === []) {
            $motivos[] = 'sin información para clasificar (ante la duda = frontera dura)';
        }

        return ['frontera' => $motivos !== [], 'motivos' => array_values(array_unique($motivos))];
    }

    private function migracionDestructiva(string $ruta): bool
    {
        if (!is_file($ruta)) {
            // No se puede leer el contenido: ante la duda, destructiva.
            return true;
        }
        $c = strtolower((string) file_get_contents($ruta));
        // Solo el cuerpo de up(): los drops de down() son legítimos.
        $up = preg_split('/function\s+down\s*\(/', $c)[0];

        return (bool) preg_match('/\b(dropifexists|droptable|dropcolumn|drop\s+table|drop\s+column|truncate|->delete\s*\(|delete\s+from)\b/', $up);
    }
}
