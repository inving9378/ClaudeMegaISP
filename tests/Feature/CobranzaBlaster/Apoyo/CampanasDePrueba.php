<?php

namespace Tests\Feature\CobranzaBlaster\Apoyo;

use App\Models\User;
use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Datos de prueba de Campañas/Blaster (12-dic), como los de AuditoriaEnvioTest: todo sintético (teléfonos
 * 0000…, nombres de prueba) y dentro de la transacción de la prueba. La central (asterisk_rt) apunta a
 * nada salvo que la prueba le dé un CDR de mentira con cdrDePrueba().
 */
trait CampanasDePrueba
{
    protected int $autor;

    /** El AMI del contenedor: de mentira, para que nada de la prueba llegue nunca a la central. */
    protected AmiFalso $amiDelContenedor;

    protected ConsolaFalsa $consola;

    protected function prepararCampanas(): void
    {
        $this->amiDelContenedor = new AmiFalso();
        $this->app->instance(\App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService::class, $this->amiDelContenedor);
        // 21-dic: cada prueba del Sandbox graba el historial SIP por la consola de Asterisk.
        $this->consola = new ConsolaFalsa();
        $this->app->instance(\App\Modules\Core\Voice\AmiClient::class, $this->consola);
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['database.connections.asterisk_rt' => ['driver' => 'sqlite', 'database' => '/nada/no-existe.sqlite', 'prefix' => '']]);
        DB::purge('asterisk_rt');
        // Que no estorben llamadas en curso de otras pruebas (todo se deshace al final).
        DB::table('cobranza_llamadas')->whereIn('estado', ['marcando', 'contestada'])->update(['estado' => 'fallida']);
        $this->addon(true);
        $this->linea();
        $this->autor = $this->usuario([])->id;
    }

    protected function addon(bool $encendido): void
    {
        DB::table('module_registry')->where('slug', BlastCampanaJob::ADDON)->delete();
        DB::table('module_registry')->insert([
            'slug' => BlastCampanaJob::ADDON, 'name' => 'Campañas/Blaster', 'active' => $encendido,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function linea(array $cambios = []): void
    {
        VoipConfiguracion::query()->delete();
        $c = new VoipConfiguracion($cambios + [
            'sip_host' => '192.0.2.10', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba',
            'callerid_nombre' => 'Prueba', 'estado' => 'activa', 'activa' => true,
        ]);
        $c->id = 1;
        $c->sip_secret = 'clave-de-prueba';
        $c->save();
    }

    protected function campana(array $cambios = []): int
    {
        return DB::table('cobranza_campanas')->insertGetId(array_intersect_key($cambios + [
            'nombre' => 'Campaña de prueba', 'tipo' => 'cobranza', 'clase' => 'temporal', 'periodo' => 'diario', 'estado' => 'activa',
            'solo_deudores' => 0, 'audio_mensaje' => 'Mensaje de prueba.', 'max_canales_simultaneos' => 10,
            'max_intentos' => 3, 'minutos_entre_intentos' => 30, 'hora_inicio' => '00:00:00', 'hora_fin' => '23:59:59',
            'ultima_carga' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('cobranza_campanas'))));
    }

    /** Un cliente de prueba con sus teléfonos en la ficha. */
    protected function cliente(?string $tel, ?string $tel2 = null, string $nombre = 'Cliente de prueba', ?string $apellido = null): int
    {
        $id = DB::table('clients')->insertGetId(['created_by' => $this->autor, 'updated_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(array_intersect_key([
            'client_id' => $id, 'name' => $nombre, 'father_last_name' => $apellido, 'phone' => $tel, 'phone2' => $tel2,
            'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('client_main_information'))));

        return $id;
    }

    protected function llamada(int $campana, ?int $cliente, string $tel, array $cambios = []): int
    {
        return DB::table('cobranza_llamadas')->insertGetId($cambios + [
            'campana_id' => $campana, 'prueba' => 0, 'client_id' => $cliente, 'telefono' => $tel,
            'intentos' => 0, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function evento(int $llamada, string $evento, ?array $payload, $cuando): int
    {
        return DB::table('cobranza_llamada_eventos')->insertGetId([
            'llamada_id' => $llamada, 'evento' => $evento,
            'payload' => $payload === null ? null : json_encode($payload), 'ocurrido_at' => $cuando,
        ]);
    }

    protected function estados(array $ids): array
    {
        return DB::table('cobranza_llamadas')->whereIn('id', $ids)->orderBy('id')->pluck('estado')->all();
    }

    /**
     * Un CDR de mentira con las filas dadas (uniqueid, linkedid, disposition, duration, billsec,
     * grabacion): una tabla TEMPORAL voip_llamadas en otra conexión a la base de pruebas. Solo la ve
     * esa conexión, no cuenta como cambio de la base y se va sola al cerrarla. Nunca toca la central.
     */
    protected function cdrDePrueba(array $filas): void
    {
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', (string) $base['database'], 'el CDR de mentira solo va en la base de pruebas');
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE voip_llamadas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            uniqueid VARCHAR(80) NULL, linkedid VARCHAR(80) NULL, src VARCHAR(80) NULL, dst VARCHAR(80) NULL,
            dcontext VARCHAR(80) NULL, channel VARCHAR(120) NULL, dstchannel VARCHAR(120) NULL, lastapp VARCHAR(40) NULL,
            disposition VARCHAR(40) NULL, grabacion VARCHAR(120) NULL, userfield VARCHAR(80) NULL,
            duration INT NOT NULL DEFAULT 0, billsec INT NOT NULL DEFAULT 0,
            start DATETIME NULL, answer DATETIME NULL, end DATETIME NULL)');
        foreach ($filas as $f) {
            DB::connection('asterisk_rt')->table('voip_llamadas')->insert($f + [
                'linkedid' => $f['uniqueid'] ?? null, 'dcontext' => config('voip.ami_context', 'cobranza-blaster'),
                'start' => now()->toDateTimeString(), 'end' => now()->toDateTimeString(),
            ]);
        }
    }

    protected function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::findOrFail($id);
        $modelos = array_map(fn ($n) => \Spatie\Permission\Models\Permission::findOrCreate($n, 'web'), $permisos);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $u->givePermissionTo($modelos);

        return $u;
    }
}
