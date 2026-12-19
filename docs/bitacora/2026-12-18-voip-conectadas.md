## 2026-12-18 — Grupos de timbrado decía «sin teléfono conectado» a extensiones que sí tenían teléfono

**Qué se veía.** En VoIP → Grupos de timbrado, los miembros salían en gris («sin teléfono conectado (no le
va a timbrar)») aunque su teléfono estuviera registrado. Lo mismo en Extensiones («Desconectada», aunque el
modelo del equipo sí salía) y en el «Diagnóstico» de Troncales («conectados 0 de N ✘ nadie puede contestar»).

**Causa.** `AsteriskProvisioningService::conexiones()` junta los contactos vigentes de `ps_contacts` en un
arreglo con la extensión de llave. PHP vuelve entera una llave como «1001», así que la lista salía
`[1001, ...]` (número). Grupos y Extensiones la comparan con `includes()` y el Diagnóstico con
`in_array(..., true)`, los dos estrictos, contra el número de la extensión, que es texto («1001»): nunca
coincidía. El modelo del equipo sí salía porque se busca como llave de objeto, que no distingue. Venía así
desde el 12-nov (9e8b62a54). Campañas → grupo nuevo ya convertía a texto y no tenía el problema.

**Arreglo.** `conexiones()` devuelve la lista en texto (`array_map('strval', ...)`). No cambia el
frontend: con la lista en texto, las pantallas que ya estaban comparan bien.

**Pruebas.** `tests/Feature/VoIP/ConexionesTelefonosTest.php` (4): la lista en texto, el JSON de
`/voip/grupos-timbrado/estados` y `/voip/extensiones/estados`, y el conteo del Diagnóstico por grupo, con un
contacto vencido que no cuenta. `ps_contacts` es TEMPORARY en la base de pruebas; números sintéticos. Las 4
fallaban antes del arreglo (llegaba `8801` como número). También pasan `DiagnosticoLlamadasTest` y
`DiagnosticoPlanEntradaTest`.

**En dev** no había ningún teléfono registrado al momento, así que en pantalla solo se pudo ver la lista
vacía; la comparación se probó con las pruebas de arriba.
