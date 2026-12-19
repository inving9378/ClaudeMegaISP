<?php

/**
 * Agente de Seguridad de MegaISP — corre como root (servicio systemd «megaisp-seguridad»).
 *
 * Es lo único del panel de Seguridad que tiene root, así que hace lo mínimo y no carga Laravel
 * ni nada del código de MegaISP. «Instalar dependencias» lo COPIA a una carpeta de root
 * (/usr/local/lib/megaisp-seguridad); si corriera desde el código de MegaISP, quien pudiera
 * escribir ese código sería root. Por lo mismo, una versión nueva del agente solo llega al
 * volver a correr «Instalar dependencias».
 *
 * Cada pocos segundos:
 *   - lee lo que MegaISP quiere bloquear (pedido/deseado.json, lo escribe el usuario web) y lo
 *     aplica en una tabla propia de nftables, «inet megaisp_seguridad». Nunca bloquea la propia
 *     máquina, sus redes, ni las IPs confiables, aunque se lo pidan;
 *   - cuenta el tráfico que llega a cada puerto expuesto, por IP (paquetes y bytes);
 *   - lee lo que el usuario web no puede leer: intentos de SSH (journal) y los bloqueos de
 *     fail2ban;
 *   - deja todo en estado/*.json para que MegaISP lo lea.
 *
 * Los bloqueos sobreviven a reinicios: al arrancar vuelve a crear la tabla con lo que diga
 * deseado.json, que se queda en disco. Detener el servicio no quita los bloqueos ya puestos.
 *
 * Uso: php agente.php [--config=/etc/megaisp-seguridad/agente.json] [--una-vez]
 */

declare(strict_types=1);

final class AgenteSeguridad
{
    public const VERSION = '1.0.0';

    public const TABLA = 'megaisp_seguridad';

    private const MAX_DESEADO = 16 * 1024 * 1024;

    private const MAX_BLOQUEOS = 200000;

    /** Rangos más grandes que esto no se aceptan (un error de dedo bloquearía medio internet). */
    public const MIN_PREFIJO_V4 = 16;

    public const MIN_PREFIJO_V6 = 48;

    private const MAX_TEMPORAL = 366 * 86400;

    private const ELEMENTOS_POR_LINEA = 500;

    /** Redes que nunca se bloquean, pase lo que pase. */
    private const SIEMPRE_PROTEGIDAS = [
        '0.0.0.0/8', '127.0.0.0/8', '169.254.0.0/16', '224.0.0.0/4', '255.255.255.255/32',
        '::/128', '::1/128', 'fe80::/10', 'ff00::/8',
    ];

    private const MAX_SSH_SPOOL = 5 * 1024 * 1024;

    private const MAX_SSH_POR_VUELTA = 8 * 1024 * 1024;

    private array $cfg;

    /** Último deseado.json válido (si el nuevo viene mal se sigue con este). */
    private array $deseado = ['generado' => null, 'bloqueos' => [], 'confiables' => [], 'f2b_desbloquear' => []];

    private ?string $deseadoHash = null;

    private ?string $deseadoError = null;

    private ?int $deseadoLeidoEn = null;

    private ?string $aplicadoHash = null;

    private ?int $aplicadoEn = null;

    private ?int $tablaCreadaEn = null;

    private ?string $nftError = null;

    private array $aplicado = ['permanentes' => 0, 'temporales' => 0, 'rechazadas' => []];

    private array $bloqueadosContador = ['permanente' => ['paquetes' => 0, 'bytes' => 0], 'temporal' => ['paquetes' => 0, 'bytes' => 0]];

    private array $redLocal = [];

    private array $puertos = [];

    private ?string $puertosError = null;

    private array $fail2ban = ['instalado' => false, 'activo' => false, 'jaulas' => [], 'error' => null];

    private array $f2bHechos = [];

    private array $ssh = ['fuente' => null, 'error' => null, 'leidas' => 0];

    private int $inicio;

    private array $ultima = ['puertos' => 0, 'trafico' => 0, 'fail2ban' => 0, 'ssh' => 0, 'red' => 0, 'forzar' => 0];

    public function __construct(array $cfg)
    {
        $this->cfg = $cfg + [
            'dir'             => '/var/lib/megaisp-seguridad',
            'usuario_web'     => 'www-data',
            'nft'             => self::buscar('nft'),
            'ss'              => self::buscar('ss'),
            'ip'              => self::buscar('ip'),
            'journalctl'      => self::buscar('journalctl'),
            'fail2ban_client' => self::buscar('fail2ban-client'),
            'auth_log'        => '/var/log/auth.log',
            'intervalo'       => 5,
            'cada_puertos'    => 15,
            'cada_trafico'    => 60,
            'cada_fail2ban'   => 30,
            'cada_ssh'        => 15,
            'cada_red'        => 60,
            'reaplicar_cada'  => 600,
            'trafico_timeout' => 10800,
            'trafico_tamano'  => 131072,
        ];
        $this->inicio = time();
    }

