## 2026-11-19 13:32 — Mezcla a dev de todo lo terminado del Mapa de red (autorización de Irving en chat)

Orden de Irving: mezclar a dev todo lo terminado del Mapa de red para verlo en pantalla. Se hizo por tandas de 3 o 4, probando después de cada tanda. Solo dev. Cada tanda se mezcló primero en una rama `integra/*` del worktree de integración; solo se pasó a main con las pruebas en verde.

### Tandas
| Tanda | Items | Resultado |
|---|---|---|
| Presupuesto óptico de la caja | #1745, #1746, #1747 | En main (d3d432026, abf6bb6e3, a6902691e). Pasaron PresupuestoOpticoTest, CajaServicioModeloTest, los JS de plano, presupuesto y caja, y RendimientoApiTest. |
| Modo oscuro | #1799, #1811, #1812 | En main (f49dfbf5c, 1d5d5fd3f, 9abafe50b). Hubo un conflicto CSS al final de LeafletMapRed.vue entre #1799 y #1812; se resolvió conservando los dos bloques. Pasaron MapaRedAnimacionesCssTest, MapaRedLienzoJsTest, SiteInfoTest y RendimientoApiTest. |
| Estado del mapa, capa Clientes y medición | #1849, #1850, #1808, #1851 | En main (fff6eb20f, cf392c95d, 0724b8dbb, e622217ff). Pasaron MapaRedPanelOrigenGuardadoTest y RendimientoApiTest. MapaRedRegistroYPermisosTest falla igual en main desde antes; no lo causó esta tanda (registrado #1870). |
| Racks del site | #1789, #1790, #1791 | El primer intento NO se mezcló: falló MapaRedReconfigurarTextoJsTest porque faltaba la frase de `disposicion_supuesta`. Se devolvió #1790, se arregló en 8656fe2f8 y el reintento pasó las 6 pruebas. En main (8c6282eef, fe480599d, a51516ed1). |

### Verificación
- Compilación de producción en el 80 tras cada tanda con cambios de pantalla (unos 18–23 minutos cada una): todas OK.
- Prueba rápida en el 80, solo lectura, con las escrituras abortadas: /mapa-red responde 200 en claro y en oscuro, sin errores de página.
- #1808: con las capas apagadas (Clientes y luego NAPs) no queda ningún elemento de esas capas en el mapa. La prueba e2e propia no pudo entrar por el login del 80; se verificó con sesión y los ganchos de solo lectura.
- Presupuesto de la caja: la pestaña abre con la potencia esperada, el PON, el organizador, la excepción y las troncales.

### Pendientes que quedaron registrados
- #1871: en modo oscuro, los 4 botones de dibujo y búsqueda bajo Capas siguen vacíos (punto 6 de #1799). Se mandó al pool.
- #1870: la prueba de permisos del módulo está desfasada de module.json; ya existía antes. Se mandó al pool.
- #1799 queda abierto como paraguas hasta que cierren sus hijos.

Sin migraciones en estas tandas. Nada en producción.
