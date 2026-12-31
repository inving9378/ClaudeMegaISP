<?php

namespace Tests\Feature\Talento;

use App\Services\Core\FcmV1Service;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\CreatesApplication;

/** Item #3114: enviador FCM HTTP v1 con una llave desechable generada aquí; no sale nada a Google. */
class FcmV1ServiceTest extends TestCase
{
    use CreatesApplication;

    public function test_sin_credenciales_no_esta_configurado(): void
    {
        config(['services.firebase.project_id' => null, 'services.firebase.credentials_path' => null]);

        $this->assertFalse((new FcmV1Service())->configurado());
    }

    public function test_envia_por_v1_y_separa_los_tokens_que_ya_no_existen(): void
    {
        config(['cache.default' => 'array']);
        Cache::flush();
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $llave);
        $ruta = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($ruta, json_encode(['client_email' => 'prueba@example.test', 'private_key' => $llave]));
        config(['services.firebase.project_id' => 'proyecto-prueba', 'services.firebase.credentials_path' => $ruta]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'acceso']),
            'fcm.googleapis.com/*'    => Http::sequence()
                ->push(['name' => 'ok'])
                ->push(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);

        $r = (new FcmV1Service())->enviar(['vivo', 'muerto'], 'Título', 'Cuerpo', ['id' => 7, 'nada' => null]);
        unlink($ruta);

        $this->assertSame(1, $r['sent']);
        $this->assertSame(['muerto'], $r['invalidos']);
        Http::assertSent(fn ($req) => $req->url() === 'https://fcm.googleapis.com/v1/projects/proyecto-prueba/messages:send'
            && $req->hasHeader('Authorization', 'Bearer acceso')
            && $req['message']['token'] === 'vivo'
            && (array) $req['message']['data'] === ['id' => '7', 'nada' => '']);
    }
}
