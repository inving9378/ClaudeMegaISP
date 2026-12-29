<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Tests\CreatesApplication;

/**
 * 29-dic: el registro inmediato de una troncal (AsteriskProvisioningService::registrarYa). Qué se le
 * manda a Asterisk según cómo la tenga, que una troncal sana no se queda sin registro por guardar otro
 * dato, y que una central que falla o no contesta nunca tumba el guardado.
 *
 * No toca ninguna base ni la central: la troncal es un modelo en memoria, el AMI es de prueba y el
 * archivo de registraciones está en una carpeta temporal. El comportamiento real de Asterisk 22.11 se
 * midió aparte (bitácora del 29-dic).
 */
class TroncalRegistrarYaTest extends TestCase
{
    use CreatesApplication;

    private const PEDIR = 'Action: PJSIPRegister | Registration: trunk_reg_7';

    private const ACEPTADO = "Response: Success\r\nMessage: Reregistration sent\r\n\r\n";

    private const OCUPADO = "Response: Error\r\nMessage: A reload is in progress\r\n\r\n";

    /** La anotación de «se le quedó a deber el intento» de la troncal 7. */
    private const POR_PEDIR = 'voip.registros.por_pedir.7';

    private ?string $carpeta = null;

    protected function tearDown(): void
    {
        if ($this->carpeta !== null) {
            foreach (glob($this->carpeta . '/*') ?: [] as $archivo) {
                @chmod($archivo, 0600);
                @unlink($archivo);
            }
            @rmdir($this->carpeta);
        }
        parent::tearDown();
    }

    /**
     * Central de prueba. A la consulta de registros contesta el estado $estado de la troncal 7
     * (null = Asterisk no la tiene cargada); las recargas salen bien salvo que se diga otra cosa.
     *
     * @return AmiClient&object{acciones: list<string>, topes: list<?float>}
     */
    private function ami(?string $estado, string|\Throwable $alPedir = self::ACEPTADO): AmiClient
    {
        $ami = new class('127.0.0.1', 1, 'prueba', 'prueba') extends AmiClient {
            /** @var list<string>  'ver', 'recargar' o la acción tal cual */
            public array $acciones = [];

            /** @var list<?float> */
            public array $topes = [];

            public ?string $estado = null;

            public string|\Throwable $alPedir = '';

            /** Si no es null, lo que contesta la consulta de registros. */
            public string|\Throwable|null $alVer = null;

            /** @var list<string>  respuestas de las siguientes recargas; después salen bien */
            public array $alRecargar = [];

            public ?\Closure $antesDeRecargar = null;

            public function action(string $action, bool $readAll = false): string
            {
                $this->topes[] = \Closure::bind(fn () => $this->espera, $this, AmiClient::class)();   // privado de AmiClient
                if (str_starts_with($action, 'Action: Command')) {
                    $this->acciones[] = 'ver';
                    if ($this->alVer instanceof \Throwable) {
                        throw $this->alVer;
                    }
                    if ($this->alVer !== null) {
                        return $this->alVer;
                    }
                    $fila = $this->estado === null ? "Output: No objects found.\r\n"
                        : "Output:  trunk_reg_7/sip:sip.proveedor.test                  trunk_7_auth                {$this->estado}\r\n";

                    return "Response: Success\r\nOutput:  <Registration/ServerURI......>  <Auth....>  <Status.......>\r\n{$fila}\r\n";
                }
                if (str_starts_with($action, 'Action: Reload')) {
                    $this->acciones[] = 'recargar';
                    if ($this->antesDeRecargar) {
                        ($this->antesDeRecargar)();
                    }

                    return array_shift($this->alRecargar) ?? "Response: Success\r\nMessage: Module Reloaded\r\n\r\n";
                }
                $this->acciones[] = trim(str_replace("\r\n", ' | ', $action), ' |');
                if ($this->alPedir instanceof \Throwable) {
                    throw $this->alPedir;
                }

                return $this->alPedir;
            }
        };
        $ami->estado = $estado;
        $ami->alPedir = $alPedir;
        $this->app->instance(AmiClient::class, $ami);

        return $ami;
    }

