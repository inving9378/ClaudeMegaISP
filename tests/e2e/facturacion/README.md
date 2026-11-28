# Humo de navegador de Facturación (#1774)

`humo-solo-lectura.e2e.mjs`: crea dos usuarios temporales (`e2e_fact_*`, borrados al terminar), uno
`super-administrator` y otro con rol `Almacen` (sin permisos de finanzas). Solo GET sobre `/finanzas/{facturas,pagos,transacciones,invoices,correcciones-pendientes}`:
el admin recibe 200 y el restringido 403 (llamada AJAX/JSON; la navegación de página completa redirige al Dashboard por la denegación silenciosa #537).
Cualquier petición no-GET (salvo el login) se aborta. No toca datos reales. **Solo dev.**

```bash
BASE=http://127.0.0.1:8081 node tests/e2e/facturacion/humo-solo-lectura.e2e.mjs   # 0 ok, 1 falla, 2 error del script
```
No correr dos copias a la vez: la limpieza de una borra los usuarios de la otra.
