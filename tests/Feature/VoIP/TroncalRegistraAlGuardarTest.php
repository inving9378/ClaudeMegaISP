<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Addons\VoIP\Services\EstadoTroncales;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 29-dic («al cambiar la troncal tarda demasiado en actualizarse»): guardar solo recargaba Asterisk, y
 * Asterisk no se vuelve a registrar por recargar si el registro de la troncal quedó escrito igual. Con
 * la contraseña nueva esperaba a su siguiente intento (un minuto tras un rechazo, una hora si estaba
 * registrada, nunca si ya se había rendido) y «Aplicar en Asterisk» sobre una troncal rechazada no
 * reintentaba nada.
 *
 * Aquí: cuándo la pantalla le pide el registro a Asterisk después de cargar la troncal y cuándo no
 * (a una troncal sana no se le toca el registro por guardar otro dato), la red de seguridad de los
 * registros que se quedan sin intento, y un recorrido de punta a punta con el servicio de verdad.
 * Base de pruebas recién migrada; Asterisk simulado.
 *
 * En las llamadas anotadas: «registrar!» = con contraseña nueva (se pide aunque esté registrada);
 * «registrar?» = solo si no lo está (lo decide el servicio consultando a Asterisk).
 */
class TroncalRegistraAlGuardarTest extends TestCase
{
    /** @var AsteriskProvisioningService&object{llamadas: list<string>, resultado: string, bloques: array<int, string>} */
    private AsteriskProvisioningService $central;

    /** @var DialplanGeneratorService&object{alRegenerar: ?\Closure} */
    private DialplanGeneratorService $plan;

    private const VER = 'Action: Command | Command: pjsip show registrations';

    private const RECARGAR = 'Action: Reload | Module: res_pjsip_outbound_registration.so';

    private const TABLAS_ASTERISK = [
        'ps_aors'            => 'id VARCHAR(40) PRIMARY KEY, contact VARCHAR(200), max_contacts INT',
        'ps_endpoints'       => 'id VARCHAR(40) PRIMARY KEY, transport VARCHAR(40), aors VARCHAR(200), outbound_auth VARCHAR(40), context VARCHAR(40), '
            . 'allow VARCHAR(200), direct_media VARCHAR(5), from_user VARCHAR(80), identify_by VARCHAR(40)',
        'ps_auths'           => 'id VARCHAR(40) PRIMARY KEY, auth_type VARCHAR(20), username VARCHAR(80), password VARCHAR(80)',
        'ps_registrations'   => 'id VARCHAR(40) PRIMARY KEY',
        'ps_endpoint_id_ips' => 'id VARCHAR(40) PRIMARY KEY, endpoint VARCHAR(40), `match` VARCHAR(200)',
    ];

    private ?string $carpeta = null;

    private bool $tablasDeAsterisk = false;

