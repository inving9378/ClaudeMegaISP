<?php

namespace App\Modules\Addons\VoIP\Services;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deja Asterisk igual a lo que dice MegaISP (extensiones, troncales, colas y plan de
 * marcado) y, donde lo único bueno lo tiene Asterisk, al revés: las contraseñas que la
 * app ya no puede leer (cifradas con otra APP_KEY) se recuperan de Asterisk, que es lo
 * que tienen configurado los teléfonos.
 *
 * revisar(false) solo lista lo que haría; revisar(true) lo hace. Nunca borra una
 * extensión de Asterisk que no exista en MegaISP (algún teléfono la puede estar usando):
 * la reporta. Una troncal vieja solo se quita si otra de MegaISP tomó sus credenciales.
 *
 * Antes que nada separa los teléfonos web de los físicos (SeparadorTelefonosWeb): las
 * gemelas viejas `webNNNN` pasan a su número propio en 2000–2999. Un `webNNNN` que solo
 * existe en Asterisk sí se quita: el navegador saca sus credenciales de MegaISP, así que
 * sin la fila de MegaISP ningún teléfono lo puede estar usando.
 *
 * Escribe el archivo de registraciones de troncales: hay que correrlo como el usuario
 * del servidor web (desde la pantalla) o como root.
 */
class SincronizadorAsterisk
{
    private array $tareas = [];
    private array $pendientes = [];
    private array $fallas = [];
    /** Registraciones que Asterisk tiene cargadas ahora (null = no se pudo preguntar). */
    private ?array $cargadas = null;

    public function __construct(
        private AsteriskProvisioningService $prov,
        private DialplanGeneratorService $dialplan,
        private SeparadorTelefonosWeb $separador,
    ) {
    }

    /** @return array{aplicado: bool, tareas: list<string>, pendientes: list<string>, fallas: list<string>} */
    public function revisar(bool $aplicar): array
    {
        $this->tareas = $this->pendientes = $this->fallas = [];

        // Primero, para que lo de abajo ya vea los números nuevos de los teléfonos web.
        $web = $this->separador->revisar($aplicar);
        array_push($this->tareas, ...$web['tareas']);
        array_push($this->fallas, ...$web['fallas']);

        $ast       = DB::connection('asterisk_rt');
        $endpoints = $ast->table('ps_endpoints')->get()->keyBy('id');
        $auths     = $ast->table('ps_auths')->get()->keyBy('id');
        $aors      = $ast->table('ps_aors')->pluck('id')->flip();
        try {
            $this->cargadas = EstadoTroncales::leerRegistraciones(
                app(\App\Modules\Core\Voice\AmiClient::class)->comando('pjsip show registrations')
            );
        } catch (\Throwable) {
            $this->cargadas = null;
        }

        $this->extensiones($aplicar, $endpoints, $auths, $aors);
        $adoptadas = $this->troncales($aplicar, $endpoints, $auths);
        $this->sobrantes($aplicar, $endpoints, $adoptadas);
        $this->colasYPlan($aplicar);

        return ['aplicado' => $aplicar, 'tareas' => $this->tareas, 'pendientes' => $this->pendientes, 'fallas' => $this->fallas];
    }

    // ── Extensiones ────────────────────────────────────────────────────────────