    private function troncal(array $mas = []): Troncal
    {
        $t = new Troncal($mas + ['nombre' => 'Proveedor de prueba', 'tipo' => 'registro', 'host' => 'sip.proveedor.test',
            'usuario' => 'cuenta-prueba', 'activo' => true]);
        $t->id = 7;

        return $t;
    }

    /** El servicio escribiendo su archivo de registraciones en una carpeta temporal. */
    private function servicioConArchivo(): AsteriskProvisioningService
    {
        $this->carpeta = sys_get_temp_dir() . '/registraciones-' . bin2hex(random_bytes(6));
        mkdir($this->carpeta, 0700);
        config(['requisitos-voip.asterisk.generados_dir' => $this->carpeta]);

        return new AsteriskProvisioningService();
    }

    /** El servicio con el bloque de la troncal 7 ya escrito, y la central en el estado $estado. */
    private function cargada(?string $estado, string|\Throwable $alPedir = self::ACEPTADO): array
    {
        $ami = $this->ami($estado, $alPedir);
        $servicio = $this->servicioConArchivo();
        $servicio->provisionarRegistracion($this->troncal());
        $ami->acciones = $ami->topes = [];

        return [$servicio, $ami, $this->carpeta . '/megaisp_registrations.conf'];
    }

    private function bloques(string $archivo): int
    {
        return substr_count((string) file_get_contents($archivo), "[trunk_reg_7]\n");
    }

    // ── Registrada ──────────────────────────────────────────────────────────────────────────────────

    public function test_registrada_y_sin_contrasena_nueva_no_se_toca(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Registered        (exp. 3000s)');

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame(['ver'], $ami->acciones, 'ni baja ni recarga: una troncal sana no se queda sin registro');
        $this->assertNotNull($ami->topes[0], 'con tope propio: una central lenta no alarga el guardado');
        $this->assertLessThanOrEqual(3, $ami->topes[0]);
        $this->assertSame(1, $this->bloques($archivo));
    }

    public function test_registrada_y_con_contrasena_nueva_se_le_pide_el_registro(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Registered        (exp. 3000s)');

        $this->assertTrue($servicio->registrarYa($this->troncal(), credencialNueva: true));

        $this->assertSame(['ver', self::PEDIR], $ami->acciones, 'sin recargar su bloque: eso mandaría la baja y el alta por caminos distintos');
        $this->assertLessThanOrEqual(6, array_sum($ami->topes), 'entre las dos acciones, unos segundos como mucho');
        $this->assertFalse(Cache::has(self::POR_PEDIR));
    }

    // ── Sin registro ────────────────────────────────────────────────────────────────────────────────

    /** @dataProvider sinRegistro */
    public function test_la_que_no_esta_registrada_se_vuelve_a_cargar_sin_mandar_ninguna_baja(string $estado, bool $credencialNueva): void
    {
        [$servicio, $ami, $archivo] = $this->cargada($estado);
        $fotos = [];
        $ami->antesDeRecargar = function () use (&$fotos, $archivo) {
            $fotos[] = $this->bloques($archivo);
        };

        $this->assertTrue($servicio->registrarYa($this->troncal(), $credencialNueva));

        $this->assertSame(['ver', 'recargar', 'recargar'], $ami->acciones, 'nunca PJSIPRegister: ese manda primero una baja');
        $this->assertSame([0, 1], $fotos, 'Asterisk la ve sin bloque y luego con él: tira el estado viejo y crea uno nuevo');
        $this->assertSame(1, $this->bloques($archivo));
        $this->assertFalse(Cache::has(self::POR_PEDIR));
    }

    /** Estados en los que es seguro que no hay ningún envío en camino. */
    public static function sinRegistro(): array
    {
        return [
            'rechazada, reintenta al minuto'   => ['Rejected          (exp. 31s)', false],
            'rechazada + contraseña nueva'     => ['Rejected          (exp. 31s)', true],
            'reintento a 10 s justos'          => ['Rejected          (exp. 10s)', true],
            'se rindió (403 o sin reintentos)' => ['Rejected          (exp. 900s ago)', false],
            'se rindió + contraseña nueva'     => ['Rejected          (exp. 900s ago)', true],
            'se rindió hace 70 s justos'       => ['Rejected          (exp. 70s ago)', false],
            'sin registro y sin intento'       => ['Unregistered      (exp. 75s ago)', false],
            'se rindió hace tres días'         => ['Rejected          (exp. 259200s ago)', false],
        ];
    }

