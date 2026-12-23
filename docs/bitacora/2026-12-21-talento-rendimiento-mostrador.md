## 2026-12-21 — Talento › Rendimiento de Mostrador

**Qué pidió Irving:** un apartado en Talento para ver cuántas llamadas contesta cada quien y el rendimiento de Mostrador.

**Qué hay:** `/talento/mostrador` (permiso `talento.mostrador.view`, por migración a super-administrator y DESARROLLADOR).
Por persona: contestadas, perdidas, hechas, tiempo al teléfono, con ticket, puntos, cobrado, tickets y calificación;
al tocar a alguien, su día por día y sus llamadas (con grabación si tiene `voip.grabaciones.escuchar`); y a qué
día y hora entran las llamadas. Solo lee: las llamadas salen de la central (`HistorialLlamadasService`) y los puntos
son los mismos que paga la semana (`LlamadasAtendidasService`).

**Encontrado de paso:**
- «Mi panel» no sumaba los puntos por llamadas en unidades y cuota (752a6513d).
- `payments` no tenía índice por quien captura el pago: esa consulta tardaba ~2.1 s (migración `idx_payments_add_by_created_at`).
- El menú de Talento no sale de `module.json`: es `resources/views/module-sidebar/talento.blade.php`, a mano. El enlace no
  aparecía; ya está, con prueba.
- El tema (`.tc-wrap`) pinta `.btn-outline-secondary` de gris sólido y no se distingue la opción elegida: la pantalla usa su propio selector.

**A saber:** las llamadas que contesta una extensión sin usuario ligado en VoIP › Extensiones no le cuentan a nadie; la
pantalla lo avisa con el número de extensión.

## 2026-12-21 — Diseño de tablero (impeccable)

Irving pidió que se viera «como un dashboard de verdad» antes de pasarla a dev.

- **Panel de llamadas** arriba, azul oscuro en claro (en oscuro, del color de las demás tarjetas): cuántas contestó Mostrador
  de las que entraron, en qué acabaron las demás y la gráfica por día u hora con esos mismos colores.
- **Contra el tramo anterior** del mismo largo (`?comparar=1`, `RendimientoMostradorService::tramoAnterior()`): si el periodo va a
  la mitad, se compara hasta la misma hora. Se pide aparte para no retrasar la pantalla; si falla, solo faltan las flechas.
- **Cada persona**: barra de contestadas y perdidas, foto si tiene, trofeo a quien más contestó. Su detalle trae gráfica por día.
- **Modo oscuro**: `dark_mode.scss` pintaba de blanco todos los `span`; `.talento-mostrador` quedó exceptuado, como otros tableros.
- Colores validados (daltonismo y contraste) en blanco, `#1a1a1a` y `#151d2e`; revisada en 1440, 1280, 820 y 390 px, y sin
  llamadas, sin central, sin gente y con error.

## 2026-12-22 — Pasteles y sincronía con las reglas de desempeño

Irving pidió que lo que contestó Mostrador fuera un pastel y que la pantalla se sincronizara con las reglas de
desempeño, con 5 estrellas que se llenen según el puntaje. Eligió los dos pasteles.

- **Dos pasteles**: «Quién contestó» (hasta tres personas con su color por orden de nombre; si son más, las tres que más
  contestaron y el resto juntas) y «En qué acabaron». Colores validados (daltonismo y contraste) en `#151d2e` y `#1a1a1a`.
- **Contra su regla de desempeño** (`AvanceContraReglaService`, solo lee): cada persona de Mostrador con la regla de su
  puesto, elegida y contada igual que el cierre del sábado (`TalentoWeeklyRuleEvaluationService`): llamadas de grupo,
  pagos capturados y atención contra el mínimo del bono de atención. Semana en curso, semana pasada (lo que decidió el
  cierre, con su dinero) y rango (al ritmo del mínimo semanal, y cuántas semanas cerradas cumplió).
- **Puntaje y estrellas**: promedio de qué tanto llega a cada mínimo de su regla (cada uno hasta 100); 100 = 5 estrellas.
  Sin regla no hay puntaje. En el detalle de la persona, sus semanas evaluadas.
- Pruebas: `MostradorContraReglaTest` (5), `ReglaMostradorCorteSemanaTest` (1), más `RendimientoMostradorTest`,
  `LlamadasAtendidasTest`, `EncuestaAtencionTest`, menú, iconos y las de JavaScript: todo en verde.

**Encontrado de paso:**
- La regla «Mostrador» contaba los pagos por días completos de sábado a sábado: el pago capturado un sábado le contaba
  en dos semanas seguidas. Ahora usa el corte de las 18:00 (`fix/regla-mostrador-corte-semana`, con prueba).
- `LlamadasAtendidasService` guarda 60 s en memoria lo que lee de la central; en las pruebas pasaba de una a otra.
  La prueba nueva la limpia al empezar.
- `ReglaDePagoPorPuestoTest` ya fallaba en main (2 de 8), sin relación con esto: en la base de pruebas
  `TECNICO_PLANTA` tiene `test.script.ejecutar` (se lo da a propósito la migración `2026_08_04_205645`, y la prueba espera
  los mismos permisos que `TECNICO`), y no hay ningún tipo de orden de trabajo, así que la tarea sintética no cuenta.

**A saber:** en dev ninguna regla de desempeño es del puesto Mostrador (solo «Tecnico PI»), así que la sección dice
«Nadie de Mostrador tiene regla de desempeño» hasta que se cree una en Reglas de desempeño.
