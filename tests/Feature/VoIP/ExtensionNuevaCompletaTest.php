<?php

namespace Tests\Feature\VoIP;

use App\Models\User;
use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * 24-dic (auditoría de extensiones que no suenan): una extensión creada sin contexto, codecs o
 * transporte en la petición (el formulario siempre los manda; la API y otros clientes no) se guardaba bien
 * —la base pone sus valores por omisión— pero a la central se le mandaba el modelo recién creado, que no
 * los trae: el teléfono se registraba y quedaba sin plan de marcado (al marcar, «404»). Y mandarlos vacíos
 * daba error 500. Asterisk simulado: se revisa qué extensión recibe el alta en la central.
 */
class ExtensionNuevaCompletaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** @var array<int, array<string, mixed>> lo que se mandó a la central */
    public array $altas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));

        $prueba = $this;
        $this->app->instance(AsteriskProvisioningService::class, new class($prueba) extends AsteriskProvisioningService {
            public function __construct(private $prueba) {}

            public function provisionarExtension(Extension $ext): void
            {
                $this->prueba->altas[] = $ext->only(['numero', 'contexto', 'codecs', 'transporte', 'activo']);
            }

            public function desprovisionarExtension(Extension $ext): void {}
        });
        $this->app->instance(DialplanGeneratorService::class, new class extends DialplanGeneratorService {
            public function regenerar(): void {}
        });

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));
    }

    /** Un número de aparato libre (y sin su teléfono web parecido) dentro de la transacción. */
    private function numeroLibre(): string
    {
        $n = '18' . random_int(10, 99);
        DB::table('voip_extensiones')->whereIn('numero', [$n, '28' . substr($n, 2)])->delete();

        return $n;
    }

    public function test_el_aparato_creado_sin_esos_campos_llega_completo_a_la_central(): void
    {
        $numero = $this->numeroLibre();
        $this->postJson('/voip/extensiones', ['numero' => $numero, 'nombre' => 'Aparato', 'secret' => 'doce-letrasX'])
            ->assertStatus(201);

        $this->assertCount(1, $this->altas);
        $this->assertSame(
            ['numero' => $numero, 'contexto' => 'from-internal', 'codecs' => 'ulaw,alaw', 'transporte' => 'transport-udp'],
            array_diff_key($this->altas[0], ['activo' => 1]),
            'la central recibe lo mismo que quedó guardado'
        );
        $this->assertTrue((bool) $this->altas[0]['activo'], 'y activa: si no, se daría de baja en vez de alta');
    }

    public function test_el_telefono_web_creado_sin_contexto_llega_con_el_plan_de_marcado(): void
    {
        $numero = '28' . random_int(10, 99);
        DB::table('voip_extensiones')->whereIn('numero', [$numero, '18' . substr($numero, 2)])->delete();

        $this->postJson('/voip/extensiones', ['es_webrtc' => true, 'numero' => $numero, 'nombre' => 'Web', 'user_id' => auth()->id()])
            ->assertStatus(201);

        $this->assertCount(1, $this->altas);
        $this->assertSame('from-internal', $this->altas[0]['contexto']);
        $this->assertSame('transport-wss', $this->altas[0]['transporte']);
        $this->assertSame('ulaw,alaw,opus', $this->altas[0]['codecs']);
    }

    public function test_mandarlos_vacios_no_truena_y_deja_los_de_siempre(): void
    {
        $numero = $this->numeroLibre();
        $this->postJson('/voip/extensiones', ['numero' => $numero, 'nombre' => 'Aparato', 'secret' => 'doce-letrasX',
            'contexto' => null, 'codecs' => '', 'transporte' => null])->assertStatus(201);
        $this->assertSame('from-internal', $this->altas[0]['contexto']);
        $this->assertSame('ulaw,alaw', $this->altas[0]['codecs']);
        $this->assertSame('transport-udp', $this->altas[0]['transporte']);

        // Al editar, vacío = se queda como estaba (aquí, restringida y con otros codecs).
        $ext = Extension::where('numero', $numero)->firstOrFail();
        $ext->update(['contexto' => 'from-internal-restringido', 'codecs' => 'alaw']);
        $this->putJson("/voip/extensiones/{$ext->id}", ['numero' => $numero, 'nombre' => 'Aparato 2',
            'contexto' => null, 'codecs' => null, 'transporte' => ''])->assertOk();

        $ultima = end($this->altas);
        $this->assertSame('from-internal-restringido', $ultima['contexto']);
        $this->assertSame('alaw', $ultima['codecs']);
        $this->assertSame('transport-udp', $ultima['transporte']);
        $this->assertSame('Aparato 2', $ext->fresh()->nombre);
    }

    public function test_lo_que_si_se_manda_se_respeta(): void
    {
        $numero = $this->numeroLibre();
        $this->postJson('/voip/extensiones', ['numero' => $numero, 'nombre' => 'Aparato', 'secret' => 'doce-letrasX',
            'contexto' => 'from-internal-restringido', 'codecs' => 'alaw'])->assertStatus(201);

        $this->assertSame('from-internal-restringido', $this->altas[0]['contexto']);
        $this->assertSame('alaw', $this->altas[0]['codecs']);
    }
}
