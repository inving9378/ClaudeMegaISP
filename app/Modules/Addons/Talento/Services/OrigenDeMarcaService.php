<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoAttendance;
use App\Modules\Addons\Talento\Models\TalentoWorkSite;
use App\Modules\Addons\Talento\Support\DispositivoDeMarca;
use App\Modules\Addons\Talento\Support\HechoEn;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Desde dónde y con qué aparato se marcó el inicio del día (24-dic-2026). No bloquea a nadie: deja el dato para que el
 * supervisor lo vea en Asistencia y señala lo que conviene revisar.
 *
 * El GPS dice dónde está el aparato; la red de internet confirma que es la de la oficina (en una PC el GPS suele ser
 * impreciso o no existir). Una ubicación escrita a mano no prueba nada: queda para revisión, salvo que la red sí sea
 * la de un sitio.
 */
class OrigenDeMarcaService
{
    /** Cuánto puede separarse la ubicación del sitio, además de su error, antes de contradecir a la red. */
    private const MARGEN_CONTRADICCION_M = 500;

    /** Columnas del aparato y la red de quien marca, listas para guardarse en talento_attendances (vacío si aún no existen). */
    public function de(Request $request): array
    {
        // Al actualizar el sistema, el código llega minutos antes que su migración: mientras, se marca como siempre.
        if (! Schema::hasColumn('talento_work_sites', 'networks')) {
            return [];
        }
        $ua = $request->userAgent();
        // Lo que se marcó sin señal se sube después, quizá desde otra red: esa red no dice dónde estaba.
        $ip = HechoEn::de($request) ? null : $request->ip();

        return DispositivoDeMarca::desde($ua) + [
            'check_in_ip'              => $ip,
            'check_in_user_agent'      => $ua ? mb_substr($ua, 0, 255) : null,
            'check_in_network_site_id' => $this->sitioDeLaRed($ip)?->id,
        ];
    }

    public function sitioDeLaRed(?string $ip): ?TalentoWorkSite
    {
        if (! $ip) {
            return null;
        }

        return TalentoWorkSite::active()->whereNotNull('networks')->orderBy('id')->get()
            ->first(fn ($s) => $s->networks && IpUtils::checkIp($ip, $s->networks));
    }

    /**
     * Junta lo que dijo el GPS con la red y con si la ubicación se escribió a mano.
     *
     * @param  array{site_id: ?int, within: bool, flagged: bool, reason: ?string}  $gps  lo que ya se decidió con la ubicación
     * @return array{site_id: ?int, within: bool, flagged: bool, reason: ?string}
     */
    public function revisar(array $gps, float $lat, float $lng, ?float $precision, bool $aMano, ?int $sitioRedId): array
    {
        $sitio = $sitioRedId ? TalentoWorkSite::find($sitioRedId) : null;

        if ($sitio) {
            if (! $aMano && ! $gps['within']) {
                $distancia = AttendanceService::haversineMeters($lat, $lng, (float) $sitio->latitude, (float) $sitio->longitude);
                if ($distancia - ($precision ?? 0) > $sitio->radius_m + self::MARGEN_CONTRADICCION_M) {
                    // Por ejemplo, una VPN o una red que comparten otras casas.
                    return ['flagged' => true, 'reason' => "Su internet es el de {$sitio->name}, pero la ubicación queda a " . self::distancia($distancia)] + $gps;
                }
            }

            return [
                'site_id' => $gps['within'] && ! $aMano ? $gps['site_id'] : $sitio->id,
                'within'  => $gps['within'] && ! $aMano,
                'flagged' => false,
                'reason'  => null,
            ];
        }

        if ($aMano) {
            $motivo = 'Ubicación escrita a mano, sin GPS';

            return ['flagged' => true, 'reason' => $gps['within'] ? $motivo : "{$motivo}. Fuera de los sitios de checada"] + $gps;
        }

        return $gps;
    }

    /** Todos los sitios (también los inactivos, por las marcas viejas), para describir varias marcas sin repetir la consulta. */
    public function sitios(): Collection
    {
        return TalentoWorkSite::get()->keyBy('id');
    }

