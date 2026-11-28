# Mezclas a dev autorizadas por Irving — 18-nov, noche

## 2026-11-18 21:24 — Una a la vez, verificando después de cada una (arranque, regresión y banner)

- **Banner rojo de la Torre, diagnóstico:** el único archivo «desincronizado» es `PRODUCT.md`. Está sin rastrear en el checkout principal desde el 12-nov a las 13:36 y lo generó la herramienta de diseño (impeccable). No pertenece a ninguna rama ni se tocó. La Torre cuenta cualquier línea de `git status`; las mezclas no lo empeoraron (siguió en 1).
- **#1778 (`65b119d80`):** las 2 rutas de Clientes sin filtro ahora exigen `client_view_client`, que ya tienen todos los roles que las usan.
  - `RutasAuxiliaresPermisoTest`: 3 en verde.
  - `CheckRoutePermissionUsuarioSinAdminTest`: 2 en verde.
  - Se retiró `ClientControllerTest` por obsoleto: usaba `App\Services\UserAuthenticator`, que ya no existe.
- **#1774 (`749ec07f4`):** prueba de navegador de humo, de solo lectura, para Facturación. Sin código de la app.
- **#1768 (`3ba285d97`):** lista blanca de rutas públicas en `config/public_routes.php`. Está vacía, así que no cambia el comportamiento.
- **Fotos F3, F5, F6 y F7:** #1734 (`9dc760ef3`), #1736 (`ae2812b62`), #1737 (`bf60a95b8`) y #1738 (`eed7e287e`).
  - Pruebas en verde:
    - `HoraCapturaTelefonoTest`: 3.
    - `FotoParaIaTest`: 2.
    - `FotoComunServiceTest`: 2.
    - `FotosPrivadasTest`: 2.
    - `EvidenciaRevisionTest`: 7.
    - `EvidenciaIaTest`: 7.
  - Migración de F3 aplicada en dev. **En producción, sin aplicar:** `ALTER TABLE talento_work_order_media ADD hora_dispositivo_sospechosa TINYINT(1) NOT NULL DEFAULT 0;` Respaldo previo de la tabla.
  - #1736 sigue abierto como paraguas de #1754 (F5b: la app reduce la foto de la inspección).
