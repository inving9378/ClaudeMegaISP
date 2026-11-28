<?php

/**
 * #2107 — foto de las conexiones de MySQL y su memoria, SOLO LECTURA (SHOW + SELECT).
 *
 * Correr desde la raíz del repo, antes y después de cambiar max_connections:
 *   php deploy/circuito/medicion/mysql-conexiones.php [segundos_de_muestreo=60]
 *
 * Threads_connected es de todo el servidor; el desglose por base solo incluye las conexiones del
 * usuario de la app (no tiene PROCESS). La conexión de esta medición se cuenta aparte.
 */

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$segundos = max(1, (int) ($argv[1] ?? 60));
$pares = fn (string $sql) => collect(DB::select($sql))->pluck('Value', 'Variable_name')->all();
$estado = fn () => $pares("SHOW GLOBAL STATUS WHERE Variable_name IN ('Uptime','Threads_connected','Threads_running','Max_used_connections','Max_used_connections_time','Connections','Aborted_clients','Aborted_connects','Connection_errors_max_connections')");

echo '== Foto ' . date('Y-m-d H:i:s') . ' · carga ' . implode(' ', array_map(fn ($c) => number_format($c, 2), sys_getloadavg())) . " ==\n";
foreach (file('/proc/meminfo') as $l) {
    if (preg_match('/^(MemTotal|MemAvailable|SwapTotal|SwapFree):\s+(\d+)/', $l, $m)) {
        printf("%s: %.2f GB\n", $m[1], $m[2] / 1048576);
    }
}
if ($pid = (int) shell_exec('pidof mysqld')) {
    preg_match_all('/^(VmRSS|VmSwap):\s+(\d+)/m', (string) @file_get_contents("/proc/{$pid}/status"), $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        printf("mysqld %s: %.2f GB\n", $x[1], $x[2] / 1048576);
    }
}

$v = $pares("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('version','max_connections','wait_timeout','interactive_timeout','sort_buffer_size','join_buffer_size','read_buffer_size','read_rnd_buffer_size','thread_stack','net_buffer_length','binlog_cache_size','binlog_stmt_cache_size','query_prealloc_size','transaction_prealloc_size','max_allowed_packet','tmp_table_size','temptable_max_ram','internal_tmp_mem_storage_engine','innodb_buffer_pool_size','innodb_log_buffer_size','key_buffer_size','open_files_limit','table_open_cache','thread_cache_size')");
echo "\n== Variables ==\n";
foreach ($v as $k => $x) {
    echo "{$k} = {$x}\n";
}

$porHilo = 0;
foreach (['sort_buffer_size', 'join_buffer_size', 'read_buffer_size', 'read_rnd_buffer_size', 'thread_stack', 'net_buffer_length', 'binlog_cache_size', 'binlog_stmt_cache_size', 'query_prealloc_size', 'transaction_prealloc_size'] as $k) {
    $porHilo += (int) $v[$k];
}
$global = $v['innodb_buffer_pool_size'] + $v['innodb_log_buffer_size'] + $v['key_buffer_size'] + $v['temptable_max_ram'];
echo "\n== Memoria (techo teórico) ==\n";
printf("por conexión (suma de buffers por hilo): %.2f MB\n", $porHilo / 1048576);
printf("global (pool + log + key + temptable_max_ram): %.2f GB\n", $global / 1073741824);
foreach (array_unique([(int) $v['max_connections'], 151, 200]) as $n) {
    printf("con %3d conexiones: buffers por hilo %4.0f MB · total %.2f GB\n", $n, $n * $porHilo / 1048576, ($global + $n * $porHilo) / 1073741824);
}

$a = $estado();
$maxTotal = $maxCorriendo = 0;
$porBase = [];
$dormida = [];
$propia = (int) DB::selectOne('SELECT CONNECTION_ID() id')->id;
for ($i = 0; $i < $segundos; $i++) {
    $s = $estado();
    $maxTotal = max($maxTotal, (int) $s['Threads_connected']);
    $maxCorriendo = max($maxCorriendo, (int) $s['Threads_running']);
    $ahora = [];
    foreach (DB::select('SELECT id, db, command, time FROM information_schema.processlist WHERE id <> ? AND user = SUBSTRING_INDEX(CURRENT_USER(), "@", 1)', [$propia]) as $r) {
        $base = $r->db ?? '(sin base)';
        $ahora[$base] = ($ahora[$base] ?? 0) + 1;
        if ($r->command === 'Sleep') {
            $dormida[$base] = max($dormida[$base] ?? 0, (int) $r->time);
        }
    }
    foreach ($ahora as $base => $n) {
        $porBase[$base] = max($porBase[$base] ?? 0, $n);
    }
    sleep(1);
}
$b = $estado();

echo "\n== Conexiones ({$segundos} muestras de 1 s) ==\n";
printf("uptime %.1f días · pico histórico %d (%s) · rechazadas por el límite %d\n", $b['Uptime'] / 86400, $b['Max_used_connections'], $b['Max_used_connections_time'], $b['Connection_errors_max_connections']);
printf("en la ventana: máx conectadas %d · máx corriendo %d · nuevas %d · aborted_clients %d · aborted_connects %d\n", $maxTotal, $maxCorriendo, $b['Connections'] - $a['Connections'], $b['Aborted_clients'] - $a['Aborted_clients'], $b['Aborted_connects'] - $a['Aborted_connects']);
arsort($porBase);
printf("%-28s %6s %22s\n", 'base', 'pico', 'dormida más vieja (s)');
foreach ($porBase as $base => $n) {
    printf("%-28s %6d %22s\n", $base, $n, $dormida[$base] ?? '-');
}

echo "\n== Procesos que pueden tener conexión (ahora) ==\n";
$origen = ['php-fpm: pool' => 0, 'queue:work' => 0, 'artisan serve' => 0, 'phpunit' => 0, 'circuito:' => 0, 'voip:' => 0, 'smartolt:' => 0, 'artisan' => 0];
foreach (explode("\n", (string) shell_exec('ps -eo args=')) as $linea) {
    if (preg_match('/^(bash|sh|zsh|timeout|flock|\/bin\/|\/usr\/bin\/(zsh|bash))/', $linea)) {
        continue;
    }
    foreach ($origen as $clave => $n) {
        if (str_contains($linea, $clave)) {
            $origen[$clave]++;
            break;
        }
    }
}
foreach ($origen as $clave => $n) {
    echo str_pad($clave, 16) . " {$n}\n";
}
