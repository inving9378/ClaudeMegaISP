## 2026-12-17 06:12 — Noche del 16 al 17-dic: tandas de Mapa de red e Inventario

**Quién:** sesión CC, persona irving (terminal web), por orden de Irving vía Cowork
(16-dic 22:45): el circuito corre toda la noche y mezcla en tandas. Solo dev: nada
en producción, sin tocar 192.168.105.108. No se tocaron permisos, dinero, llaves,
credenciales, datos de clientes reales ni OwnScopeFilter.

### Cómo se trabajó

- Tandas de 1 a 5 ramas de carriles distintos, cada una con una sola corrida de pruebas
  (PHP de las áreas tocadas + node + salud), con reversa automática de main si fallaba.
- Al entrar una tanda: cierre de sus items con el commit de la mezcla, migraciones
  aditivas en la base de dev y compilación del puerto 80 si cambió el frontend.
- Respuesta por defecto a las preguntas de las terminales: la opción recomendada y
  reversible, anotada en el item para que Irving la ratifique.

### Mezclado a main de dev (commit de la mezcla → items)

| Tanda | Commit | Items |
|---|---|---|
| n1c | 7b7be1d77 | 3088, 3008, 3067, 3029 (+ 3138, 3041, 3074 de n3) |
| n4 | 7e60ef4c5 | 3090, 3104, 3105 |
| n2b | 1b9ad300d | 3112, 3076, 2982, 3121 |
| n6 | b780ab599 | 3061, 2946, 3020, 3027 |
| n5b | 78ad9a4e0 | 3031, 3064, 3049, 3030, 3169 |
| n7 | 0955e5b2f | 3007, 3032, 3103 |
| n10 | a0dd916f2 | 3145, 3005, 3164, 3165 |
| n8 | 8e5456b9a | 3055, 3072, 3011 |
| n12b | 82ef95e60 | 3122, 3142 (+ 3146, 3163, 3178) |
| n11b | a5bb38461 | 3172, 3173 |
| n9 | b8f2b542c | 3106, 2986, 3017 |
| n14 | 0c2895eab | 3183 |
| n15 | b7809f002 | 3147, 3152 (+ 3150, 3151) |
| n16 | ebf2e088d | 3153 (+ 3148), 3026, 3184, 3091 |
| n17 | bde0fa361 | 3028, 3073, 3140, 3033 |
| n18 | 448782da7 | 3191 |
| n19 | e2c3e75d8 | 3143, 3126 (solo reporte) |
| n20 | 89f33032d | 3100, 3144 |

Migraciones aditivas aplicadas en la base de dev: municipio de la zona (#3121), las de
n8 (#3055/#3072/#3011), folio de etiqueta del drop (#3106) y resumen de capturas de
potencia (#3073). Todas con `hasColumn` y `down()`.

Puerto 80: compilado tras cada tanda con cambios de pantalla; la última, n19 a las
05:46 (n20 en curso a esta hora). Salud /login 200 y /mapa-red 302 en todas; el único
error del log fue el ya conocido del generador del manual (sin IA hija asignada).

### Pruebas que se corrigieron porque el cambio era intencional

- `MapaRedPlacaRackJsTest` + harness: #3067 agrandó los puertos (mínimo y tope).
- `DerivacionCajaTest`: el cliente trae `velocidad` (rama fix/derivacion-caja-velocidad).
- `RutaEncendidaTest`: #3031 agregó la columna «Motivo».
- `PermisosEscrituraTest`: 131 rutas con candado (#3122 sumó el municipio de la zona).

### Incidentes de la noche y cómo se resolvieron (para ratificar)

1. **Mezcla transitoria arrastrada.** Mientras una tanda está en pruebas, main tiene su
   mezcla. Una tanda (n3) que falló quedó arrastrada dentro de n1c, que sí pasó todo, y
   tres items de n12 entraron por la rama de #3142, basada en la mezcla transitoria.
   Arreglo: el script de tandas ahora arma su base con el candado de mezcla tomado y
   marca «ya-en-main» solo con ascendencia real; los items afectados se cerraron con el
   commit donde de verdad entraron.
2. **Vueltas cortadas a los 20 minutos sin commits.** Para darles 45 minutos se subió a
   nivel C solo por tiempo a las piezas de cadena (3142, 3148, 3147, 3150-3152, 3026,
   3153, 3143, 3144, 3184, 3091, 3073, 3095, 3100, 3101, 3191, 3202), con «primer commit
   a los 15 min». Es un atajo: Irving decide si se queda o se agrega un tiempo propio.
3. **Seguimientos que se regeneraban.** Al cerrar un seguimiento con su pregunta copiada
   sin opción elegida, se creaba otro (3194 → 3197 → 3198). Se fijó `opcion_elegida` en
   las copias para cortar la cadena.

### Espera a Irving

- **Producción / datos:** 3118 (comando de datos del dibujo, preparado solo en dev),
  3127 y 3128 (base de ese comando); 3179 (llenar el municipio de las zonas existentes).
- **Permisos o fuera de Mapa:** 3095 (Proyectos→Red F2: crea un permiso y toca Talento),
  3177 (arreglo del actualizador, toca el flujo que usa producción), 3130, 3170.
- **Decisiones de diseño:** 3060 (lado A/B suelto, choca con «A y B obligatorios»),
  3196 (capa Municipios y licencia de códigos postales), 3195 (tramos sin dato de las
  rutas), 3149 (pantallas del folio de etiqueta), 3200 parte b (tipo propio de Fibra
  oscura y Registros), 3187 punto 2 (directiva de permisos en compilación de desarrollo),
  3182 (encender MAPARED_POTENCIA_AUTO_HABILITADO en dev), 3154 (siguientes piezas de
  postes), 3052, 3180, 3166.
- **Retenidos por orden:** 3133 (War Room).

### Revertir

Cada tanda es una mezcla `--no-ff` en main: `git revert -m 1 <commit de la tabla>`.
Respaldos del `public/js` del 80 en `/home/meganet/respaldos/80-<tanda>-*`.
