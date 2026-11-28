<?php

/**
 * #2105 — foto de MySQL y del buffer pool, SOLO LECTURA (SHOW + SELECT).
 *
 * Correr desde la raíz del repo, antes y después de cambiar innodb_buffer_pool_size:
 *   php deploy/circuito/medicion/mysql-buffer-pool.php [segundos_de_ventana=60]
 *
 * La tasa de aciertos se reporta acumulada (desde el arranque de mysqld) y de la ventana
 * (diferencia entre dos lecturas), que es la que sirve para comparar antes/después.
 */

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$ventana = max(0, (int) ($argv[1] ?? 60));
$pares = fn (string $sql) => collect(DB::select($sql))->pluck('Value', 'Variable_name')->all();
$estado = fn () => $pares("SHOW GLOBAL STATUS WHERE Variable_name LIKE 'Innodb_buffer_pool%' OR Variable_name IN ('Uptime','Innodb_data_reads','Slow_queries','Max_used_connections','Threads_connected')");

echo '== Foto ' . date('Y-m-d H:i:s') . ' · base ' . DB::connection()->getDatabaseName() . " ==\n";
echo 'carga: ' . implode(' ', array_map(fn ($c) => number_format($c, 2), sys_getloadavg())) . "\n";
foreach (file('/proc/meminfo') as $l) {
    if (preg_match('/^(MemTotal|MemAvailable|SwapTotal|SwapFree):\s+(\d+)/', $l, $m)) {
        printf("%s: %.2f GB\n", $m[1], $m[2] / 1048576);
    }
}
if ($pid = (int) @file_get_contents('/var/run/mysqld/mysqld.pid') ?: (int) shell_exec('pidof mysqld')) {
    preg_match_all('/^(VmRSS|VmSwap):\s+(\d+)/m', (string) @file_get_contents("/proc/{$pid}/status"), $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        printf("mysqld %s: %.2f GB\n", $x[1], $x[2] / 1048576);
    }
}

echo "\n== Variables ==\n";
foreach ($pares("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('version','innodb_buffer_pool_size','innodb_buffer_pool_instances','innodb_buffer_pool_chunk_size','innodb_redo_log_capacity','innodb_lock_wait_timeout','lock_wait_timeout','innodb_stats_auto_recalc','slow_query_log','bind_address','max_connections')") as $k => $v) {
    echo "{$k} = {$v}\n";
}
foreach (DB::select('SELECT * FROM performance_schema.persisted_variables') as $r) {
    echo "persistida (mysqld-auto.cnf): {$r->VARIABLE_NAME} = {$r->VARIABLE_VALUE}\n";
}

echo "\n== Tamaño InnoDB por base (MB; solo las que ve el usuario de la app) ==\n";
$suma = 0;
foreach (DB::select("SELECT table_schema s, ROUND(SUM(data_length)/1048576) d, ROUND(SUM(index_length)/1048576) i FROM information_schema.tables WHERE engine='InnoDB' GROUP BY table_schema ORDER BY SUM(data_length+index_length) DESC") as $r) {
    printf("%-28s datos %5d  índices %5d  total %5d\n", $r->s, $r->d, $r->i, $r->d + $r->i);
    $suma += $r->d + $r->i;
}
printf("%-28s total %5d\n", 'SUMA', $suma);

$a = $estado();
if ($ventana) {
    sleep($ventana);
}
$b = $estado();
$aciertos = fn ($lecturas, $pedidos) => $pedidos > 0 ? number_format(100 * (1 - $lecturas / $pedidos), 4) . ' %' : 's/d';
$d = fn (string $k) => $b[$k] - $a[$k];

echo "\n== Buffer pool ==\n";
printf("uptime: %.1f días\n", $b['Uptime'] / 86400);
printf("páginas: total %d · con datos %d · libres %d (%.2f %%)\n", $b['Innodb_buffer_pool_pages_total'], $b['Innodb_buffer_pool_pages_data'], $b['Innodb_buffer_pool_pages_free'], 100 * $b['Innodb_buffer_pool_pages_free'] / max(1, $b['Innodb_buffer_pool_pages_total']));
echo 'aciertos acumulados: ' . $aciertos($b['Innodb_buffer_pool_reads'], $b['Innodb_buffer_pool_read_requests']) . "\n";
echo "aciertos en {$ventana} s: " . $aciertos($d('Innodb_buffer_pool_reads'), $d('Innodb_buffer_pool_read_requests')) . "\n";
printf("en la ventana: pedidos %d · lecturas a disco %d · wait_free %d · páginas escritas %d\n", $d('Innodb_buffer_pool_read_requests'), $d('Innodb_buffer_pool_reads'), $d('Innodb_buffer_pool_wait_free'), $d('Innodb_buffer_pool_pages_flushed'));
printf("acumulado: wait_free %d · consultas lentas %d · conexiones máx %d\n", $b['Innodb_buffer_pool_wait_free'], $b['Slow_queries'], $b['Max_used_connections']);

// Consultas representativas (solo lectura). 7 corridas; se descarta la 1ª y se reporta mediana y rango.
$consultas = [
    'listado_clientes' => 'SELECT c.id, m.name, m.father_last_name, m.estado, c.fecha_pago, c.fecha_corte FROM clients c JOIN client_main_information m ON m.client_id = c.id WHERE c.deleted_at IS NULL ORDER BY c.id DESC LIMIT 200',
    'saldo_por_cliente' => 'SELECT client_id, SUM(credit) c, SUM(debit) d FROM transactions WHERE deleted_at IS NULL GROUP BY client_id',
    'pagos_por_mes' => "SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*), SUM(amount) FROM payments WHERE deleted_at IS NULL GROUP BY m",
    'facturas_por_estado' => 'SELECT status, COUNT(*), SUM(total), SUM(pending_balance) FROM invoices WHERE deleted_at IS NULL GROUP BY status',
    'recorrido_comisiones' => 'SELECT type, COUNT(*), SUM(bonus) FROM commissions_details GROUP BY type',
    'recorrido_consumos' => 'SELECT COUNT(*), MAX(created_at) FROM daily_internet_consumptions',
    'recorrido_correos' => "SELECT COUNT(*) FROM invoice_emails WHERE CONCAT_WS(' ', id, created_at) LIKE '%zzz%'",
];
echo "\n== Consultas representativas (ms, 6 corridas útiles) ==\n";
foreach ($consultas as $nombre => $sql) {
    $t = [];
    try {
        for ($i = 0; $i < 7; $i++) {
            $ini = hrtime(true);
            DB::select($sql);
            $t[] = (hrtime(true) - $ini) / 1e6;
        }
    } catch (Throwable $e) {
        echo "{$nombre}: no corrió ({$e->getMessage()})\n";
        continue;
    }
    $fria = array_shift($t);
    sort($t);
    printf("%-22s mediana %8.1f · mín %8.1f · máx %8.1f · primera %8.1f\n", $nombre, ($t[2] + $t[3]) / 2, $t[0], $t[5], $fria);
}
