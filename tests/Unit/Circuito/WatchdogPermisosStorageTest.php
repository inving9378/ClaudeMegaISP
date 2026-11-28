<?php

namespace Tests\Unit\Circuito;

use App\Modules\Addons\Roadmap\Services\WatchdogService;
use PHPUnit\Framework\TestCase;

/**
 * #1880 — el watchdog avisa cuando a las carpetas de storage les faltan los bits que php-fpm
 * necesita (incidente del 19-nov: sessions quedó en 2660 y todo dev dio 500). Solo alerta.
 */
final class WatchdogPermisosStorageTest extends TestCase
{
    private const CARPETAS = ['framework/sessions', 'framework/cache', 'framework/views', 'logs'];

    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/wd-permisos-' . bin2hex(random_bytes(6));
        foreach (self::CARPETAS as $c) {
            mkdir("{$this->base}/{$c}", 0775, true);
            chmod("{$this->base}/{$c}", $c === 'framework/sessions' ? 02775 : 0775);
        }
    }

    protected function tearDown(): void
    {
        foreach ([...self::CARPETAS, 'framework', ''] as $c) {
            $dir = rtrim("{$this->base}/{$c}", '/');
            if (is_dir($dir)) {
                chmod($dir, 0775);
                rmdir($dir);
            }
        }
    }

    private function faltan(): array
    {
        return (new \ReflectionClass(WatchdogService::class))->newInstanceWithoutConstructor()
            ->permisosStorageFaltantes($this->base);
    }

    public function test_permisos_correctos_no_avisan(): void
    {
        $this->assertSame([], $this->faltan());
    }

    public function test_sessions_como_en_el_incidente_avisa(): void
    {
        chmod("{$this->base}/framework/sessions", 02660);
        clearstatcache();

        $faltan = $this->faltan();

        $this->assertCount(1, $faltan);
        $this->assertStringContainsString('framework/sessions (2660) le falta u+rwx,g+rwx', $faltan[0]);
    }

    public function test_sessions_sin_setgid_avisa_y_no_repara(): void
    {
        chmod("{$this->base}/framework/sessions", 0775);
        clearstatcache();

        $this->assertStringContainsString('g+s', $this->faltan()[0] ?? '');
        clearstatcache();
        $this->assertSame(0775, fileperms("{$this->base}/framework/sessions") & 07777);
    }

    public function test_carpeta_ausente_avisa(): void
    {
        rmdir("{$this->base}/logs");

        $this->assertSame(['logs no existe'], $this->faltan());
    }
}
