<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plantillas de planta externa con lo que pidió el encargado (19-nov-2026):
 * - Tendido de cable («Montaje de fibra óptica»): ya tenía serie, cotas y materiales; le faltaban las
 *   potencias (tabla: punto y dBm) y las fotos de antes y después.
 * - NAP / cierre de empalme («Habilitar caja»): ya tenía potencia, coordenadas, nomenclatura, tipo de fibra
 *   y las fotos; el splitter era texto libre y pasa a elegir 1x8 o 1x16.
 *
 * Se buscan por nombre (los ids cambian entre dev y prod); si una no existe, no se hace nada con ella. Las
 * órdenes ya creadas no cambian: cada una guarda la copia de los campos con los que nació.
 */
return new class extends Migration
{
    private const TENDIDO = 'Montaje de fibra óptica';
    private const CAJA = 'Habilitar caja';
    private const SPLITTERS = ['1x8', '1x16'];
    private const FOTOS = ['Foto antes', 'Foto después'];

    private const POTENCIAS = [
        'key' => 'potencias', 'type' => 'tabla', 'when' => 'cierre', 'label' => 'Potencias', 'required' => false,
        'columns' => [
            ['key' => 'punto', 'type' => 'texto', 'label' => 'Punto'],
            ['key' => 'potencia', 'type' => 'numero', 'label' => 'Potencia', 'unit' => 'dBm'],
        ],
        'dynamic' => true, 'max_rows' => 50, 'sort_order' => 105,
    ];

    public function up(): void
    {
        if (! Schema::hasTable('talento_work_order_templates')) {
            return;
        }

        DB::transaction(function () {
            if ($tendido = $this->plantilla(self::TENDIDO)) {
                $campos = $this->campos($tendido);
                if (! collect($campos)->contains('key', self::POTENCIAS['key'])) {
                    $campos[] = self::POTENCIAS;
                    $this->guardar($tendido->id, $campos);
                }
                $this->fotos((int) $tendido->type_id, true);
            }

            if ($caja = $this->plantilla(self::CAJA)) {
                $campos = array_map(fn ($c) => ($c['key'] ?? null) === 'splitter' && ($c['type'] ?? null) === 'texto'
                    ? array_merge($c, ['type' => 'seleccion', 'options' => self::SPLITTERS])
                    : $c, $this->campos($caja));
                $this->guardar($caja->id, $campos);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            if ($tendido = $this->plantilla(self::TENDIDO)) {
                $this->guardar($tendido->id, array_values(array_filter($this->campos($tendido), fn ($c) => ($c['key'] ?? null) !== self::POTENCIAS['key'])));
                $this->fotos((int) $tendido->type_id, false);
            }
            if ($caja = $this->plantilla(self::CAJA)) {
                $this->guardar($caja->id, array_map(function ($c) {
                    if (($c['key'] ?? null) === 'splitter' && ($c['type'] ?? null) === 'seleccion') {
                        $c['type'] = 'texto';
                        unset($c['options']);
                    }

                    return $c;
                }, $this->campos($caja)));
            }
        });
    }

    private function plantilla(string $nombre): ?object
    {
        return DB::table('talento_work_order_templates')->where('name', $nombre)->whereNull('deleted_at')->orderBy('id')->first();
    }

    private function campos(object $plantilla): array
    {
        return json_decode($plantilla->fields ?: '[]', true) ?: [];
    }

    private function guardar(int $id, array $campos): void
    {
        usort($campos, fn ($a, $b) => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));
        DB::table('talento_work_order_templates')->where('id', $id)
            ->update(['fields' => json_encode($campos, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    /** Pide (o deja de pedir) las fotos de antes y después al cerrar las órdenes del tipo. */
    private function fotos(int $tipoId, bool $pedir): void
    {
        if (! Schema::hasTable('talento_ot_type_evidence_requirements')) {
            return;
        }
        $tipos = DB::table('talento_evidence_types')->whereIn('name', self::FOTOS)->pluck('id');
        foreach ($tipos as $evidencia) {
            $base = DB::table('talento_ot_type_evidence_requirements')
                ->where(['ot_type_id' => $tipoId, 'evidence_type_id' => $evidencia])->whereNull('condition');
            if (! $pedir) {
                $base->delete();
            } elseif (! $base->exists()) {
                DB::table('talento_ot_type_evidence_requirements')->insert([
                    'ot_type_id' => $tipoId, 'evidence_type_id' => $evidencia, 'condition' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
};
