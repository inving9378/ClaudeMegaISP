<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 5-dic-2026: los tipos de orden de planta externa «Habilitar caja» y «Montaje de fibra óptica» se dieron de alta a
 * mano en dev el 10-nov (#1200) y nunca llegaron a producción. El jefe de planta externa los usa en sus carpetas, y
 * `talento:carpetas-importar` se detiene sin ellos. Se crean igual que en dev: tipo, plantilla (campos y material) y
 * las fotos obligatorias de antes y después.
 *
 * Todo se busca por nombre, nunca por id: el área, el proyecto (sin importar espacios), las evidencias y el material
 * de la plantilla. Lo que no exista queda vacío. Un material con el nombre repetido también queda vacío, porque no
 * hay forma de saber cuál es; el renglón conserva su texto.
 *
 * Solo crea lo que falta. Si el tipo ya existe (dev), no lo toca ni a su plantilla. down() no borra nada: en dev los
 * tipos son anteriores a esta migración, y en producción pueden tener órdenes desde el primer día.
 */
return new class extends Migration
{
    private const AREA = 'Planta externa';

    private const FOTOS = ['Foto antes', 'Foto después'];

    private const TIPOS = [
        [
            'name' => 'Habilitar caja', 'familia' => 'Implementación de cierres de empalme y NAPs', 'color' => '#43A047',
            'proyecto' => 'Habilitación de caja Zona: Caja',
            'fields' => [
                ['key' => 'nomenclatura', 'help' => 'Ejemplo: D1', 'type' => 'texto', 'when' => 'creacion', 'label' => 'Nomenclatura', 'required' => true, 'sort_order' => 10],
                ['key' => 'zona', 'type' => 'texto', 'when' => 'creacion', 'label' => 'Zona', 'required' => true, 'sort_order' => 20, 'identificador' => true],
                ['key' => 'caja', 'type' => 'texto', 'when' => 'creacion', 'label' => 'Caja', 'required' => true, 'sort_order' => 30, 'identificador' => true],
                ['key' => 'coordenadas', 'help' => 'latitud,longitud', 'type' => 'coordenadas', 'when' => 'creacion', 'label' => 'Coordenadas', 'required' => true, 'sort_order' => 40],
                ['key' => 'modelo_caja', 'type' => 'texto', 'when' => 'creacion', 'label' => 'Modelo de caja', 'required' => false, 'sort_order' => 50],
                ['key' => 'potencia', 'type' => 'numero', 'unit' => 'dBm', 'when' => 'cierre', 'label' => 'Potencia', 'required' => true, 'sort_order' => 60],
                ['key' => 'splitter', 'type' => 'seleccion', 'when' => 'cierre', 'label' => 'Splitter', 'options' => ['1x8', '1x16'], 'required' => false, 'sort_order' => 70],
                ['key' => 'serie_fibra', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Serie fibra', 'required' => false, 'sort_order' => 80],
                ['key' => 'tipo_fibra', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Tipo de fibra', 'required' => false, 'sort_order' => 90],
                ['key' => 'buffer', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Buffer', 'required' => false, 'sort_order' => 100],
                ['key' => 'hilo', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Hilo', 'required' => false, 'sort_order' => 110],
                ['key' => 'caset', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Caset', 'required' => false, 'sort_order' => 120],
                ['key' => 'etiquetado', 'type' => 'si_no', 'when' => 'cierre', 'label' => 'Etiquetado', 'required' => false, 'sort_order' => 130],
            ],
            // Renglón de material => nombre del artículo de inventario (o null).
            'checklist' => [
                '8 cinchos blancos'        => "CINCHO PLASTICO BLANCO 4X150''",
                'Cinchos plásticos chicos' => 'CINCHO NEGRO CHICO 15CM',
                'Cinchos plásticos grandes' => 'CINCHO NEGRO 25 CM',
                'Cinchos metálicos'        => 'CINCHO METALICO ACERO 8X450 PAQX100',
                'Toallitas'                => null,
                'Cinta doble cara'         => null,
                'Alcohol isopropílico'     => null,
            ],
        ],
        [
            'name' => 'Montaje de fibra óptica', 'familia' => 'Implementación de red', 'color' => null,
            'proyecto' => 'Planta Externa Garantias',
            'fields' => [
                ['key' => 'lugar', 'type' => 'texto', 'when' => 'creacion', 'label' => 'Lugar', 'required' => false, 'sort_order' => 10],
                ['key' => 'calles', 'type' => 'texto', 'when' => 'creacion', 'label' => 'Calles', 'required' => false, 'sort_order' => 20],
                ['key' => 'coordenadas_de_inicio', 'type' => 'coordenadas', 'when' => 'creacion', 'label' => 'Coordenadas de inicio', 'required' => false, 'sort_order' => 30],
                ['key' => 'coordenadas_finales', 'type' => 'coordenadas', 'when' => 'creacion', 'label' => 'Coordenadas finales', 'required' => false, 'sort_order' => 40],
                ['key' => 'kilometros', 'type' => 'numero', 'unit' => 'km', 'when' => 'cierre', 'label' => 'Kilómetros', 'required' => false, 'sort_order' => 50],
                ['key' => 'tipo_de_fibra_fig', 'type' => 'seleccion', 'when' => 'cierre', 'label' => 'Tipo de fibra FIG', 'options' => ['FIG 0', 'FIG 1', 'FIG 2', 'FIG 3', 'FIG 4', 'FIG 5', 'FIG 6', 'FIG 7', 'FIG 8'], 'required' => false, 'sort_order' => 60],
                ['key' => 'serie', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Serie', 'required' => false, 'sort_order' => 70],
                ['key' => 'cantidad_de_hilos', 'type' => 'numero', 'when' => 'cierre', 'label' => 'Cantidad de hilos', 'required' => false, 'sort_order' => 80],
                ['key' => 'cota_de_inicio', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Cota de inicio', 'required' => false, 'sort_order' => 90],
                ['key' => 'cota_final', 'type' => 'texto', 'when' => 'cierre', 'label' => 'Cota final', 'required' => false, 'sort_order' => 100],
                ['key' => 'potencias', 'type' => 'tabla', 'when' => 'cierre', 'label' => 'Potencias', 'columns' => [
                    ['key' => 'punto', 'type' => 'texto', 'label' => 'Punto'],
                    ['key' => 'potencia', 'type' => 'numero', 'unit' => 'dBm', 'label' => 'Potencia'],
                ], 'dynamic' => true, 'max_rows' => 50, 'required' => false, 'sort_order' => 105],
                ['key' => 'postes', 'type' => 'numero', 'when' => 'cierre', 'label' => 'Postes', 'required' => false, 'sort_order' => 110],
                ['key' => 'coordenadas_de_raquetas', 'type' => 'tabla', 'when' => 'cierre', 'label' => 'Coordenadas de raquetas', 'columns' => [
                    ['key' => 'coordenadas', 'type' => 'coordenadas', 'label' => 'Coordenadas'],
                ], 'dynamic' => true, 'max_rows' => 50, 'required' => false, 'sort_order' => 120],
                ['key' => 'coordenadas_de_loops', 'type' => 'tabla', 'when' => 'cierre', 'label' => 'Coordenadas de loops', 'columns' => [
                    ['key' => 'coordenadas', 'type' => 'coordenadas', 'label' => 'Coordenadas'],
                ], 'dynamic' => true, 'max_rows' => 50, 'required' => false, 'sort_order' => 130],
            ],
            'checklist' => [
                'Fleje'                           => null,
                'Hebillas'                        => 'HEBILLA 5/8',
                'Herrajes'                        => 'HERRAJE TIPO D CON CHABETA CAJA 1',
                'Brazos tipo G'                   => null,
                'Brazos tipo M'                   => null,
                'Brazos tipo CH'                  => null,
                'Suspensión'                      => null,
                'Tensión'                         => 'ABRAZADERA DE TENSION PLASTICO/CABLE F.O ALAMBRE FINO',
                'Remates'                         => 'REMATE 1/16 MM 200 MM 2 HILO',
                'Etiqueta para identificar fibra' => null,
                'Rafia'                           => null,
                'Cinta de aislar'                 => null,
                'Raquetas plásticas'              => null,
            ],
        ],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $areaId = DB::table('talento_areas')->where('nombre', self::AREA)->value('id');

            foreach (self::TIPOS as $t) {
                if (DB::table('talento_work_order_types')->where('name', $t['name'])->exists()) {
                    continue;
                }

                $tipoId = DB::table('talento_work_order_types')->insertGetId([
                    'name' => $t['name'], 'category' => 'campo', 'area' => 'planta_externa', 'talento_area_id' => $areaId,
                    'familia' => $t['familia'], 'project_id' => $this->proyecto($t['proyecto']), 'color' => $t['color'],
                    'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'inicia_garantia' => false,
                    'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);

                DB::table('talento_work_order_templates')->insert([
                    'type_id' => $tipoId, 'name' => $t['name'], 'title' => $t['name'], 'description' => null,
                    'priority' => 'Media', 'estimated_minutes' => null,
                    'fields' => json_encode($t['fields'], JSON_UNESCAPED_UNICODE),
                    'checklist' => json_encode(collect($t['checklist'])->map(fn ($articulo, $renglon) => [
                        'label' => $renglon, 'unidad' => null, 'cantidad' => null, 'inventory_item_id' => $this->articulo($articulo),
                    ])->values()->all(), JSON_UNESCAPED_UNICODE),
                    'active' => true, 'sort_order' => 10, 'created_at' => now(), 'updated_at' => now(),
                ]);

                foreach (self::FOTOS as $foto) {
                    if ($evidenciaId = DB::table('talento_evidence_types')->where('name', $foto)->value('id')) {
                        DB::table('talento_ot_type_evidence_requirements')->insert([
                            'ot_type_id' => $tipoId, 'evidence_type_id' => $evidenciaId, 'condition' => null,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        // A propósito no borra nada (ver arriba).
    }

    /** Proyecto por título, sin importar mayúsculas ni espacios de más. */
    private function proyecto(string $titulo): ?int
    {
        $normal = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
        foreach (DB::table('projects')->whereNull('deleted_at')->orderBy('id')->get(['id', 'title']) as $p) {
            if ($normal((string) $p->title) === $normal($titulo)) {
                return (int) $p->id;
            }
        }

        return null;
    }

    /** Artículo de inventario por nombre; vacío si no está o si hay más de uno con ese nombre. */
    private function articulo(?string $nombre): ?int
    {
        if ($nombre === null) {
            return null;
        }
        $ids = DB::table('inventory_items')->where('name', $nombre)->whereNull('deleted_at')->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
};