    private function extensiones(bool $aplicar, Collection $endpoints, Collection $auths, Collection $aors): void
    {
        foreach (Extension::orderBy('numero')->get() as $ext) {
            $id    = $ext->endpointId();
            $ep    = $endpoints[$id] ?? null;
            $pwAst = self::contrasena($auths["{$id}_auth"] ?? null);
            $plano = $ext->secret_plain;
            $num   = $ext->numero;

            if (! $ext->activo) {
                if ($ep) {
                    $this->hacer($aplicar, "{$num}: está inactiva en MegaISP; quitarla de Asterisk",
                        fn () => $this->prov->desprovisionarExtension($ext));
                }
                continue;
            }

            if ($plano === null && $pwAst !== null) {
                $this->hacer($aplicar, "{$num}: recuperar en MegaISP la contraseña que tiene Asterisk",
                    fn () => self::guardarSecreto('voip_extensiones', $ext->id, $pwAst));
                $plano = $pwAst;
            } elseif ($plano !== null && $pwAst !== null && ! hash_equals($pwAst, $plano)) {
                $this->pendientes[] = "{$num}: la contraseña de MegaISP y la de Asterisk no coinciden. "
                    . 'Ponle en Extensiones la que tiene configurada el teléfono.';
                continue;
            }

            $falta = ! $ep || ! isset($aors[$id]) || ! isset($auths["{$id}_auth"]);
            if ($falta) {
                if ($plano === null) {
                    // No existe en Asterisk: ningún teléfono la puede estar usando.
                    $this->hacer($aplicar, "{$num}: no existe en Asterisk; darla de alta con contraseña nueva", function () use ($ext) {
                        self::guardarSecreto('voip_extensiones', $ext->id, Str::password(16, symbols: false));
                        $this->prov->provisionarExtension($ext->fresh());
                    });
                } else {
                    $this->hacer($aplicar, "{$num}: no existe en Asterisk; darla de alta",
                        fn () => $this->prov->provisionarExtension($ext->fresh()));
                }
                continue;
            }

            if ($pwAst === null && $plano === null) {
                $this->pendientes[] = "{$num}: no tiene contraseña ni en MegaISP ni en Asterisk. "
                    . 'Ponle una nueva en Extensiones y la misma en el teléfono.';
                continue;
            }

            $diferencias = self::diferencias($this->prov->datosEndpoint($ext), (array) $ep);
            if ($pwAst === null) {
                $diferencias[] = 'contraseña';
            }
            if ($diferencias) {
                $this->hacer($aplicar, "{$num}: actualizar en Asterisk (" . implode(', ', $diferencias) . ')',
                    fn () => $this->prov->provisionarExtension($ext->fresh()));
            } elseif (! $ext->provisionado_at) {
                $this->hacer($aplicar, "{$num}: ya está en Asterisk; marcarla como provisionada",
                    fn () => $ext->update(['provisionado_at' => now()->toDateTimeString()]));
            }
        }
    }

    // ── Troncales ──────────────────────────────────────────────────────────────

    /** @return list<string> endpoints de troncales viejas cuyas credenciales adoptó una de MegaISP */
    private function troncales(bool $aplicar, Collection $endpoints, Collection $auths): array
    {
        $huerfanas = $endpoints->keys()
            ->filter(fn ($id) => preg_match('/^trunk_(\d+)$/', $id, $m) && ! Troncal::whereKey($m[1])->exists())
            ->values();
        $adoptadas = [];

        foreach (Troncal::orderBy('id')->get() as $t) {
            $id    = $t->endpointId();
            $ep    = $endpoints[$id] ?? null;
            $plano = $t->secret_plain;

            if ($t->tipo === 'registro' && $plano === null) {
                $pw = self::contrasena($auths["{$id}_auth"] ?? null);
                $de = $id;
                if ($pw === null) {
                    foreach ($huerfanas as $vieja) {
                        $auth = $auths["{$vieja}_auth"] ?? null;
                        if ($auth && $auth->username === $t->usuario && self::contrasena($auth) !== null && $this->mismoHost($vieja, $t)) {
                            $pw = self::contrasena($auth);
                            $de = $vieja;
                            $adoptadas[] = $vieja;
                            break;
                        }
                    }
                }
                if ($pw !== null) {
                    $this->hacer($aplicar, "Troncal «{$t->nombre}»: recuperar su contraseña desde Asterisk ({$de})",
                        fn () => self::guardarSecreto('voip_troncales', $t->id, $pw));
                } else {
                    $this->pendientes[] = "Troncal «{$t->nombre}»: su contraseña no se puede leer y Asterisk no la tiene. Vuelve a capturarla en Troncales.";
                    continue;
                }
            }

            if (! $t->activo) {
                if ($ep) {
                    $this->hacer($aplicar, "Troncal «{$t->nombre}»: está inactiva; quitarla de Asterisk",
                        fn () => $this->prov->desprovisionar($t));
                }
                continue;
            }

            // 3-dic: tener el endpoint no basta. Sin su registración cargada la troncal no
            // se registra con el proveedor, y antes esto la daba por buena.
            $sinRegistro = $t->tipo === 'registro' && $this->cargadas !== null && ! isset($this->cargadas["trunk_reg_{$t->id}"]);

            if (! $ep) {
                $this->hacer($aplicar, "Troncal «{$t->nombre}»: no existe en Asterisk; darla de alta",
                    fn () => $this->exigirCarga($t, $this->prov->provisionar($t->fresh())));
            } elseif ($sinRegistro) {
                $this->hacer($aplicar, "Troncal «{$t->nombre}»: Asterisk no tiene cargado su registro con el proveedor; cargarlo",
                    fn () => $this->exigirCarga($t, $this->prov->provisionar($t->fresh())));
            } elseif (! $t->provisionado_at) {
                $this->hacer($aplicar, "Troncal «{$t->nombre}»: ya está en Asterisk; marcarla como provisionada",
                    fn () => $t->update(['provisionado_at' => now()->toDateTimeString()]));
            }

            // 11-dic (auditoría): reconocerla solo por la IP del proveedor. Con «username» entraba
            // cualquiera poniendo el nombre de la troncal en el From. Sin IPs que reconocer no se
            // cambia: se quedarían sin entrar las llamadas del proveedor.
            if ($ep) {
                $this->soloPorIp($aplicar, $id, "Troncal «{$t->nombre}»", $ep, $t);
            }

            // Un contexto de entrada equivocado (from-trunk, vacío) deja la troncal
            // registrada pero las llamadas que entran no llegan a nadie.
            $esperado = $t->contextoEntrante();
            if ($ep && (string) ($ep->context ?? '') !== $esperado) {
                $actual = (string) ($ep->context ?? '') !== '' ? $ep->context : 'vacío';
                $this->hacer($aplicar, "Troncal «{$t->nombre}»: las llamadas que entran iban al contexto «{$actual}»; mandarlas a «{$esperado}»",
                    fn () => DB::connection('asterisk_rt')->table('ps_endpoints')->where('id', $id)->update(['context' => $esperado]));
            }
        }

        return $adoptadas;
    }

