# CONTEXTO MEGAISP — índice del mapa técnico vivo

> Desde el 2026-11-12 (#1372) este archivo es solo un índice. Antes se cargaba completo con un hook
> al arrancar, pero el hook lo cortaba a 2 KB y casi nada llegaba.
>
> - **§0 (entornos) y §1 (reglas duras)** pasaron a `CLAUDE.md`, sección «REGLAS DURAS», que sí se
>   carga completa. Ahí van corregidos tres datos viejos: contraseñas, `@can` y alcance dev→prod.
> - **El resto del mapa** se dividió en `docs/contexto/` sin cambiar el texto. Leer la sección que
>   toque ANTES de investigar el código.
> - Si algo contradice el código, el código gana: corregir la sección.
>
> Copia completa de cómo estaba antes: `docs/claude-md/contexto-megaisp-completo-2026-11-12.md`.

| § | Tema | Archivo |
|---|---|---|
| 0, 1 | Entornos y reglas duras | `CLAUDE.md` → «REGLAS DURAS» |
| 2 | Hoja de ruta (dónde vive) | `docs/contexto/02-hoja-de-ruta.md` |
| 3 | Sistema de pagos (lo más re-investigado) | `docs/contexto/03-pagos.md` |
| 4 | Otros módulos | `docs/contexto/04-otros-modulos.md` |
| 5 | Bloqueos abiertos de producción | `docs/contexto/05-bloqueos-produccion.md` |
| 6 | Personas | `docs/contexto/06-personas.md` |
| 7 | WhatsApp (dos mundos + unificación) | `docs/contexto/07-whatsapp.md` |
| 8 | Circuito CC — cómo trabaja hoy | `docs/contexto/08-circuito.md` |
| 9 | Actualizaciones de instancia (modelo PULL) | `docs/contexto/09-actualizaciones-pull.md` |
| 10 | Los dos candados del incidente del 2026-08-25 | `docs/contexto/10-candados-incidente-25-ago.md` |
| 11 | Terminal web del panel (ttyd + tmux) | `docs/contexto/11-terminal-web.md` |

## PROTOCOLO DE ACTUALIZACIÓN (para no re-investigar nunca lo mismo)

**Al CERRAR cada sesión, CC actualiza la sección que tocó**, es decir, su archivo en `docs/contexto/`:

1. Si descubriste un mapa nuevo (dónde vive un motor, qué hace un método) → agrégalo
   a la sección correspondiente. Ese conocimiento ya no se vuelve a investigar.
2. Si arreglaste un bug → registra causa raíz + fix + estado (dev/prod) en §3 o §4.
3. Si cambió un entorno, flag, ruta o convención → corrige «REGLAS DURAS» de `CLAUDE.md`.
4. Si surgió un bloqueo de prod → §5.
5. Commit selectivo de este archivo con mensaje en español: `docs(contexto): <qué>`.

**Qué NO poner aquí:** datos vivos que cambian (conteos de filas, estados momentáneos).
Eso se consulta en el momento. Aquí va solo lo estructural y estable.
