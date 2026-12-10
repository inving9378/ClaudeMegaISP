<?php

namespace App\Modules\Addons\IA\Services\Conocimiento\Lectores;

/**
 * Cómo lee en vivo un módulo una IA que no tiene usuario (WhatsApp, llamadas): qué registros se
 * pueden contar y con qué forma. Se registra en config ia_hijas.modulos.lectores. Ver
 * ModulosConocimiento.
 */
interface LectorModulo
{
    /** Título de la sección en lo que recibe la IA. */
    public function titulo(): string;

    /** Qué lee la IA de este módulo, para la pantalla. */
    public function descripcion(): string;

    /**
     * Texto para la IA, o null si no hay nada que decir.
     *
     * @param array{cliente_id: ?int, consulta: string, canal: string} $contexto cliente_id: el cliente
     *        con el que habla la IA, si se identificó (los módulos de clientes solo leen ese).
     */
    public function leer(array $contexto): ?string;
}
