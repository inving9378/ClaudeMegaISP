<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2201 — contenido de la versión 1 de la metodología. Los pesos de las dimensiones vienen de #2198.
 * Los criterios y los niveles M0–M5 son una propuesta: los niveles quedan sin aprobar (no se muestran).
 * Solo se usa para sembrar; los cambios posteriores son versiones nuevas en base de datos.
 */
class MetodologiaInicial
{
    public static function definicion(): array
    {
        return [
            'nombre' => 'Metodología inicial',
            'notas'  => 'Pesos definidos en #2198. Criterios y niveles M0–M5 propuestos, pendientes de aprobación.',
            'niveles' => [
                ['nivel' => 'M0', 'nombre' => 'Identificado', 'descripcion' => 'Hay al menos un criterio evaluado.', 'umbral' => null],
                ['nivel' => 'M1', 'nombre' => 'Funciona', 'descripcion' => 'El flujo principal está validado.', 'umbral' => null],
                ['nivel' => 'M2', 'nombre' => 'Protegido', 'descripcion' => 'Permisos y validaciones comprobados.', 'umbral' => null],
                ['nivel' => 'M3', 'nombre' => 'Verificado', 'descripcion' => 'Pruebas y manejo de errores demostrados.', 'umbral' => 60],
                ['nivel' => 'M4', 'nombre' => 'Listo para producción', 'descripcion' => 'Operable, trazable y recuperable.', 'umbral' => 75],
                ['nivel' => 'M5', 'nombre' => 'Consolidado', 'descripcion' => 'Documentado, medido y estable.', 'umbral' => 90],
            ],
            'dimensiones' => [
                ['clave' => 'funcional', 'nombre' => 'Cumplimiento funcional', 'peso' => 20],
                ['clave' => 'seguridad', 'nombre' => 'Seguridad y permisos', 'peso' => 15],
                ['clave' => 'pruebas', 'nombre' => 'Pruebas y calidad', 'peso' => 15],
                ['clave' => 'datos', 'nombre' => 'Integridad de datos', 'peso' => 10],
                ['clave' => 'integraciones', 'nombre' => 'Integraciones', 'peso' => 10],
                ['clave' => 'rendimiento', 'nombre' => 'Rendimiento y estabilidad', 'peso' => 10],
                ['clave' => 'errores', 'nombre' => 'Errores y recuperación', 'peso' => 5],
                ['clave' => 'trazabilidad', 'nombre' => 'Auditoría y trazabilidad', 'peso' => 5],
                ['clave' => 'interfaz', 'nombre' => 'Interfaz', 'peso' => 5],
                ['clave' => 'documentacion', 'nombre' => 'Documentación', 'peso' => 5],
            ],
            'criterios' => [
                self::c('funcional.flujo_principal', 'funcional', 'Flujo principal validado de punta a punta', 'M1', 'PCT'),
                self::c('funcional.comprometido', 'funcional', 'Las funcionalidades comprometidas están validadas por una persona', 'M4', 'CT'),
                self::c('seguridad.autorizacion', 'seguridad', 'Cada acceso y escritura exige el permiso correspondiente', 'M2', 'BPCT'),
                self::c('seguridad.entradas', 'seguridad', 'Las entradas se validan en el servidor', 'M2', 'PT'),
                self::c('seguridad.secretos', 'seguridad', 'Sin secretos ni datos personales expuestos en código, registros o respuestas', 'M2', 'BPCT'),
                self::c('pruebas.automaticas', 'pruebas', 'Pruebas automáticas del flujo principal ejecutadas y aprobadas', 'M3', 'PT'),
                self::c('pruebas.limites', 'pruebas', 'Pruebas de permisos, errores y casos límite', 'M4', ''),
                self::c('datos.consistencia', 'datos', 'Restricciones y transacciones evitan datos inconsistentes o duplicados', 'M3', 'BPT'),
                self::c('datos.migraciones', 'datos', 'Cambios de esquema reversibles o con respaldo definido', 'M4', 'P'),
                self::c('integraciones.contratos', 'integraciones', 'Dependencias y contratos con otros módulos comprobados', 'M3', 'PT'),
                self::c('integraciones.fallos', 'integraciones', 'La caída de un tercero tiene límite de espera y reintento controlado', 'M4', 'P', ['integracion']),
                self::c('integraciones.limites_ia', 'integraciones', 'El agente tiene límites de acciones y de gasto, y confirmación para cambios', 'M2', 'BPCT', ['agente_ia']),
                self::c('rendimiento.volumen', 'rendimiento', 'Tiempos y consultas medidos con volumen representativo', 'M4', 'PC'),
                self::c('rendimiento.estabilidad', 'rendimiento', 'Sin fallos recurrentes conocidos en operación', 'M5', 'C'),
                self::c('errores.manejo', 'errores', 'Los errores se registran y se explican a quien usa el sistema', 'M3', 'PT'),
                self::c('errores.recuperacion', 'errores', 'Hay forma probada de reintentar o recuperar una operación fallida', 'M4', 'P'),
                self::c('trazabilidad.cambios', 'trazabilidad', 'Queda registro de quién hizo cada cambio relevante', 'M4', 'PT'),
                self::c('interfaz.usable', 'interfaz', 'Pantallas validadas en claro y oscuro, con estados vacíos y de error', 'M4', 'CT'),
                self::c('documentacion.tecnica', 'documentacion', 'Documentación técnica vigente', 'M4', 'T'),
                self::c('documentacion.usuario', 'documentacion', 'Guía de uso vigente para quien lo opera', 'M5', 'C'),
            ],
        ];
    }

    /** $marcas: B = bloqueante, P = producción, C = comercialización, T = definición de terminado. */
    private static function c(string $clave, string $dimension, string $nombre, string $nivel, string $marcas, ?array $tipos = null): array
    {
        return [
            'clave'                   => $clave,
            'dimension'               => $dimension,
            'nombre'                  => $nombre,
            'peso'                    => 1,
            'tipos_componente'        => $tipos,
            'nivel_obligatorio'       => $nivel,
            'bloqueante'              => str_contains($marcas, 'B'),
            'para_produccion'         => str_contains($marcas, 'P'),
            'para_comercializacion'   => str_contains($marcas, 'C'),
            'en_definicion_terminado' => str_contains($marcas, 'T'),
        ];
    }
}
