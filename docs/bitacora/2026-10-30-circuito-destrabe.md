## 2026-10-30 12:10 — Circuito: destrabe de cadenas para que las terminales tengan trabajo

Pedido en sesión: que las terminales avancen. Con el tope ya en 6 (ver
`2026-10-30-circuito-paralelismo.md`), el despacho seguía en 0: 58 candidatos frenados por
dependencias de items fuera del pool. Todo en DEV, solo estado del roadmap y ramas locales; nada en
producción, ningún merge manual.

**Diagnóstico.** Se siguieron `depende_de` y los sub-items de cada paraguas hasta las hojas reales.
El #865 (A2b) frenaba 25 candidatos y el #883 (D2) 19; luego vienen #943, #957, #894, #972/#973,
#981/#982, #971, el CRM #554 (#963/#964/#965), #647, #703, #616 y #489.

**Acciones**
- **#865 cerrado** (paraguas). Sus sub-items #938 a #942 están completados y sus merges
  (37c1b369, 5e5dc424, 5cb8a196, f317d84d) ya están en main. `verificarCierre` lo había rebotado el
  26-oct por una rama heredada sin commits propios (main..rama = 0). Se marcó
  `sin_merge_esperado` con esa justificación y se anotó en su log. Liberó a #878, #902, #914, #915,
  #921 y #926.
- **#883, #957, #894 y #943 metidos al circuito** (`SeguimientoItemService::meterAlCircuito`, autor
  `irving:sesion-claude-code`). A cada uno se le dejó una respuesta en `roadmap_item_respuestas` con
  el commit que hay que traer sobre main y la instrucción de poner su interruptor en
  `config/unificacion.d/` (commit 099dc5492). Resultado: #894 → 4dfed4de y #957 → 4aa137ed, ambos ya
  en main; #883 y #943 seguían trabajándose al escribir esto.
- **#989**: se registró `depende_de=[988]` y se le quitó el freno de JARVIS. Dio 3 vueltas vacías
  porque necesita la tabla y el driver de #988 Fase 3, que siguen en otra sesión. Ahora el despacho
  lo marca «Esperando a #988» y no lo reparte.
- **#647**: `sin_merge_esperado` (sustituido). Su pestaña vivía en `flotas.blade.php`; con servicio
  activo el portal monta las pantallas del panel (#654 F3, #657) y #966 retiró la página vieja.
  **#648 NO se liberó**: trabaja sobre la misma página vieja; queda pendiente de decidir si se
  cancela.
- **#921 reabierto**. Al cerrarse a las 11:58 anotó `merge_commit` 89712d64, que es el merge de
  #914. Su commit real (d7e479061, «Mi día» con tareas generales tras `mi_dia_tareas`) se hizo con
  HEAD suelto y solo quedó en `circuito/bitacora-rescate-20261030-115807-wt-3`. Se creó
  `circuito/item-921-mi-dia-tareas` en ese commit (mergea limpio), se limpió el `merge_commit`
  falso y se metió al circuito con la instrucción de escribir la prueba que faltó.

**Bug de fondo → item #1013 (B, en la bandeja).** `MergeRunner::performMerge()`: si la rama del
item ya está contenida en main, anota el HEAD de main como `merge_commit`, aunque la rama sea
heredada y no traiga trabajo del item. Ya pasó con #980 (27-oct, lo corrige #1008) y con #921 (hoy).
Auditoría solo-lectura de los completados desde el 1-oct con `merge_commit` de otro item: #693, #698
y #700 están bien (`git cherry`: todo en main vía #868); #939 también (su contenido lo entregó
#938); quedan por revisar #106, #588 y #968.

**Lo que sigue frenado y solo Irving destraba**
- Merges nivel C: #878, #963, #964 y, cuando termine, #943.
- #1008 (J4 F1 a main) → libera #981/#982. #973/#972: aprobar la matriz de permisos B2 (3 preguntas
  abiertas). #971: partir en F2a/F2b/F2c. #965: partir a mano o subir el límite de profundidad.
- Decisiones en la bandeja: #561, #992, #993, #994, #997, #998, #1002, #1005 y #1013.
- `aprobado_revisor` (#117, #573, #626, #996, #1000): solo se despachan con el revisor encendido, y
  la llave de la API de Claude es inválida desde el 21-oct. Hay que aprobarlos directo.
- Insumos: #616 (credenciales de Firebase), #489 (validar el Paso 1, #488).
- Tope por módulo: Talento admite 2 a la vez (`paralelo_mismo_modulo=2`) y casi todo UNI-T es
  Talento; por eso #921 espera turno.
