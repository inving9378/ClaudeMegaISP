<?php

namespace Tests\Feature\CobranzaBlaster\Apoyo;

use App\Modules\Core\Voice\AmiClient;

/**
 * La consola de Asterisk de mentira (21-dic): anota los comandos y contesta el historial SIP que se le dé, con el
 * formato real de Asterisk 22 (lista, o el mensaje completo si el filtro deja uno solo). Nada llega a la central.
 */
class ConsolaFalsa extends AmiClient
{
    /** @var string[] */
    public array $comandos = [];

    /** @var array<int, array{hora: int, sale: bool, texto: string}> */
    public array $mensajes = [];

    public bool $responde = true;

    /** @var string[] comandos a los que la consola no contesta (se pasó del plazo: AmiClient regresa «») */
    public array $muda = [];

    public bool $grabando = false;

    public function __construct()
    {
    }

    public function send(string $actionName, array $params = [], bool $readAll = false): string
    {
        return "Response: Success\r\n" . implode("\r\n", array_map(fn ($l) => "Output: {$l}", explode("\n", $this->comando((string) ($params['Command'] ?? ''))))) . "\r\n";
    }

    public function comando(string $comando): string
    {
        $this->comandos[] = $comando;
        if (! $this->responde) {
            throw new \RuntimeException('AMI connect failed: [111] Connection refused');
        }
        if (array_filter($this->muda, fn ($c) => str_starts_with($comando, $c))) {
            return '';
        }
        if (preg_match('/^pjsip set history (on|off|clear)$/', $comando, $m)) {
            $this->grabando = $m[1] === 'clear' ? $this->grabando : $m[1] === 'on';
            if ($m[1] === 'clear') {
                $this->mensajes = [];
            }

            return 'PJSIP History ' . ['on' => 'enabled', 'off' => 'disabled', 'clear' => 'cleared'][$m[1]];
        }
        if (preg_match('/^pjsip show history entry (\d+)$/', $comando, $m)) {
            return $this->completo((int) $m[1]);
        }
        $filtro = match (true) {
            $comando === 'pjsip show history where sip.msg.request.method = INVITE' => fn ($t) => str_starts_with($t, 'INVITE '),
            (bool) preg_match('/^pjsip show history where sip\.msg\.call-id = (\S+)$/', $comando, $m) => fn ($t) => str_contains($t, "Call-ID: {$m[1]}\n"),
            default => null,
        };
        if ($filtro === null) {
            return '';
        }
        $van = array_filter($this->mensajes, fn ($x) => $filtro($x['texto']));
        if (count($van) === 1) {
            return $this->completo(array_key_first($van));
        }
        $s = ["No.   Timestamp  (Dir) Address                  SIP Message", '===== ========== ===== ======================== ==================================='];
        foreach ($van as $n => $x) {
            $s[] = sprintf('%05d %-10d %-5s %-24s %s', $n, $x['hora'], ($x['sale'] ? '* ==>' : '* <=='), '192.0.2.10:5060', strtok($x['texto'], "\n"));
        }

        return implode("\n", $s);
    }

    private function completo(int $n): string
    {
        $x = $this->mensajes[$n];

        return sprintf('<--- History Entry %d %s 192.0.2.10:5060 at %d --->', $n, $x['sale'] ? 'Sent to' : 'Received from', $x['hora']) . "\n" . $x['texto'];
    }

    /** Una llamada rechazada como las de verdad: sin clave → 401 → con clave → la respuesta final. */
    public function llamadaRechazada(string $telefono, int $hora, string $final, string $callId, string $razon = ''): void
    {
        $n = $this->mensajes ? max(array_keys($this->mensajes)) + 1 : 0;
        $invite = fn (int $cseq, string $auth) => "INVITE sip:{$telefono}@sip.proveedor.test:5060 SIP/2.0\nVia: SIP/2.0/UDP 192.0.2.1:5060\n"
            . "From: \"Prueba\" <sip:0000000000@sip.proveedor.test>;tag=a\nTo: <sip:{$telefono}@sip.proveedor.test>\nCall-ID: {$callId}\nCSeq: {$cseq} INVITE\n{$auth}Content-Length: 0\n";
        $resp = fn (string $linea, int $cseq, string $mas = '') => "SIP/2.0 {$linea}\nCall-ID: {$callId}\nCSeq: {$cseq} INVITE\n{$mas}Content-Length: 0\n";
        $this->mensajes += [
            $n     => ['hora' => $hora, 'sale' => true, 'texto' => $invite(1, '')],
            $n + 1 => ['hora' => $hora, 'sale' => false, 'texto' => $resp('401 Unauthorized', 1, "WWW-Authenticate: Digest realm=\"x\", nonce=\"abc\"\n")],
            $n + 2 => ['hora' => $hora, 'sale' => true, 'texto' => "ACK sip:{$telefono}@sip.proveedor.test:5060 SIP/2.0\nCall-ID: {$callId}\nCSeq: 1 ACK\n"],
            $n + 3 => ['hora' => $hora, 'sale' => true, 'texto' => $invite(2, "Authorization: Digest username=\"cuenta-prueba\", nonce=\"abc\", response=\"0123456789abcdef0123456789abcdef\"\n")],
            $n + 4 => ['hora' => $hora + 1, 'sale' => false, 'texto' => $resp($final, 2, $razon !== '' ? "Reason: Q.850;cause=38;text=\"{$razon}\"\n" : '')],
            $n + 5 => ['hora' => $hora + 1, 'sale' => true, 'texto' => "ACK sip:{$telefono}@sip.proveedor.test:5060 SIP/2.0\nCall-ID: {$callId}\nCSeq: 2 ACK\n"],
        ];
    }
}