    /**
     * Le tocaba hace menos de 70 s: o se acaba de rendir o el envío sigue esperando respuesta, y no se
     * pueden distinguir. Recargar el bloque con un envío en camino puede dejarla «Registered» en
     * Asterisk y sin contacto en el proveedor (medido el 29-dic con uno que tarda 3 s por respuesta):
     * se pide por la misma sesión de registro, que si está ocupada lo descarta sin daño.
     *
     * @dataProvider quizaEnCamino
     */
    public function test_con_un_envio_que_puede_seguir_en_camino_se_pide_y_nunca_se_recarga_el_bloque(string $estado, bool $credencialNueva): void
    {
        [$servicio, $ami, $archivo] = $this->cargada($estado);
        $antes = file_get_contents($archivo);

        $this->assertTrue($servicio->registrarYa($this->troncal(), $credencialNueva));

        $this->assertSame(['ver', self::PEDIR], $ami->acciones);
        $this->assertSame($antes, file_get_contents($archivo));
    }

    public static function quizaEnCamino(): array
    {
        return [
            'envío sin respuesta todavía'      => ['Unregistered      (exp. 3s ago)', true],
            'se acaba de rendir por un 403'    => ['Rejected          (exp. 2s ago)', false],
            'reintento en camino'              => ['Rejected          (exp. 1s ago)', true],
            'a un segundo de darse por quieta' => ['Rejected          (exp. 69s ago)', false],
        ];
    }

    /** @dataProvider saleSolo */
    public function test_la_que_tiene_su_intento_por_salir_no_se_toca(string $estado): void
    {
        [$servicio, $ami, $archivo] = $this->cargada($estado);
        $antes = file_get_contents($archivo);

        $this->assertFalse($servicio->registrarYa($this->troncal()));
        $this->assertFalse($servicio->registrarYa($this->troncal(), true));

        $this->assertSame(['ver', 'ver'], $ami->acciones);
        $this->assertSame($antes, file_get_contents($archivo));
        $this->assertFalse(Cache::has(self::POR_PEDIR));
    }

    public static function saleSolo(): array
    {
        return [
            'recién cargada'                           => ['Unregistered      (exp. 1s)'],
            'recién cargada, sale ya'                  => ['Unregistered      (exp. 0s)'],
            // Con el bloque de una versión anterior Asterisk espera al azar hasta 10 s: también sale sola.
            'recién cargada con la espera de antes'    => ['Unregistered      (exp. 10s)'],
            'su reintento sale en 9 s'                 => ['Rejected          (exp. 9s)'],
            'su reintento sale ya'                     => ['Rejected          (exp. 0s)'],
            // Asterisk acaba de crear el registro y aún no lo programa: su hora vale 0.
            'recién creada, todavía sin programar'     => ['Unregistered      (exp. 1767000000s ago)'],
        ];
    }

    /** Con la central ocupada, volver a cargar un registro tarda más que esperar su reintento del minuto. */
    public function test_con_la_central_ocupada_la_rechazada_espera_su_reintento_y_la_rendida_queda_anotada(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 31s)');
        $antes = file_get_contents($archivo);
        Cache::forever(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES, now()->toDateTimeString());

        $this->assertFalse($servicio->registrarYa($this->troncal(), true));
        $this->assertFalse(Cache::has(self::POR_PEDIR), 'su reintento ya va con la contraseña nueva');

        $ami->estado = 'Rejected          (exp. 900s ago)';
        $this->assertFalse($servicio->registrarYa($this->troncal()));
        $this->assertSame('estado', Cache::get(self::POR_PEDIR), 'esta no reintenta sola: lo hace la red cuando la central se desocupe');