    public static function buscar(string $bin): ?string
    {
        foreach (['/usr/sbin', '/usr/bin', '/sbin', '/bin', '/usr/local/sbin', '/usr/local/bin'] as $d) {
            if (is_file("$d/$bin") && is_executable("$d/$bin")) {
                return "$d/$bin";
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ ciclo

    public function correr(bool $unaVez = false): void
    {
        umask(0022);
        $this->prepararCarpetas();
        $this->cargarInterno();
        $parar = false;
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function () use (&$parar) { $parar = true; });
            pcntl_signal(SIGINT, function () use (&$parar) { $parar = true; });
        }
        do {
            $t0 = microtime(true);
            $this->vuelta();
            if ($unaVez) {
                break;
            }
            $espera = max(1.0, (float) $this->cfg['intervalo'] - (microtime(true) - $t0));
            for ($i = 0; $i < (int) ($espera * 10) && ! $parar; $i++) {
                usleep(100000);
            }
        } while (! $parar);
    }

    public function vuelta(): void
    {
        $ahora = time();
        if ($this->toca('red', $ahora)) {
            $this->leerRedLocal();
        }
        if ($this->toca('puertos', $ahora)) {
            $this->leerPuertos();
        }
        $this->cargarDeseado();
        $this->aplicar($ahora);
        if ($this->toca('fail2ban', $ahora)) {
            $this->leerFail2ban();
        }
        if ($this->toca('ssh', $ahora)) {
            $this->leerSsh();
        }
        if ($this->toca('trafico', $ahora)) {
            $this->exportarTrafico();
        }
        $this->escribirEstado();
    }

    private function toca(string $que, int $ahora): bool
    {
        $cada = (int) ($this->cfg['cada_' . $que] ?? 0);
        if ($ahora - $this->ultima[$que] >= $cada) {
            $this->ultima[$que] = $ahora;

            return true;
        }

        return false;
    }

    private function dir(string $sub = ''): string
    {
        return rtrim((string) $this->cfg['dir'], '/') . ($sub !== '' ? '/' . $sub : '');
    }

    private function prepararCarpetas(): void
    {
        foreach (['estado' => 0755, 'interno' => 0700] as $sub => $modo) {
            $d = $this->dir($sub);
            if (! is_dir($d)) {
                @mkdir($d, $modo, true);
            }
            @chmod($d, $modo);
        }
    }

    // ------------------------------------------------------------------ deseado.json

    /**
     * Lee pedido/deseado.json sin seguir enlaces: la carpeta la puede escribir el usuario web, y
     * un enlace a /etc/shadow no debe acabar leído (ni mucho menos devuelto) por root.
     */
    public function cargarDeseado(): void
    {
        $ruta = $this->dir('pedido/deseado.json');
        clearstatcache(true, $ruta);
        $st = @lstat($ruta);
        if ($st === false) {
            $this->usarDeseado(['generado' => null, 'bloqueos' => [], 'confiables' => [], 'f2b_desbloquear' => []], 'vacio');
            $this->deseadoError = null;

            return;
        }
        if (($st['mode'] & 0170000) !== 0100000) {
            $this->deseadoError = 'deseado.json no es un archivo normal (¿un enlace?); se ignora';

            return;
        }
        if ($st['size'] > self::MAX_DESEADO) {
            $this->deseadoError = 'deseado.json es demasiado grande; se ignora';

            return;
        }
        $web = function_exists('posix_getpwnam') ? posix_getpwnam((string) $this->cfg['usuario_web']) : false;
        $permitidos = [0, getmyuid()];
        if ($web) {
            $permitidos[] = (int) $web['uid'];
        }
        if (! in_array((int) $st['uid'], $permitidos, true)) {
            $this->deseadoError = 'deseado.json no es del usuario web ni de root; se ignora';

            return;
        }
        // Si entre el lstat y el fopen lo cambian por un FIFO, fopen se quedaría esperando para
        // siempre: una alarma de 2 s lo interrumpe.
        $alarma = function_exists('pcntl_alarm') && function_exists('pcntl_async_signals');
        if ($alarma) {
            pcntl_async_signals(true);
            pcntl_signal(SIGALRM, function () {}, false);
            pcntl_alarm(2);
        }
        $fh = @fopen($ruta, 'rb');
        if ($alarma) {
            pcntl_alarm(0);
        }
        if (! $fh) {
            $this->deseadoError = 'no se pudo abrir deseado.json';

            return;
        }
        $fst = fstat($fh);
        if (! $fst || $fst['ino'] !== $st['ino'] || $fst['dev'] !== $st['dev'] || ($fst['mode'] & 0170000) !== 0100000) {
            fclose($fh);
            $this->deseadoError = 'deseado.json cambió mientras se abría; se reintenta';

            return;
        }
        $raw = (string) stream_get_contents($fh, self::MAX_DESEADO + 1);
        fclose($fh);
        $hash = sha1($raw);
        if ($hash === $this->deseadoHash) {
            return;
        }
        $datos = json_decode($raw, true);
        $limpio = is_array($datos) ? self::validarDeseado($datos) : null;
        if ($limpio === null) {
            $this->deseadoError = 'deseado.json no tiene el formato esperado; se sigue con el anterior';

            return;
        }
        $this->deseadoError = null;
        $this->usarDeseado($limpio, $hash);
    }

    private function usarDeseado(array $d, string $hash): void
    {
        if ($hash !== $this->deseadoHash) {
            $this->deseado = $d;
            $this->deseadoHash = $hash;
            $this->deseadoLeidoEn = time();
        }
    }

    /** @return array|null el pedido solo con lo que tiene la forma correcta (null: no se entiende) */
    public static function validarDeseado(array $d): ?array
    {
        if (! isset($d['bloqueos']) || ! is_array($d['bloqueos'])) {
            return null;
        }
        $bloqueos = [];
        foreach ($d['bloqueos'] as $b) {
            if (! is_array($b) || ! isset($b['ip']) || ! is_string($b['ip']) || strlen($b['ip']) > 64) {
                continue;
            }
            $hasta = $b['hasta'] ?? null;
            if ($hasta !== null && ! is_int($hasta)) {
                continue;
            }
            $bloqueos[] = ['ip' => $b['ip'], 'hasta' => $hasta];
            if (count($bloqueos) >= self::MAX_BLOQUEOS) {
                break;
            }
        }
        $confiables = [];
        foreach ((array) ($d['confiables'] ?? []) as $c) {
            if (is_string($c) && strlen($c) <= 64) {
                $confiables[] = $c;
            }
        }
        $f2b = [];
        foreach ((array) ($d['f2b_desbloquear'] ?? []) as $q) {
            if (is_array($q) && isset($q['id'], $q['ip']) && is_int($q['id']) && is_string($q['ip'])) {
                $f2b[] = ['id' => $q['id'], 'ip' => $q['ip']];
            }
        }
        $generado = $d['generado'] ?? null;

        return [
            'generado'        => is_string($generado) || is_int($generado) ? $generado : null,
            'bloqueos'        => $bloqueos,
            'confiables'      => array_slice($confiables, 0, 10000),
            'f2b_desbloquear' => array_slice($f2b, 0, 1000),
        ];
    }

    // ------------------------------------------------------------------ redes

    /**
     * «1.2.3.4», «1.2.3.0/24», «2001:db8::1», «2001:db8::/48» → red normalizada.
     *
     * @return array{fam: int, bin: string, len: int, texto: string}|null
     */
    public static function red(string $s): ?array
    {
        $s = trim($s);
        if ($s === '' || ! preg_match('#^[0-9a-fA-F:.]+(/\d{1,3})?$#', $s)) {
            return null;
        }
        $len = null;
        if (str_contains($s, '/')) {
            [$s, $l] = explode('/', $s, 2);
            $len = (int) $l;
        }
        $bin = @inet_pton($s);
        if ($bin === false) {
            return null;
        }
        // ::ffff:1.2.3.4 es una IPv4.
        if (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $bin = substr($bin, 12);
            if ($len !== null) {
                $len -= 96;
                if ($len < 0) {
                    return null;
                }
            }
        }
        $max = strlen($bin) * 8;
        $len ??= $max;
        if ($len < 0 || $len > $max) {
            return null;
        }
        $bin = self::mascara($bin, $len);
        $ip = inet_ntop($bin);

        return ['fam' => $max === 32 ? 4 : 6, 'bin' => $bin, 'len' => $len, 'texto' => $len === $max ? $ip : "$ip/$len"];
    }

    private static function mascara(string $bin, int $len): string
    {
        $out = '';
        for ($i = 0; $i < strlen($bin); $i++) {
            $bits = max(0, min(8, $len - $i * 8));
            $out .= chr(ord($bin[$i]) & (0xFF << (8 - $bits)) & 0xFF);
        }

        return $out;
    }

    /** ¿`$red` contiene a `$otra` (o son la misma)? */
    public static function contiene(array $red, array $otra): bool
    {
        return $red['fam'] === $otra['fam'] && $red['len'] <= $otra['len']
            && self::mascara($otra['bin'], $red['len']) === $red['bin'];
    }

    public static function traslapan(array $a, array $b): bool
    {
        return self::contiene($a, $b) || self::contiene($b, $a);
    }

    private function leerRedLocal(): void
    {
        $redes = [];
        if ($this->cfg['ip']) {
            $r = self::ejecutar([$this->cfg['ip'], '-j', 'addr', 'show'], null, 10);
            $datos = $r['rc'] === 0 ? json_decode($r['out'], true) : null;
            foreach ((array) $datos as $iface) {
                foreach ((array) ($iface['addr_info'] ?? []) as $a) {
                    $local = (string) ($a['local'] ?? '');
                    $len = (int) ($a['prefixlen'] ?? 0);
                    $propia = self::red($local);
                    if (! $propia) {
                        continue;
                    }
                    $redes[] = ['red' => $propia['texto'], 'interfaz' => (string) ($iface['ifname'] ?? ''), 'tipo' => 'propia'];
                    // La red a la que está conectada (la LAN), si no es enorme.
                    $min = $propia['fam'] === 4 ? self::MIN_PREFIJO_V4 : self::MIN_PREFIJO_V6;
                    if ($len >= $min && $len < ($propia['fam'] === 4 ? 32 : 128)) {
                        $conectada = self::red("$local/$len");
                        if ($conectada) {
                            $redes[] = ['red' => $conectada['texto'], 'interfaz' => (string) ($iface['ifname'] ?? ''), 'tipo' => 'conectada'];
                        }
                    }
                }
            }
        }
        $this->redLocal = $redes;
    }

    /** @return list<array{red: array, nombre: string}> lo que nunca se bloquea */
    private function protegidas(): array
    {
        $out = [];
        foreach (self::SIEMPRE_PROTEGIDAS as $r) {
            $out[] = ['red' => self::red($r), 'nombre' => "reservada $r"];
        }
        foreach ($this->redLocal as $r) {
            $red = self::red($r['red']);
            if ($red) {
                $out[] = ['red' => $red, 'nombre' => ($r['tipo'] === 'propia' ? 'IP del servidor ' : 'red del servidor ') . $r['red']];
            }
        }
        foreach ($this->deseado['confiables'] as $c) {
            $red = self::red($c);
            if ($red) {
                $out[] = ['red' => $red, 'nombre' => "confiable {$red['texto']}"];
            }
        }

        return $out;
    }

    /**
     * Lo que se va a poner en nftables, ya revisado.
     *
     * @return array{permanente4: list<string>, permanente6: list<string>, temporal4: array<string,int>, temporal6: array<string,int>, rechazadas: list<array{ip: string, motivo: string}>}
     */
    public function planear(int $ahora): array
    {
        $protegidas = $this->protegidas();
        $perm = [];
        $temp = [];
        $rechazadas = [];
        foreach ($this->deseado['bloqueos'] as $b) {
            $red = self::red($b['ip']);
            if (! $red) {
                $rechazadas[] = ['ip' => $b['ip'], 'motivo' => 'no es una IP o red válida'];
                continue;
            }
            $min = $red['fam'] === 4 ? self::MIN_PREFIJO_V4 : self::MIN_PREFIJO_V6;
            if ($red['len'] < $min) {
                $rechazadas[] = ['ip' => $red['texto'], 'motivo' => "red demasiado grande (mínimo /$min)"];
                continue;
            }
            foreach ($protegidas as $p) {
                if ($p['red'] && self::traslapan($p['red'], $red)) {
                    $rechazadas[] = ['ip' => $red['texto'], 'motivo' => 'protegida: ' . $p['nombre']];
                    continue 2;
                }
            }
            if ($b['hasta'] === null) {
                $perm[$red['texto']] = $red;
                continue;
            }
            $quedan = min(self::MAX_TEMPORAL, $b['hasta'] - $ahora);
            if ($quedan <= 0) {
                continue;
            }
            if (! isset($temp[$red['texto']]) || $temp[$red['texto']]['quedan'] < $quedan) {
                $temp[$red['texto']] = $red + ['quedan' => $quedan];
            }
        }

        // Temporales: fuera las que ya cubre una permanente; las que se traslapan se juntan en la
        // más amplia con el tiempo mayor (nftables no acepta rangos encimados con tiempo).
        uasort($temp, fn ($a, $b) => $a['len'] <=> $b['len']);
        $aceptadas = [];
        foreach ($temp as $t) {
            foreach ($perm as $p) {
                if (self::contiene($p, $t)) {
                    continue 2;
                }
            }
            foreach ($aceptadas as $k => $a) {
                if (self::contiene($a, $t)) {
                    $aceptadas[$k]['quedan'] = max($a['quedan'], $t['quedan']);
                    continue 2;
                }
            }
            $aceptadas[$t['texto']] = $t;
        }

        $plan = ['permanente4' => [], 'permanente6' => [], 'temporal4' => [], 'temporal6' => [], 'rechazadas' => $rechazadas];
        foreach ($perm as $p) {
            $plan['permanente' . $p['fam']][] = $p['texto'];
        }
        foreach ($aceptadas as $t) {
            $plan['temporal' . $t['fam']][$t['texto']] = $t['quedan'];
        }
        sort($plan['permanente4']);
        sort($plan['permanente6']);
        ksort($plan['temporal4']);
        ksort($plan['temporal6']);

        return $plan;
    }

    // ------------------------------------------------------------------ nftables

    public static function definicionTabla(int $timeoutTrafico = 10800, int $tamano = 131072): string
    {
        $t = self::TABLA;

        return <<<NFT
            table inet $t
            delete table inet $t
            table inet $t {
            	set permanente4 {
            		type ipv4_addr
            		flags interval
            		auto-merge
            	}
            	set permanente6 {
            		type ipv6_addr
            		flags interval
            		auto-merge
            	}
            	set temporal4 {
            		type ipv4_addr
            		flags interval, timeout
            	}
            	set temporal6 {
            		type ipv6_addr
            		flags interval, timeout
            	}
            	set puertos_tcp {
            		type inet_service
            	}
            	set puertos_udp {
            		type inet_service
            	}
            	set trafico4 {
            		type ipv4_addr . inet_proto . inet_service
            		flags dynamic, timeout
            		timeout {$timeoutTrafico}s
            		size $tamano
            	}
            	set trafico6 {
            		type ipv6_addr . inet_proto . inet_service
            		flags dynamic, timeout
            		timeout {$timeoutTrafico}s
            		size $tamano
            	}
            	chain contar {
            		meta nfproto ipv4 update @trafico4 { ip saddr . meta l4proto . th dport counter }
            		meta nfproto ipv6 update @trafico6 { ip6 saddr . meta l4proto . th dport counter }
            	}
            	chain entrada {
            		type filter hook input priority filter - 10; policy accept;
            		iif "lo" return
            		meta l4proto tcp tcp dport @puertos_tcp jump contar
            		meta l4proto udp udp dport @puertos_udp jump contar
            		ip saddr @permanente4 counter drop comment "permanente"
            		ip6 saddr @permanente6 counter drop comment "permanente"
            		ip saddr @temporal4 counter drop comment "temporal"
            		ip6 saddr @temporal6 counter drop comment "temporal"
            	}
            }

            NFT;
    }

    /** Vacía y vuelve a llenar los conjuntos de bloqueos y puertos (una sola transacción). */
    public static function guionConjuntos(array $plan, array $puertos): string
    {
        $t = self::TABLA;
        $out = '';
        $sets = [
            'permanente4' => $plan['permanente4'],
            'permanente6' => $plan['permanente6'],
            'temporal4'   => array_map(fn ($ip, $s) => "$ip timeout {$s}s", array_keys($plan['temporal4']), $plan['temporal4']),
            'temporal6'   => array_map(fn ($ip, $s) => "$ip timeout {$s}s", array_keys($plan['temporal6']), $plan['temporal6']),
            'puertos_tcp' => array_values(array_unique(array_map('intval', array_column(array_filter($puertos, fn ($p) => $p['proto'] === 'tcp'), 'puerto')))),
            'puertos_udp' => array_values(array_unique(array_map('intval', array_column(array_filter($puertos, fn ($p) => $p['proto'] === 'udp'), 'puerto')))),
        ];
        foreach ($sets as $set => $elementos) {
            $out .= "flush set inet $t $set\n";
            foreach (array_chunk($elementos, self::ELEMENTOS_POR_LINEA) as $trozo) {
                $out .= "add element inet $t $set { " . implode(', ', $trozo) . " }\n";
            }
        }

        return $out;
    }

    private function aplicar(int $ahora): void
    {
        if (! $this->cfg['nft']) {
            $this->nftError = 'nftables (nft) no está instalado';

            return;
        }
        $cadena = self::ejecutar([$this->cfg['nft'], '-j', 'list', 'chain', 'inet', self::TABLA, 'entrada'], null, 15);
        $existe = $cadena['rc'] === 0;
        if ($existe) {
            $this->leerContadores($cadena['out']);
        }

        $plan = $this->planear($ahora);
        $hash = sha1(json_encode([$plan['permanente4'], $plan['permanente6'], array_keys($plan['temporal4']), array_keys($plan['temporal6']), $this->deseadoHash, $this->puertos]));
        $forzar = $ahora - $this->ultima['forzar'] >= (int) $this->cfg['reaplicar_cada'];
        if ($existe && $this->tablaCreadaEn !== null && $hash === $this->aplicadoHash && ! $forzar) {
            return;
        }

        $guion = '';
        $crear = ! $existe || $this->tablaCreadaEn === null;
        if ($crear) {
            $guion .= self::definicionTabla((int) $this->cfg['trafico_timeout'], (int) $this->cfg['trafico_tamano']);
        }
        $guion .= self::guionConjuntos($plan, $this->puertos);
        $r = self::ejecutar([$this->cfg['nft'], '-f', '-'], $guion, 60);
        if ($r['rc'] !== 0) {
            $this->nftError = 'nft rechazó los cambios: ' . mb_substr(trim($r['err'] ?: $r['out']), 0, 500);
            self::log($this->nftError);

            return;
        }
        if ($crear) {
            $this->tablaCreadaEn = $ahora;
            self::log('tabla inet ' . self::TABLA . ' creada');
        }
        $this->nftError = null;
        $this->aplicadoHash = $hash;
        $this->aplicadoEn = $ahora;
        $this->ultima['forzar'] = $ahora;
        $antes = $this->aplicado;
        $this->aplicado = [
            'permanentes' => count($plan['permanente4']) + count($plan['permanente6']),
            'temporales'  => count($plan['temporal4']) + count($plan['temporal6']),
            'rechazadas'  => array_slice($plan['rechazadas'], 0, 500),
        ];
        if ($antes['permanentes'] !== $this->aplicado['permanentes'] || $antes['temporales'] !== $this->aplicado['temporales']) {
            self::log("bloqueos aplicados: {$this->aplicado['permanentes']} permanentes, {$this->aplicado['temporales']} temporales");
        }
    }

    private function leerContadores(string $json): void
    {
        $d = json_decode($json, true);
        $c = ['permanente' => ['paquetes' => 0, 'bytes' => 0], 'temporal' => ['paquetes' => 0, 'bytes' => 0]];
        foreach ((array) ($d['nftables'] ?? []) as $item) {
            $regla = $item['rule'] ?? null;
            if (! is_array($regla) || ! isset($regla['comment'], $c[$regla['comment']])) {
                continue;
            }
            foreach ((array) ($regla['expr'] ?? []) as $e) {
                if (isset($e['counter'])) {
                    $c[$regla['comment']]['paquetes'] += (int) ($e['counter']['packets'] ?? 0);
                    $c[$regla['comment']]['bytes'] += (int) ($e['counter']['bytes'] ?? 0);
                }
            }
        }
        $this->bloqueadosContador = $c;
    }

    private function exportarTrafico(): void
    {
        if (! $this->cfg['nft'] || $this->tablaCreadaEn === null) {
            return;
        }
        $elementos = [];
        foreach (['trafico4', 'trafico6'] as $set) {
            $r = self::ejecutar([$this->cfg['nft'], '-j', 'list', 'set', 'inet', self::TABLA, $set], null, 30);
            if ($r['rc'] !== 0) {
                continue;
            }
            $elementos = array_merge($elementos, self::elementosTrafico($r['out']));
        }
        $this->escribir('estado/trafico.json', json_encode([
            't'            => time(),
            'tabla_creada' => $this->tablaCreadaEn,
            'elementos'    => $elementos,
        ]));
    }

    /** @return list<array{0: string, 1: string, 2: int, 3: int, 4: int}> [ip, proto, puerto, paquetes, bytes] */
    public static function elementosTrafico(string $json): array
    {
        $d = json_decode($json, true);
        $out = [];
        foreach ((array) ($d['nftables'] ?? []) as $item) {
            foreach ((array) ($item['set']['elem'] ?? []) as $e) {
                $e = $e['elem'] ?? $e;
                $val = $e['val']['concat'] ?? null;
                if (! is_array($val) || count($val) !== 3) {
                    continue;
                }
                $out[] = [(string) $val[0], (string) $val[1], (int) $val[2], (int) ($e['counter']['packets'] ?? 0), (int) ($e['counter']['bytes'] ?? 0)];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ puertos expuestos

    private function leerPuertos(): void
    {
        if (! $this->cfg['ss']) {
            $this->puertosError = 'ss no está instalado';

            return;
        }
        $r = self::ejecutar([$this->cfg['ss'], '-H', '-tulnp'], null, 15);
        if ($r['rc'] !== 0) {
            $this->puertosError = 'ss falló: ' . mb_substr(trim($r['err']), 0, 200);

            return;
        }
        $this->puertosError = null;
        $this->puertos = self::puertosDeSs($r['out']);
    }

    /** Puertos que escuchan en algo que no es la propia máquina (127.x, ::1). */
    public static function puertosDeSs(string $salida): array
    {
        $out = [];
        foreach (preg_split('/\R/', $salida) as $linea) {
            $c = preg_split('/\s+/', trim($linea));
            if (count($c) < 5) {
                continue;
            }
            $proto = strtolower($c[0]);
            if (! in_array($proto, ['tcp', 'udp'], true)) {
                continue;
            }
            $estado = strtoupper($c[1]);
            if (($proto === 'tcp' && $estado !== 'LISTEN') || ($proto === 'udp' && ! in_array($estado, ['UNCONN', 'ESTAB'], true))) {
                continue;
            }
            $local = $c[4];
            $p = strrpos($local, ':');
            if ($p === false) {
                continue;
            }
            $dir = substr($local, 0, $p);
            $puerto = substr($local, $p + 1);
            if (! ctype_digit($puerto)) {
                continue;
            }
            $dir = trim(preg_replace('/%.*$/', '', $dir), '[]');
            if (self::esLocal($dir)) {
                continue;
            }
            $proceso = preg_match('/users:\(\("([^"]+)"/', $linea, $m) ? $m[1] : null;
            $clave = "$proto/$puerto";
            if (! isset($out[$clave])) {
                $out[$clave] = ['proto' => $proto, 'puerto' => (int) $puerto, 'direcciones' => [], 'proceso' => $proceso];
            }
            $out[$clave]['direcciones'][] = $dir === '' ? '*' : $dir;
            $out[$clave]['direcciones'] = array_values(array_unique($out[$clave]['direcciones']));
            $out[$clave]['proceso'] ??= $proceso;
        }
        ksort($out, SORT_NATURAL);

        return array_values($out);
    }

    private static function esLocal(string $dir): bool
    {
        if ($dir === '::1' || str_starts_with($dir, '127.') || $dir === 'localhost') {
            return true;
        }
        $red = self::red($dir);

        return $red !== null && $red['fam'] === 4 && str_starts_with($red['texto'], '127.');
    }

    // ------------------------------------------------------------------ fail2ban

    private function leerFail2ban(): void
    {
        $cli = $this->cfg['fail2ban_client'];
        if (! $cli) {
            $this->fail2ban = ['instalado' => false, 'activo' => false, 'jaulas' => [], 'error' => null];

            return;
        }
        $st = self::ejecutar([$cli, 'status'], null, 15);
        if ($st['rc'] !== 0) {
            $this->fail2ban = ['instalado' => true, 'activo' => false, 'jaulas' => [], 'error' => mb_substr(trim($st['err'] ?: $st['out']), 0, 300)];

            return;
        }
        $this->desbloquearFail2ban($cli);
        $jaulas = [];
        foreach (self::jaulasDeStatus($st['out']) as $j) {
            $this->confiablesEnJaula($cli, $j);
            $info = self::ejecutar([$cli, 'status', $j], null, 15);
            $bans = self::ejecutar([$cli, 'get', $j, 'banip', '--with-time'], null, 15);
            $jaulas[] = self::estadoJaula($j, $info['out'], $bans['rc'] === 0 ? $bans['out'] : '');
        }
        $this->fail2ban = ['instalado' => true, 'activo' => true, 'jaulas' => $jaulas, 'error' => null];
    }

    public static function jaulasDeStatus(string $salida): array
    {
        if (! preg_match('/Jail list:\s*(.*)$/mi', $salida, $m)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $m[1])), fn ($j) => preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $j)));
    }

