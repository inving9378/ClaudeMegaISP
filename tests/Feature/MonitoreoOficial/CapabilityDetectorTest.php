<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Modules\Addons\MonitoreoOficial\Models\MonitoringModuleConnection;
use App\Modules\Addons\MonitoreoOficial\Services\CapabilityDetector;
use App\Modules\Core\ModuleManager\Models\ModuleRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * CapabilityDetector: registra correo, campana, WhatsApp e IA en
 * monitoring_module_connections con su estado. Datos inventados, dentro de una
 * transacción. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class CapabilityDetectorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const CONSUMER = 'addon-monitoreo-oficial';

    private function estados(): array
    {
        return MonitoringModuleConnection::where('consumer_module', self::CONSUMER)
            ->pluck('status', 'capability')->all();
    }

    private function activar(string $slug): void
    {
        ModuleRegistry::updateOrCreate(['slug' => $slug], [
            'name' => 'Prueba ' . $slug, 'installed_version' => '1.0.0',
            'type' => 'addon', 'active' => true,
        ]);
    }

    public function test_registra_las_cuatro_capacidades(): void
    {
        config(['mail.from.address' => 'avisos@ejemplo.test']);
        (new CapabilityDetector())->refreshConnections();

        $e = $this->estados();
        $this->assertSame('disponible', $e['notification.email.send']);
        $this->assertSame('disponible', $e['notification.internal.send']);
        $this->assertArrayHasKey('notification.whatsapp.send', $e);
        $this->assertArrayHasKey('ai.document.analyze', $e);
        $this->assertCount(4, $e);
    }

    public function test_correo_sin_remitente_queda_sin_config(): void
    {
        config(['mail.from.address' => null]);
        (new CapabilityDetector())->refreshConnections();

        $this->assertSame('sin_config', $this->estados()['notification.email.send']);
    }

    public function test_whatsapp_e_ia_no_instalados_sin_registro_activo(): void
    {
        ModuleRegistry::whereIn('slug', ['addon-whatsapp-agent', 'addon-ia'])->delete();
        (new CapabilityDetector())->refreshConnections();

        $e = $this->estados();
        $this->assertSame('no_instalado', $e['notification.whatsapp.send']);
        $this->assertSame('no_instalado', $e['ai.document.analyze']);
    }

    public function test_whatsapp_activo_queda_disponible(): void
    {
        $this->activar('addon-whatsapp-agent');
        (new CapabilityDetector())->refreshConnections();

        $this->assertSame('disponible', $this->estados()['notification.whatsapp.send']);
    }

    public function test_ia_activa_sin_proveedor_queda_sin_config_o_disponible(): void
    {
        $this->activar('addon-ia');
        config(['monitoreo.service_key' => 'clave-inexistente-prueba']);
        (new CapabilityDetector())->refreshConnections();

        $this->assertSame('sin_config', $this->estados()['ai.document.analyze']);
    }

    public function test_es_idempotente_y_actualiza_marcas(): void
    {
        $d = new CapabilityDetector();
        $d->refreshConnections();
        $d->refreshConnections();

        $this->assertSame(4, MonitoringModuleConnection::where('consumer_module', self::CONSUMER)->count());
        $campana = MonitoringModuleConnection::where('capability', 'notification.internal.send')->first();
        $this->assertNotNull($campana->last_checked_at);
        $this->assertNotNull($campana->connected_at);
        $this->assertNull($campana->disconnected_at);
    }

    public function test_estados_sin_conexion_y_error_se_guardan_con_su_mensaje(): void
    {
        $falso = new class extends CapabilityDetector {
            public function detect(): array
            {
                return [
                    ['provider' => 'core-bell', 'capability' => 'notification.internal.send', 'status' => 'sin_conexion'],
                    ['provider' => 'addon-ia', 'capability' => 'ai.document.analyze', 'status' => 'error', 'error' => 'falla inventada'],
                ];
            }
        };
        $falso->refreshConnections();

        $e = $this->estados();
        $this->assertSame('sin_conexion', $e['notification.internal.send']);
        $this->assertSame('error', $e['ai.document.analyze']);
        $ia = MonitoringModuleConnection::where('capability', 'ai.document.analyze')->first();
        $this->assertSame('falla inventada', $ia->error_message);
        $this->assertNotNull($ia->disconnected_at);
        $this->assertNull($ia->connected_at);
    }

    public function test_mark_all_disconnected_marca_no_instalado(): void
    {
        $d = new CapabilityDetector();
        $d->refreshConnections();
        $d->markAllDisconnected('prueba');

        foreach ($this->estados() as $estado) {
            $this->assertSame('no_instalado', $estado);
        }
        $this->assertSame('prueba', MonitoringModuleConnection::first()->error_message);
    }
}
