# Tanda noche1: R4 (#1713), F2 (#1733) y S11-a (#1744) — integrada por la guardia (18-nov)

## 2026-11-18 19:27

- **Pruebas por nombre, en verde:**
  - `EvidenciaBloqueoCierreTest`: 3.
  - `EvidenciaRevisionTest`: 7.
  - `EvidenciaRevisionR2Test`: 6.
  - `FotoComunServiceTest`: 2.
  - `FotosPrivadasTest`: 2.
  - `MapaRedPresupuestoCajaJsTest`: 5.
  - `RendimientoApiTest`: 6 (compuerta #1320).
- **R4:** el bloqueo de cierre queda APAGADO por tipo de orden. Si la revisión falla, no frena el trabajo de campo.
- **F2:** el servicio común (leer EXIF, reducir a 1600 px, marca de agua) aplica solo a las subidas nuevas.
- **Migraciones aplicadas en dev con `--path`**, seguidas de `permission:cache-reset`. En **producción NO están aplicadas**: las corre Irving con respaldo.

```
### app/Modules/Addons/Talento/migrations/2026_11_18_210000_create_talento_evidencia_cierre_autorizar_permiso.php
2026_11_18_210000_create_talento_evidencia_cierre_autorizar_permiso ........  
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'talento.evidencia_cierre.autorizar', '2026-11-18 19:27:36', '2026-11-18 19:27:36')  
### database/migrations/2026_11_18_210000_add_bytes_exif_a_fotos_item_1733.php
```
