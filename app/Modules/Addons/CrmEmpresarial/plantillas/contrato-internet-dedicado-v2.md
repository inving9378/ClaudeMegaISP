# Contrato de Prestación de Servicio — Internet Dedicado Empresarial v2.0

> **BORRADOR SUJETO A REVISIÓN JURÍDICA.** Ninguna plantilla de contrato se publica ni se usa con clientes reales sin esa revisión.

**Folio:** {{documento.folio}}  
**Lugar y fecha:** {{documento.ciudad}}, {{documento.fecha}}

## Declaraciones

**I. Declara el prestador** ({{meganet.razon_social}}, RFC {{meganet.rfc}}) que es una sociedad legalmente constituida, con domicilio en {{meganet.domicilio}}, representada por {{meganet.representante}}, y que cuenta con la infraestructura necesaria para prestar el servicio.

**II. Declara el cliente** ({{cliente.razon_social}}, RFC {{cliente.rfc}}) que su domicilio fiscal es {{cliente.domicilio}}, que su representante {{cliente.representante}} ({{cliente.cargo_representante}}) cuenta con facultades suficientes, y que requiere el servicio descrito en este contrato.

## Cláusulas

**PRIMERA. Objeto.** El prestador proporcionará al cliente el servicio **{{servicio.nombre}}**, mediante un enlace {{servicio.tipo_enlace}} de {{servicio.ancho_banda}} simétricos, con {{servicio.ip_publicas}}, en el sitio ubicado en {{servicio.direccion_instalacion}}.

**SEGUNDA. Precio y pago.** El cliente pagará una cuota de instalación de {{servicio.precio_instalacion}} y una mensualidad de {{servicio.precio_mensual}}, más IVA, dentro de los primeros días de cada periodo.

**TERCERA. Vigencia.** El contrato tendrá una vigencia forzosa de {{documento.vigencia_meses}} meses a partir de la activación del servicio.

**CUARTA. Nivel de servicio.** El prestador se compromete a una disponibilidad de {{servicio.sla_disponibilidad}} y a atender las fallas reportadas en un tiempo de respuesta de {{servicio.tiempo_respuesta}}.

**QUINTA. Instalación.** La instalación se realizará en un plazo de {{servicio.plazo_instalacion}}, sujeto a que el cliente otorgue acceso al sitio.

**SEXTA. Terminación anticipada.** Si el cliente da por terminado el contrato antes de su vigencia, pagará una penalización de {{servicio.precio_penalizacion}}.

**SÉPTIMA. Confidencialidad y uso aceptable.** Ambas partes guardarán confidencialidad sobre la información intercambiada; el cliente se obliga a usar el servicio conforme a la ley.

**OCTAVA. Jurisdicción.** Para la interpretación y cumplimiento de este contrato las partes se someten a los tribunales competentes de {{documento.ciudad}}.

## Firmas

Por el cliente: {{firma.cliente}}

Por el prestador: {{firma.meganet}}
