<?php

namespace App\Modules\Addons\Talento\Console;

use App\Modules\Addons\Talento\Services\TrasladoCarpetasService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 4-dic-2026: mete en este servidor las carpetas de planta externa que exportó talento:carpetas-exportar. Por defecto
 * SOLO SIMULA (hace todo dentro de una transacción y la deshace) y dice qué se crearía y quién va a ver las órdenes;
 * con --aplicar lo deja escrito. Personas por login_user, catálogos por nombre; si falta algo obligatorio o las
 * carpetas ya están, no escribe nada. En producción: bitácora previa y OK de Irving antes de --aplicar.
 */
class ImportarCarpetasCommand extends Command
{
    protected $signature = 'talento:carpetas-importar
        {archivo : el .zip de talento:carpetas-exportar}
        {--aplicar : escribe de verdad (sin él solo simula)}
        {--ensayo : simula sin revisar si ya están (para ensayar en el servidor de origen)}';

    protected $description = 'Importa carpetas de planta externa exportadas de otro servidor (por defecto solo simula).';

    public function handle(TrasladoCarpetasService $traslado): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $this->line($aplicar ? '<fg=red>APLICANDO: se escribe en la base ' . config('database.connections.mysql.database') . '.</>'
            : 'SIMULACIÓN: no se escribe nada (para escribir, --aplicar).');

        try {
            $r = $traslado->importar((string) $this->argument('archivo'), $aplicar, (bool) $this->option('ensayo'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Qué', $aplicar ? 'Creados' : 'Se crearían'], collect($r['resumen'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        foreach ($r['avisos'] as $aviso) {
            $this->warn($aviso);
        }

        $this->info('Quién las ve y quién recibe el aviso «Tienes N órdenes nuevas» (la app revisa cada ~15 min):');
        $this->table(['Persona', 'Login', 'Activo', 'Del área', 'App: órdenes', 'App: mapa', 'Abiertas asignadas'],
            collect($r['personas'])->map(fn ($p) => [$p['nombre'], $p['login'], $p['activo'] ? 'sí' : 'NO', $p['del_area'] ? 'sí' : 'no',
                $p['app_ordenes'] ? 'sí' : 'NO', $p['app_mapa'] ? 'sí' : 'NO', $p['asignadas'] ?: '— (sin aviso)'])->all());
        $this->line('Las del área se ven en el mapa aunque no estén asignadas; el aviso llega solo por las asignadas.');

        if ($aplicar) {
            $this->info('Listo: ' . collect($r['carpetas'])->map(fn ($c) => "«{$c['titulo']}» (#{$c['id_nuevo']})")->implode(', '));
            Log::info('talento:carpetas-importar aplicado', ['archivo' => basename((string) $this->argument('archivo')), 'resumen' => $r['resumen'], 'carpetas' => $r['carpetas']]);
        }

        return self::SUCCESS;
    }
}