    public static function estadoJaula(string $nombre, string $status, string $banip): array
    {
        $num = fn (string $et) => preg_match('/' . preg_quote($et, '/') . ':\s*(\d+)/i', $status, $m) ? (int) $m[1] : 0;
        $bloqueadas = [];
        foreach (preg_split('/\R/', $banip) as $l) {
            // «1.2.3.4 	2026-12-08 14:00:00 + 86400 = 2026-12-09 14:00:00»
            if (preg_match('/^\s*([0-9a-fA-F:.]+)\s+(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\s*\+\s*(-?\d+)\s*=\s*(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)?/', $l, $m)) {
                $desde = strtotime($m[2]) ?: null;
                $bloqueadas[] = ['ip' => $m[1], 'desde' => $desde, 'hasta' => (int) $m[3] < 0 ? null : ($desde !== null ? $desde + (int) $m[3] : null)];
            } elseif (preg_match('/^\s*([0-9a-fA-F:.]+)\s*$/', $l, $m) && self::red($m[1])) {
                $bloqueadas[] = ['ip' => $m[1], 'desde' => null, 'hasta' => null];
            }
        }

        return [
            'nombre'          => $nombre,
            'fallando_ahora'  => $num('Currently failed'),
            'fallos_total'    => $num('Total failed'),
            'bloqueadas_ahora'=> $num('Currently banned'),
            'bloqueos_total'  => $num('Total banned'),
            'bloqueadas'      => array_slice($bloqueadas, 0, 20000),
        ];
    }

