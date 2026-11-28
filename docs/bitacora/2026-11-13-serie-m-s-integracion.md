## 2026-11-13 21:58 — Integración de la serie M-S del rediseño del site (#1397–#1405) y de la Fase D (#1334)

**Orden de Irving en sesión (13-nov):** «integra tú la serie M-S», y después «mergea tú #907 y #1334».
Solo dev, sin escrituras en producción.

### Serie M-S → main

- **Cómo se hizo:** rama `integra/serie-m-s` desde main (98669f298), en un worktree propio. Llegó a main
  por avance rápido (9abbbbbc5), así que cada item conserva su propio commit de mezcla:
  - M-S1 #1397 `f91d35c86`
  - M-S2 #1398 `758b054b7`
  - M-S4 #1400 `544bd72b4`
  - M-S3 #1399 `0e2d6f9e0`
  - M-S3 F2 #1404 `bbda8884e`
  - M-S3 F3 #1405 `bac1130ac`
  - M-S5 #1401 `884bbd1e1`
  - M-S6 #1402 `56e6f076c`
  - M-S0 #1403 `b560423f8`
- **Choques resueltos** (son los mismos que anticipó la guardia, `2026-11-13-item-1403.md`):
  - `routes.php`: se conservan todos los bloques de rutas.
  - Imports de `SiteConfiguration.vue`: la pestaña Información nueva (M-S1) reemplaza a `SiteComponent`, y M-S6 suma `MaterialSite`.
  - `PermisosEscrituraTest`: la cuenta queda en 70 rutas que escriben, y todas devuelven 403 a quien solo ve.
- **Verificación:**
  - Compilación de los componentes Vue y JS tocados y `php -l` de los PHP, sin errores.
  - Pruebas por nombre en `megaisp_test`, en un solo proceso: SiteInfo, SiteRejillas, EnrutadorRejillas, SiteTroncales, EquipoCatalogo, EquiposCatalogoAdmin, AcercamientoEquipo, MapaRedAcercamientoJs, MaterialSite y PermisosEscritura. Todas en verde.
  - Las 6 migraciones ya estaban aplicadas en dev desde sus ramas (`migrate`: nada pendiente).
  - Permiso nuevo `mapa_red_equipos_catalogo_manage`, solo para los roles base. Se corrió `permission:cache-reset`.
  - El watch del puerto 80 recompiló sin errores.
- **Compuerta de rendimiento (#1320)**, `RendimientoApiTest`, antes (main) → después:

  | Medida | Antes | Después |
  |---|---|---|
  | configuracion_site | 60 consultas · 107.5 KB | 60 consultas · 119.7 KB |
  | projects | 3 consultas · 5,179.8 KB | 3 consultas · 5,199.4 KB |
  | buscar | 8 | 8 |
  | ficha | 3 | 3 |
  | trazo | 5 (falla) | 5 (falla, #1371) |

  El peso sube porque M-S3 agrega a cada puerto 6 columnas (conector, transceiver, estado, vista y posición) y a cada equipo su modelo, y viajan aunque estén vacías. Está dentro de la tolerancia, pero es peor que la línea base. **Decisión pendiente de Irving:** aceptarlo o recortar los campos vacíos.
- **Cierres:**
  - Quedan completados 8 items.
  - #1401 queda como paraguas hasta que termine M-S5b (#1407). Se soltó #1407 porque sus dependencias ya están en main.
  - El cierre de #1405 generó #1435: 4 preguntas sobre la pantalla del catálogo, que se le pasaron a Irving para ratificar.
- **Fuera de esta integración:** la subserie M-S7 (#1412 y siguientes), que las terminales siguen construyendo.

### #907 (UNI-T I5) — no se mezcla

Su rama, de un solo commit del 26-oct, agrega `IncentivoCompatibilidadService` con el interruptor
`compatibilidad_i5` dentro del bono semanal. Main ya tiene esa función desde el 27-oct (#1056,
b04bdce2f y b3e2741d2): `IncentiveCompatibilityService`, con el interruptor `bono_semanal_compat_i5`.
Mezclarla duplicaría el servicio, y con los dos interruptores encendidos el bono se ajustaría dos
veces. Se le consultó a Irving.

### #1334 (Fase D de #1330)

Se mezcla sobre main ya con la serie M-S. Las pruebas y el resultado se agregan abajo.

Resultado de #1334:
- La mezcla sobre main, que ya incluía la serie M-S, quedó limpia (`9f90f4d1e`) y compila.
- Pruebas por nombre en un solo proceso: DisposicionCajaServicio, DisposicionSite, DisposicionLienzoSite, PermisosEscritura (70 rutas) y RendimientoApiTest. Pasan 29 de 30; la única falla es `trazo`, con 5 consultas, igual que en main (#1371).
- Rendimiento igual que con la serie M-S: configuracion_site 60 consultas · 119.4 KB, projects 3 · 5,199.6 KB. La Fase D no toca ninguna carga medida.
- Queda abierta la pregunta de su bitácora: ¿«Deshacer» en las fases A, B y D, o en ninguna?
- Con #1334 cerrado se libera #1377 (mufa).
- #907 se cerró como entregado por #1056. Su sub-item #971 se colgó de #1056 para rehacerlo sobre el motor único.

## 2026-11-13 22:10 — Decisiones de Irving tras la integración

- **#1405 / #1435:** ratifica las 4 respuestas recomendadas, que coinciden con lo construido: CRUD completo, permiso `mapa_red_equipos_catalogo_manage` solo para los roles base, tablas existentes y solo desactivación lógica. #1435 queda cerrado.
- **Compuerta de rendimiento:** acepta el aumento de configuracion_site, de 107.5 a 119.7 KB con las mismas 60 consultas. Nueva línea base: 119.7 KB.
- **#1334:** sin «Deshacer» en la caja de servicio, igual que en el site (B) y en el rack (A).