    /**
     * Cómo se le muestra al supervisor.
     *
     * @param  Collection<int, TalentoWorkSite>  $sitios
     * @return array{estado: string, lugar: string, dispositivo: ?string, tipo: ?string, red: ?string}
     *         estado: dentro | orden | fuera | escrita | sin_dato
     */
    public function describir(TalentoAttendance $a, Collection $sitios): array
    {
        $porRed = $a->check_in_network_site_id && $a->check_in_site_id === $a->check_in_network_site_id;
        $aMano  = ($a->check_in_location_source ?? 'gps') !== 'gps';
        $nombre = $sitios->get($a->check_in_site_id)?->name;
        $cerca  = $this->masCercano($a, $sitios);

        [$estado, $lugar] = match (true) {
            $aMano && ! $porRed                => ['escrita', $nombre ? "Escribió que está en {$nombre}" : ($cerca ? "Escribió un lugar {$cerca}" : 'Escribió su ubicación')],
            $nombre !== null                   => ['dentro', $nombre],
            (bool) $a->check_in_within_geofence => ['orden', 'En el lugar de la orden'],
            $a->check_in_lat === null          => ['sin_dato', 'Sin ubicación'],
            default                            => ['fuera', $cerca ? ucfirst($cerca) : 'Fuera de los sitios de checada'],
        };

        return [
            'estado'      => $estado,
            'lugar'       => $lugar,
            'dispositivo' => implode(' · ', array_filter([
                DispositivoDeMarca::TIPOS[$a->check_in_device] ?? null, $a->check_in_os, $a->check_in_via,
            ])) ?: null,
            'tipo'        => $a->check_in_device,
            'red'         => match (true) {
                (bool) $a->check_in_network_site_id => 'La de ' . ($sitios->get($a->check_in_network_site_id)?->name ?? 'un sitio que ya no existe'),
                (bool) $a->check_in_ip              => 'Otra red',
                default                             => null,
            },
        ];
    }

    /** «a 4.2 km de Oficina»: el sitio activo más cercano a la ubicación de la marca. */
    private function masCercano(TalentoAttendance $a, Collection $sitios): ?string
    {
        if ($a->check_in_lat === null || $a->check_in_lng === null) {
            return null;
        }
        $sitio = null;
        $menor = INF;
        foreach ($sitios->where('active', true) as $s) {
            $d = AttendanceService::haversineMeters((float) $a->check_in_lat, (float) $a->check_in_lng, (float) $s->latitude, (float) $s->longitude);
            if ($d < $menor) {
                [$sitio, $menor] = [$s, $d];
            }
        }

        return $sitio ? 'a ' . self::distancia($menor) . " de {$sitio->name}" : null;
    }

    private static function distancia(float $metros): string
    {
        return $metros < 1000 ? round($metros) . ' m' : number_format($metros / 1000, $metros < 100000 ? 1 : 0) . ' km';
    }

    /**
     * La red de quien está pidiendo, para registrarla como la de un sitio sin tener que escribirla.
     *
     * @return array{ip: ?string, sugerida: ?string, privada: bool, aviso: ?string}
     */
    public function redDe(Request $request): array
    {
        $ip = $request->ip();
        if (! $ip || IpUtils::checkIp($ip, ['127.0.0.0/8', '::1'])) {
            return ['ip' => $ip, 'sugerida' => null, 'privada' => true,
                'aviso' => 'El servidor no alcanza a ver tu red, así que no se puede registrar desde aquí.'];
        }
        $privada = IpUtils::isPrivateIp($ip);
        $v6      = str_contains($ip, ':');
        // Red interna: todo el tramo del equipo. Internet: la dirección exacta (en IPv6, el tramo de la casa u oficina).
        $sugerida = match (true) {
            $v6      => self::tramo($ip, 64),
            $privada => self::tramo($ip, 24),
            default  => $ip,
        };

        return ['ip' => $ip, 'sugerida' => $sugerida, 'privada' => $privada, 'aviso' => null];
    }

    private static function tramo(string $ip, int $bits): string
    {
        $bytes = inet_pton($ip);
        $total = strlen($bytes) * 8;
        for ($i = 0; $i < strlen($bytes); $i++) {
            $quedan = max(0, min(8, $bits - $i * 8));
            $bytes[$i] = chr(ord($bytes[$i]) & (0xFF << (8 - $quedan) & 0xFF));
        }

        return inet_ntop($bytes) . '/' . min($bits, $total);
    }

    /** ¿Es una IP o un tramo razonable? Uno muy grande haría que cualquier casa contara como la oficina. */
    public static function redValida(mixed $red): bool
    {
        if (! is_string($red) || ! preg_match('#^([0-9a-fA-F:.]+)(?:/(\d{1,3}))?$#', $red, $m)) {
            return false;
        }
        $v4 = filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        $v6 = filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (! $v4 && ! $v6) {
            return false;
        }

        return ! isset($m[2]) || ($v4 ? $m[2] >= 20 && $m[2] <= 32 : $m[2] >= 48 && $m[2] <= 128);
    }
}
