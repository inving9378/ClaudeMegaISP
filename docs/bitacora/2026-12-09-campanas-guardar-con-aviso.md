## 2026-12-09 10:20 — Editar campaña «no guardaba nada»: el aviso quedaba fuera de la vista

**Pedido de Irving:** probó el conmutador desde el Sandbox y solo sonó el mensaje. Luego avisó:
«las opciones no se están guardando cuando se edita una campaña… nada de lo que modifico se guarda».

### Qué pasaba

- La campaña de prueba no tenía conmutador guardado, y ninguna otra tampoco. Nadie la había
  editado desde el 28-nov.
- Reproducido con el kernel HTTP, con el usuario de Irving, dentro de una transacción que se
  deshizo. Se armó el mismo PUT que manda la pantalla: la fila de la lista + una tecla del
  conmutador.
  - Los 5 borradores de antes del 4-dic respondían **422**: «Elige hasta qué día llama (o elige
    «Diario»)».
  - La migración del 4-dic los dejó en periodo «rango» sin fecha fin, a propósito: nada llama
    cada día sin que alguien lo haya elegido.
  - Las campañas con periodo «diario» guardaban bien (200, con el conmutador).
- El aviso salía solo bajo «Hasta el día», en la columna «Cuándo llamar», fuera de la vista de
  quien estaba en el conmutador. El botón «Guardar cambios» no decía nada, así que parecía que
  no guardaba.

### Qué se cambió (rama `fix/campanas-guardar-con-aviso`)

- `resources/js/components/module/cobranza/erroresFormulario.js` (nuevo):
  - `primerMensaje()`: da el primer aviso del 422.
  - `llevarAlError()`: lleva al primer campo con `aria-invalid="true"`. Si no hay, al aviso
    general y, al final, a cualquier error en rojo. Pone el cursor si es un campo.
- `CobranzaCampanas.vue`, diálogo de alta y edición:
  - El pie dice «No se guardó: <motivo>» junto a los botones.
  - Tras un 422, otro error o una tecla del conmutador sin destino, la pantalla lleva al campo.
    Respeta «reducir movimiento».
- Prueba: `node --test tests/js/erroresFormularioCampana.test.mjs`, 5/5.
- La plantilla compila con `@vue/compiler-sfc` sin errores.

### Sin cambio

- El servidor sigue pidiendo la fecha fin a los borradores «rango» sin ella. Es la decisión del 4-dic.
- Para guardar esas campañas: en «Cuándo llamar», elegir «Diario» o poner «Hasta el día».
