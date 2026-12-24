# 2026-12-21 · Páginas sin colores tras dividir app.js por módulo

## Qué pasó
Desde la división de `app.js` (hoy, `fa591bfd2`) cada página baja solo lo suyo. Los estilos que una página definía en
su `<style>` sin scope y otras usaban ya no les llegan. Se vio al abrir el Sandbox de Campañas: el cajón y las tarjetas
salían transparentes. No llegó a producción.

## Qué páginas y qué se hizo
Se buscaron con un script todas las clases y variables definidas solo en un `<style>` sin scope y usadas en una página
que no lo carga.

| Páginas | Estaba en | Ahora en |
|---|---|---|
| Sandbox y Config. VoIP de Campañas, IA de VoIP | `CobranzaCampanas.vue` | `cobranza/campanas.css`, lo importa cada página |
| Panel de documentos de Flotas | `FleetVehicleShow.vue` | `flotas/flotas-tarjetas.css` |
| Formas de pago y tres listas de Vendedores (`.error-message`) | `UserAdd.vue` | `resources/sass/app.scss` |
| Aviso de versión nueva (`.release-notes`) | `ReleasesDescription.vue` | `resources/sass/app.scss` |

`tests/Unit/EstilosPorModuloTest.php` falla si una página usa los de Campañas o Flotas sin importarlos. La regla quedó
en `CLAUDE.md`, «Frontend».
