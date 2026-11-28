<?php

namespace App\Console\Commands\Olts;

use App\Casts\SecretoCifrado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill idempotente (#1684): cifra olt_onus.password que siga en texto plano.
 * Escribe en la BD de la app: en producción lo corre Irving, con respaldo y bitácora PREVIOS.
 * Usar --dry-run para solo contar.
 */
class CifrarPasswordOnus extends Command
{
    protected $signature = 'olt:cifrar-password-onus {--dry-run : Solo cuenta, no escribe}';
    protected $description = 'Cifra con APP_KEY las contraseñas PPPoE de olt_onus que sigan en texto plano (idempotente)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $pendientes = 0;
        $cifradas = 0;

        DB::table('olt_onus')->whereNotNull('password')->where('password', '!=', '')
            ->orderBy('id')->select('id', 'password')
            ->chunkById(500, function ($rows) use ($dry, &$pendientes, &$cifradas) {
                foreach ($rows as $r) {
                    if (SecretoCifrado::estaCifrado($r->password)) {
                        continue;
                    }
                    $pendientes++;
                    if (!$dry) {
                        DB::table('olt_onus')->where('id', $r->id)
                            ->update(['password' => SecretoCifrado::cifrar($r->password)]);
                        $cifradas++;
                    }
                }
            });

        $this->info("En texto plano: {$pendientes}. Cifradas: {$cifradas}" . ($dry ? ' (dry-run)' : '') . '.');
        return self::SUCCESS;
    }
}