    protected function tearDown(): void
    {
        if ($this->carpeta !== null) {
            foreach (glob($this->carpeta . '/*') ?: [] as $archivo) {
                @chmod($archivo, 0600);
                @unlink($archivo);
            }
            @rmdir($this->carpeta);
        }
        if ($this->tablasDeAsterisk) {
            foreach (array_keys(self::TABLAS_ASTERISK) as $tabla) {
                DB::connection('asterisk_rt')->statement("DROP TEMPORARY TABLE IF EXISTS {$tabla}");
            }
        }
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->plan = new class extends DialplanGeneratorService {
            public ?\Closure $alRegenerar = null;

            public function regenerar(): void
            {
                if ($this->alRegenerar) {
                    ($this->alRegenerar)();
                }
            }
        };
        $this->app->instance(DialplanGeneratorService::class, $this->plan);
        $this->central = new class extends AsteriskProvisioningService {
            /** @var list<string> */
            public array $llamadas = [];

            public string $resultado = 'ok';

            /** Lo que «Asterisk» tiene escrito de cada troncal (como el archivo de registraciones). */
            public array $bloques = [];

            public int $redes = 0;

            public function provisionar(Troncal $troncal): array
            {
                $this->llamadas[] = "cargar:{$troncal->id}";
                if ($this->resultado === 'error') {
                    return ['estado' => 'error', 'mensaje' => 'no se pudo'];   // falló antes de escribir su bloque
                }
                $troncal->update(['provisionado_at' => now()->toDateTimeString()]);
                $bloque = "{$troncal->usuario}@{$troncal->host}";
                $igual  = ($this->bloques[$troncal->id] ?? null) === $bloque;
                $this->bloques[$troncal->id] = $bloque;
                // «sin recarga»: el bloque quedó escrito pero Asterisk no aceptó la recarga.
                $estado = $this->resultado === 'sin recarga' ? 'error' : $this->resultado;

                return ['estado' => $estado, 'mensaje' => ''] + ($troncal->tipo === 'registro' ? ['registracion_igual' => $igual] : []);
            }

            public function desprovisionar(Troncal $troncal): array
            {
                $this->llamadas[] = "quitar:{$troncal->id}";
                $troncal->update(['provisionado_at' => null]);
                unset($this->bloques[$troncal->id]);

                return ['estado' => 'ok', 'mensaje' => ''];
            }

            /** Con la misma condición que el de verdad: solo troncales con registro y encendidas. */
            public function registrarYa(Troncal $troncal, bool $credencialNueva = false): bool
            {
                if ($troncal->tipo !== 'registro' || ! $troncal->activo) {
                    return false;
                }
                $this->llamadas[] = 'registrar' . ($credencialNueva ? '!' : '?') . ":{$troncal->id}";

                return true;
            }

            public function aplicarPendientesSiToca(): void {}

            public function reanimarRegistrosSiToca(): void
            {
                $this->redes++;
            }
        };
        $this->app->instance(AsteriskProvisioningService::class, $this->central);
        $this->app->instance(EstadoTroncales::class, new class extends EstadoTroncales {
            public function __construct() {}

            public function de(iterable $troncales): array
            {
                return collect($troncales)->mapWithKeys(fn (Troncal $t) => [$t->id => ['estado' => 'prueba', 'texto' => '', 'detalle' => null, 'vence_en' => null]])->all();
            }
        });

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\User::findOrFail($id));
    }

    /** Lo que manda el formulario (cuenta y servidor sintéticos). */
    private function formulario(array $mas = []): array
    {
        return $mas + ['nombre' => 'Proveedor de prueba ' . Str::random(4), 'tipo' => 'registro', 'direccion' => 'ambas',
            'host' => 'sip.proveedor.test', 'puerto' => 5060, 'usuario' => 'cuenta-prueba', 'activo' => true];
    }

    /** Una troncal que ya estaba cargada en Asterisk, con su registro escrito. */
    private function cargada(array $mas = []): Troncal
    {
        $t = Troncal::create($this->formulario($mas + ['secret' => 'clave-vieja', 'provisionado_at' => now()->toDateTimeString()]));
        $this->central->bloques[$t->id] = "{$t->usuario}@{$t->host}";

        return $t;
    }

    private function llamadas(): array
    {
        $l = $this->central->llamadas;
        $this->central->llamadas = [];

        return $l;
    }

    public function test_con_solo_la_contrasena_nueva_se_carga_y_se_pide_el_registro_este_como_este(): void
    {
        $t = $this->cargada();

        $r = $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => $t->nombre, 'secret' => 'clave-nueva']))->assertOk();

        $this->assertSame(["cargar:{$t->id}", "registrar!:{$t->id}"], $this->llamadas(), 'primero se carga, luego se registra');
        $this->assertSame('clave-nueva', $t->fresh()->secret_plain);
        $this->assertSame(['estado' => 'ok', 'mensaje' => ''], $r->json('asterisk'), 'a la pantalla no le llega el dato interno');
    }

    /** Quien reescribe la contraseña quiere que se pruebe, pero a una troncal registrada no se le tira el registro por eso. */
    public function test_con_la_misma_contrasena_escrita_de_nuevo_solo_se_reintenta_si_no_estaba_registrada(): void
    {
        $t = $this->cargada();

        $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => $t->nombre, 'secret' => 'clave-vieja']))->assertOk();

        $this->assertSame(["cargar:{$t->id}", "registrar?:{$t->id}"], $this->llamadas());
    }

    /** Asterisk ya registra él solo un bloque nuevo o cambiado: pedirlo además solo agregaba una baja. */
    public function test_con_servidor_o_usuario_nuevos_no_se_pide_porque_asterisk_lo_hace_solo(): void
    {
        $t = $this->cargada();

        foreach ([['host' => 'sip2.proveedor.test'], ['usuario' => 'otra-cuenta']] as $cambio) {
            $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => $t->nombre] + $cambio + $t->only(['host', 'usuario'])))->assertOk();
            $this->assertSame(["cargar:{$t->id}"], $this->llamadas(), json_encode($cambio));
            $t->refresh();
        }
    }

    /** Una troncal sana no se queda sin registro por guardar los códecs. */
    public function test_con_otro_dato_de_asterisk_solo_se_reintenta_si_no_estaba_registrada(): void
    {
        $t = $this->cargada();

        $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => $t->nombre, 'codecs' => 'ulaw']))->assertOk();

        $this->assertSame(["cargar:{$t->id}", "registrar?:{$t->id}"], $this->llamadas());
    }

    public function test_un_cambio_que_asterisk_no_usa_no_toca_el_registro(): void
    {
        $t = $this->cargada();

        $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => 'Otro nombre ' . Str::random(4), 'did' => '0000000000']))->assertOk();

        $this->assertSame([], $this->llamadas(), 'ni recarga ni registro: la troncal sigue como estaba');
    }

    public function test_aplicar_en_asterisk_reintenta_el_registro_de_la_que_no_esta_registrada(): void
    {
        $t = $this->cargada();

        $this->postJson("/voip/troncales/{$t->id}/provisionar")->assertOk();

        $this->assertSame(["cargar:{$t->id}", "registrar?:{$t->id}"], $this->llamadas());
    }

    public function test_al_apagarla_se_quita_y_al_prenderla_asterisk_la_registra_solo(): void
    {
        $t = $this->cargada();

        $this->patchJson("/voip/troncales/{$t->id}/toggle")->assertOk();
        $this->assertSame(["quitar:{$t->id}"], $this->llamadas());

        $this->patchJson("/voip/troncales/{$t->id}/toggle")->assertOk();
        $this->assertSame(["cargar:{$t->id}"], $this->llamadas(), 'su bloque vuelve a ser nuevo para Asterisk');
    }

    public function test_una_troncal_nueva_encendida_se_carga_y_apagada_no(): void
    {
        $id = $this->postJson('/voip/troncales', $this->formulario(['secret' => 'clave-prueba']))->assertStatus(201)->json('troncal.id');
        $this->assertSame(["cargar:{$id}"], $this->llamadas());

        $this->postJson('/voip/troncales', $this->formulario(['secret' => 'clave-prueba', 'activo' => false]))->assertStatus(201);
        $this->assertSame([], $this->llamadas());
    }

    /** Sin «activo» en la petición vale el de la base (encendida): antes se mandaba a quitar de Asterisk. */
    public function test_una_troncal_nueva_sin_decir_si_esta_encendida_se_carga(): void
    {
        $datos = $this->formulario(['secret' => 'clave-prueba']);
        unset($datos['activo']);

        $id = $this->postJson('/voip/troncales', $datos)->assertStatus(201)->json('troncal.id');

        $this->assertTrue(Troncal::findOrFail($id)->activo);
        $this->assertSame(["cargar:{$id}"], $this->llamadas());

        // Y el registro se le pide con los datos releídos: con «activo» sin definir no se pediría.
        $this->putJson("/voip/troncales/{$id}", ['secret' => 'clave-dos'] + $datos)->assertOk();
        $this->assertSame(["cargar:{$id}", "registrar!:{$id}"], $this->llamadas());
    }

    public function test_si_no_se_escribio_su_bloque_no_se_pide_el_registro_y_si_solo_fallo_la_recarga_si(): void
    {
        $t = $this->cargada();

        // Falló antes de escribir el bloque: no hay nada que registrar todavía.
        $this->central->resultado = 'error';
        $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => $t->nombre, 'secret' => 'clave-nueva']))->assertOk();
        $this->assertSame(["cargar:{$t->id}"], $this->llamadas());

        // Ocupado con otra recarga, o la recarga no entró: la contraseña nueva ya está en la base y el
        // registro no depende de esa recarga (si la central no contesta, queda anotado para después).
        foreach (['pendiente' => 'clave-tres', 'sin recarga' => 'clave-cuatro'] as $resultado => $clave) {
            $this->central->resultado = $resultado;
            $this->putJson("/voip/troncales/{$t->id}", $this->formulario(['nombre' => $t->nombre, 'secret' => $clave]))->assertOk();
            $this->assertSame(["cargar:{$t->id}", "registrar!:{$t->id}"], $this->llamadas(), $resultado);
        }
    }

    /** Antes de releerla se usaba el modelo viejo: una troncal recién eliminada volvía a quedar en Asterisk. */
    public function test_si_alguien_la_elimino_mientras_tanto_no_se_vuelve_a_cargar(): void
    {
        $t = $this->cargada();
        $this->plan->alRegenerar = fn () => DB::table($t->getTable())->where('id', $t->id)->delete();

        $this->postJson("/voip/troncales/{$t->id}/provisionar")
            ->assertStatus(404)
            ->assertJsonPath('ok', false);

        $this->assertSame([], $this->llamadas(), 'ni se carga ni se registra');
    }

    public function test_si_alguien_la_elimino_mientras_se_apagaba_avisa_y_no_truena(): void
    {
        $t = $this->cargada();
        $this->plan->alRegenerar = fn () => DB::table($t->getTable())->where('id', $t->id)->delete();

        $this->patchJson("/voip/troncales/{$t->id}/toggle")
            ->assertStatus(404)
            ->assertJsonPath('ok', false);
    }

    public function test_cada_consulta_de_estado_pasa_por_la_red_de_seguridad(): void
    {
        $this->cargada();

        $this->getJson('/voip/troncales/estados')->assertOk();

        $this->assertSame(1, $this->central->redes);
    }

    // ── El servicio de verdad, con una central de prueba y su archivo en una carpeta temporal ──────────

    /**
     * @param  array<int, string>  $estados  cómo tiene Asterisk el registro de cada troncal
     * @return AmiClient&object{acciones: list<string>, estados: array<int, string>, caida: bool, alVer: ?\Closure}
     */
    private function centralDePrueba(array $estados = []): AmiClient
    {
        $ami = new class('127.0.0.1', 1, 'prueba', 'prueba') extends AmiClient {
            /** @var list<string> */
            public array $acciones = [];

            public array $estados = [];

            public bool $caida = false;

            /** Lo que pasa mientras la central contesta cómo están los registros. */
            public ?\Closure $alVer = null;

            public function action(string $action, bool $readAll = false): string
            {
                if ($this->caida) {
                    throw new \RuntimeException('AMI connect failed: [111] Connection refused');
                }
                $this->acciones[] = trim(str_replace("\r\n", ' | ', $action), ' |');
                if (str_starts_with($action, 'Action: Command')) {
                    if ($this->alVer !== null) {
                        ($this->alVer)();
                    }
                    $filas = "Output:  <Registration/ServerURI..............................>  <Auth....................>  <Status.......>\r\n";
                    foreach ($this->estados as $id => $estado) {
                        $filas .= "Output:  trunk_reg_{$id}/sip:192.0.2.10        trunk_{$id}_auth        {$estado}\r\n";
                    }

                    return "Response: Success\r\n{$filas}\r\n";
                }
                if (str_starts_with($action, 'Action: Reload')) {
                    return "Response: Success\r\nMessage: Module Reloaded\r\n\r\n";
                }

                return "Response: Success\r\nMessage: Reregistration sent\r\n\r\n";
            }
        };
        $ami->estados = $estados;
        $this->app->instance(AmiClient::class, $ami);

        return $ami;
    }

    /** El servicio de verdad en lugar del simulado, escribiendo en una carpeta temporal. */
    private function servicioDeVerdad(): AsteriskProvisioningService
    {
        $this->carpeta = sys_get_temp_dir() . '/registraciones-' . bin2hex(random_bytes(6));
        mkdir($this->carpeta, 0700);
        config(['requisitos-voip.asterisk.generados_dir' => $this->carpeta]);
        $servicio = new AsteriskProvisioningService();
        $this->app->instance(AsteriskProvisioningService::class, $servicio);

        return $servicio;
    }

    private function archivo(): string
    {
        return (string) @file_get_contents($this->carpeta . '/megaisp_registrations.conf');
    }

    private function pedir(int $id): string
    {
        return "Action: PJSIPRegister | Registration: trunk_reg_{$id}";
    }

    /** Troncales con su bloque ya escrito en el archivo (como quedan al guardarlas), y la central en limpio. */
    private function conBloque(AsteriskProvisioningService $servicio, AmiClient $ami, Troncal ...$troncales): void
    {
        foreach ($troncales as $t) {
            $servicio->provisionarRegistracion($t);
        }
        $ami->acciones = [];
    }

    public function test_la_red_de_seguridad_vuelve_a_cargar_solo_a_la_que_quedo_sin_intento(): void
    {
        $atorada   = $this->cargada();
        $justa     = $this->cargada();
        $casi      = $this->cargada();
        $sana      = $this->cargada();
        $enVuelo   = $this->cargada();
        $rechazada = $this->cargada();
        $recien    = $this->cargada();
        $apagada   = $this->cargada(['activo' => false]);
        $porIp     = $this->cargada(['tipo' => 'ip']);
        $ami = $this->centralDePrueba([
            $atorada->id   => 'Unregistered      (exp. 300s ago)',
            $justa->id     => 'Unregistered      (exp. 70s ago)',
            $casi->id      => 'Unregistered      (exp. 69s ago)',    // un intento por dos direcciones del proveedor dura hasta 64 s
            $sana->id      => 'Registered        (exp. 3000s)',
            $enVuelo->id   => 'Unregistered      (exp. 12s ago)',    // hay un envío esperando respuesta
            $rechazada->id => 'Rejected          (exp. 900s ago)',   // se rindió: no es cosa de la red
            $recien->id    => 'Unregistered      (exp. 1767000000s ago)',   // recién creada: Asterisk aún no la programa
            $apagada->id   => 'Unregistered      (exp. 300s ago)',
            $porIp->id     => 'Unregistered      (exp. 300s ago)',
        ]);
        $servicio = $this->servicioDeVerdad();
        $this->conBloque($servicio, $ami, $atorada, $justa, $casi, $sana, $enVuelo, $rechazada, $recien);

        $hechas = $servicio->reanimarRegistros();

        $this->assertSame([$atorada->id, $justa->id], $hechas);
        $this->assertSame(
            [self::VER, self::RECARGAR, self::RECARGAR, self::RECARGAR, self::RECARGAR],
            $ami->acciones,
            'una consulta y, por cada atorada, quitar y poner su bloque; nunca PJSIPRegister'
        );
        foreach ([$atorada, $justa, $casi, $sana, $enVuelo, $rechazada, $recien] as $t) {
            $this->assertSame(1, substr_count($this->archivo(), "[trunk_reg_{$t->id}]\n"), "la troncal #{$t->id} conserva su bloque");
        }
    }

    /**
     * La red lee las troncales, le pregunta a la central y después recarga. Si en ese rato alguien apagó,
     * eliminó o cambió una troncal, no se repone el bloque con lo leído antes: se relee de la base.
     */
    public function test_la_red_no_repone_el_bloque_de_una_troncal_que_cambio_mientras_miraba(): void
    {
        $apagada = $this->cargada();
        $aIp     = $this->cargada();
        $borrada = $this->cargada();
        $editada = $this->cargada(['host' => '192.0.2.77']);
        $ami = $this->centralDePrueba(array_fill_keys(
            [$apagada->id, $aIp->id, $borrada->id, $editada->id],
            'Unregistered      (exp. 300s ago)'
        ));
        $servicio = $this->servicioDeVerdad();
        $this->conBloque($servicio, $ami, $apagada, $aIp, $borrada, $editada);
        $tabla = $apagada->getTable();
        $ami->alVer = function () use ($tabla, $apagada, $aIp, $borrada, $editada) {
            DB::table($tabla)->where('id', $apagada->id)->update(['activo' => false]);
            DB::table($tabla)->where('id', $aIp->id)->update(['tipo' => 'ip']);
            DB::table($tabla)->where('id', $borrada->id)->delete();
            DB::table($tabla)->where('id', $editada->id)->update(['host' => '192.0.2.78']);
        };
        $antes = $this->archivo();

        $hechas = $servicio->reanimarRegistros();

        $this->assertSame([$editada->id], $hechas);
        $this->assertSame([self::VER, self::RECARGAR], $ami->acciones, 'a la editada le basta su bloque de ahora: una recarga');
        $this->assertSame(
            str_replace('192.0.2.77', '192.0.2.78', $antes),
            $this->archivo(),
            'los bloques de las otras tres no se tocan (de esas se encarga quien las cambió) y el de la editada es el de ahora'
        );
    }

    /**
     * La apagaron o la eliminaron justo mientras Asterisk soltaba su registro: el bloque no vuelve.
     *
     * @dataProvider cambiosAMedioCamino
     */
    public function test_si_la_apagan_o_eliminan_mientras_se_recarga_el_bloque_no_vuelve(string $cambio): void
    {
        $t = $this->cargada();
        $ami = $this->centralDePrueba([$t->id => 'Unregistered      (exp. 300s ago)']);
        $this->carpeta = sys_get_temp_dir() . '/registraciones-' . bin2hex(random_bytes(6));
        mkdir($this->carpeta, 0700);
        config(['requisitos-voip.asterisk.generados_dir' => $this->carpeta]);
        $servicio = new class extends AsteriskProvisioningService {
            public ?\Closure $alQuitar = null;

            public function desprovisionarRegistracion(Troncal $troncal, bool $reload = false): array
            {
                $r = parent::desprovisionarRegistracion($troncal, $reload);
                if ($this->alQuitar !== null) {
                    ($this->alQuitar)();
                }

                return $r;
            }
        };
        $this->conBloque($servicio, $ami, $t);
        $fila = fn () => DB::table($t->getTable())->where('id', $t->id);
        $servicio->alQuitar = $cambio === 'apagar' ? fn () => $fila()->update(['activo' => false]) : fn () => $fila()->delete();

        $this->assertSame([], $servicio->reanimarRegistros());

        $this->assertSame([self::VER, self::RECARGAR], $ami->acciones);
        $this->assertSame(0, substr_count($this->archivo(), "[trunk_reg_{$t->id}]\n"));
    }

    public static function cambiosAMedioCamino(): array
    {
        return ['la apagan' => ['apagar'], 'la eliminan' => ['eliminar']];
    }

    /** Si recargarla no la saca del atasco, no se le insiste cada minuto. */
    public function test_la_red_deja_en_paz_diez_minutos_a_la_que_acaba_de_reanimar(): void
    {
        $t = $this->cargada();
        $ami = $this->centralDePrueba([$t->id => 'Unregistered      (exp. 75s ago)']);
        $servicio = $this->servicioDeVerdad();
        $this->conBloque($servicio, $ami, $t);

        $this->assertSame([$t->id], $servicio->reanimarRegistros());
        $this->assertSame([], $servicio->reanimarRegistros());
        $this->travel(9)->minutes();
        $this->assertSame([], $servicio->reanimarRegistros());
        $this->travel(2)->minutes();
        $this->assertSame([$t->id], $servicio->reanimarRegistros());
    }

    /**
     * La excepción: si quien la dejó sin intento fue un cambio de contraseña (PJSIPRegister con un proveedor
     * que contesta tarde), la red no espera los 10 minutos aunque la acabe de reanimar.
     */
    public function test_tras_pedir_el_registro_la_red_no_espera_los_diez_minutos(): void
    {
        $t = $this->cargada();
        $ami = $this->centralDePrueba([$t->id => 'Unregistered      (exp. 75s ago)']);
        $servicio = $this->servicioDeVerdad();
        $this->conBloque($servicio, $ami, $t);
        $this->assertSame([$t->id], $servicio->reanimarRegistros());
        $this->assertSame([], $servicio->reanimarRegistros(), 'recién reanimada: se deja en paz');

        $ami->estados = [$t->id => 'Registered        (exp. 3000s)'];
        $this->assertTrue($servicio->registrarYa($t, credencialNueva: true));
        $ami->estados = [$t->id => 'Unregistered      (exp. 75s ago)'];   // el proveedor contestó tarde la baja
        $ami->acciones = [];

        $this->assertSame([$t->id], $servicio->reanimarRegistros());
        $this->assertSame([self::VER, self::RECARGAR, self::RECARGAR], $ami->acciones);
    }

    /** La central no contestó al guardar: el intento se le queda a deber y lo hace la red en cuanto contesta. */
    public function test_lo_que_se_quedo_a_deber_al_guardar_lo_hace_la_red_una_sola_vez(): void
    {
        $conClave = $this->cargada();
        $sinClave = $this->cargada();
        $rendida  = $this->cargada();
        $enCamino = $this->cargada();
        $ami = $this->centralDePrueba([
            $conClave->id => 'Registered        (exp. 3000s)',
            $sinClave->id => 'Registered        (exp. 3000s)',
            $rendida->id  => 'Rejected          (exp. 900s ago)',
            $enCamino->id => 'Rejected          (exp. 3s ago)',
        ]);
        $servicio = $this->servicioDeVerdad();
        $this->conBloque($servicio, $ami, $conClave, $sinClave, $rendida, $enCamino);

        $ami->caida = true;
        $this->assertFalse($servicio->registrarYa($conClave, credencialNueva: true));
        $this->assertFalse($servicio->registrarYa($sinClave));
        $this->assertFalse($servicio->registrarYa($rendida));
        $this->assertFalse($servicio->registrarYa($enCamino));
        $this->assertSame([], $servicio->reanimarRegistros(), 'con la central caída no se hace nada, ni truena');

        $ami->caida = false;
        $this->assertSame([$conClave->id, $rendida->id, $enCamino->id], $servicio->reanimarRegistros());
        $this->assertSame(
            [self::VER, $this->pedir($conClave->id), self::RECARGAR, self::RECARGAR, $this->pedir($enCamino->id)],
            $ami->acciones,
            'a la registrada con contraseña nueva se le pide; a la registrada sin ella, nada; a la rendida se le recarga'
            . ' el bloque; a la que puede tener un envío en camino se le pide, nunca se le recarga'
        );

        $ami->acciones = [];
        $this->assertSame([], $servicio->reanimarRegistros());
        $this->assertSame([self::VER], $ami->acciones, 'lo que se debía ya se hizo: no se repite');
    }

    public function test_sin_troncales_con_registro_encendidas_no_se_le_pregunta_nada_a_la_central(): void
    {
        $this->cargada(['activo' => false]);
        $this->cargada(['tipo' => 'ip']);
        $ami = $this->centralDePrueba();

        $this->assertSame([], $this->servicioDeVerdad()->reanimarRegistros());
        $this->assertSame([], $ami->acciones);
    }

    public function test_desde_la_pantalla_la_red_revisa_una_vez_cada_medio_minuto(): void
    {
        $t = $this->cargada();
        $ami = $this->centralDePrueba([$t->id => 'Registered        (exp. 3000s)']);
        $servicio = $this->servicioDeVerdad();

        $servicio->reanimarRegistrosSiToca();
        $servicio->reanimarRegistrosSiToca();
        $this->assertCount(1, $ami->acciones, 'la segunda consulta seguida no vuelve a preguntar');

        $this->travel(31)->seconds();
        $servicio->reanimarRegistrosSiToca();
        $this->assertCount(2, $ami->acciones);
    }

    /** Una troncal atorada cuyo archivo no se puede escribir: lo de dentro truena, la consulta de estado no. */
    public function test_si_la_red_falla_no_tumba_la_consulta_de_estado_ni_el_comando(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root escribe aunque el archivo sea de solo lectura.');
        }
        $t = $this->cargada();
        $ami = $this->centralDePrueba([$t->id => 'Unregistered      (exp. 75s ago)']);
        $servicio = $this->servicioDeVerdad();
        $this->conBloque($servicio, $ami, $t);
        chmod($this->carpeta . '/megaisp_registrations.conf', 0400);

        try {
            $servicio->reanimarRegistros();
            $this->fail('con el archivo de solo lectura debía tronar por dentro');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('No se pudo escribir', $e->getMessage());
        }

        $this->travel(11)->minutes();
        $servicio->reanimarRegistrosSiToca();   // no truena

        $this->travel(11)->minutes();
        $this->artisan('voip:aplicar-pendientes')
            ->expectsOutputToContain('No se pudo revisar el registro de las troncales')
            ->expectsOutputToContain('Nada pendiente.')
            ->assertSuccessful();
    }

    public function test_el_comando_de_cada_minuto_tambien_la_reanima(): void
    {
        $t = $this->cargada();
        $ami = $this->centralDePrueba([$t->id => 'Unregistered      (exp. 75s ago)']);
        $this->conBloque($this->servicioDeVerdad(), $ami, $t);

        $this->artisan('voip:aplicar-pendientes')
            ->expectsOutputToContain("Troncal #{$t->id}: se le volvió a pedir a Asterisk su registro")
            ->assertSuccessful();

        $this->assertSame([self::VER, self::RECARGAR, self::RECARGAR], $ami->acciones);
    }

    /**
     * De punta a punta: la pantalla, el controlador y el servicio de verdad (tablas de Asterisk temporales,
     * archivo en carpeta temporal). Lo único simulado es la central. Si el servicio dejara de decir si el
     * bloque quedó igual, o el controlador dejara de escucharlo, esto lo nota.
     */
    public function test_de_punta_a_punta_con_el_servicio_de_verdad(): void
    {
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        $this->tablasDeAsterisk = true;
        foreach (self::TABLAS_ASTERISK as $tabla => $columnas) {
            DB::connection('asterisk_rt')->statement("CREATE TEMPORARY TABLE {$tabla} ({$columnas})");
        }
        $ami = $this->centralDePrueba();
        $this->servicioDeVerdad();
        $acciones = function () use ($ami) {
            $a = $ami->acciones;
            $ami->acciones = [];

            return $a;
        };
        $clave = fn (int $id) => DB::connection('asterisk_rt')->table('ps_auths')->where('id', "trunk_{$id}_auth")->value('password');
        $bloques = fn (int $id) => substr_count($this->archivo(), "[trunk_reg_{$id}]\n");

        // Troncal nueva: se escribe su bloque y Asterisk la registra él solo.
        $datos = $this->formulario(['host' => '192.0.2.10', 'secret' => 'clave-uno']);
        $id = $this->postJson('/voip/troncales', $datos)->assertStatus(201)->json('troncal.id');
        $this->assertSame([self::RECARGAR], $acciones());
        $this->assertSame(1, $bloques($id));
        $this->assertStringContainsString("max_random_initial_delay=1\n", $this->archivo());
        $this->assertSame('clave-uno', $clave($id));

        // Registrada + contraseña nueva: el bloque queda igual, así que se le pide el registro.
        $ami->estados = [$id => 'Registered        (exp. 3000s)'];
        $r = $this->putJson("/voip/troncales/{$id}", ['secret' => 'clave-dos'] + $datos)->assertOk();
        $this->assertSame([self::RECARGAR, self::VER, $this->pedir($id)], $acciones());
        $this->assertSame('clave-dos', $clave($id));
        $this->assertSame(['estado', 'mensaje'], array_keys($r->json('asterisk')), 'el dato interno no sale a la pantalla');

        // Registrada + solo los códecs: no se le toca el registro.
        $this->putJson("/voip/troncales/{$id}", ['codecs' => 'ulaw', 'secret' => null] + $datos)->assertOk();
        $this->assertSame([self::RECARGAR, self::VER], $acciones());

        // Rechazada (ya se rindió) + «Aplicar en Asterisk»: se vuelve a cargar su bloque.
        $ami->estados = [$id => 'Rejected          (exp. 900s ago)'];
        $this->postJson("/voip/troncales/{$id}/provisionar")->assertOk();
        $this->assertSame([self::RECARGAR, self::VER, self::RECARGAR, self::RECARGAR], $acciones());
        $this->assertSame(1, $bloques($id));

        // Se acaba de rendir (o su envío sigue en camino) + contraseña corregida: se pide, no se recarga el bloque.
        $ami->estados = [$id => 'Rejected          (exp. 2s ago)'];
        $this->putJson("/voip/troncales/{$id}", ['secret' => 'clave-tres', 'codecs' => 'ulaw'] + $datos)->assertOk();
        $this->assertSame([self::RECARGAR, self::VER, $this->pedir($id)], $acciones());
        $this->assertSame('clave-tres', $clave($id));

        // Otro servidor: el bloque cambia y Asterisk registra solo; ni se le pregunta.
        $this->putJson("/voip/troncales/{$id}", ['host' => '192.0.2.20', 'codecs' => 'ulaw', 'secret' => null] + $datos)->assertOk();
        $this->assertSame([self::RECARGAR], $acciones());
        $this->assertStringContainsString("server_uri=sip:192.0.2.20\n", $this->archivo());

        // Apagarla quita el bloque; prenderla lo pone como nuevo.
        $this->patchJson("/voip/troncales/{$id}/toggle")->assertOk();
        $this->assertSame([self::RECARGAR], $acciones());
        $this->assertSame(0, $bloques($id));
        $this->assertNull($clave($id));
        $this->patchJson("/voip/troncales/{$id}/toggle")->assertOk();
        $this->assertSame([self::RECARGAR], $acciones());
        $this->assertSame(1, $bloques($id));
    }
}