    /**
     * 11-dic (auditoría de llamadas): una troncal se reconoce solo por la IP del proveedor. Con
     * «ip,username» entraba cualquiera que pusiera su nombre en el From (no pide contraseña de
     * entrada). Sin IPs que reconocer no se cambia: dejarían de entrar las llamadas del proveedor.
     *
     * Revisión 4 (14-dic): a una troncal sin IPs se le ponen las de su servidor (asegurarIdentify, como al
     * provisionarla). Antes solo se avisaba «vuelve a guardarla», y guardarla sin cambiar nada no la tocaba en
     * Asterisk: el aviso volvía en cada sincronización. La línea de Campañas ($troncal null) se guarda en su
     * pantalla: aquí no se toca.
     */
    private function soloPorIp(bool $aplicar, string $id, string $quien, object $ep, ?Troncal $troncal): void
    {
        if ((string) ($ep->identify_by ?? '') === AsteriskProvisioningService::IDENTIFICAR_POR) {
            return;
        }
        $ast = DB::connection('asterisk_rt');
        $ips = $ast->table('ps_endpoint_id_ips')->where('endpoint', $id)->pluck('match')
            ->filter(fn ($m) => trim((string) $m) !== '');
        if ($ips->isEmpty()) {
            if ($troncal === null) {
                return;
            }
            if (! filter_var($troncal->host, FILTER_VALIDATE_IP) && ! gethostbynamel((string) $troncal->host)) {
                $this->pendientes[] = "{$quien}: Asterisk no sabe de qué IP llegan sus llamadas y su servidor no se encontró; revisa el servidor de la troncal.";

                return;
            }
            $this->hacer($aplicar, "{$quien}: decirle a Asterisk la IP de su servidor y reconocer las llamadas que entran solo por ella",
                fn () => $this->prov->asegurarIdentify($troncal));

            return;
        }
        $this->hacer($aplicar, "{$quien}: reconocer las llamadas que entran solo por la IP del proveedor",
            fn () => $ast->table('ps_endpoints')->where('id', $id)->update(['identify_by' => AsteriskProvisioningService::IDENTIFICAR_POR]));
    }

    /** Si Asterisk no aceptó la recarga, que se vea en el resultado (antes se daba por hecha). */
    private function exigirCarga(Troncal $t, array $recarga): void
    {
        if ($recarga['estado'] === 'pendiente') {
            $this->pendientes[] = "Troncal «{$t->nombre}»: quedó escrita, pero Asterisk estaba ocupado con otra recarga. Se carga sola en cuanto termine (se reintenta cada minuto).";
        } elseif ($recarga['estado'] === 'error') {
            throw new \RuntimeException($recarga['mensaje']);
        }
    }

    private function mismoHost(string $endpoint, Troncal $t): bool
    {
        $match = (string) DB::connection('asterisk_rt')->table('ps_endpoint_id_ips')->where('endpoint', $endpoint)->value('match');
        $ips   = filter_var($t->host, FILTER_VALIDATE_IP) ? [$t->host] : (gethostbynamel((string) $t->host) ?: []);

        foreach ($ips as $ip) {
            if (str_contains($match, $ip)) {
                return true;
            }
        }

        return false;
    }

