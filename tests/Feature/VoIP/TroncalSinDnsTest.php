<?php

namespace Tests\Feature\VoIP;

use App\Modules\Core\Voice\AmiClient;
use App\Modules\Core\Voice\VoiceGateway;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * 12-dic (auditoría de llamadas, decisión de Irving): al guardar la línea de Campañas, si el DNS del
 * proveedor no respondía en ese momento, VoiceGateway BORRABA la fila de identificación por IP; con
 * identify_by=ip las llamadas de la calle dejaban de entrar. Ahora usa el nombre del host (Asterisk lo
 * resuelve), igual que las troncales de VoIP.
 *
 * Las tablas de Asterisk son TEMPORARY en la base de pruebas (nunca la central de dev) y el AMI es de
 * prueba: si se le llamara, la prueba falla. Host y cuenta sintéticos (.invalid no resuelve nunca).
 */
class TroncalSinDnsTest extends TestCase
{
    use CreatesApplication;

    private const TABLAS = [
        'ps_auths'           => 'id VARCHAR(40) PRIMARY KEY, auth_type VARCHAR(20), username VARCHAR(80), password VARCHAR(80)',
        'ps_aors'            => 'id VARCHAR(40) PRIMARY KEY, contact VARCHAR(200), max_contacts INT, qualify_frequency INT',
        'ps_endpoints'       => 'id VARCHAR(40) PRIMARY KEY, transport VARCHAR(40), media_address VARCHAR(40), bind_rtp_to_media_address VARCHAR(5), aors VARCHAR(200), outbound_auth VARCHAR(40), '
            . 'context VARCHAR(40), disallow VARCHAR(200), allow VARCHAR(200), direct_media VARCHAR(5), from_user VARCHAR(80), '
            . 'from_domain VARCHAR(80), outbound_proxy VARCHAR(255), send_pai VARCHAR(5), callerid VARCHAR(80), identify_by VARCHAR(40)',
        'ps_registrations'   => 'id VARCHAR(40) PRIMARY KEY',
        'ps_endpoint_id_ips' => 'id VARCHAR(40) PRIMARY KEY, endpoint VARCHAR(40), `match` VARCHAR(200)',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        foreach (self::TABLAS as $tabla => $columnas) {
            DB::connection('asterisk_rt')->statement("CREATE TEMPORARY TABLE {$tabla} ({$columnas})");
        }
        config([
            'voip.trunk_endpoint_id' => 'troncal-prueba', 'voip.trunk_auth_id' => 'troncal-prueba-auth',
            'voip.trunk_aor_id' => 'troncal-prueba', 'voip.trunk_context' => 'from-prueba',
            'voip.reserved_trunk_ids' => [], 'voip.reserved_extension_range' => [0, -1],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::TABLAS) as $tabla) {
            DB::connection('asterisk_rt')->statement("DROP TEMPORARY TABLE IF EXISTS {$tabla}");
        }
        parent::tearDown();
    }

    private function gateway(): VoiceGateway
    {
        return new VoiceGateway(new class extends AmiClient {
            public function action(string $action, bool $readAll = false): string
            {
                throw new \LogicException('Esta prueba no habla con Asterisk.');
            }
        });
    }

    private function configurar(string $host): array
    {
        return $this->gateway()->configureTrunk([
            'host' => $host, 'port' => 5060, 'username' => 'cuenta-prueba', 'secret' => 'secreto-prueba',
        ]);
    }

    private function identificacion(): ?string
    {
        return DB::connection('asterisk_rt')->table('ps_endpoint_id_ips')->where('id', 'troncal-prueba')->value('match');
    }

    public function test_sin_dns_se_reconoce_por_el_nombre_del_host(): void
    {
        // Había una IP de antes: un tropiezo del DNS no la deja sin identificación.
        DB::connection('asterisk_rt')->table('ps_endpoint_id_ips')->insert(['id' => 'troncal-prueba', 'endpoint' => 'troncal-prueba', 'match' => '192.0.2.10']);

        $r = $this->configurar('sip.proveedor.invalid');

        $this->assertTrue($r['ok']);
        $this->assertSame('sip.proveedor.invalid', $this->identificacion(), 'la fila sigue, con el nombre del host');
        $this->assertSame('sip.proveedor.invalid', $r['ips']);
        $this->assertCount(1, $r['warnings']);
        $this->assertStringContainsString("No se resolvió ninguna IP para el host 'sip.proveedor.invalid'", $r['warnings'][0]);
        $this->assertSame('ip', DB::connection('asterisk_rt')->table('ps_endpoints')->where('id', 'troncal-prueba')->value('identify_by'));
    }

    public function test_con_ip_queda_la_ip_y_sin_avisos(): void
    {
        $r = $this->configurar('192.0.2.20');

        $this->assertSame('192.0.2.20', $this->identificacion());
        $this->assertSame([], $r['warnings']);
    }
}