    /**
     * Las IPs confiables del panel tampoco las debe bloquear fail2ban. Se agregan en caliente
     * (se pierden si fail2ban se reinicia, por eso se revisa en cada vuelta).
     */
    private function confiablesEnJaula(string $cli, string $jaula): void
    {
        if (! $this->deseado['confiables']) {
            return;
        }
        $r = self::ejecutar([$cli, 'get', $jaula, 'ignoreip'], null, 15);
        if ($r['rc'] !== 0) {
            return;
        }
        foreach ($this->deseado['confiables'] as $c) {
            $red = self::red($c);
            if ($red && ! str_contains($r['out'], $red['texto'])) {
                self::ejecutar([$cli, 'set', $jaula, 'addignoreip', $red['texto']], null, 15);
            }
        }
    }

    private function desbloquearFail2ban(string $cli): void
    {
        foreach ($this->deseado['f2b_desbloquear'] as $q) {
            if (in_array($q['id'], $this->f2bHechos, true)) {
                continue;
            }
            $red = self::red($q['ip']);
            if ($red && $red['len'] === ($red['fam'] === 4 ? 32 : 128)) {
                $r = self::ejecutar([$cli, 'unban', $red['texto']], null, 15);
                self::log("fail2ban: desbloquear {$red['texto']} → rc {$r['rc']}");
            }
            $this->f2bHechos[] = $q['id'];
        }
        $this->f2bHechos = array_slice($this->f2bHechos, -1000);
        $this->guardarInterno();
    }

