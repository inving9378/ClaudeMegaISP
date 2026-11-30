<?php

namespace Tests\Feature\Facturacion;

use App\Mail\StandardMail;
use App\Models\BillingDocumentoEvidencia as Evidencia;
use App\Models\BillingNotification;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\StandardNotification;
use App\Services\Finance\Billing\EvidenciaDocumentoService;
use App\Services\Finance\Billing\PrefacturaPdfService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Items #2358 y #2359: envío de facturas por correo. Botón «Enviar» de la ficha (sin correo → 422 en
 * vez de 500; correo mal escrito → 422 en vez de «enviado»; el CCO de Configuración va oculto) y envío
 * automático (sale al correo vigente de la ficha). BD de pruebas en transacción revertida; cola,
 * notificaciones y disco falsos; el correo va al transporte `array`.
 */
class EnviarFacturaCorreoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const CCO = 'cobranza-copia@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake(config('billing.pdf_disk', 'local'));
        // Se revisa el correo tal como sale en producción (updates.enabled: fuera de ella el interceptor
        // es obligatorio y cambia los destinatarios); el transporte `array` no manda nada.
        config(['mail.default' => 'array', 'mail.mailers.array' => ['transport' => 'array'], 'mail.interceptar.activo' => false, 'updates.enabled' => true]);
        Mail::purge('array');
        // Sin salida externa: una cuenta del Hub mandaría por SMTP real aunque el default sea `array`.
        DB::table('servicio_asignaciones')->delete();
        $this->assertNull(\App\Modules\Addons\Hub\Services\Servicios::integracion('facturacion.correo_recibos'));
        $this->assertNull(\App\Modules\Addons\Hub\Services\Servicios::integracion('facturacion.correos_sistema'));

        DB::table('config_finance_notifications')->updateOrInsert(['type_config' => 'proforma_invoice'], ['group' => 'Global', 'email_bcc' => self::CCO]);
        $this->app->instance(PrefacturaPdfService::class, new PrefacturaPdfServiceFalso());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'correo facturas', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole('super-administrator');

        return $user;
    }

    private function cliente(?string $correo): int
    {
        $usuario = (int) DB::table('users')->value('id');
        $id = DB::table('clients')->insertGetId(['created_by' => $usuario, 'updated_by' => $usuario, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => 'CLIENTE SINTÉTICO CORREO', 'email' => $correo, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function factura(int $cliente): Invoice
    {
        return Invoice::create([
            'number' => 'CORREO-' . $cliente, 'client_id' => $cliente, 'type' => 'proforma', 'period' => '2026-11',
            'subtotal' => 387.07, 'tax' => 61.93, 'total' => 449, 'pending_balance' => 449, 'status' => Invoice::STATUS_ISSUED,
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
    }

    // ─── Botón «Enviar» de la ficha (#2358) ────────────────────────────────────────

    public function test_sin_correo_responde_422_claro_y_no_marca_enviada(): void
    {
        Notification::fake();
        $invoice = $this->factura($this->cliente(null));

        $this->actingAs($this->admin())->postJson("/finanzas/invoices/send/{$invoice->id}")
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'No se envió: el cliente no tiene correo en su ficha. Captúralo en su información y vuelve a intentar.');

        Notification::assertNothingSent();
        $this->assertFalse((bool) $invoice->fresh()->is_sent);
    }

    public function test_correo_mal_escrito_responde_422_y_no_se_encola(): void
    {
        Notification::fake();
        $invoice = $this->factura($this->cliente('---'));

        $this->actingAs($this->admin())->postJson("/finanzas/invoices/send/{$invoice->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se envió: el correo del cliente («---») no es válido. Corrígelo en su ficha y vuelve a intentar.');

        Notification::assertNothingSent();
        $this->assertFalse((bool) $invoice->fresh()->is_sent);
    }

    public function test_envia_al_cliente_con_el_cco_oculto(): void
    {
        Notification::fake();
        $invoice = $this->factura($this->cliente('  cliente-correo@example.test '));

        $this->actingAs($this->admin())->postJson("/finanzas/invoices/send/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('message', 'La prefactura se envió a cliente-correo@example.test. Sale en unos minutos con la cola de correo.');

        Notification::assertSentOnDemand(StandardNotification::class, function ($n, $canales, AnonymousNotifiable $destino) {
            $props = (fn () => $this->emailProps)->call($n);
            $mail = (new StandardMail($props))->build();

            return $destino->routes['mail'] === 'cliente-correo@example.test'
                && $mail->hasTo('cliente-correo@example.test')
                && $mail->hasBcc(self::CCO)
                && $mail->cc === [];
        });
        $this->assertTrue((bool) $invoice->fresh()->is_sent);
    }

    public function test_el_cco_sale_como_bcc_en_el_mensaje_real(): void
    {
        Mail::mailer('array')->send(new StandardMail([
            'subject' => 'Prueba CCO', 'body' => '<p>x</p>', 'to' => 'cliente@example.test', 'bcc' => self::CCO . ', ,',
        ]));

        $enviado = Mail::mailer('array')->getSymfonyTransport()->messages()->sole();
        $mensaje = $enviado->getOriginalMessage();
        $this->assertSame([self::CCO], array_map(fn ($a) => $a->getAddress(), $mensaje->getBcc()));
        $this->assertSame([], $mensaje->getCc());
        $this->assertContains(self::CCO, array_map(fn ($a) => $a->getAddress(), $enviado->getEnvelope()->getRecipients()), 'el servidor sí se lo entrega');
        $this->assertStringNotContainsString(self::CCO, $enviado->toString(), 'pero no aparece en el correo que recibe el cliente');
    }

    public function test_si_la_cola_agota_los_intentos_la_evidencia_queda_fallida_y_la_ficha_lo_dice(): void
    {
        $invoice = $this->factura($this->cliente('cliente-correo@example.test'));
        $e = app(EvidenciaDocumentoService::class)->registrar(['data' => "%PDF-1.4 x\n", 'name' => 'Prefactura.pdf'], [
            'origen' => Evidencia::ORIGEN_MANUAL, 'documento' => 'prefactura', 'destinatario' => 'cliente-correo@example.test',
        ], Evidencia::ESTADO_ENCOLADO);

        (new StandardNotification($invoice, ['mail'], ['subject' => 'x', 'to' => 'cliente-correo@example.test', 'evidencias' => [$e->id]]))
            ->failed(new \RuntimeException('SMTP 554 rechazado'));

        $this->assertSame(Evidencia::ESTADO_FALLIDO, $e->fresh()->estado);
        $this->assertSame('SMTP 554 rechazado', $e->fresh()->error);
        $this->assertSame(1, DB::table('activity_log')->where('log_name', 'facturacion-envios')->where('client_id', $invoice->client_id)
            ->where('description', "No salió el correo de la factura {$invoice->number}: el servidor de correo lo rechazó tras los reintentos")->count());
    }

    public function test_una_notificacion_sin_correo_que_falla_no_toca_evidencias_ni_ficha(): void
    {
        $antes = DB::table('activity_log')->count();
        (new StandardNotification(new Invoice(), ['database'], null))->failed(new \RuntimeException('otra cosa'));
        $this->assertSame($antes, DB::table('activity_log')->count());
    }

    public function test_criterio_de_correo_valido(): void
    {
        foreach (['juan@gmail', 'a@x.com,b@x.com', 'a@x.com;b@x.com', 'josé@x.com', '"<img src=x onerror=alert(1)>"@x.com',
            'nombre.@gmail.com', 'correo@gmail.com.', '---', '.', 'sin-arroba.com', ''] as $malo) {
            $this->assertNull(\App\Services\Finance\Billing\CorreoCliente::valido($malo), "debía rechazar «{$malo}»");
        }
        $this->assertSame('x@y.co', \App\Services\Finance\Billing\CorreoCliente::valido(' x@y.co '));
        $this->assertSame('ventas@compañía.example', \App\Services\Finance\Billing\CorreoCliente::valido('ventas@compañía.example'));
    }

    public function test_una_copia_oculta_mal_escrita_se_omite_y_el_correo_sale(): void
    {
        Notification::fake();
        DB::table('config_finance_notifications')->where('type_config', 'proforma_invoice')->update(['email_bcc' => self::CCO . '; mal-escrito']);
        $invoice = $this->factura($this->cliente('cliente-correo@example.test'));

        $this->actingAs($this->admin())->postJson("/finanzas/invoices/send/{$invoice->id}")->assertOk();

        Notification::assertSentOnDemand(StandardNotification::class, function ($n) {
            $mail = (new StandardMail((fn () => $this->emailProps)->call($n)))->build();

            return $mail->hasBcc(self::CCO) && count($mail->bcc) === 1;
        });
    }

    // ─── Envío automático (#2359) ──────────────────────────────────────────────────

    private function abrirEnvios(): void
    {
        // Solo sale lo de cada prueba: lo que ya hubiera en espera en la BD de pruebas se aparta (se revierte al final).
        DB::table('billing_notifications')->where('status', BillingNotification::STATUS_WAITING)->update(['status' => BillingNotification::STATUS_CANCELLED]);
        DB::table('billing_config')->update(['envio_pausado' => 0, 'send_ticket_email' => 0, 'reactivacion_nivel' => 'normal']);
        config(['billing.reactivacion' => ['max_errores_por_corrida' => 10]]);
    }

    private function notificacion(Invoice $invoice, ?string $correoGuardado): BillingNotification
    {
        return BillingNotification::create([
            'client_id' => $invoice->client_id, 'document_type' => BillingNotification::TYPE_PREFACTURA, 'invoice_id' => $invoice->id,
            'email' => $correoGuardado, 'status' => BillingNotification::STATUS_WAITING, 'window_hours' => 12,
            'notificar_despues_de' => now()->subMinute(), 'send_by_email' => true,
        ]);
    }

    /** @return string[] destinatarios To de lo que salió por el transporte `array` */
    private function destinatarios(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->flatMap(fn ($m) => array_map(fn ($a) => $a->getAddress(), $m->getOriginalMessage()->getTo()))->values()->all();
    }

    public function test_automatico_sale_al_correo_vigente_aunque_lo_hayan_corregido(): void
    {
        $this->abrirEnvios();
        $cliente = $this->cliente('correo-nuevo@example.test');
        $n = $this->notificacion($this->factura($cliente), 'correo-viejo@example.test');

        $this->artisan('billing:send-pending-notifications')->assertExitCode(0);

        $this->assertSame(BillingNotification::STATUS_SENT, $n->fresh()->status, (string) $n->fresh()->error_log);
        $this->assertSame(['correo-nuevo@example.test'], $this->destinatarios());
        $this->assertSame('correo-nuevo@example.test', $n->fresh()->email, 'la notificación guarda a dónde salió');
    }

    public function test_automatico_sale_si_el_cliente_capturo_correo_despues(): void
    {
        $this->abrirEnvios();
        $n = $this->notificacion($this->factura($this->cliente('ya-tiene@example.test')), null);

        $this->artisan('billing:send-pending-notifications')->assertExitCode(0);

        $this->assertSame(BillingNotification::STATUS_SENT, $n->fresh()->status, (string) $n->fresh()->error_log);
        $this->assertSame(['ya-tiene@example.test'], $this->destinatarios());
    }

    public function test_automatico_con_correo_mal_escrito_no_intenta_y_dice_por_que(): void
    {
        $this->abrirEnvios();
        $n = $this->notificacion($this->factura($this->cliente('sin-arroba.com')), 'viejo@example.test');

        $this->artisan('billing:send-pending-notifications')->assertExitCode(0);

        $this->assertSame(BillingNotification::STATUS_ERROR, $n->fresh()->status);
        $this->assertStringContainsString('Correo no válido («sin-arroba.com»)', (string) $n->fresh()->error_log);
        $this->assertSame('sin-arroba.com', $n->fresh()->email, 'la fila muestra lo que tenía la ficha, no el viejo');
        $this->assertSame([], $this->destinatarios());
    }

    public function test_automatico_si_borraron_el_correo_de_la_ficha_la_fila_queda_sin_correo(): void
    {
        $this->abrirEnvios();
        $n = $this->notificacion($this->factura($this->cliente(null)), 'viejo@example.test');

        $this->artisan('billing:send-pending-notifications')->assertExitCode(0);

        $this->assertSame(BillingNotification::STATUS_ERROR, $n->fresh()->status);
        $this->assertStringContainsString('Sin dirección de correo', (string) $n->fresh()->error_log);
        $this->assertNull($n->fresh()->email);
        $this->assertSame([], $this->destinatarios());
    }

    public function test_automatico_manda_a_un_dominio_con_acentos(): void
    {
        $this->abrirEnvios();
        $n = $this->notificacion($this->factura($this->cliente('ventas@compañía.example')), null);

        $this->artisan('billing:send-pending-notifications')->assertExitCode(0);

        $this->assertSame(BillingNotification::STATUS_SENT, $n->fresh()->status, (string) $n->fresh()->error_log);
        $this->assertSame(['ventas@compañía.example'], $this->destinatarios());
        $sobre = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getEnvelope()->getRecipients();
        $this->assertSame('ventas@xn--compaa-7va5a.example', $sobre[0]->getEncodedAddress(), 'el dominio viaja en punycode');
    }

    // ─── Mismo criterio en el botón y en el ticket de caja ─────────────────────────

    public function test_enviar_acepta_un_dominio_con_acentos(): void
    {
        Notification::fake();
        $invoice = $this->factura($this->cliente('ventas@compañía.example'));

        $this->actingAs($this->admin())->postJson("/finanzas/invoices/send/{$invoice->id}")->assertOk();

        Notification::assertSentOnDemand(StandardNotification::class, fn ($n, $c, AnonymousNotifiable $d) => $d->routes['mail'] === 'ventas@compañía.example');
    }

    public function test_ticket_con_correo_mal_escrito_dice_cual_es(): void
    {
        Notification::fake();
        $cliente = $this->cliente('---');
        $pago = \App\Models\Payment::create([
            'payment_method_id' => 2, 'date' => now()->format('Y-m-d H:i:s'), 'amount' => 349.0, 'receipt' => 'TKT-PRUEBA',
            'add_by' => (int) DB::table('users')->value('id'), 'paymentable_id' => $cliente, 'paymentable_type' => 'App\\Models\\Client',
        ]);

        $this->actingAs($this->admin())->postJson("/cliente/billing/payment/ticket/{$pago->id}/enviar")
            ->assertStatus(422)
            ->assertJsonPath('message', 'El correo del cliente («---») no es válido: corrígelo en su ficha para poder enviarle el ticket.');
        Notification::assertNothingSent();
    }
}