    // ── Lo que Asterisk tiene y MegaISP no ─────────────────────────────────────

    private function sobrantes(bool $aplicar, Collection $endpoints, array $adoptadas): void
    {
        $extensiones = Extension::get()->map->endpointId()->flip();
        $troncales   = Troncal::get()->map->endpointId()->flip();

        foreach ($endpoints->keys() as $id) {
            if (isset($extensiones[$id]) || isset($troncales[$id])) {
                continue;
            }
            // La troncal de Campañas/Blaster la da de alta su propio módulo (Config. VoIP). Solo se le
            // corrige cómo se reconoce lo que entra (11-dic): solo por IP, igual que las troncales.
            if ($id === config('voip.trunk_endpoint_id')) {
                $this->soloPorIp($aplicar, $id, 'Línea de Campañas', $endpoints[$id], null);
                continue;
            }
            if (preg_match('/^trunk_(\d+)$/', $id, $m)) {
                if (in_array($id, $adoptadas, true)) {
                    $this->hacer($aplicar, "Quitar de Asterisk la troncal vieja {$id} (la reemplaza la de MegaISP con sus mismas credenciales)", function () use ($m) {
                        $vieja = new Troncal(['nombre' => "trunk_{$m[1]}"]);
                        $vieja->id = (int) $m[1];
                        $this->prov->desprovisionar($vieja);
                    });
                } else {
                    $this->pendientes[] = "Asterisk tiene la troncal {$id} y MegaISP no. Revísala antes de quitarla.";
                }
                continue;
            }
            if (preg_match('/^web\d+$/', $id)) {
                $this->hacer($aplicar, "Quitar de Asterisk el teléfono web viejo {$id} (MegaISP ya no lo tiene; los teléfonos web tienen número propio en 2000–2999)", function () use ($id) {
                    $this->prov->desprovisionarExtension(new Extension(['numero' => $id]));
                });
                continue;
            }
            $this->pendientes[] = "Asterisk tiene la extensión {$id} y MegaISP no. No se borra por si algún teléfono la usa; dala de alta en Extensiones o pide que se quite.";
        }
    }

    // ── Colas y plan de marcado ────────────────────────────────────────────────

    private function colasYPlan(bool $aplicar): void
    {
        $ast = DB::connection('asterisk_rt');

        foreach (GrupoTimbrado::with('extensiones')->where('activo', true)->where('es_cola', true)->get() as $g) {
            $filas = $ast->table('queue_members')->where('queue_name', $g->nombreCola())->get(['interface', 'membername']);

            if (! AsteriskProvisioningService::colaAlDia($g, $filas)) {
                $this->hacer($aplicar, "Cola «{$g->nombre}»: poner en Asterisk los mismos miembros que en MegaISP",
                    fn () => $this->prov->provisionarCola($g->fresh('extensiones')));
            }
        }

        $this->hacer($aplicar, 'Volver a generar y cargar el plan de marcado (grupos, troncales y llamadas a la calle)',
            fn () => $this->dialplan->regenerar());
    }

    // ── Ayudantes ──────────────────────────────────────────────────────────────

    private function hacer(bool $aplicar, string $texto, callable $accion): void
    {
        if (! $aplicar) {
            $this->tareas[] = $texto;

            return;
        }
        try {
            $accion();
            $this->tareas[] = $texto;
        } catch (\Throwable $e) {
            $this->fallas[] = "{$texto} — falló: {$e->getMessage()}";
        }
    }

    private static function contrasena(?object $auth): ?string
    {
        $pw = $auth?->password;

        return $pw === null || $pw === '' ? null : (string) $pw;
    }

    private static function guardarSecreto(string $tabla, int $id, string $plano): void
    {
        // Directo a la tabla: sin pasar por observers ni re-provisionar en medio.
        DB::table($tabla)->where('id', $id)->update(['secret' => Crypt::encryptString($plano)]);
    }

    /**
     * Columnas en las que ps_endpoints no tiene lo que la extensión pide. Null y cadena
     * vacía cuentan igual (Asterisk guarda vacío lo que no se configuró).
     *
     * @return list<string>
     */
    public static function diferencias(array $esperado, array $actual): array
    {
        $dif = [];
        foreach ($esperado as $columna => $valor) {
            $a = $actual[$columna] ?? null;
            $a = $a === '' ? null : $a;
            $v = $valor === '' ? null : $valor;
            if ((string) $a !== (string) $v) {
                $dif[] = $columna;
            }
        }

        return $dif;
    }
}
