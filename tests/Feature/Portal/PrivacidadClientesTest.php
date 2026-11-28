<?php

namespace Tests\Feature\Portal;

/**
 * Aviso de privacidad para clientes (25-nov-2026): Google Play lo pide para la app «Mi Meganet», con la sección para
 * pedir que se borre la cuenta. Se abre sin sesión.
 */
class PrivacidadClientesTest extends PortalTestCase
{
    public function test_el_aviso_se_abre_sin_sesion_y_explica_como_borrar_la_cuenta(): void
    {
        $this->get('/legal/privacidad-clientes')
            ->assertOk()
            ->assertSee('Aviso de privacidad para clientes')
            ->assertSee('id="eliminar-cuenta"', false)
            ->assertSee('Cómo borrar tu cuenta del portal y de la app')
            ->assertSee('OpenPay')
            ->assertSee('no usa tu ubicación', false);
    }
}
