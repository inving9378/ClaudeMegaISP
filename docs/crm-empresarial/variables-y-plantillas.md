# Variables y plantillas

Catálogo en `Services/RegistroVariablesDocumento.php` (`VARIABLES`). Sintaxis en plantillas Markdown:
`{{grupo.campo}}`. Una variable desconocida o sin dato se reporta como *faltante* y no se emite.
Tipos: `texto`, `fecha`, `moneda`, `numero`, `imagen`.

| Grupo | Variables |
|---|---|
| `cliente` | razon_social, nombre, rfc, regimen_fiscal, domicilio, representante, cargo_representante, telefono, correo |
| `servicio` | nombre, velocidad, ancho_banda, tipo_enlace, ip_publicas, sla_disponibilidad, tiempo_respuesta, plazo_instalacion, direccion_instalacion, precio_mensual (moneda), precio_instalacion (moneda), precio_penalizacion (moneda) |
| `documento` | folio, fecha, ciudad, vigencia_dias, vigencia_meses |
| `meganet` | razon_social, rfc, representante, domicilio |
| `firma` | cliente, meganet (imagen) |

Plantillas: pantalla `/crm-empresarial/plantillas-markdown` (importar, vista previa, emitir) y
`ValidadorPlantillaDocx` para DOCX. Las emisiones quedan en `documento_emisiones`.
