<?php

namespace App\Support;

/**
 * Fuente única de color y etiqueta de los estados de cliente (client_main_information.estado) para el mapa.
 * Paleta del mapa para los estados conectados; Desconectado y Cancelado con colores propios (#3036, E1 de #3032).
 * Cualquier valor desconocido cae en «Otro» (azul), igual que el pin de siempre.
 */
final class EstadoCliente
{
    public const OTRO = '#5bc0de';
    public const LETRA = '#FFFFFF';

    /** estado => [color de fondo, ícono Material, ¿conectado?] */
    private const CATALOGO = [
        'Activo' => ['#5cb85c', 'check_circle'],
        'Bloqueado' => ['#b52b2b', 'block'],
        'Inactivo' => ['#f0ad4e', 'pause_circle'],
        'Desconectado' => ['#607D8B', 'link_off'],
        'Cancelado' => ['#6D4C41', 'cancel'],
        'Desinstalado' => ['#a39485', 'build_circle'],
    ];

    public static function color(?string $estado): string
    {
        return self::CATALOGO[$estado ?? ''][0] ?? self::OTRO;
    }

    /** Lista para el front: [{estado, color, letra, icono}] en orden fijo. */
    public static function catalogo(): array
    {
        $out = [];
        foreach (self::CATALOGO as $estado => [$color, $icono]) {
            $out[] = ['estado' => $estado, 'color' => $color, 'letra' => self::LETRA, 'icono' => $icono];
        }

        return $out;
    }
}