    // ------------------------------------------------------------------ SSH

    private function leerSsh(): void
    {
        $lineas = [];
        if ($this->cfg['journalctl']) {
            $this->ssh['fuente'] = 'journal';
            $lineas = $this->sshDelJournal();
        } elseif (is_file((string) $this->cfg['auth_log'])) {
            $this->ssh['fuente'] = 'auth.log';
            $lineas = $this->sshDeAuthLog();
        } else {
            $this->ssh = ['fuente' => null, 'error' => 'sin journal ni auth.log', 'leidas' => 0];

            return;
        }
        if ($lineas) {
            $this->agregarSsh($lineas);
        }
        $this->ssh['leidas'] += count($lineas);
    }

    private function sshDelJournal(): array
    {
        $interno = $this->leerJson('interno/ssh.json') ?? [];
        $cursor = is_string($interno['cursor'] ?? null) ? $interno['cursor'] : null;
        $base = [$this->cfg['journalctl'], '-o', 'json', '--no-pager', '-q', 'SYSLOG_IDENTIFIER=sshd', 'SYSLOG_IDENTIFIER=sshd-session'];
        $r = self::ejecutar(array_merge($base, $cursor ? ['--after-cursor=' . $cursor] : ['--since=-15min']), null, 30, self::MAX_SSH_POR_VUELTA);
        if ($r['rc'] !== 0 && $cursor) {
            // El cursor ya no existe (journal rotado): se retoma desde hace 15 minutos.
            $r = self::ejecutar(array_merge($base, ['--since=-15min']), null, 30, self::MAX_SSH_POR_VUELTA);
        }
        if ($r['rc'] !== 0 && ! $r['cortado']) {
            $this->ssh['error'] = 'journalctl falló: ' . mb_substr(trim($r['err']), 0, 200);

            return [];
        }
        $this->ssh['error'] = null;
        $out = [];
        $completas = $r['cortado'] ? substr($r['out'], 0, (int) strrpos($r['out'], "\n")) : $r['out'];
        foreach (preg_split('/\n/', $completas) as $l) {
            $e = $l !== '' ? json_decode($l, true) : null;
            if (! is_array($e)) {
                continue;
            }
            if (isset($e['__CURSOR']) && is_string($e['__CURSOR'])) {
                $cursor = $e['__CURSOR'];
            }
            $msg = $e['MESSAGE'] ?? null;
            if (is_string($msg) && self::sshInteresa($msg)) {
                $out[] = [
                    't' => (int) floor(((int) ($e['__REALTIME_TIMESTAMP'] ?? 0)) / 1000000) ?: time(),
                    'm' => mb_substr($msg, 0, 500),
                    'p' => (int) ($e['_PID'] ?? $e['SYSLOG_PID'] ?? 0),
                ];
            }
        }
        if ($cursor) {
            $this->escribir('interno/ssh.json', json_encode(['cursor' => $cursor]), 0600);
        }

        return $out;
    }

