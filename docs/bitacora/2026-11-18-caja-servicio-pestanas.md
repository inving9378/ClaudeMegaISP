# Caja de servicio · pestañas S3, S4, S5 y S7 — integradas por la guardia (18-nov)

## 2026-11-18 18:49 — Integración (orden de Irving 16:25; Mapa de red por delegación)

- **S3 (#1698) Información, S4 (#1699) Charola, S5 (#1700) Splitters y clientes, S7 (#1702) Zona y clientes:** trabajadas contra el contrato de vista y la fixture ficticia, cada una en sus archivos.
- **Pruebas por nombre, en verde:**
  - `MapaRedCajaInformacionJsTest`: 3.
  - `MapaRedCharolaCajaJsTest`: 6.
  - `MapaRedSplitterCajaJsTest`: 4.
  - `MapaRedCajaServicioJsTest`: 5.
  - `ZonaCajaServiceTest`: 4.
  - `PermisoCajaAccionTest` (nueva): 2.
  - `CajaServicioModeloTest`: 4.
  - `PermisosEscrituraTest`: 5, con 92 rutas.
  - `RendimientoApiTest`: 6 (compuerta #1320).
- **Navegador del 8081 con la fixture ficticia en memoria, en escritorio y a 390 px:**
  - las 5 pestañas abren;
  - la Charola dibuja buffers TIA, cables curvos, la manga de 0.10 dB, la X roja del corte, el PLC 1:8 y el cliente con «D1Z25C2:6.1»;
  - Zona y clientes respeta «no se declara caída» si la fuente falla.
- **Defecto encontrado y corregido (afectaba a S1 en main):** los permisos por acción de la caja no se aplicaban.
  - **Causa:** el comodín `/mapa-red/**` de `mapa_red_view` también cubre las rutas de la caja, y CheckRoutePermission las deja pasar con cualquiera de los dos permisos. Quitarle a un rol una acción en Roles no la bloqueaba.
  - **Arreglo:** `PermisoCaja::puede` (admin, desarrollador y superadministrador pasan, como `PermisoMedicion`) ahora se revisa en cada acción, en la zona y en Encender. Lo cubre `PermisoCajaAccionTest`.
- **Rutas de S7** (zona, encender y «Ver caja» del cliente): las agregó la guardia en `routes.php` y `route_permission.php`, porque S7 no tocaba archivos compartidos.
- **Pendiente para S9:** hay dos caminos para «Encender», la acción de S1 por salida y el de S7 por cliente. Hay que unificarlos. Los dos solo registran la orden y respetan el candado de red.
- Revertir: `git revert -m 1` del merge de cada item.
