<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 de la IA padre (2026-12-03): JARVIS, Soporte por WhatsApp, el Agente de ventas y el
 * Agente de Marketing se compararon con la IA real con la base apagada y encendida, y con ella
 * contestan igual o mejor (privacidad, pasos de soporte, sin inventar promociones). Aquí se les
 * enciende «Usar la base de conocimiento»; también a sus copias por modelo. María y la Voz de
 * Campañas siguen apagadas hasta que Irving explique lo de VoIP (Hoja de Ruta #2362).
 * Se apaga desde Asistente IA → Base de conocimiento → Hijas.
 */
return new class extends Migration
{
    private const HIJAS = ['jarvis', 'soporte_whatsapp', 'ventas_whatsapp', 'marketing_whatsapp'];

    public function up(): void
    {
        if (!Schema::hasTable('ia_hijas')) {
            return;
        }
        $this->hijas()->where('usar_conocimiento', false)->update(['usar_conocimiento' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (Schema::hasTable('ia_hijas')) {
            $this->hijas()->update(['usar_conocimiento' => false, 'updated_at' => now()]);
        }
    }

    private function hijas()
    {
        return DB::table('ia_hijas')->where(function ($q) {
            foreach (self::HIJAS as $slug) {
                // La hija de fábrica y sus copias por modelo («jarvis_claude_haiku_4_5»).
                $q->orWhere('slug', $slug)->orWhere('slug', 'like', $slug . '\_%');
            }
        });
    }
};