    private function sshDeAuthLog(): array
    {
        $ruta = (string) $this->cfg['auth_log'];
        $interno = $this->leerJson('interno/authlog.json') ?? [];
        clearstatcache(true, $ruta);
        $st = @stat($ruta);
        $fh = $st ? @fopen($ruta, 'rb') : false;
        if (! $fh) {
            $this->ssh['error'] = "no se pudo leer $ruta";

            return [];
        }
        $pos = (int) ($interno['pos'] ?? -1);
        if (($interno['ino'] ?? null) !== $st['ino'] || $pos > $st['size'] || $pos < 0) {
            $pos = $pos < 0 ? max(0, $st['size'] - 1024 * 1024) : 0;
        }
        fseek($fh, $pos);
        $datos = (string) fread($fh, self::MAX_SSH_POR_VUELTA);
        fclose($fh);
        $fin = strrpos($datos, "\n");
        $datos = $fin === false ? '' : substr($datos, 0, $fin + 1);
        $this->escribir('interno/authlog.json', json_encode(['ino' => $st['ino'], 'pos' => $pos + strlen($datos)]), 0600);
        $out = [];
        foreach (preg_split('/\n/', $datos) as $l) {
            if (! preg_match('/^(\S+(?:\s+\d+\s+\d\d:\d\d:\d\d)?)\s+\S+\s+sshd(?:-session)?\[(\d+)\]:\s+(.*)$/', $l, $m)) {
                continue;
            }
            if (self::sshInteresa($m[3])) {
                $out[] = ['t' => strtotime($m[1]) ?: time(), 'm' => mb_substr($m[3], 0, 500), 'p' => (int) $m[2]];
            }
        }
        $this->ssh['error'] = null;

        return $out;
    }

