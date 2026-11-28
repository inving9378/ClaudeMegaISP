# Tanda backend: S10 (#1706), R2 (#1711), R3 (#1712) y F1 (#1732) — integrada por la guardia (18-nov)

## 2026-11-18 19:06 — Integración

- **Conflictos resueltos por la guardia:**
  - `MapaRed/routes.php`: las rutas de S10 y las de S7 van una tras otra.
  - `EvidenciaRevisionService::REGLAS`: R2 y R3 quedan unidas en una sola lista.
- **Corrección de la guardia:** S10 no revisaba el permiso de cada acción, igual que S1. Ahora sus 6 endpoints usan `PermisoCaja::puede` con `presupuesto.view`, `presupuesto.editar` o `declarada.crear`.
- **Pruebas por nombre, en verde:**
  - `PresupuestoOpticoTest`: 6.
  - `EvidenciaRevisionR2Test`: 6.
  - `EvidenciaIaTest`: 7.
  - `EvidenciaRevisionTest`: 7.
  - `FotosPrivadasTest`: 2.
  - `PermisoCajaAccionTest`: 2.
  - `PermisosEscrituraTest`: 5, con 97 rutas.
  - `RendimientoApiTest`: 6 (compuerta #1320 sin empeorar).
- **Migraciones aplicadas en dev con `--path`**, seguidas de `permission:cache-reset`. En **producción NO están aplicadas**: las corre Irving con respaldo, con `php artisan migrate --path=<archivo>` y después `permission:cache-reset`.

```
### app/Modules/Addons/MapaRed/migrations/2026_11_18_170000_add_disk_to_mapared_fotos.php
⇂ alter table `mapared_fotos` add `disk` varchar(30) not null default 'public' after `thumb_path`  
### app/Modules/Addons/MapaRed/migrations/2026_11_18_210000_crea_permisos_presupuesto_caja_mapared.php
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'mapa_red.caja.presupuesto.view', '2026-11-18 19:05:38', '2026-11-18 19:05:38')  
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'mapa_red.caja.presupuesto.editar', '2026-11-18 19:05:38', '2026-11-18 19:05:38')  
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'mapa_red.caja.declarada.crear', '2026-11-18 19:05:38', '2026-11-18 19:05:38')  
### app/Modules/Addons/MegaFamilia/migrations/2026_11_18_170100_crea_permiso_fotos_cierre_ver.php
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'fotos_cierre_ver', '2026-11-18 19:05:45', '2026-11-18 19:05:45')  
### app/Modules/Addons/Talento/migrations/2026_11_18_200000_create_talento_evidencia_ia_usos.php
2026_11_18_200000_create_talento_evidencia_ia_usos .........................  
⇂ create table `talento_evidencia_ia_usos` (`id` bigint unsigned not null auto_increment primary key, `mes` varchar(7) not null, `origen` varchar(12) null, `orden_id` bigint unsigned null, `media_id` bigint unsigned null, `tipo` varchar(30) not null, `modelo` varchar(80) null, `tokens_input` int unsigned not null default '0', `tokens_output` int unsigned not null default '0', `costo_usd` decimal(10, 6) not null default '0', `created_at` timestamp not null default CURRENT_TIMESTAMP) default character set utf8mb4 collate 'utf8mb4_unicode_ci'  
⇂ alter table `talento_evidencia_ia_usos` add index `teiu_mes_tipo_idx`(`mes`, `tipo`)  
⇂ alter table `talento_evidencia_ia_usos` add index `teiu_orden_media_idx`(`origen`, `orden_id`, `media_id`)  
### app/Modules/Addons/Talento/migrations/2026_11_18_200100_create_talento_evidencia_documento_permiso.php
2026_11_18_200100_create_talento_evidencia_documento_permiso ...............  
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'talento.evidencia_documento.view', '2026-11-18 19:05:52', '2026-11-18 19:05:52')  
⇂ insert into `permissions` (`guard_name`, `name`, `updated_at`, `created_at`) values ('web', 'talento.evidencia_ia.view', '2026-11-18 19:05:52', '2026-11-18 19:05:52')  
### database/migrations/2026_11_18_200000_add_longitud_onda_y_hash_a_talento_work_order_media.php

```

- La IA de visión (R3) queda con su interruptor general apagado. Las fotos nuevas de Mapa de red y de los cierres de la app vieja van al disco privado (F1). El comando para copiar las públicas existentes NO se corrió.
