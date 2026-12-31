<?php

namespace App\Modules\Addons\MapaRed;

use App\Modules\Addons\MapaRed\Console\BackfillCommand;
use App\Modules\Addons\MapaRed\Console\CapturarPotenciaCommand;
use App\Modules\Addons\MapaRed\Console\LigarNomenclaturaCommand;
use App\Modules\Addons\MapaRed\Console\ClientesFicticiosCommand;
use App\Modules\Addons\MapaRed\Console\CajaPruebaCadenaCommand;
use App\Modules\Addons\MapaRed\Console\ImportarLegacyCommand;
use App\Modules\Addons\MapaRed\Console\CajasAuditarCommand;
use App\Modules\Addons\MapaRed\Console\ConciliarNomenclaturaCommand;
use App\Modules\Addons\MapaRed\Console\CadenaLuzAuditarCommand;
use App\Modules\Addons\MapaRed\Console\CajasQrCommand;
use App\Modules\Addons\MapaRed\Console\DisposicionReconfigurarCommand;
use App\Modules\Addons\MapaRed\Console\ReacomodarURackCommand;
use App\Modules\Addons\MapaRed\Console\DisposicionInventarioCommand;
use App\Modules\Addons\MapaRed\Console\DiagnosticoRacksCommand;
use App\Modules\Addons\MapaRed\Console\EntradasCablesBackfillCommand;
use App\Modules\Addons\MapaRed\Console\EntradasRenumerarCommand;
use App\Modules\Addons\MapaRed\Console\EntradasUnirCommand;
use App\Modules\Addons\MapaRed\Console\EntradasFueraDelTrazoCommand;
use App\Modules\Addons\MapaRed\Console\LigarNomenclaturaCajasCommand;
use App\Modules\Addons\MapaRed\Console\LigarClientesLotesCommand;
use App\Modules\Addons\MapaRed\Console\RespaldarTablasCommand;
use App\Modules\Addons\MapaRed\Console\RevertirLigadoClientesCommand;
use App\Modules\Addons\MapaRed\Console\AnotarDuenoCatalogoCommand;
use App\Modules\Addons\MapaRed\Console\ReclasificarProyectosARedCommand;
use App\Modules\Addons\MapaRed\Console\CompararClaveConDistritoCommand;
use App\Modules\Addons\MapaRed\Console\SoloProyectosARedPlanCommand;
use App\Modules\Addons\MapaRed\Console\NomenclaturaAuditarCommand;
use App\Modules\Addons\MapaRed\Console\LuzEsperadaVsRealCommand;
use App\Modules\Addons\MapaRed\Console\ValidarPresupuestoOpticoCommand;
use App\Modules\Addons\MapaRed\Console\UnionesMuestraValidacionCommand;
use App\Modules\Addons\MapaRed\Console\UnionesSinDatoCommand;
use App\Modules\Addons\MapaRed\Console\CompletarCortesR3Command;
use App\Modules\Addons\MapaRed\Console\EstimarFusionesPilotoCommand;
use App\Modules\Addons\MapaRed\Models\MapaRedEmpalme;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\RedGraphService;
use App\Modules\BaseModuleServiceProvider;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-mapa-red';
    protected string $moduleType = 'addon';
    protected ?string $viewNamespace = 'addon-mapa-red';

    public function register(): void
    {
        parent::register();
        // #1608 — capa intermedia de datos de OLT: el mapa depende del contrato, no de SmartOLT.
        $this->app->bind(\App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt::class, function () {
            $fuentes = ['smartolt' => \App\Modules\Addons\MapaRed\Support\FuenteDatosOltSmartOlt::class];

            return $this->app->make($fuentes[config('mapared.fuente_olt', 'smartolt')] ?? $fuentes['smartolt']);
        });
    }

    public function boot(): void
    {
        parent::boot();

        // Item #1336 — las rutas que escriben piden permiso de edición, no solo mapa_red_view.
        $this->app['router']->aliasMiddleware('mapa_red.escribe', \App\Modules\Addons\MapaRed\Middleware\ExigePermisoEscritura::class);

        // MR-16 Fase 1 (#9990468) — invalidación EXPLÍCITA del caché de RedGraphService al
        // editar un empalme (crear/actualizar/borrar/restaurar). No hay hoy ningún controller
        // que mute MapaRedEmpalme (grep confirmado: cero); enganchar al modelo cubre a
        // cualquier futuro punto de escritura sin depender de que se acuerden de invalidar.
        MapaRedEmpalme::saved(fn () => RedGraphService::invalidarCache());
        MapaRedEmpalme::deleted(fn () => RedGraphService::invalidarCache());
        MapaRedEmpalme::restored(fn () => RedGraphService::invalidarCache());

        // Item #1237 — el recorrido de la lámpara camina las uniones del diagrama: cualquier cambio las invalida.
        \App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection::saved(fn () => RedGraphService::invalidarCache());
        \App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection::deleted(fn () => RedGraphService::invalidarCache());

        // MR-23 fase 4d (#9990456) — historial de cambios de nodos/enlaces (MapaRedLayer,
        // el modelo real que edita ElementSidePanel.vue vía LayersController). Un renglón
        // por campo de negocio cambiado; ver MapaRedHistorial::CAMPOS_RELEVANTES_LAYER.
        MapaRedLayer::created(function (MapaRedLayer $layer) {
            MapaRedHistorial::registrarCreacion(MapaRedLayer::class, $layer->getKey());
        });
        MapaRedLayer::updated(function (MapaRedLayer $layer) {
            foreach (MapaRedHistorial::CAMPOS_RELEVANTES_LAYER as $campo) {
                if (!$layer->wasChanged($campo)) {
                    continue;
                }
                MapaRedHistorial::registrarEdicion(
                    MapaRedLayer::class,
                    $layer->getKey(),
                    $campo,
                    $layer->getOriginal($campo),
                    $layer->getAttribute($campo)
                );
            }
        });
        MapaRedLayer::deleted(function (MapaRedLayer $layer) {
            MapaRedHistorial::registrarEliminacion(MapaRedLayer::class, $layer->getKey());
        });

        // #3094 — el estado de obra de una fusión deja historial como sus demás campos (CajaEmpalmesService::EMP).
        \App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalme::updated(function ($empalme) {
            if ($empalme->wasChanged('estado_obra')) {
                MapaRedHistorial::registrarEdicion(
                    \App\Modules\Addons\MapaRed\Services\CajaEmpalmesService::EMP,
                    $empalme->getKey(),
                    'estado_obra',
                    $empalme->getOriginal('estado_obra'),
                    $empalme->estado_obra
                );
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillCommand::class,
                \App\Modules\Addons\MapaRed\Console\ImportarLimitesMunicipioCommand::class, // #3196
                \App\Modules\Addons\MapaRed\Console\DropsSinClienteCommand::class, // #3106
                \App\Modules\Addons\MapaRed\Console\HuecosRedAuditarCommand::class, // #3195
                \App\Modules\Addons\MapaRed\Console\DeshacerLigadosAutomaticosCommand::class, // #2345
                CapturarPotenciaCommand::class,
                \App\Modules\Addons\MapaRed\Console\PotenciaHistorialCapturarCommand::class, // #2874
                \App\Modules\Addons\MapaRed\Console\PotenciaAutoCapturarCommand::class, // #3072
                LigarNomenclaturaCommand::class,
                ClientesFicticiosCommand::class,
                CajaPruebaCadenaCommand::class,
                ImportarLegacyCommand::class,
                NomenclaturaAuditarCommand::class,
                \App\Modules\Addons\MapaRed\Console\DescuadresNomenclaturaCommand::class, // #3102
                \App\Modules\Addons\MapaRed\Console\UnificarCoordenadasCommand::class, // #3127
                CajasAuditarCommand::class,
                ConciliarNomenclaturaCommand::class, // #1932
                \App\Modules\Addons\MapaRed\Console\AnotarDuenoNomenclaturaCommand::class, // #2402
                CajasQrCommand::class,
                ReclasificarProyectosARedCommand::class,
                CompararClaveConDistritoCommand::class,
                SoloProyectosARedPlanCommand::class, // #1972
                \App\Modules\Addons\MapaRed\Console\ZonasCoberturaCopiarCommand::class, // #2529
                LigarNomenclaturaCajasCommand::class, // #2072
                \App\Modules\Addons\MapaRed\Console\LimpiarNomenclaturaCommand::class, // #3128
                LigarClientesLotesCommand::class, // #2390
                RespaldarTablasCommand::class, // #2461
                RevertirLigadoClientesCommand::class, // #2391
                AnotarDuenoCatalogoCommand::class, // #2392
                DisposicionReconfigurarCommand::class,
                \App\Modules\Addons\MapaRed\Console\EntradasDistanciaRecalcularCommand::class, // #2791
                \App\Modules\Addons\MapaRed\Console\ProyectosARedCommand::class, // #2859
                ReacomodarURackCommand::class,
                DisposicionInventarioCommand::class, // #1667
                DiagnosticoRacksCommand::class, // #1714
                EntradasCablesBackfillCommand::class, // #1976
                EntradasUnirCommand::class, // #1991
                EntradasRenumerarCommand::class, // #3276
                EntradasFueraDelTrazoCommand::class, // #2499
                \App\Modules\Addons\MapaRed\Console\EtiquetasCajasAnomaliasCommand::class, // #3366
                ValidarPresupuestoOpticoCommand::class,
                LuzEsperadaVsRealCommand::class,
                UnionesSinDatoCommand::class, // #2056
                UnionesMuestraValidacionCommand::class, // #4441
                CompletarCortesR3Command::class, // #2089
                EstimarFusionesPilotoCommand::class, // #3049
                CadenaLuzAuditarCommand::class,
                \App\Modules\Addons\MapaRed\Console\ImportarPostesCommand::class, // #3174
            ]);
        }
    }
}
