<?php
/**
 * #2113 — medición SOLO LECTURA de la configuración de MySQL (la corre la cuenta de la app, sin root).
 * Uso (desde la raíz del checkout):  php deploy/circuito/medicion/mysql-config.php [segundos=600] [intervalo=10]
 * Con 0 segundos solo imprime los valores. Correrla ANTES y DESPUÉS de cada cambio, con carga parecida.
 */

require __DIR__ . '/../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$segundos  = (int) ($argv[1] ?? 600);
$intervalo = max(1, (int) ($argv[2] ?? 10));
$db        = Illuminate\Support\Facades\DB::connection();

$leer = function (string $sentencia, array $nombres) use ($db): array {
    $lista = "'" . implode("','", $nombres) . "'";
    $out   = [];
    foreach ($db->select("SHOW GLOBAL $sentencia WHERE Variable_name IN ($lista)") as $r) {
        $out[$r->Variable_name] = $r->Value;
    }
    return $out;
};

$variables = [
    'innodb_redo_log_capacity', 'innodb_buffer_pool_size', 'innodb_lock_wait_timeout', 'lock_wait_timeout',
    'innodb_stats_auto_recalc', 'histogram_generation_max_mem_size', 'bind_address', 'mysqlx_bind_address',
    'slow_query_log', 'slow_query_log_file', 'long_query_time', 'log_error', 'max_connections',
];
$estado = [
    'Uptime', 'Innodb_redo_log_current_lsn', 'Innodb_redo_log_checkpoint_lsn', 'Innodb_redo_log_resize_status',
    'Innodb_log_waits', 'Innodb_buffer_pool_wait_free', 'Innodb_pages_written', 'Innodb_data_written',
    'Innodb_buffer_pool_pages_dirty', 'Innodb_row_lock_waits', 'Innodb_row_lock_time_max', 'Slow_queries',
    'Questions', 'Max_used_connections', 'Aborted_connects',
];

echo '== ' . date('Y-m-d H:i:s') . ' · carga ' . implode(' ', array_map(fn ($c) => number_format($c, 2), sys_getloadavg())) . "\n";
foreach ($leer('VARIABLES', $variables) as $k => $v) {
    echo "  $k = $v\n";
}

$ini  = $leer('STATUS', $estado);
$mb   = fn ($b) => number_format($b / 1048576, 1, '.', '');
$cap  = (int) $leer('VARIABLES', ['innodb_redo_log_capacity'])['innodb_redo_log_capacity'];
$arr  = max(1, (int) $ini['Uptime']);
printf("Desde el arranque (%.1f días): redo %s MB/h de promedio · log_waits %s · wait_free %s · row_lock_waits %s (máx %s ms) · slow_queries %s\n",
    $arr / 86400, $mb($ini['Innodb_redo_log_current_lsn'] / $arr * 3600), $ini['Innodb_log_waits'],
    $ini['Innodb_buffer_pool_wait_free'], $ini['Innodb_row_lock_waits'], $ini['Innodb_row_lock_time_max'], $ini['Slow_queries']);

if ($segundos <= 0) {
    exit(0);
}

$edades = [];
$ritmos = [];
$prev   = $ini;
$tPrev  = $t0 = microtime(true);
while (microtime(true) - $t0 < $segundos) {
    sleep($intervalo);
    $act      = $leer('STATUS', $estado);
    $t        = microtime(true);
    $edades[] = $act['Innodb_redo_log_current_lsn'] - $act['Innodb_redo_log_checkpoint_lsn'];
    $ritmos[] = ($act['Innodb_redo_log_current_lsn'] - $prev['Innodb_redo_log_current_lsn']) / ($t - $tPrev);
    [$prev, $tPrev] = [$act, $t];
}

$dur   = $tPrev - $t0;
$delta = fn (string $k) => $prev[$k] - $ini[$k];
sort($edades);
sort($ritmos);
$p = fn (array $a, float $q) => $a[(int) floor((count($a) - 1) * $q)];

printf("Ventana de %d s (%d muestras), hasta %s · carga %s\n", $dur, count($edades), date('H:i:s'), implode(' ', array_map(fn ($c) => number_format($c, 2), sys_getloadavg())));
printf("  redo escrito        %s MB  (%s MB/h; mediana %s, p95 %s, máx %s MB/min)\n",
    $mb($delta('Innodb_redo_log_current_lsn')), $mb($delta('Innodb_redo_log_current_lsn') / $dur * 3600),
    $mb($p($ritmos, .5) * 60), $mb($p($ritmos, .95) * 60), $mb(end($ritmos) * 60));
printf("  edad del checkpoint mediana %s MB, p95 %s MB, máx %s MB de %s MB de capacidad (máx %.0f %%)\n",
    $mb($p($edades, .5)), $mb($p($edades, .95)), $mb(end($edades)), $mb($cap), end($edades) / $cap * 100);
printf("  muestras con edad >= 70 %% de la capacidad: %d de %d\n", count(array_filter($edades, fn ($e) => $e >= .7 * $cap)), count($edades));
foreach (['Innodb_log_waits', 'Innodb_buffer_pool_wait_free', 'Innodb_pages_written', 'Innodb_row_lock_waits', 'Slow_queries', 'Questions', 'Aborted_connects'] as $k) {
    printf("  %-32s +%d\n", $k, $delta($k));
}
printf("  %-32s %s MB\n", 'Innodb_data_written', $mb($delta('Innodb_data_written')));