    public static function sshInteresa(string $m): bool
    {
        return (bool) preg_match('/^(Failed |Invalid user |Accepted |Connection (closed|reset) by |Disconnected from |Did not receive identification|banner exchange|Unable to negotiate|error: maximum authentication attempts|Bad protocol version)/', $m);
    }

    private function agregarSsh(array $lineas): void
    {
        $ruta = $this->dir('estado/ssh.jsonl');
        clearstatcache(true, $ruta);
        if (is_file($ruta) && filesize($ruta) > self::MAX_SSH_SPOOL) {
            @rename($ruta, $ruta . '.1');
        }
        $txt = '';
        foreach ($lineas as $l) {
            $txt .= json_encode($l, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        }
        $fh = @fopen($ruta, 'ab');
        if ($fh) {
            fwrite($fh, $txt);
            fclose($fh);
            @chmod($ruta, 0644);
        }
    }

    // ------------------------------------------------------------------ estado

    private function escribirEstado(): void
    {
        $this->escribir('estado/estado.json', json_encode([
            'version'   => self::VERSION,
            'pid'       => getmypid(),
            'inicio'    => $this->inicio,
            'latido'    => time(),
            'deseado'   => [
                'generado' => $this->deseado['generado'],
                'leido_en' => $this->deseadoLeidoEn,
                'error'    => $this->deseadoError,
            ],
            'nft'       => [
                'ok'            => $this->nftError === null && $this->tablaCreadaEn !== null,
                'error'         => $this->nftError,
                'tabla_creada'  => $this->tablaCreadaEn,
                'aplicado_en'   => $this->aplicadoEn,
                'permanentes'   => $this->aplicado['permanentes'],
                'temporales'    => $this->aplicado['temporales'],
                'rechazadas'    => $this->aplicado['rechazadas'],
                'bloqueado'     => $this->bloqueadosContador,
            ],
            'red_local' => $this->redLocal,
            'puertos'   => $this->puertos,
            'puertos_error' => $this->puertosError,
            'fail2ban'  => $this->fail2ban + ['desbloqueos_hechos' => array_slice($this->f2bHechos, -200)],
            'ssh'       => $this->ssh,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function cargarInterno(): void
    {
        $d = $this->leerJson('interno/agente.json') ?? [];
        $this->f2bHechos = array_values(array_filter((array) ($d['f2b_hechos'] ?? []), 'is_int'));
    }

    private function guardarInterno(): void
    {
        $this->escribir('interno/agente.json', json_encode(['f2b_hechos' => $this->f2bHechos]), 0600);
    }

    private function leerJson(string $rel): ?array
    {
        $ruta = $this->dir($rel);
        if (! is_file($ruta) || is_link($ruta)) {
            return null;
        }
        $d = json_decode((string) @file_get_contents($ruta), true);

        return is_array($d) ? $d : null;
    }

    /** Escritura atómica en las carpetas de root (estado/, interno/). */
    private function escribir(string $rel, string $contenido, int $modo = 0644): void
    {
        $ruta = $this->dir($rel);
        $tmp = $ruta . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, $contenido) === false) {
            self::log("no se pudo escribir $ruta");

            return;
        }
        @chmod($tmp, $modo);
        @rename($tmp, $ruta);
    }

    // ------------------------------------------------------------------ utilidades

    /**
     * Corre un programa sin shell (los argumentos van tal cual, nada se interpreta).
     *
     * @return array{rc: int, out: string, err: string, cortado: bool}
     */
    public static function ejecutar(array $cmd, ?string $entrada = null, int $timeout = 20, int $maxSalida = 64 * 1024 * 1024): array
    {
        $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['LC_ALL' => 'C', 'PATH' => '/usr/sbin:/usr/bin:/sbin:/bin']);
        if (! is_resource($proc)) {
            return ['rc' => 127, 'out' => '', 'err' => 'no se pudo ejecutar ' . ($cmd[0] ?? ''), 'cortado' => false];
        }
        // La entrada se escribe por partes dentro del mismo ciclo que lee la salida: si se
        // escribiera toda de golpe y el programa llenara su salida antes de leerla, se trabarían.
        $entrada = (string) $entrada;
        $pos = 0;
        if ($entrada === '') {
            fclose($pipes[0]);
            $pipes[0] = null;
        } else {
            stream_set_blocking($pipes[0], false);
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $limite = microtime(true) + $timeout;
        $cortado = false;
        $tiempo = false;
        while (true) {
            $leer = array_filter([$pipes[1], $pipes[2]], fn ($p) => ! feof($p));
            $escribir = $pipes[0] ? [$pipes[0]] : [];
            if (! $leer && ! $escribir) {
                break;
            }
            $e = null;
            if (@stream_select($leer, $escribir, $e, 0, 200000) === false) {
                break;
            }
            if ($escribir) {
                $n = @fwrite($pipes[0], substr($entrada, $pos, 65536));
                $pos += $n === false ? 0 : $n;
                if ($n === false || $pos >= strlen($entrada)) {
                    fclose($pipes[0]);
                    $pipes[0] = null;
                }
            }
            foreach ($leer as $p) {
                $trozo = (string) fread($p, 65536);
                if ($p === $pipes[1]) {
                    $out .= $trozo;
                } else {
                    $err .= substr($trozo, 0, 65536 - strlen($err));
                }
            }
            if (strlen($out) > $maxSalida) {
                $cortado = true;
                break;
            }
            if (microtime(true) > $limite) {
                $tiempo = true;
                break;
            }
        }
        if ($pipes[0]) {
            fclose($pipes[0]);
        }
        // Que la salida se haya cerrado no quiere decir que el programa ya terminó: se espera
        // (dentro del mismo límite) antes de decidir que se colgó.
        do {
            $estado = proc_get_status($proc);
            if (! $estado['running'] || $cortado || $tiempo) {
                break;
            }
            usleep(5000);
        } while (microtime(true) <= $limite);
        if ($estado['running'] && ! $cortado) {
            $err .= "\n(se acabó el tiempo: {$timeout}s)";
        }
        if ($estado['running']) {
            proc_terminate($proc, 9);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($estado['running']) {
            $rc = $cortado ? 0 : 124;
        } elseif ($estado['exitcode'] !== -1) {
            $rc = $estado['exitcode'];
        }

        return ['rc' => (int) $rc, 'out' => $out, 'err' => $err, 'cortado' => $cortado];
    }

    private static function log(string $m): void
    {
        fwrite(STDERR, '[megaisp-seguridad] ' . $m . "\n");
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $opciones = getopt('', ['config::', 'una-vez']);
    $ruta = is_string($opciones['config'] ?? null) ? $opciones['config'] : '/etc/megaisp-seguridad/agente.json';
    $cfg = [];
    if (is_file($ruta)) {
        $cfg = json_decode((string) file_get_contents($ruta), true);
        if (! is_array($cfg)) {
            fwrite(STDERR, "[megaisp-seguridad] $ruta no es JSON válido\n");
            exit(2);
        }
    }
    (new AgenteSeguridad($cfg))->correr(isset($opciones['una-vez']));
}
