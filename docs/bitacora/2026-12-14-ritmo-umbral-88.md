## 2026-12-14 22:34 — Freno de cuota del circuito: umbral configurable y 88 % solo en dev (temporal)

Orden de Irving vía Cowork (autorización explícita en el chat del 14-dic), solo dev.

### ⚠️ PENDIENTE — regresar el tope a 80

**Después del reinicio semanal del plan, el 15-dic a las 22:00, regresar el umbral a 80.**
Basta con quitar la línea `CIRCUITO_RITMO_UMBRAL_SEMANA=88` del `.env` de `/var/www/megaisp` (dev), con eso vuelve
al valor por defecto de 80. Después correr:

`php artisan config:clear && php artisan route:clear && php artisan queue:restart`

### Por qué

- Desde las 20:57 la cuota semanal medida era de 81 %, arriba del freno de 80 %, y el despachador tenía el tope en 0.
  Las seis terminales quedaron sin trabajo.
- Aprobar el aviso #3037 no quitaba el freno, porque el umbral era una constante en el código. El aviso no se tocó.

### Qué cambió

- `config/circuito.php`: clave nueva `circuito.ritmo.umbral_semana` = `env('CIRCUITO_RITMO_UMBRAL_SEMANA', 80)`.
- `RitmoCircuitoService`:
  - método `umbralSemana()`, que lee esa clave dentro del rango de 0 a 100;
  - la constante `UMBRAL_SEMANA = 80` queda como valor por defecto;
  - el texto de los avisos nuevos dice qué variable subir.
- Pruebas: `RitmoCircuitoLimiteTest` y `ColaCircuitoTest` fijan el umbral en 80, porque el `.env` del 80 lo leen las
  pruebas. Hay una prueba nueva del umbral configurable: con 88, 85 % da 6 terminales y 89 % da 0.
- `.env` de dev: se agregó `CIRCUITO_RITMO_UMBRAL_SEMANA=88` al final, sin cambiar sus permisos.
- Producción no cambia: sin la variable, el umbral sigue en 80.

### La medición sí se refresca mientras trabajan las terminales

- `circuito:scheduler` (cada minuto) llama a `CuotaPlanService::actualizarDesdeVueltas()`. Esa función toma el
  último `rate_limit_event` del `.jsonl` de vuelta más reciente.
- Con la vuelta dirigida de #3044 la medición pasó de 20:57 a 22:30, todavía en 81 %.
- Límite conocido: el evento llega al iniciar cada vuelta. Dentro de una vuelta, que dura hasta 20 min, el porcentaje
  puede ir atrasado. Además, el freno solo impide tomar trabajo nuevo: lo que ya corre termina. Puede pasarse unos
  puntos de 88 antes de frenar.

### Revertir el código

`git revert -m 1 <merge>` y quitar la variable del `.env`.