        $this->assertSame(['ver', 'ver'], $ami->acciones);
        $this->assertSame($antes, file_get_contents($archivo));
    }

    /** Su recarga quedó pendiente: cuando Asterisk la cargue, la registra él solo. */
    public function test_si_asterisk_todavia_no_la_tiene_cargada_no_hay_nada_que_pedir(): void
    {
        [$servicio, $ami] = $this->cargada(null);

        $this->assertFalse($servicio->registrarYa($this->troncal(), true));

        $this->assertSame(['ver'], $ami->acciones);
        $this->assertFalse(Cache::has(self::POR_PEDIR));
    }

    // ── La central no contesta o falla ──────────────────────────────────────────────────────────────

    /** @dataProvider sinRespuesta */
    public function test_si_la_central_no_dice_como_esta_no_se_toca_a_ciegas_y_queda_anotada(string|\Throwable $respuesta): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Registered        (exp. 3000s)');
        $ami->alVer = $respuesta;

        $this->assertFalse($servicio->registrarYa($this->troncal()));
        $this->assertSame(['ver'], $ami->acciones, 'pedirlo sin saber podría tirar un registro sano');
        $this->assertSame('estado', Cache::get(self::POR_PEDIR));

        $this->assertFalse($servicio->registrarYa($this->troncal(), true));
        $this->assertSame('clave', Cache::get(self::POR_PEDIR), 'con contraseña nueva: se le pide aunque esté registrada');

        $this->assertFalse($servicio->registrarYa($this->troncal()));
        $this->assertSame('clave', Cache::get(self::POR_PEDIR), 'un intento posterior no borra que había contraseña nueva');
        $this->assertSame(1, $this->bloques($archivo));
    }

    /** Se guardó la contraseña con la central sin contestar y, antes de que la red lo retome, alguien pulsa «Aplicar». */
    public function test_la_contrasena_nueva_que_se_quedo_a_deber_no_se_pierde_con_otro_intento(): void
    {
        [$servicio, $ami] = $this->cargada('Registered        (exp. 3000s)');
        $ami->alVer = new \RuntimeException('AMI connect failed: [111] Connection refused');
        $servicio->registrarYa($this->troncal(), true);
        $ami->alVer = null;
        $ami->acciones = [];

        $this->assertTrue($servicio->registrarYa($this->troncal()), 'sin contraseña nueva en esta llamada, pero se debía');

        $this->assertSame(['ver', self::PEDIR], $ami->acciones);
        $this->assertFalse(Cache::has(self::POR_PEDIR));
    }

    /** Lo anotado deja de valer cuando la troncal se carga como nueva o se quita: Asterisk ya hace lo suyo. */
    public function test_lo_anotado_se_borra_si_la_troncal_se_carga_de_nuevo_o_se_quita(): void
    {
        [$servicio, $ami] = $this->cargada('Registered        (exp. 3000s)');
        $ami->alVer = '';
        $anotar = fn () => $servicio->registrarYa($this->troncal(), true);

        $anotar();
        $servicio->provisionarRegistracion($this->troncal());
        $this->assertSame('clave', Cache::get(self::POR_PEDIR), 'con el bloque igual se sigue debiendo');

        $servicio->provisionarRegistracion($this->troncal(['usuario' => 'otra-cuenta']));
        $this->assertFalse(Cache::has(self::POR_PEDIR), 'bloque nuevo: Asterisk la registra él solo');

        $anotar();
        $servicio->desprovisionarRegistracion($this->troncal(), reload: true);
        $this->assertFalse(Cache::has(self::POR_PEDIR), 'apagada o por IP');
    }

    public static function sinRespuesta(): array
    {
        return [
            'central apagada'              => [new \RuntimeException('AMI connect failed: [111] Connection refused')],
            'se acabó el tiempo sin texto' => ["Response: Success\r\n\r\n"],
            'nada'                         => [''],
        ];
    }

    /** @dataProvider registroNoAceptado */
    public function test_si_asterisk_no_acepta_el_registro_no_truena(string|\Throwable $respuesta, ?string $anotado): void
    {
        [$servicio, $ami] = $this->cargada('Registered        (exp. 3000s)', $respuesta);

        $this->assertFalse($servicio->registrarYa($this->troncal(), true));

        $this->assertSame(['ver', self::PEDIR], $ami->acciones);
        $this->assertSame($anotado, Cache::get(self::POR_PEDIR));
    }

    public static function registroNoAceptado(): array
    {
        return [
            'no la conoce'           => ["Response: Error\r\nMessage: Unable to retrieve registration entry\r\n\r\n", null],
            // Asterisk contesta «Success» aunque no haya podido encolar la orden.
            'no se encoló'           => ["Response: Success\r\nMessage: Failed to queue unregistration\r\n\r\n", null],
            // La orden ya salió: repetirla después sería otra baja sobre una troncal que quizá ya está bien.
            'sin respuesta a tiempo' => ['', null],
            // No se llegó a mandar: se le queda a deber.
            'no hubo conexión'       => [new \RuntimeException('AMI connect failed: [111] Connection refused'), 'clave'],
        ];
    }

    /** Lo mismo cuando se pide por un envío que puede seguir en camino: lo retoma la red mirando cómo quedó. */
    public function test_si_no_hubo_conexion_al_pedirlo_queda_anotada_para_volver_a_mirar(): void
    {
        [$servicio, $ami] = $this->cargada('Rejected          (exp. 2s ago)', new \RuntimeException('AMI connect failed: [111] Connection refused'));

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame('estado', Cache::get(self::POR_PEDIR));
    }

    /** Asterisk ocupado con otra recarga no llega a soltar el estado viejo: para él no cambió nada. */
    public function test_si_asterisk_esta_ocupado_el_bloque_vuelve_al_archivo_y_queda_anotada(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        $ami->alRecargar = [self::OCUPADO, self::OCUPADO];   // la recarga se intenta dos veces

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame(1, $this->bloques($archivo), 'pase lo que pase, la troncal no se queda sin su bloque');
        $this->assertSame('estado', Cache::get(self::POR_PEDIR), 'lo reintenta la red de seguridad');
    }

    /** Asterisk recibió la primera recarga pero no contestó a tiempo: no se sabe si soltó el estado viejo. */
    public function test_si_la_primera_recarga_no_contesta_a_tiempo_queda_anotada(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        $ami->alRecargar = [''];

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame(['ver', 'recargar', 'recargar'], $ami->acciones);
        $this->assertSame(1, $this->bloques($archivo));
        $this->assertSame('estado', Cache::get(self::POR_PEDIR));
    }

    /** Soltó el estado viejo pero la segunda recarga no entró: el bloque está escrito y la recarga pendiente se aplica sola. */
    public function test_si_la_segunda_recarga_queda_pendiente_la_aplica_el_reintento_de_cada_minuto(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        $ami->alRecargar = ["Response: Success\r\nMessage: Module Reloaded\r\n\r\n", self::OCUPADO, self::OCUPADO];

        $this->assertTrue($servicio->registrarYa($this->troncal()));

        $this->assertSame(1, $this->bloques($archivo));
        $this->assertTrue(Cache::has(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES));
        $this->assertFalse(Cache::has(self::POR_PEDIR));
    }

    public function test_si_la_segunda_recarga_da_error_no_se_da_por_hecho(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        $ami->alRecargar = ["Response: Success\r\nMessage: Module Reloaded\r\n\r\n", "Response: Error\r\nMessage: No such module\r\n\r\n"];

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame(1, $this->bloques($archivo));
        $this->assertTrue(Cache::has(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES), 'la recarga se reintenta sola');
    }

    /** Si quitar el bloque truena a medias, el bloque vuelve al archivo de todos modos. */
    public function test_si_algo_truena_despues_de_quitar_el_bloque_el_bloque_vuelve(): void
    {
        $ami = $this->ami('Rejected          (exp. 900s ago)');
        $this->carpeta = sys_get_temp_dir() . '/registraciones-' . bin2hex(random_bytes(6));
        mkdir($this->carpeta, 0700);
        config(['requisitos-voip.asterisk.generados_dir' => $this->carpeta]);
        $servicio = new class extends AsteriskProvisioningService {
            public bool $tronar = false;

            public function desprovisionarRegistracion(Troncal $troncal, bool $reload = false): array
            {
                $r = parent::desprovisionarRegistracion($troncal, $reload);
                if ($this->tronar) {
                    throw new \RuntimeException('se cayó a medio camino');
                }

                return $r;
            }
        };
        $servicio->provisionarRegistracion($this->troncal());
        $archivo = $this->carpeta . '/megaisp_registrations.conf';
        $servicio->tronar = true;

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame(1, $this->bloques($archivo));
    }

    /**
     * Entre quitar el bloque y volver a ponerlo se relee la troncal. Si la base falla justo ahí, el bloque
     * vuelve con lo que se tenía: una troncal encendida no se queda sin registro por eso.
     */
    public function test_si_no_se_puede_releer_la_troncal_el_bloque_vuelve_de_todos_modos(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        $t = new class(['nombre' => 'Proveedor de prueba', 'tipo' => 'registro', 'host' => 'sip.proveedor.test',
            'usuario' => 'cuenta-prueba', 'activo' => true]) extends Troncal {
            public int $releidas = 0;

            public function fresh($with = [])
            {
                if (++$this->releidas > 1) {
                    throw new \RuntimeException('SQLSTATE[HY000] [2002] Connection refused');
                }

                return $this;
            }
        };
        $t->id = 7;
        $t->exists = true;

        $this->assertTrue($servicio->registrarYa($t));

        $this->assertSame(2, $t->releidas, 'se relee antes de quitar y antes de poner');
        $this->assertSame(['ver', 'recargar', 'recargar'], $ami->acciones);
        $this->assertSame(1, $this->bloques($archivo));
    }

    /**
     * Las troncales que ya existían tienen su bloque escrito por la versión anterior (sin
     * max_random_initial_delay). Para Asterisk es otro bloque: basta escribir el de hoy y recargar una
     * vez, él tira el estado viejo y la registra. Quitarlo y ponerlo serían dos recargas de más.
     */
    public function test_si_el_archivo_tiene_el_bloque_de_una_version_anterior_basta_escribir_el_de_hoy(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        file_put_contents($archivo, str_replace("max_random_initial_delay=1\n", '', file_get_contents($archivo)));
        $this->assertStringNotContainsString('max_random_initial_delay', file_get_contents($archivo));

        $this->assertTrue($servicio->registrarYa($this->troncal()));

        $this->assertSame(['ver', 'recargar'], $ami->acciones);
        $this->assertSame(1, $this->bloques($archivo));
        $this->assertStringContainsString("max_random_initial_delay=1\n", file_get_contents($archivo));
    }

    /**
     * Lo mismo si el archivo perdió el bloque y Asterisk todavía tiene cargada la troncal (alguien editó el
     * archivo, o un proceso murió antes de recargar): se repone con una sola recarga. Si Asterisk ya no la
     * tiene, esto no la repone: eso es de «Aplicar en Asterisk».
     */
    public function test_si_el_archivo_perdio_el_bloque_se_repone(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        file_put_contents($archivo, "; sin bloques\n");

        $this->assertTrue($servicio->registrarYa($this->troncal()));

        $this->assertSame(['ver', 'recargar'], $ami->acciones);
        $this->assertSame(1, $this->bloques($archivo));
    }

    public function test_si_no_se_puede_escribir_el_archivo_no_truena_ni_lo_deja_a_medias(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root escribe aunque el archivo sea de solo lectura.');
        }
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');
        $antes = file_get_contents($archivo);
        chmod($archivo, 0400);

        $this->assertFalse($servicio->registrarYa($this->troncal()));

        $this->assertSame($antes, file_get_contents($archivo));
    }

    /** Con datos que ya no dan un bloque válido no se quita el que Asterisk tiene. */
    public function test_con_un_servidor_invalido_no_se_quita_el_bloque_que_hay(): void
    {
        [$servicio, $ami, $archivo] = $this->cargada('Rejected          (exp. 900s ago)');

        $this->assertFalse($servicio->registrarYa($this->troncal(['host' => 'sip.proveedor.test; exten => x'])));

        $this->assertSame(['ver'], $ami->acciones);
        $this->assertSame(1, $this->bloques($archivo));
    }

    public function test_una_troncal_por_ip_o_apagada_no_se_registra(): void
    {
        $ami = $this->ami('Rejected          (exp. 31s)');
        $servicio = app(AsteriskProvisioningService::class);

        $this->assertFalse($servicio->registrarYa($this->troncal(['tipo' => 'ip']), true));
        $this->assertFalse($servicio->registrarYa($this->troncal(['activo' => false]), true));

        $this->assertSame([], $ami->acciones, 'ni se le pregunta a la central');
    }

    // ── El bloque de la troncal en el archivo ───────────────────────────────────────────────────────

    public function test_al_escribir_el_bloque_dice_si_asterisk_ya_lo_tenia_igual(): void
    {
        $this->ami(null);
        $servicio = $this->servicioConArchivo();
        $archivo = $this->carpeta . '/megaisp_registrations.conf';

        $r = $servicio->provisionarRegistracion($this->troncal());
        $this->assertSame('ok', $r['estado']);
        $this->assertFalse($r['registracion_igual'], 'troncal nueva: Asterisk la registra él solo');
        $this->assertStringContainsString("[trunk_reg_7]\n", file_get_contents($archivo));

        $r = $servicio->provisionarRegistracion($this->troncal());
        $this->assertTrue($r['registracion_igual'], 'sin cambios (o solo la contraseña, que no va en el archivo)');

        $r = $servicio->provisionarRegistracion($this->troncal(['nombre' => 'Otro nombre', 'proveedor' => 'Otro']));
        $this->assertTrue($r['registracion_igual'], 'el nombre va en un comentario: no cambia la registración');
        $this->assertStringContainsString('; ── Otro nombre (Otro) ──', file_get_contents($archivo));

        $r = $servicio->provisionarRegistracion($this->troncal(['usuario' => 'otra-cuenta']));
        $this->assertFalse($r['registracion_igual'], 'otro usuario');

        $r = $servicio->provisionarRegistracion($this->troncal(['usuario' => 'otra-cuenta', 'host' => 'sip2.proveedor.test']));
        $this->assertFalse($r['registracion_igual'], 'otro servidor');

        $this->assertSame(1, substr_count(file_get_contents($archivo), '[trunk_reg_7]'), 'un solo bloque por troncal');
    }

    /**
     * Con la central ocupada (una recarga de otra troncal sigue pendiente) el bloque de esta sigue
     * contando como igual: su contraseña nueva se prueba ya, no cuando a Asterisk le toque reintentar.
     */
    public function test_una_recarga_pendiente_no_cambia_si_el_bloque_es_igual(): void
    {
        $this->ami(null);
        $servicio = $this->servicioConArchivo();
        $servicio->provisionarRegistracion($this->troncal());

        Cache::forever(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES, now()->subMinute()->toDateTimeString());

        $this->assertTrue($servicio->provisionarRegistracion($this->troncal())['registracion_igual']);
    }

    public function test_el_bloque_de_otra_troncal_no_cuenta(): void
    {
        $bloques = "; ── A ──\n[trunk_reg_70]\ntype=registration\nserver_uri=sip:a.test\n\n; ── B ──\n[trunk_reg_7]\ntype=registration\n\n  server_uri=sip:b.test  \n; nota\n[otra]\nx=1\n";

        $this->assertSame(['type=registration', 'server_uri=sip:b.test'], AsteriskProvisioningService::lineasDeSeccion($bloques, 'trunk_reg_7'));
        $this->assertSame(['type=registration', 'server_uri=sip:a.test'], AsteriskProvisioningService::lineasDeSeccion($bloques, 'trunk_reg_70'));
        $this->assertNull(AsteriskProvisioningService::lineasDeSeccion($bloques, 'trunk_reg_8'), 'no está');
    }

    public function test_el_bloque_pide_registrar_al_segundo_y_no_a_los_diez(): void
    {
        $lineas = AsteriskProvisioningService::lineasDeSeccion(AsteriskProvisioningService::bloqueRegistracion($this->troncal()), 'trunk_reg_7');

        $this->assertContains('max_random_initial_delay=1', $lineas);
        $this->assertContains('server_uri=sip:sip.proveedor.test', $lineas);
        $this->assertContains('client_uri=sip:cuenta-prueba@sip.proveedor.test', $lineas);
        $this->assertContains('outbound_auth=trunk_7_auth', $lineas);
    }
}
