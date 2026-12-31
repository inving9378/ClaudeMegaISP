<?php

namespace App\Modules\Addons\Talento\Support;

use App\Models\Seller;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;

/**
 * Actor — punto único de verdad de "¿quién es este colaborador?" para el Portal de Colaborador.
 *
 * Inmutable, resuelto UNA vez por request desde auth()->user(); cada faceta se memoiza (un query c/u).
 * Agnóstico del guard (web o Sanctum) → la APK arma el mismo Actor. Cada faceta devuelve null si no
 * aplica; el sidebar usa esos null para ocultar secciones. (Mismo rol que PayWeek para la ventana.)
 *
 * Regla de negocio: todo colaborador NACE vendedor; el esquema vendedor/embajador es EXCLUYENTE.
 * El campo de "esquema activo" aún no existe → hoy seller() aplica por default y embajador() es inerte
 * (null para todos). La conversión de esquema (y ese campo) se construye en la Fase E.
 */
final class Actor
{
    private bool $talentoLoaded = false;
    private ?TalentoColaborador $talento = null;

    private bool $sellerLoaded = false;
    private ?Seller $seller = null;

    private function __construct(private readonly User $user)
    {
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function user(): User
    {
        return $this->user;
    }

    /**
     * Dónde abrir una orden de Talento que se le asignó a esta persona (campanita de «Nueva tarea
     * asignada», 2026-10-27): su ficha en «Mi día» con la orden abierta. Null si la tarea no es una
     * orden de Talento, no está asignada a esta persona o no tiene ficha activa; entonces el aviso
     * sigue abriendo la tarea en Scheduling.
     */
    public function urlOrdenEnMiDia(\App\Models\Task $task): ?string
    {
        if (! $task->talento_type_id || ! $this->talento()) {
            return null;
        }
        if (! $task->users()->where('users.id', $this->user->id)->exists()) {
            return null;
        }

        return "/talento/colaborador/{$this->talento()->id}?tab=mi_dia&ot={$task->id}";
    }

    /** Talento: colaborador ACTIVO por user_id. Molde generalizado — los Bloques 1-2 cuelgan de acá. */
    public function talento(): ?TalentoColaborador
    {
        if (! $this->talentoLoaded) {
            if (config('unificacion.interruptores.cuenta_activa') && $this->user->isNotActive()) {
                $this->talentoLoaded = true;

                return $this->talento = null;
            }
            $this->talento = TalentoColaborador::with('user')
                ->where('user_id', $this->user->id)
                ->where('status', 'active')
                ->first();
            $this->talentoLoaded = true;
        }

        return $this->talento;
    }

    /** Vendedor: fila sellers por user_id (todo colaborador nace vendedor por default). */
    public function seller(): ?Seller
    {
        if (! $this->sellerLoaded) {
            $this->seller = Seller::where('user_id', $this->user->id)->first();
            $this->sellerLoaded = true;
        }

        return $this->seller;
    }

    /**
     * Embajador: INERTE por ahora → devuelve null para todos.
     *
     * El esquema vendedor/embajador es excluyente y todo colaborador nace VENDEDOR; el campo de
     * "esquema activo" aún no existe. En la Fase E, cuando exista, esta faceta resolverá el Client por
     * client_id (Client.user_id → fallback login_user → client_main_information.user → client_id) y lo
     * devolverá SOLO si el esquema activo del colaborador es embajador.
     */
    public function embajador(): ?Client
    {
        return null;
    }

    /** Custodia: anclada en el COLABORADOR de Talento (user_id → inventario), NO en Vendedores. */
    public function custodia(): ?TalentoColaborador
    {
        return $this->talento();
    }

    /**
     * "Vista principal" del colaborador cuando tiene varios roles a la vez —
     * decisión de Irving (llamada 2026-10-08): un técnico que TAMBIÉN carga
     * el rol Vendedor (caso real hoy en producción, no hipotético) sigue
     * siendo técnico para efectos de qué pantalla/métricas le corresponden,
     * no vendedor. Misma prioridad que ya usa
     * TalentoColaboradorSyncService::PRIORITY para resolver el department —
     * aquí solo se traduce a una etiqueta de "track" en vez de un department.
     *
     * Puramente informativa: no reemplaza ni oculta seller()/talento()/
     * embajador() — un frontend futuro la usa para decidir qué métricas
     * mostrar como protagonistas, sin tener que rederivar roles.
     */
    public function trackPrincipal(): string
    {
        return self::trackDeRoles($this->user->getRoleNames());
    }

    /**
     * Roles que definen el track, del más prioritario al menos. Es la única lista: el puesto
     * (TalentoColaborador::rolesDePuesto) y el tablero de la ficha leen de aquí. Vendedor va aparte,
     * al final, porque es una función que se suma a otro puesto.
     */
    public const ROLES_POR_PRIORIDAD = ['TECNICO_PLANTA', 'TECNICO_INSTALADOR', 'TECNICO', 'SUPERVISOR_MOSTRADOR', 'Mostrador'];

    public const ROLES_MOSTRADOR = ['Mostrador', 'SUPERVISOR_MOSTRADOR'];

    /**
     * Único criterio para deducir el track desde una lista de roles. Con el interruptor
     * `unificacion.interruptores.track_unico` apagado, SUPERVISOR_MOSTRADOR sigue sin ser mostrador
     * aquí (comportamiento anterior); encendido, lo es, igual que en la ficha.
     * Secciones de Actor::sections() que dependen del track: ver docs/modulos/talento.md (Track).
     */
    public static function trackDeRoles(iterable $roles): string
    {
        // ⚠️ Los nombres de track quedaron al revés del vocabulario del negocio (17-nov-2026): para Irving,
        // planta interna = TECNICO_INSTALADOR (instala con el cliente) y planta externa = TECNICO_PLANTA
        // (la red). Aquí son solo identificadores; lo que ve la gente sale de TalentoColaborador::nombrePuesto().
        $roles = collect($roles);
        $mostrador = config('unificacion.interruptores.track_unico', false)
            ? self::ROLES_MOSTRADOR : ['Mostrador'];

        if ($roles->contains('TECNICO_PLANTA')) {
            return 'tecnico_planta_interna';
        }
        if ($roles->contains('TECNICO_INSTALADOR') || $roles->contains('TECNICO')) {
            return 'tecnico_planta_externa';
        }
        if ($roles->intersect($mostrador)->isNotEmpty()) {
            return 'mostrador';
        }
        if ($roles->contains('Vendedor')) {
            return 'vendedor';
        }

        return 'generico';
    }

    /**
     * Es técnico (interna o externa) para efectos del sidebar/dashboard del
     * Portal — deriva de trackPrincipal() en vez de repetir la lista de
     * roles, para que ambas nunca puedan desincronizarse entre sí.
     */
    public function esTecnico(): bool
    {
        return str_starts_with($this->trackPrincipal(), 'tecnico_');
    }

    /**
     * Técnico de track EXTERNA (visita clientes, rol TECNICO/TECNICO_INSTALADOR) —
     * Fase 4 del dashboard por rol (2026-10-08/09, pendiente desde la Fase 1 por
     * requerir más investigación). Gatilla el mapa "a dónde debo ir hoy" dentro de
     * "Mi progreso"; el técnico de planta (TECNICO_PLANTA) no viaja a clientes, así
     * que nunca lo ve. Deriva de trackPrincipal(), igual que esTecnico().
     */
    public function esTecnicoExterno(): bool
    {
        return $this->trackPrincipal() === 'tecnico_planta_externa';
    }

    /**
     * Es vendedor "de verdad" (track principal = vendedor), no solo tiene
     * una fila sellers() de arrastre — hoy TODO colaborador nace vendedor
     * (ver nota del docblock de la clase), así que seller() por sí solo NO
     * sirve para distinguir el dashboard: un técnico con Vendedor como rol
     * secundario pasaría. Fase 2 del dashboard por rol (2026-10-08).
     */
    public function esVendedorTrack(): bool
    {
        return $this->trackPrincipal() === 'vendedor';
    }

    /**
     * Mostrador — Fase 3 del dashboard por rol (2026-10-08). Mismo criterio
     * que esTecnico()/esVendedorTrack(): deriva de trackPrincipal(), nunca
     * se repite la lista de roles.
     */
    public function esMostradorTrack(): bool
    {
        return $this->trackPrincipal() === 'mostrador';
    }

    /**
     * Super admin "de verdad" para efectos de "Mi equipo" (Fase 5, pedido
     * directo de Irving: "el super admin [ve] todo") — chequeo de ROL
     * directo, nunca de un permiso ancho que algún otro rol cargue de
     * arrastre (ej. Mostrador hoy tiene talento.employees.view por una
     * razón ajena a esto). Incluye el duplicado ES/EN ya documentado en
     * CLAUDE.md (super-administrator / Super Administrador).
     */
    public function esSuperAdminTalento(): bool
    {
        return $this->user->hasAnyRole(['super-administrator', 'Super Administrador', 'DESARROLLADOR']);
    }

    /**
     * Ve la asistencia de todos (24-dic-2026, Romelio): solo quien la gestiona. talento.employees.view no basta: lo
     * tiene Mostrador para la lista de personal, y con él veía a qué hora y desde dónde marcó cada quien.
     */
    public function gestionaAsistencias(): bool
    {
        return $this->user->can('talento.attendance.manage') || $this->esSuperAdminTalento();
    }

    /**
     * Tiene gente a su cargo (talento_colaboradores.supervisor_id apunta a
     * él) — mismo candado ya usado por TalentoColaboradorController::
     * miEquipo() (David, 28-sep): "el supervisor debe poder controlar lo
     * que hacen los trabajadores a su cargo". Rol-agnóstico a propósito:
     * no depende de qué rol tenga el supervisor, solo de si de verdad
     * tiene subordinados directos asignados.
     */
    public function tieneEquipo(): bool
    {
        $col = $this->talento();

        return $col ? $col->subordinados()->exists() : false;
    }

    /**
     * «Mis tickets» según docs/unificacion/12 §3: dirección, supervisión y mostrador (la unión de sus
     * puestos), y solo con el módulo de Tickets activo (sin él el endpoint responde 404).
     */
    private function veMisTickets(): bool
    {
        return ($this->esSuperAdminTalento() || $this->tieneEquipo() || $this->user->hasAnyRole(self::ROLES_MOSTRADOR))
            && app(ModuleManagerService::class)->isActive('addon-tickets');
    }

    /**
     * Secciones del sidebar del portal para ESTE colaborador. Cada entrada se incluye solo si
     * (a) está CONSTRUIDA (flag 'built') y (b) APLICA según la faceta. Faceta null → oculta.
     * Crece por fase: al construir una sección se pone built=true y se cablea su tab en app.js.
     * Estructura de retorno: lista ordenada de items {key, group, label, icon, tab}.
     */
    public function sections(): array
    {
        $esColaborador = fn (): bool => (bool) $this->talento();

        // UNI-T N3 (#2192): listas propias, detrás del interruptor (apagado, no salen).
        $listas = fn (): bool => config('unificacion.interruptores.mi_espacio_listas_n3') && $this->talento();

        // key           grupo          label             icono           tab            aplica                                                built (fase)
        $catalog = [
            ['mi_dia',     'Mi Talento',  'Mi día',         'today',        'inicio',      $esColaborador,                                       true],   // Bloques 1-2
            ['mi_dinero',  'Mi Talento',  'Mi dinero',      'payments',     'dinero',      $esColaborador,                                       true],   // Bloque 2
            ['material',   'Mi trabajo',  'Mi material',    'inventory_2',  'material',    fn () => (bool) $this->custodia(),                     true],   // Fase A (A2 activada)
            ['inventario', 'Mi trabajo',  'Mi inventario',  'inventory',    'mi_inventario', fn () => $esColaborador() && (bool) config('inventario.entregas_colaborador.activo', false), true], // #2538: herramientas, material, préstamos y confirmar recibido (clave de #2537)
            ['calidad',    'Mi trabajo',  'Mi progreso',    'verified',     'calidad',     fn () => $this->esTecnico(),                           true],   // Fase 1 del dashboard por rol (2026-10-08) — label "Mi progreso" a pedido de Irving (se descartó "Mi trabajo": duplicaría el grupo que ya se llama así)
            ['ventas',     'Mi trabajo',  'Mi progreso',    'trending_up',  'mis_ventas',  fn () => $this->esVendedorTrack(),                     true],   // Fase 2 del dashboard por rol (2026-10-08) — mismo label que 'calidad', mutuamente excluyentes por track
            ['mostrador',  'Mi trabajo',  'Mi progreso',    'support_agent','mi_mostrador', fn () => $this->esMostradorTrack(),                   true],   // Fase 3 del dashboard por rol (2026-10-08) — mismo label, mutuamente excluyente con calidad/ventas por track
            ['mis_tareas', 'Mi trabajo',  'Mis tareas',     'task_alt',     'mis_tareas',  $listas,                                              true],
            ['mis_tickets', 'Mi trabajo', 'Mis tickets',    'confirmation_number', 'mis_tickets', fn () => $listas() && $this->veMisTickets(),   true],
            ['prospectos', 'Mi trabajo',  'Mis prospectos', 'groups',       'prospectos',  fn () => (bool) $this->seller(),                       true],   // Fase C
            ['panel',      'Mi trabajo',  'Mi panel',       'insights',     'panel',       fn () => (bool) ($this->seller() || $this->embajador()), false], // Fases D/E
            ['equipo',     'Supervisión', 'Mi equipo',      'groups',       'mi_equipo',   fn () => $this->esSuperAdminTalento() || $this->tieneEquipo(), true], // Fase 5 del dashboard por rol (2026-10-08) — pedido directo de Irving: admin ve a su equipo, super admin ve todo
            ['penalizaciones', 'Supervisión', 'Penalizaciones', 'gavel',  'penalizaciones_equipo', fn () => ($this->esSuperAdminTalento() || $this->tieneEquipo())
                && (! config('unificacion.interruptores.acciones_sin_permiso_n23', false) || $this->tieneEquipo() || $this->user->can('talento.penalties.manage')), true], // 2026-10-20: confirmar las penalizaciones del equipo
            ['documentos', 'Cuenta',      'Mis documentos', 'description',  'documentos',  fn () => $this->user->can('talento.documentos.ver-propios'), true], // Item #9990814
            ['perfil',     'Cuenta',      'Perfil',         'person',       'perfil',      fn (): bool => true,                                  true],
        ];

        $out = [];
        foreach ($catalog as [$key, $group, $label, $icon, $tab, $aplica, $built]) {
            if ($built && $aplica()) {
                $out[] = ['key' => $key, 'group' => $group, 'label' => $label, 'icon' => $icon, 'tab' => $tab];
            }
        }

        return $out;
    }
}
