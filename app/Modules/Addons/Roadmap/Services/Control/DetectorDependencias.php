<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2205 — análisis estático PURO: qué componente nombra clases de otro (`App\...`) en su código PHP.
 * Solo lee archivos. Una mención no prueba una necesidad: todo sale como sugerencia «por_confirmar»,
 * sin exigencia ni situación, para que una persona la revise.
 */
class DetectorDependencias
{
    private const EVIDENCIA_MAX = 5;

    private string $raiz;

    public function __construct(?string $raiz = null)
    {
        $this->raiz = rtrim($raiz ?? base_path(), '/');
    }

    /**
     * @param  array<int, string[]>  $rutasPorComponente  id => rutas relativas bajo app/ (carpetas o .php)
     * @return array<int, array{component_id: int, depende_de_id: int, tipo: string, exigencia: string,
     *                    estado: string, situacion: string, confianza: string, origen: string, evidencia: string}>
     */
    public function detectar(array $rutasPorComponente): array
    {
        $duenos = [];   // nombre de clase o de espacio de nombres => id
        foreach ($rutasPorComponente as $id => $rutas) {
            foreach ($rutas as $ruta) {
                if (str_starts_with($ruta, 'app/')) {
                    $duenos['App\\' . str_replace('/', '\\', preg_replace('/\.php$/', '', substr($ruta, 4)))] = $id;
                }
            }
        }
        if ($duenos === []) {
            return [];
        }

        $halladas = [];  // "de|a" => ['archivos' => [...], 'total' => n]
        foreach ($rutasPorComponente as $id => $rutas) {
            foreach ($rutas as $ruta) {
                foreach ($this->archivos($ruta) as $archivo) {
                    $codigo = (string) file_get_contents("{$this->raiz}/{$archivo}");
                    // En cadenas las barras van dobles.
                    $codigo = str_replace('\\\\', '\\', $codigo);
                    preg_match_all('/(?<![A-Za-z0-9_])App(?:\\\\[A-Za-z0-9_]+)+/', $codigo, $m);
                    foreach (array_unique($m[0]) as $nombre) {
                        $otro = $this->dueno($nombre, $duenos);
                        if ($otro === null || $otro === $id) {
                            continue;
                        }
                        $halladas["{$id}|{$otro}"][$archivo] = true;
                    }
                }
            }
        }
        ksort($halladas, SORT_NATURAL);

        $salida = [];
        foreach ($halladas as $par => $archivos) {
            [$de, $a] = array_map('intval', explode('|', $par));
            $archivos = array_keys($archivos);
            sort($archivos);
            $resto = count($archivos) - self::EVIDENCIA_MAX;
            $salida[] = [
                'component_id'  => $de,
                'depende_de_id' => $a,
                'tipo'          => 'tecnica',
                'exigencia'     => 'sin_informacion',
                'estado'        => 'por_confirmar',
                'situacion'     => 'sin_informacion',
                'confianza'     => 'baja',
                'origen'        => 'analisis_estatico',
                'evidencia'     => 'Código que nombra clases del otro componente (' . count($archivos) . ' archivo(s)): '
                    . implode(', ', array_slice($archivos, 0, self::EVIDENCIA_MAX))
                    . ($resto > 0 ? " y {$resto} más" : ''),
            ];
        }

        return $salida;
    }

    /** El dueño es la coincidencia más específica: la clase misma o su espacio de nombres más largo. */
    private function dueno(string $nombre, array $duenos): ?int
    {
        while (true) {
            if (isset($duenos[$nombre])) {
                return $duenos[$nombre];
            }
            $corte = strrpos($nombre, '\\');
            if ($corte === false) {
                return null;
            }
            $nombre = substr($nombre, 0, $corte);
        }
    }

    /** @return string[] rutas relativas de los .php de una carpeta o archivo */
    private function archivos(string $ruta): array
    {
        $completa = "{$this->raiz}/{$ruta}";
        if (is_file($completa)) {
            return str_ends_with($ruta, '.php') ? [$ruta] : [];
        }
        if (! is_dir($completa)) {
            return [];
        }
        $salida = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($completa, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                $salida[] = substr($f->getPathname(), strlen($this->raiz) + 1);
            }
        }
        sort($salida);

        return $salida;
    }
}
