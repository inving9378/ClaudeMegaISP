<?php

namespace App\Modules\Addons\VoIP\Console;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\LiberadorExtensiones;
use Illuminate\Console\Command;

/**
 * Reconcilia el estado del usuario contra su extensión VoIP. Idempotente; corre cada hora.
 *
 * Desde el 28-nov (pedido de Irving): la extensión de un usuario bloqueado, desactivado o que ya no
 * existe queda libre para asignársela a otra persona (LiberadorExtensiones). El observer de User lo hace
 * al momento; esto atrapa lo que se le haya escapado (Asterisk sin responder, cambios por script, restore
 * de la base, o lo de antes de que existiera esta regla). Una extensión en llamada se deja para la vuelta
 * siguiente.
 *
 * Desde el 12-dic (decisión de Irving) también deja cada cola con los miembros que tiene su grupo en
 * MegaISP (AsteriskProvisioningService::reconciliarColas): en dev la cola llegó a timbrarle a extensiones
 * que ya no existían y no a las de ahora. Solo toca las colas que no están al día.
 */
class ReconciliarEstadosCommand extends Command
{
    protected $signature = 'voip:reconciliar-estados {--dry-run : Muestra cambios sin aplicarlos}';
    protected $description = 'Libera las extensiones de usuarios bloqueados, inactivos o eliminados y pone las colas al día';

    private bool $dry;
    private int $fixes    = 0;
    private int $reportes = 0;
    private int $colas    = 0;

    public function handle(LiberadorExtensiones $liberador, AsteriskProvisioningService $provisionador): int
    {
        $this->dry = (bool) $this->option('dry-run');
        // La instancia del comando se reusa en el mismo proceso (Artisan::call): los contadores, desde cero.
        $this->fixes = 0;
        $this->reportes = 0;
        $this->colas = 0;

        $this->info($this->dry
            ? 'Modo DRY-RUN: sin cambios en la base ni en Asterisk'
            : 'Reconciliando estados usuario ↔ extensión…'
        );

        $extensiones = Extension::whereNotNull('user_id')->with('agente')->orderBy('numero')->get();
        $porLiberar = $extensiones->filter(fn (Extension $e) => ! $e->agente || ($e->agente->estado ?? 'activo') !== 'activo');

        // Solo se pregunta a Asterisk por llamadas en curso si hay algo que liberar.
        $canalesActivos = [];
        if ($porLiberar->isNotEmpty()) {
            $canalesActivos = $this->obtenerCanalesActivos();
            if ($canalesActivos === null) {
                $this->warn('  No se pudo ver las llamadas en curso (AMI): se asume que no hay.');
                $canalesActivos = [];
            }
        }

        foreach ($extensiones as $ext) {
            $user   = $ext->agente;
            $estado = $user ? ($user->estado ?? 'activo') : 'eliminado';

            if ($estado !== 'activo') {
                if ($this->enLlamada($ext, $canalesActivos)) {
                    $this->warn("  Ext {$ext->numero}: usuario {$estado}, pero está en llamada. Se libera en la siguiente vuelta.");
                    continue;
                }
                $quien = $user ? trim("{$user->name} {$user->father_last_name}") : "usuario #{$ext->user_id}";
                $this->warn("  Ext {$ext->numero} ({$quien}): usuario {$estado} → se libera.");
                $this->fixes++;
                if (! $this->dry) {
                    try {
                        $liberador->liberar($ext, "usuario {$estado} (reconciliación)");
                        $this->info('       → Libre.');
                    } catch (\Throwable $e) {
                        $this->error("       → No se pudo: {$e->getMessage()}");
                    }
                }
                continue;
            }

            if (! $ext->estaProvisionada()) {
                $this->line("  Ext {$ext->numero} ({$user->name}): usuario activo pero sin dar de alta en Asterisk. Revisar a mano.");
                $this->reportes++;
            }
        }

        // Después de liberar: así la cola ya ve lo que cambió.
        $this->colas($provisionador);

        $this->info('Resumen: ' . $this->fixes . ($this->dry ? ' por liberar' : ' liberada(s)') . ", {$this->reportes} para revisar a mano, "
            . $this->colas . ($this->dry ? ' cola(s) por poner al día.' : ' cola(s) puesta(s) al día.'));
        if ($this->dry && ($this->fixes > 0 || $this->colas > 0)) {
            $this->warn('Modo dry-run: corre sin --dry-run para aplicar los cambios.');
        }

        return Command::SUCCESS;
    }

    /** Las colas con los miembros de MegaISP. Sin central (o sin poder leerla) solo se avisa. */
    private function colas(AsteriskProvisioningService $provisionador): void
    {
        try {
            $r = $provisionador->reconciliarColas(! $this->dry);
        } catch (\Throwable $e) {
            $this->warn('  Colas: no se pudieron revisar (' . $e->getMessage() . ').');

            return;
        }

        foreach ($r['corregidas'] as $nombre) {
            $this->warn("  Cola «{$nombre}»: " . ($this->dry ? 'sus miembros en Asterisk no son los de MegaISP; se pondrían.' : 'se pusieron en Asterisk los miembros de MegaISP.'));
            $this->colas++;
        }
        foreach ($r['fallas'] as $falla) {
            $this->error("  Cola {$falla}");
        }
        $this->line("  Colas revisadas: {$r['revisadas']}.");
    }

    private function enLlamada(Extension $ext, array $canalesActivos): bool
    {
        foreach ($canalesActivos as $canal) {
            if (str_starts_with($canal, "PJSIP/{$ext->endpointId()}-")) {
                return true;
            }
        }

        return false;
    }

    private function obtenerCanalesActivos(): ?array
    {
        try {
            $host = config('voip.ami_host', '127.0.0.1');
            $port = (int) config('voip.ami_port', 5038);
            $user = config('voip.ami_user', 'megaisp');
            $pass = config('voip.ami_pass', '');

            $sock = fsockopen($host, $port, $errno, $errstr, 5);
            if (!$sock) return null;

            fread($sock, 1024);
            fwrite($sock, "Action: Login\r\nUsername: {$user}\r\nSecret: {$pass}\r\n\r\n");
            fread($sock, 1024);
            fwrite($sock, "Action: CoreShowChannels\r\n\r\n");

            $buf = '';
            $start = time();
            while (!feof($sock) && (time() - $start) < 5) {
                $buf .= fread($sock, 4096);
                if (str_contains($buf, 'CoreShowChannelsComplete')) break;
            }
            fclose($sock);

            preg_match_all('/Channel: (PJSIP\/[^\r\n]+)/', $buf, $m);
            return $m[1] ?? [];
        } catch (\Throwable) {
            return null;
        }
    }
}
