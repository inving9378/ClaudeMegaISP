<?php

namespace App\Services\Asistente;

use App\Models\User;
use App\Modules\Addons\IA\Services\Conocimiento\ModulosConocimiento;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use App\Services\Asistente\Herramientas;
use App\Services\Asistente\Herramientas\Herramienta;

/**
 * Catálogo de herramientas de JARVIS. Para darle una capacidad nueva: crear la clase en
 * Herramientas/ (con su permiso) y sumarla aquí. limites.json decide si se ejecuta sola, pide
 * confirmación o queda bloqueada.
 */
class RegistroHerramientas
{
    private const CLASES = [
        Herramientas\ConsultarGuia::class,
        Herramientas\BuscarEnManual::class,
        Herramientas\BuscarCliente::class,
        Herramientas\ListarClientes::class,
        Herramientas\ListarProspectos::class,
        Herramientas\BuscarColonia::class,
        Herramientas\FichaCliente::class,
        Herramientas\PagosCliente::class,
        Herramientas\FacturasCliente::class,
        Herramientas\TicketsCliente::class,
        Herramientas\ResumenTickets::class,
        Herramientas\ListarTickets::class,
        Herramientas\ResumenPagosDelDia::class,
        Herramientas\ListarPagos::class,
        Herramientas\ConsultarFlota::class,
        Herramientas\Recordar::class,
        Herramientas\ActualizarContactoCliente::class,
        Herramientas\CrearTicket::class,
        Herramientas\CrearProspecto::class,
        Herramientas\CrearCliente::class,
        Herramientas\AnotarPendiente::class,
        // Todo el sistema: cualquier información (solo lectura) y cualquier función de sus pantallas.
        Herramientas\ExplorarDatos::class,
        Herramientas\ConsultarDatos::class,
        Herramientas\ExportarExcel::class,
        Herramientas\BuscarFunciones::class,
        Herramientas\ConsultarFuncion::class,
        Herramientas\HacerEnSistema::class,
        // Archivos que el usuario manda al chat.
        Herramientas\LeerArchivo::class,
        // Base de conocimiento de la IA padre (solo con la hija JARVIS encendida).
        Herramientas\ConsultarConocimiento::class,
    ];

    /**
     * Módulo que lee o cambia cada herramienta propia de JARVIS (Base de conocimiento → Módulos):
     * sin ese módulo permitido a la hija, no la tiene. TODOS = las consultas libres a la base de
     * datos, que no se pueden separar por módulo: solo mientras pueda consultar todos.
     */
    private const MODULO = [
        Herramientas\BuscarCliente::class => 'core-clientes',
        Herramientas\ListarClientes::class => 'core-clientes',
        Herramientas\FichaCliente::class => 'core-clientes',
        Herramientas\PagosCliente::class => 'core-clientes',
        Herramientas\FacturasCliente::class => 'core-clientes',
        Herramientas\ResumenPagosDelDia::class => 'core-clientes',
        Herramientas\ListarPagos::class => 'core-clientes',
        Herramientas\ActualizarContactoCliente::class => 'core-clientes',
        Herramientas\CrearCliente::class => 'core-clientes',
        Herramientas\TicketsCliente::class => 'addon-tickets',
        Herramientas\ResumenTickets::class => 'addon-tickets',
        Herramientas\ListarTickets::class => 'addon-tickets',
        Herramientas\CrearTicket::class => 'addon-tickets',
        Herramientas\ListarProspectos::class => 'core-crm',
        Herramientas\CrearProspecto::class => 'core-crm',
        Herramientas\BuscarColonia::class => 'core-localizacion',
        Herramientas\ConsultarFlota::class => 'addon-flotas',
        Herramientas\ExplorarDatos::class => ModulosConocimiento::TODOS,
        Herramientas\ConsultarDatos::class => ModulosConocimiento::TODOS,
        Herramientas\ExportarExcel::class => ModulosConocimiento::TODOS,
    ];

    /** @var array<string, Herramienta>|null */
    private ?array $todas = null;

    public function __construct(private ConocimientoAsistente $conocimiento)
    {
    }

    /** @return array<string, Herramienta> */
    public function todas(): array
    {
        if ($this->todas === null) {
            $this->todas = [];
            foreach (self::CLASES as $clase) {
                $h = new $clase($this->conocimiento);
                $this->todas[$h->nombre()] = $h;
            }
        }

        return $this->todas;
    }

    /**
     * Las que este usuario puede usar: no bloqueadas en limites.json, con su permiso y permitidas
     * a la hija JARVIS (Base de conocimiento; sin lista guardada, todas). consultar_conocimiento
     * solo con la hija usando la base.
     */
    public function disponiblesPara(User $user): array
    {
        $conBase = Orquestador::activo(AsistenteService::CLAVE_IA);

        return array_filter(
            $this->todas(),
            fn (Herramienta $h) => $this->conocimiento->modoDe($h->nombre(), $h->esCambio()) !== 'bloqueada'
                && PermisosAsistente::puede($user, $h->permiso())
                && ($h->nombre() !== 'consultar_conocimiento' || $conBase)
                && Orquestador::permite(AsistenteService::CLAVE_IA, $h->nombre())
                && $this->moduloPermitido($h)
        );
    }

    /** La hija JARVIS puede consultar el módulo de la herramienta (las generales, siempre). */
    private function moduloPermitido(Herramienta $h): bool
    {
        $modulo = self::MODULO[get_class($h)] ?? null;
        $hija = $modulo ? Orquestador::hija(AsistenteService::CLAVE_IA) : null;
        if (!$hija) {
            return true;
        }
        $modulos = app(ModulosConocimiento::class);

        return $modulo === ModulosConocimiento::TODOS ? $modulos->tieneTodos($hija) : $modulos->permite($hija, $modulo);
    }

    public function obtener(string $nombre): ?Herramienta
    {
        return $this->todas()[$nombre] ?? null;
    }
}
