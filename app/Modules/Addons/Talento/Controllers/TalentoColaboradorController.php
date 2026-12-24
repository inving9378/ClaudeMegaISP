<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoRoleDepartment;
use App\Modules\Addons\Talento\Services\DepartamentoCatalogo;
use Illuminate\Validation\Rule;
use App\Modules\Addons\Talento\Support\Actor;
use App\Models\Credential;
use PDF;
// TalentoEmployeeDocumentController y TalentoAcademyController están en este
// MISMO namespace (Controllers) — sin use, se referencian por nombre corto.
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TalentoColaboradorController extends Controller
{
    // El Mostrador entra a Talento como un técnico (2026-10-22/23).
    private const ROLES_MOSTRADOR = Actor::ROLES_MOSTRADOR;

    /**
     * David (28-sep, corregido el mismo día): 3 comportamientos al entrar a
     * Talento, según quién es:
     *   1. talento.employees.view (admin/DESARROLLADOR/Mostrador) → listado
     *      COMPLETO, sin cambios.
     *   2. Supervisor (tiene subordinados directos vía
     *      talento_colaboradores.supervisor_id, sin el permiso de arriba) →
     *      MISMO listado, pero data() lo filtra solo a sus subordinados —
     *      "el supervisor debe poder controlar lo que hacen los
     *      trabajadores a su cargo".
     *   3. Cualquier otro colaborador con ficha propia → redirige derecho a
     *      ELLA (no tiene a nadie que listar).
     *   4. Sin nada de lo anterior (fallback raro, sin datos que mostrar de
     *      todos modos) → cae al listado.
     */
    public function index()
    {
        $soloMiEquipo = false;

        if (! auth()->user()->can('talento.employees.view')) {
            $miPropioColaborador = Actor::for(auth()->user())->talento();
            $esSupervisor = $miPropioColaborador && $miPropioColaborador->subordinados()->exists();

            if ($miPropioColaborador && ! $esSupervisor) {
                return redirect("/talento/colaborador/{$miPropioColaborador->id}");
            }
            // Sin ficha propia no hay tablero que mostrar, y la lista de colaboradores no es suya
            // (2026-10-23: un Mostrador sin ficha caía en el listado completo).
            if (! $miPropioColaborador && config('unificacion.interruptores.ficha_propia_sin_ficha_n22')) {
                return response()->view('addon-talento::talento.sin-ficha');
            }
            abort_unless($miPropioColaborador, 403, 'Todavía no tienes ficha de colaborador en Talento; pídela a un administrador.');
            // Si es supervisor, cae al listado, pero apuntado a /mi-equipo.
            $soloMiEquipo = $esSupervisor;
        }

        return view('addon-talento::talento.index', ['soloMiEquipo' => $soloMiEquipo]);
    }

    /**
     * Ficha por pestañas de UN colaborador (reestructuración a como está
     * Vendedores: dashboard + ficha — David, 2026-09-28). Las flags de
     * permiso del VIEWER se resuelven aquí server-side (mismo criterio que
     * @can en el resto del proyecto) y se pasan a Vue ya calculadas, en vez
     * de depender de un store de permisos en el cliente solo para decidir
     * qué pestaña mostrar.
     */
    public function ficha($id)
    {
        $this->authorize('talento.view');

        // "Supervisor", tal como lo definió David (28-sep): NO es un rol de
        // Spatie — es la relación 1:1 talento_colaboradores.supervisor_id que
        // ya existe y se asigna al crear/editar un colaborador. El supervisor
        // DIRECTO de este colaborador puede crear/gestionar SUS órdenes,
        // aunque no tenga el permiso general talento.work_orders.manage.
        $miPropioColaborador = Actor::for(auth()->user())->talento();
        $colaboradorDeLaFicha = TalentoColaborador::find($id);
        $esSuSupervisor = $miPropioColaborador
            && $colaboradorDeLaFicha
            && (int) $colaboradorDeLaFicha->supervisor_id === (int) $miPropioColaborador->id;

        // ¿Es la ficha de uno mismo? Un colaborador SIN talento.employees.view
        // (roster completo — staff, no técnicos) igual necesita poder abrir SU
        // PROPIA ficha, su supervisor directo necesita poder abrir la de SU
        // subordinado, y quien gestiona órdenes en general (admin/DESARROLLADOR
        // o, desde el 28-sep, el rol Mostrador — David: "Diana puede crear
        // órdenes/flujo para un técnico") necesita poder abrir la de
        // CUALQUIERA sin que eso implique verle el roster completo. Ninguno de
        // los tres casos requiere talento.employees.view.
        // /talento/api/colaboradores/{id} SÍ exige esa permission a nivel de
        // ruta (check_route_permission), así que el frontend usa un endpoint
        // aparte (miFicha(), por Actor) cuando alguno de los tres aplica.
        $esPropia = $miPropioColaborador && (string) $miPropioColaborador->id === (string) $id;
        $usarEndpointPropio = $esPropia || $esSuSupervisor || $this->abreFichasPorOrdenes();

        // David (28-sep), corrigiendo la pasada anterior: "las que tienen que
        // ver con partes técnicas... que las vean los técnicos, LO DEMÁS LO
        // DEBE VER TODO EL MUNDO" — o sea, la ficha PROPIA de un colaborador
        // debe mostrarle SUS PROPIOS datos (compensación, liquidaciones,
        // asistencia, etc.) aunque el rol de ese colaborador (ej. TECNICO) no
        // tenga otorgado el permiso de STAFF correspondiente — esos permisos
        // son para que un admin vea a CUALQUIERA, no deberían ser requisito
        // para verse a uno mismo. Mismo criterio que ya se usa para decidir
        // el endpoint (arriba): uno mismo, su supervisor directo, o quien
        // gestiona en general.
        $tieneAccesoAmplio = $esPropia || $esSuSupervisor || auth()->user()->can('talento.employees.view');

        // La ficha de otro que no se puede ver lleva a la propia (2026-10-23): antes se abría vacía,
        // y el Mostrador podía recorrer a todos con las flechas.
        if (! $tieneAccesoAmplio && ! $this->abreFichasPorOrdenes()) {
            return redirect('/talento');
        }

        $permisos = [
            // La lista de colaboradores (ruta «Colaboradores» y flechas anterior/siguiente) solo
            // para quien puede verla; quien entra a su propia ficha como un técnico no la ve.
            'lista_colaboradores' => auth()->user()->can('talento.employees.view'),
            'ordenes'         => auth()->user()->can('talento.work_orders.view') || $tieneAccesoAmplio,
            // Distinción ver-lo-mío vs gestionar-de-todos (David, 28-sep):
            // un técnico viendo SU PROPIA ficha ya tiene sus órdenes de hoy en
            // "Mi día" — esta pestaña admin (con crear/validar)
            // solo se le muestra si además gestiona órdenes O es su supervisor
            // directo. A propósito NO lleva $tieneAccesoAmplio (verse a uno
            // mismo no debe dar de gratis el botón "Nueva orden").
            'ordenes_manage'  => auth()->user()->can('talento.work_orders.manage') || $esSuSupervisor,
            'compensacion'    => auth()->user()->can('talento.compensation.view') || $tieneAccesoAmplio,
            // David (28-sep): "solo el superior o superiores deberían poder
            // asignarle reglas, no uno mismo" — mismo criterio que
            // ordenes_manage, a propósito SIN $tieneAccesoAmplio (verse a
            // uno mismo no da de gratis la capacidad de asignarse una regla).
            'compensacion_manage' => auth()->user()->can('talento.compensation.manage') || $esSuSupervisor,
            'liquidaciones'   => auth()->user()->can('talento.liquidation.view') || $tieneAccesoAmplio,
            // Mismo criterio que ordenes_manage/compensacion_manage: ver la
            // liquidación PROPIA es autoservicio (ya cubierto arriba), pero
            // calcularla/cerrarla es una acción de nómina — a propósito SIN
            // $tieneAccesoAmplio, nadie se auto-calcula/auto-cierra su pago.
            'liquidaciones_manage' => auth()->user()->can('talento.liquidation.manage') || $esSuSupervisor,
            // Sin $tieneAccesoAmplio (24-dic-2026): la de otra persona solo la ve quien gestiona asistencias.
            'asistencia'      => $esPropia || $esSuSupervisor || Actor::for(auth()->user())->gestionaAsistencias(),
            // Las 4 "técnicas" también llevan $tieneAccesoAmplio — el filtro
            // real de "solo técnicos" ya lo impone esTecnico() en el
            // frontend (depende del colaborador VISTO, no de quién mira), no
            // hace falta duplicarlo aquí.
            'campo'           => auth()->user()->can('talento.work_orders.view') || $tieneAccesoAmplio,
            // David (30-sep), corrigiendo el criterio de ayer solo para
            // esto: la evidencia fotográfica la sube quien ESTUVO en el
            // sitio — el propio técnico, no su supervisor ("un supervisor
            // no debe tener que ir al lugar a comprobar que sea verdad").
            // A propósito CON $tieneAccesoAmplio (a diferencia de
            // ordenes_manage/rutas_manage): subir evidencia es
            // autoservicio, el anti-fraude real ya vive en
            // FieldMediaService (marca de agua + distancia GPS al
            // domicilio del cliente), no en excluir a quien la capturó.
            'campo_evidencia_manage' => auth()->user()->can('talento.work_orders.manage') || $tieneAccesoAmplio,
            'cajas'           => auth()->user()->can('talento.caja.view') || $tieneAccesoAmplio,
            'rutas'           => auth()->user()->can('talento.routes.view') || $tieneAccesoAmplio,
            // David (28-sep): "esa ruta debería hacerla el superior o
            // superiores" — mismo criterio que ordenes_manage, a propósito
            // SIN $tieneAccesoAmplio (verse a uno mismo no da de gratis la
            // capacidad de armarse su propia ruta).
            'rutas_manage'    => auth()->user()->can('talento.routes.manage') || $esSuSupervisor,
            'calidad'         => auth()->user()->can('talento.quality.view') || $tieneAccesoAmplio,
            // Validar una inspección es revisión INDEPENDIENTE — a
            // propósito SIN $tieneAccesoAmplio (quien inspeccionó no
            // valida su propio trabajo, mismo criterio que
            // esSupervisorDeInspeccion() en el controller).
            'calidad_validar' => auth()->user()->can('talento.quality.manage') || $esSuSupervisor,
            // Catálogo de estándares (crear/editar/imagen) es política de
            // empresa, no gestión de equipo — a propósito SOLO admin
            // (talento.quality.manage), sin excepción de supervisor.
            'calidad_estandares_manage' => auth()->user()->can('talento.quality.manage'),
            'proyectos'       => auth()->user()->can('talento.projects.view') || $tieneAccesoAmplio,
            // David (28-sep): "el proyecto lo crea un superior... quita el
            // botón Nuevo proyecto y déjalo solo para los superiores" — es
            // una acción GLOBAL (no hay un colaborador_id puntual al crear
            // un proyecto), así que el criterio es "ser supervisor de
            // alguien" (igual que compensacion.rules()/cajas settings), NO
            // $esSuSupervisor (que es respecto al colaborador de ESTA
            // ficha) ni $tieneAccesoAmplio (verse a uno mismo no da de
            // gratis el botón).
            'proyectos_manage' => auth()->user()->can('talento.projects.manage')
                || (bool) ($miPropioColaborador?->subordinados()->exists()),
            // El bono del proyecto es dinero: solo el permiso (TalentoProjectController::awardBonus()).
            'proyectos_bono'  => auth()->user()->can('talento.projects.manage'),
            'penalizaciones'  => auth()->user()->can('talento.penalties.view') || $tieneAccesoAmplio,
            // David (28-sep): "los técnicos no pueden penalizarse, eso no lo
            // haría nadie ahí, solo debe mostrarse las penalizaciones... el
            // superior es el que penaliza, no ellos mismos, en caso de tener
            // subordinados sí lo pueden hacer" — mismo criterio que
            // ordenes_manage/rutas_manage, a propósito SIN $tieneAccesoAmplio
            // (verse a uno mismo no da de gratis la capacidad de
            // penalizarse — y de hecho es estructuralmente imposible, ver
            // TalentoPenaltyController::applyPenalty()).
            'penalizaciones_manage' => auth()->user()->can('talento.penalties.manage') || $esSuSupervisor,
            'credenciales'    => auth()->user()->can('talento.credentials.view') || $tieneAccesoAmplio,
            // Carnet (2026-10-22): sus datos los cambia la persona o un administrador; el diseño
            // (frente, reverso y logo) es uno para todos y lo cambia quien entra a Configuración › Ventas.
            'carnet_editar'   => $this->puedeEditarCarnet($colaboradorDeLaFicha),
            'carnet_diseno'   => auth()->user()->can('config_view_sales'),
            // David (28-sep): "la pestaña de por colaborador debe salirle
            // solo a los superiores" — a diferencia del resto de los
            // *_manage, a propósito SIN $esSuSupervisor implícito en
            // "verse a uno mismo": aquí NI SIQUIERA uno mismo entra (el
            // colaborador no gestiona su propia credencial/fondo, se
            // entera por correo automático) — solo admin/DESARROLLADOR o
            // ser supervisor de ESTA persona. Mismo criterio que
            // TalentoCredentialController::esSuperiorDe() (2026-10-27: decía "de ALGUIEN" y en
            // su propia ficha el supervisor veía la gestión, que el servidor le negaba con 403).
            'credenciales_manage' => auth()->user()->can('talento.credentials.view')
                || auth()->user()->can('talento.funds.view')
                || auth()->user()->can('talento.employees.view')
                || $esSuSupervisor,
            'finiquito'       => auth()->user()->can('talento.loans.view') || $tieneAccesoAmplio,
            // Préstamos: uno mismo puede VER su saldo (mismo criterio que
            // ordenes_manage) — registrar/autorizar un préstamo SÍ es
            // gestión, a propósito SIN $tieneAccesoAmplio. Supervisor DIRECTO de esta persona,
            // como TalentoLoanSettlementController::esGestorDePrestamosDe() (2026-10-27).
            'prestamos_manage' => auth()->user()->can('talento.loans.manage')
                || $esSuSupervisor,
            // Finiquito: a diferencia del resto, SIN excepción de
            // autoservicio ni siquiera para ver (calcular/cerrar tu propio
            // finiquito no tiene sentido estando activo) — mismo criterio
            // que credenciales_manage (supervisor directo, como esSuperiorDeFiniquito()).
            'settlement_manage' => auth()->user()->can('talento.settlement.view')
                || auth()->user()->can('talento.liquidation.view')
                || $esSuSupervisor,
            'custodia'        => auth()->user()->can('talento.custody.view') || $tieneAccesoAmplio,
            // David (28-sep): "a no ser que sea supervisor o los otros
            // roles... quita el buscador de colaboradores" — el
            // buscador/grilla es una capacidad GLOBAL (no atada al
            // colaborador de ESTA ficha), mismo criterio que
            // proyectos_manage/credenciales_manage. NO se usa
            // talento.custody.view aquí (a propósito): ese permiso lo
            // tiene también TECNICO directo (ver
            // TalentoCustodiaController::puedeVerCustodiaDe()) y por eso
            // NO sirve para distinguir "staff que puede buscar a
            // cualquiera" de "técnico viendo solo lo suyo".
            'custodia_buscador' => auth()->user()->can('talento.employees.view')
                || (bool) ($miPropioColaborador?->subordinados()->exists()),
            'dispositivos'    => auth()->user()->can('talento.devices.view') || $tieneAccesoAmplio,
            // David (28-sep): "en dispositivos vinculados sigue el buscar
            // colaborador" — mismo criterio que custodia_buscador/
            // embajadores_buscador: talento.employees.view o CUALQUIER
            // supervisor, NO talento.devices.view (esa también la tiene
            // TECNICO directo, no distingue).
            'dispositivos_buscador' => auth()->user()->can('talento.employees.view')
                || (bool) ($miPropioColaborador?->subordinados()->exists()),
            'roles_multiples' => auth()->user()->can('talento.embajadores.view') || $tieneAccesoAmplio,
            // David (28-sep): "oculta el buscador aquí también, igual que
            // en Custodia" — mismo criterio que custodia_buscador:
            // talento.employees.view o CUALQUIER supervisor, NO
            // talento.embajadores.view (esa también la tiene TECNICO
            // directo, no distingue).
            'embajadores_buscador' => auth()->user()->can('talento.employees.view')
                || (bool) ($miPropioColaborador?->subordinados()->exists()),
            // Nuevas (item 1b, 28-sep): expediente/paquetes de documentos y
            // academia — antes solo pantallas globales, ahora también
            // pestañas de la ficha propia.
            'documentos'      => auth()->user()->can('talento.expediente.view') || $tieneAccesoAmplio,
            // David (29-sep), corrigiendo el criterio anterior: "fíjate en
            // Vendedores como está hecho" — ahí (staff viendo el expediente
            // de un vendedor) el botón "Completar documento" y los
            // recuadros de firma se muestran sin carve-outs. La ficha
            // propia debe verse EXACTAMENTE igual — mismo componente
            // (TalentoExpedienteDocumentos.vue), así que este flag AHORA SÍ
            // incluye $esPropia (uno mismo puede firmar cualquier slot de
            // SU PROPIO documento y completar SUS propios huecos, igual
            // que staff podría hacerlo por él). Ver
            // TalentoEmployeeDocumentController::puedeGestionarDocumentosDe().
            'documentos_gestionar' => auth()->user()->can('talento.expediente.documentos.gestionar')
                || auth()->user()->can('talento.work_orders.manage')
                || $esSuSupervisor
                || $esPropia,
            'academia'        => auth()->user()->can('talento.academy.view') || $tieneAccesoAmplio,
            // David (29-sep), verificando "Información": el botón "Gestión
            // de acceso (Administradores)" (link directo a /administracion/
            // user/{id}/editar) se mostraba SIEMPRE, sin gate — un técnico
            // viendo su propia ficha lo veía pero al hacer clic caía en
            // 403/redirect silencioso.
            //
            // CORRECCIÓN (29-sep, pedido explícito de David tras el primer
            // fix): "si es solo para administradores, quítalo de ahí y
            // déjalo específicamente para los superiores y desarrollador"
            // — confirmado que quiere acceso REAL (no solo visibilidad):
            // el supervisor directo puede editar la cuenta de sistema de
            // su subordinado (contraseña/contacto/rol), igual que un
            // admin, SOLO para su(s) subordinado(s) — nunca un usuario
            // ajeno. A propósito SIN $esPropia (verse a uno mismo no da
            // acceso a editar la propia cuenta desde aquí — es la misma
            // pantalla admin, con su propio candado real en
            // UserController::puedeGestionarUsuario()/
            // esSupervisorTalentoDe(), que valida el objetivo exacto).
            'informacion_gestion_acceso' => auth()->user()->can('user_edit_user') || $esSuSupervisor,
            // «Mis prospectos» abre cada prospecto en el CRM solo si puede editarlos ahí.
            'crm_editar' => auth()->user()->can('crm_edit_crm'),
        ];

        // Lo que estaba en el Portal (que se retiró el 2026-10-23) son pestañas de la propia ficha:
        // las mismas secciones que el Portal le daba a esta persona. SOLO para uno mismo, JAMÁS para
        // el supervisor viendo a su subordinado: completar órdenes, subir evidencia o firmar es
        // autoservicio self-scoped por Actor — que el supervisor actuara ahí "por" su subordinado
        // equivaldría a falsificar su firma/evidencia.
        $secciones = $esPropia && auth()->user()->can('portal.colaborador')
            ? array_column(Actor::for(auth()->user())->sections(), 'key')
            : [];

        return view('addon-talento::talento.ficha', [
            'id' => $id,
            'permisos' => $permisos,
            'esPropia' => $usarEndpointPropio,
            'secciones' => $secciones,
            // David (29-sep): "Academia — debe poder entrar a los cursos y
            // empezarlos ahí mismo". A diferencia de Documentos, TalentoAcademia
            // .vue (catálogo completo: ver curso, tomar examen) es SIEMPRE
            // self-scoped por auth()->id() en el backend — no tiene forma de
            // apuntarlo al colaborador de la ficha. Solo tiene sentido montarlo
            // cuando quien mira ES literalmente ese colaborador (nunca su
            // supervisor: "tomar el examen por él" sería falsificarlo, mismo
            // criterio que las pestañas del Portal) — señal aparte de esPropia de arriba,
            // que también es true para el supervisor.
            'esUnoMismoLiteral' => $esPropia,
        ]);
    }

    /**
     * "Mi progreso" nativo dentro de la pestaña Información de la ficha —
     * pedido de Irving (2026-10-09): que no haga falta ir al Portal/"Mi
     * progreso" para verlo, debe salir directo en el dashboard de Talento.
     * Mismo motor que PortalTecnicoController::miCalidad() (DashboardService
     * ::calidadTecnico()/mapaTecnico()), pero parametrizado por el
     * colaborador DE LA FICHA — no por auth()->user() — así que no se reusa
     * ese endpoint tal cual (ahí es siempre self-scoped). Mismo candado que
     * ficha(): uno mismo, su supervisor directo, o quien tiene
     * talento.employees.view. Solo aplica a colaboradores con rol técnico
     * (igual que la pestaña "Mi progreso" del Portal) — para los demás
     * devuelve es_tecnico:false y el frontend no pinta nada.
     */
    public function progreso($id)
    {
        $this->authorize('talento.view');

        $colaboradorDeLaFicha = TalentoColaborador::with('user')->find($id);
        abort_if(!$colaboradorDeLaFicha, 404);

        $miPropioColaborador = Actor::for(auth()->user())->talento();
        $esPropia = $miPropioColaborador && (string) $miPropioColaborador->id === (string) $id;
        $esSuSupervisor = $miPropioColaborador
            && (int) $colaboradorDeLaFicha->supervisor_id === (int) $miPropioColaborador->id;
        $tieneAccesoAmplio = $esPropia || $esSuSupervisor || auth()->user()->can('talento.employees.view');

        abort_unless($tieneAccesoAmplio, 403);

        // El Mostrador tiene el mismo tablero que un técnico (2026-10-23).
        $esTecnico = $colaboradorDeLaFicha->user
            && (config('unificacion.interruptores.track_unico', false)
                ? Actor::for($colaboradorDeLaFicha->user)->trackPrincipal() !== 'vendedor'
                    && Actor::for($colaboradorDeLaFicha->user)->trackPrincipal() !== 'generico'
                : collect($colaboradorDeLaFicha->user->getRoleNames())
                    ->intersect(array_merge(['TECNICO', 'TECNICO_INSTALADOR', 'TECNICO_PLANTA'], self::ROLES_MOSTRADOR))
                    ->isNotEmpty());

        if (!$esTecnico) {
            return response()->json(['es_tecnico' => false]);
        }

        $service = app(\App\Modules\Addons\Talento\Services\DashboardService::class);
        $data = $service->calidadTecnico((int) $id);
        $data['es_tecnico'] = true;
        $data['es_externo'] = Actor::for($colaboradorDeLaFicha->user)->esTecnicoExterno();
        if ($data['es_externo']) {
            $data['mapa'] = $service->mapaTecnico((int) $id);
        }
        $data['regla_desempeno'] = $service->reglaDesempeno((int) $id);

        return response()->json($data);
    }

    /**
     * Ficha propia, de un subordinado directo, o de CUALQUIERA si quien pide
     * gestiona órdenes en general (talento.work_orders.manage — admin/
     * DESARROLLADOR/Mostrador) — ninguno de los tres exige
     * talento.employees.view (esa es visibilidad de ROSTER completo, un
     * permiso más amplio que "puedo crear/ver órdenes de este colaborador").
     * Mismo shape de respuesta que show(), para que el frontend
     * (TalentoColaboradorFicha.vue) pueda usar cualquiera de los dos
     * endpoints según lo que decidió ficha().
     */
    public function miFicha(?string $id = null)
    {
        $colaborador = $this->resolverColaboradorAutoservicio($id);

        $colaborador->load(['user', 'supervisor.user', 'subordinados.user']);

        if ($colaborador->user) {
            $colaborador->user->role_names = $colaborador->user->getRoleNames();
        }
        $colaborador->puesto_nombre = $colaborador->puestoNombre();
        $colaborador->user?->append('url_photography');

        $this->hideExpedienteFields($colaborador);
        // Su propio RFC sí: sale en su carnet y él mismo lo cambia en «Editar foto y datos»
        // (2026-10-23: en la ficha propia el carnet salía sin RFC).
        if ((string) Actor::for(auth()->user())->talento()?->id === (string) $colaborador->id) {
            $colaborador->user?->makeVisible('rfc');
        }

        return response()->json($colaborador);
    }

    /**
     * Credencial/gafete del colaborador — David (2-oct-2026): "en la pestaña
     * de informacion faltan las credenciales como mismo esta en vendedores".
     * Reusa TAL CUAL el mismo template compartido (App\Models\Credential,
     * las 3 imagenes frontal/reverso/logo que ya configura Vendedores en
     * /configuracion/credencial) y la MISMA vista pdf.blade.php de
     * Vendedores (solo se le agrego $titulo, con default 'Vendedor' para no
     * romper su comportamiento) — "servicios compartidos unicos", no se
     * duplica ninguna plantilla ni se sube una imagen nueva.
     */
    public function pdf(Request $request, string $id)
    {
        $colaborador = $this->resolverColaboradorAutoservicio($id);

        // ?descargar=1 la baja como archivo (2026-10-28, video de Irving: «ni me la descarga, nada más
        // me mandó a otra página»); sin él se abre en el navegador, como antes.
        return $this->renderCredencialPdf($colaborador, $request->boolean('descargar'));
    }

    /**
     * Version para la app movil: la ruta publica (fuera del grupo
     * web+auth+session) va protegida SOLO por el middleware `signed` de
     * Laravel -- el telefono abre este link con su navegador normal
     * (Linking.openURL), sin cookie de sesion, asi que la firma de la URL
     * ES la autorizacion (se genera ya verificada desde el endpoint Sanctum
     * TalentoMobileEquipoController::credencialPdfUrl). 10 minutos de vida.
     */
    public function pdfFirmado(string $id)
    {
        $colaborador = TalentoColaborador::findOrFail($id);

        return $this->renderCredencialPdf($colaborador);
    }

    /**
     * Foto de la credencial en la app con enlace firmado (2026-10-29). Desde fuera de la oficina
     * nginx pide contraseña en /storage y /perfiles; este enlace queda libre y lo protege la firma,
     * así las fotos del personal no se abren a internet. Mismo orden que User::url_photography.
     */
    public function fotoFirmada(string $id)
    {
        $foto = TalentoColaborador::findOrFail($id)->user?->photography;
        $disco = \Illuminate\Support\Facades\Storage::disk('public');

        $ruta = match (true) {
            $foto && $disco->exists($foto) => $disco->path($foto),
            $foto && is_file(public_path('perfiles/' . basename($foto))) => public_path('perfiles/' . basename($foto)),
            default => public_path('assets/images/users/avatar-1.jpg'),
        };

        return response()->file($ruta, ['Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * Datos del carnet (2026-10-22): cada colaborador cambia su foto, nombre, teléfono, correo y RFC
     * desde su propia ficha, y quien administra credenciales, los de cualquiera. Se guardan en su
     * usuario (los mismos de Administración › Usuarios).
     */
    public function carnet(string $id)
    {
        $colaborador = $this->colaboradorDelCarnet($id);

        return response()->json($this->datosCarnet($colaborador->user));
    }

    public function actualizarCarnet(Request $request, string $id)
    {
        $colaborador = $this->colaboradorDelCarnet($id);
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'father_last_name' => 'nullable|string|max:100',
            'mother_last_name' => 'nullable|string|max:100',
            'phone'            => 'nullable|string|max:20',
            'email'            => 'nullable|email|max:150',
            'rfc'              => 'nullable|string|max:13',
            'foto'             => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $user = $colaborador->user;
        if ($request->hasFile('foto')) {
            // Igual que "Mi perfil": disco public, uploads/perfil/{id}/…
            $foto = (new \App\Services\FileUploadService())->uploadImage($request->file('foto'), 'perfil/' . $user->id);
            if (! $foto) {
                return response()->json(['error' => 'No se pudo guardar la foto. Intenta con otra imagen.'], 422);
            }
            $user->photography = $foto;
        }
        $user->name             = $data['name'];
        $user->father_last_name = $data['father_last_name'] ?? null;
        $user->mother_last_name = $data['mother_last_name'] ?? null;
        $user->phone            = $data['phone'] ?? null;
        $user->email            = $data['email'] ?? null;
        $user->rfc              = isset($data['rfc']) ? strtoupper(trim($data['rfc'])) : null;
        $user->save();

        return response()->json($this->datosCarnet($user->fresh()));
    }

    private function colaboradorDelCarnet(string $id): TalentoColaborador
    {
        $colaborador = TalentoColaborador::with('user')->findOrFail($id);
        abort_unless($this->puedeEditarCarnet($colaborador), 403, 'Solo puedes cambiar tu propia credencial.');
        abort_unless($colaborador->user, 404, 'Este colaborador no tiene un usuario del sistema.');

        return $colaborador;
    }

    private function puedeEditarCarnet(?TalentoColaborador $colaborador): bool
    {
        if (! $colaborador) {
            return false;
        }
        $actor = Actor::for(auth()->user());

        return (string) $actor->talento()?->id === (string) $colaborador->id
            || $actor->esSuperAdminTalento()
            || auth()->user()->can('talento.credentials.manage');
    }

    private function datosCarnet(User $user): array
    {
        return $user->only(['name', 'father_last_name', 'mother_last_name', 'phone', 'email', 'rfc', 'photography'])
            + ['url_photography' => $user->photography ? $user->url_photography : null];
    }

    private function renderCredencialPdf(TalentoColaborador $colaborador, bool $descargar = false)
    {
        $colaborador->loadMissing('user');

        $seller = (object) [
            'name' => $colaborador->user?->name,
            'father_last_name' => $colaborador->user?->father_last_name,
            'mother_last_name' => $colaborador->user?->mother_last_name,
            'phone' => $colaborador->user?->phone,
            'email' => $colaborador->user?->email,
            'rfc' => $colaborador->user?->rfc,
            'photography' => $colaborador->user?->photography,
        ];

        $front_image_name = Credential::where('type', 'frontal')->select('name')->first();
        $back_image_name  = Credential::where('type', 'reverso')->select('name')->first();
        $logo_image_name  = Credential::where('type', 'logo')->select('name')->first();
        $titulo = $colaborador->puestoNombre() ?? 'Colaborador';

        $pdf = PDF::loadView('meganet.module.vendors.pdf', compact(
            'seller', 'front_image_name', 'back_image_name', 'logo_image_name', 'titulo'
        ));

        $archivo = 'credencial-' . (Str::slug(trim(($colaborador->user?->name ?? '') . ' '
            . ($colaborador->user?->father_last_name ?? ''))) ?: $colaborador->id) . '.pdf';

        return $descargar ? $pdf->download($archivo) : $pdf->stream($archivo);
    }

    /**
     * Progreso académico + certificaciones — mismo criterio de acceso que
     * miFichaDocumentos() de arriba, para la pestaña "Academia".
     */
    public function miFichaAcademia(string $id)
    {
        $colaborador = $this->resolverColaboradorAutoservicio($id);

        $academyController = app(TalentoAcademyController::class);

        return response()->json([
            'progress' => json_decode($academyController->progressForColaborador($colaborador->id)->getContent()),
            'certifications' => json_decode($academyController->certificationsForColaborador($colaborador->id)->getContent()),
        ]);
    }

    /**
     * Resuelve — o aborta 403/404 — el colaborador que el usuario logueado
     * puede ver en autoservicio: él mismo, su subordinado directo
     * (talento_colaboradores.supervisor_id), o cualquiera si gestiona
     * órdenes en general (talento.work_orders.manage — admin/DESARROLLADOR/
     * Mostrador). Punto único de esta regla — la usan miFicha(),
     * miFichaDocumentos() y miFichaAcademia() para no repetirla 3 veces.
     */
    private function resolverColaboradorAutoservicio(?string $id): TalentoColaborador
    {
        $miPropioColaborador = Actor::for(auth()->user())->talento();

        if ($id !== null && $miPropioColaborador === null && $this->abreFichasPorOrdenes()) {
            // Quien gestiona órdenes en general (ej. Mostrador) no
            // necesariamente tiene su propio registro de colaborador —
            // Diana no es "un talento", pero sí puede crearle órdenes a uno.
            $colaborador = TalentoColaborador::find($id);
            abort_if(! $colaborador, 404);

            return $colaborador;
        }

        if ($id === null || (string) $id === (string) ($miPropioColaborador->id ?? null)) {
            abort_if(! $miPropioColaborador, 404, 'No tienes un perfil de colaborador activo.');

            return $miPropioColaborador;
        }

        $colaborador = $miPropioColaborador->subordinados()->where('id', $id)->first()
            ?? ($this->abreFichasPorOrdenes() ? TalentoColaborador::find($id) : null);
        abort_if(! $colaborador, 403, 'No tienes permiso para ver a este colaborador.');

        return $colaborador;
    }

    /**
     * Listado de "mi equipo" — self-scoped, SOLO los subordinados DIRECTOS
     * del que pide (talento_colaboradores.supervisor_id) — sin exigir
     * talento.employees.view (roster completo). "El supervisor debe poder
     * controlar lo que hacen los trabajadores a su cargo" (David, 28-sep),
     * pero nada más — es un candado de seguridad, no un filtro opcional:
     * el where('supervisor_id', ...) es SIEMPRE forzado, ignorando
     * cualquier otro id que alguien intente mandar.
     */
    public function miEquipo(Request $request)
    {
        $this->authorize('talento.view');

        $miPropioColaborador = Actor::for(auth()->user())->talento();
        abort_if(! $miPropioColaborador, 404, 'No tienes un perfil de colaborador activo.');

        $q = TalentoColaborador::with(['user', 'supervisor.user'])
            ->where('supervisor_id', $miPropioColaborador->id)
            ->when($request->search, fn ($q, $s) => $this->buscarPorNombre($q, (string) $s))
            ->tap(fn($q) => $this->filtrarPorEstado($q, $request->status))
            ->when($request->type,   fn($q, $t) => $q->where('type', $t))
            ->when($request->department, fn($q, $d) => $q->where('department', $d))
            ->orderBy('id', 'desc')
            ->paginate($request->per_page ?? 25);

        $q->each(function ($col) {
            if ($col->user) {
                $col->user->role_names = $col->user->getRoleNames();
            }
        });

        $this->hideExpedienteFields($q->getCollection());

        return response()->json($q);
    }

    public function data(Request $request)
    {
        $this->authorize('talento.view');

        $q = TalentoColaborador::with(['user', 'supervisor.user'])
            ->when($request->search, fn ($q, $s) => $this->buscarPorNombre($q, (string) $s))
            ->tap(fn($q) => $this->filtrarPorEstado($q, $request->status))
            ->when($request->type,   fn($q, $t) => $q->where('type', $t))
            ->when($request->department, fn($q, $d) => $q->where('department', $d))
            ->orderBy('id', 'desc')
            ->paginate($request->per_page ?? 25);

        // Enrich each user with their Spatie roles (read-only) for the list
        $q->each(function ($col) {
            if ($col->user) {
                $col->user->role_names = $col->user->getRoleNames();
            }
        });

        $this->hideExpedienteFields($q->getCollection());

        // Quien llega aquí sin poder ver la lista (crea órdenes de trabajo: elige a quién) solo
        // necesita el nombre (2026-10-23).
        if (! auth()->user()->can('talento.employees.view')) {
            $q->getCollection()->each(function ($col) {
                $col->setVisible(['id', 'user_id', 'type', 'status', 'user']);
                $col->user?->setVisible(['id', 'name', 'father_last_name', 'mother_last_name']);
            });
        }

        return response()->json($q);
    }

    /**
     * Quien gestiona órdenes en general puede abrir la ficha de cualquiera, salvo el Mostrador
     * (2026-10-23): entra a Talento como un técnico, a su propio tablero, y de los demás solo ve
     * cuánto cobra cada uno en Liquidaciones. Sus órdenes las crea desde «Órdenes de trabajo».
     */
    private function abreFichasPorOrdenes(): bool
    {
        return auth()->user()->can('talento.work_orders.manage')
            && ! (config('unificacion.interruptores.track_unico', false)
                ? Actor::for(auth()->user())->trackPrincipal() === 'mostrador'
                : auth()->user()->hasAnyRole(self::ROLES_MOSTRADOR));
    }

    public function store(Request $request)
    {
        $this->authorize('talento.colaboradores.create');

        $data = $request->validate([
            'user_id'       => 'required|exists:users,id|unique:talento_colaboradores,user_id',
            'type'          => 'required|in:interno,externo',
            'department'    => $this->departmentRules(null),
            'supervisor_id' => 'nullable|exists:talento_colaboradores,id',
            'hire_date'     => 'nullable|date',
            'status'        => 'required|in:active,inactive,suspended',
            'base_salary'   => 'nullable|numeric|min:0',
            'notes'         => 'nullable|string',
            ...$this->expedienteValidationRules(),
        ]);

        $colaborador = TalentoColaborador::create($data);

        return response()->json($colaborador->load('user'), 201);
    }

    public function show($id)
    {
        $this->authorize('talento.view');

        $colaborador = TalentoColaborador::with(['user', 'supervisor.user', 'subordinados.user'])
            ->findOrFail($id);

        // Enrich with Spatie roles (read-only display — roles are managed in Administradores)
        if ($colaborador->user) {
            $colaborador->user->role_names = $colaborador->user->getRoleNames();
        }
        $colaborador->puesto_nombre = $colaborador->puestoNombre();
        $colaborador->user?->append('url_photography');

        $this->hideExpedienteFields($colaborador);

        return response()->json($colaborador);
    }

    public function update(Request $request, $id)
    {
        $this->authorize('talento.manage');

        $colaborador = TalentoColaborador::findOrFail($id);

        $data = $request->validate([
            'type'          => 'sometimes|in:interno,externo',
            'department'    => $this->departmentRules($colaborador->department),
            'supervisor_id' => 'nullable|exists:talento_colaboradores,id',
            'equipo'        => 'nullable|string|max:100',
            'hire_date'     => 'nullable|date',
            'status'        => 'sometimes|in:active,inactive,suspended',
            'base_salary'   => 'nullable|numeric|min:0',
            'notes'         => 'nullable|string',
            ...$this->expedienteValidationRules(),
        ]);

        // Prevent self-referencing supervisor
        if (isset($data['supervisor_id']) && $data['supervisor_id'] == $colaborador->id) {
            return response()->json(['error' => 'Un colaborador no puede ser su propio supervisor.'], 422);
        }

        // UNI-T C4c (#957): con el interruptor apagado, equipo se ignora y no hay historial.
        $c4c = (bool) config('unificacion.interruptores.supervision_ficha_c4c');
        if (! $c4c) {
            unset($data['equipo']);
        }
        $antes = $colaborador->only(['supervisor_id', 'equipo']);

        $colaborador->update($data);

        if ($c4c) {
            foreach (['supervisor_id', 'equipo'] as $campo) {
                if (! array_key_exists($campo, $data)) {
                    continue;
                }
                $nuevo = $colaborador->{$campo};
                if ((string) $antes[$campo] === (string) $nuevo) {
                    continue;
                }
                \DB::table('talento_colaborador_supervision_historial')->insert([
                    'colaborador_id' => $colaborador->id,
                    'campo'          => $campo,
                    'valor_anterior' => $antes[$campo],
                    'valor_nuevo'    => $nuevo,
                    'cambiado_por'   => auth()->id(),
                    'created_at'     => now(),
                ]);
            }
        }

        return response()->json($colaborador->load('user', 'supervisor.user'));
    }

    /** Historial de cambios de supervisor/equipo (UNI-T C4c, #957). */
    public function supervisionHistorial($id)
    {
        $this->authorize('talento.manage');

        $filas = \DB::table('talento_colaborador_supervision_historial as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.cambiado_por')
            ->where('h.colaborador_id', $id)
            ->orderByDesc('h.id')
            ->get(['h.campo', 'h.valor_anterior', 'h.valor_nuevo', 'h.created_at', 'u.name as cambiado_por']);

        return response()->json(['data' => $filas]);
    }

    public function destroy($id)
    {
        // FIX (1-oct-2026, a petición de David): eliminar un colaborador es más
        // sensible que crear/editar (talento.manage, que tienen más roles además
        // de admin/DESARROLLADOR) — se gatea con un permiso propio, dado SOLO a
        // super-administrator y DESARROLLADOR (migración
        // grant_talento_colaboradores_delete_to_admin_y_desarrollador).
        $this->authorize('talento.colaboradores.delete');

        $colaborador = TalentoColaborador::findOrFail($id);
        $colaborador->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Reglas de validación de los campos del expediente RH (item #199 — Hijo A).
     */
    private function expedienteValidationRules(): array
    {
        return [
            'birth_date'              => 'nullable|date',
            'curp'                    => 'nullable|string|max:18',
            'nss'                     => 'nullable|string|max:11',
            'emergency_contact_name'  => 'nullable|string|max:150',
            'emergency_contact_phone' => 'nullable|string|max:20',
            'relation_type'           => 'nullable|in:indeterminada,determinada,obra',
            'relation_end_date'       => 'nullable|date',
            'pay_frequency'           => 'nullable|in:semanal,quincenal,mensual',
            'work_location'           => 'nullable|string|max:150',
            'shift_start'             => 'nullable|date_format:H:i',
            'shift_end'               => 'nullable|date_format:H:i',
            'work_days'               => 'nullable|string|max:100',
        ];
    }

    /**
     * RFC y domicilio completo (item #199) viven en `users`, no en `talento_colaboradores` —
     * se ocultan aparte porque el `user` cargado por relación no pasa por EXPEDIENTE_FIELDS.
     */
    private const USER_EXPEDIENTE_FIELDS = [
        'rfc', 'address', 'city_municipality', 'state_country', 'code_postal', 'colony',
    ];

    /**
     * CURP, RFC, NSS, salario y domicilio son datos personales sensibles (item #199): ocultarlos
     * de la respuesta a quien no tenga 'talento.expediente.view', permiso propio y distinto del
     * de ver la ficha normal ('talento.view'). Acepta un Model o una Collection de Eloquent.
     */
    /**
     * Sin status (o "active") solo los activos — activo en Talento y con cuenta activa —; "inactive"
     * es el resto. Así todos los selectores de Talento muestran solo activos (2026-10-22).
     */
    /**
     * 30-nov-2026 (Irving: «no me sale en la lista»): por nombre completo, apellidos, usuario o correo. Antes solo por el
     * nombre de pila y el correo, así que el apellido o el nombre completo no encontraban a nadie.
     */
    private function buscarPorNombre($query, string $texto): void
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($texto)) . '%';
        $query->whereHas('user', fn ($u) => $u
            ->whereRaw("CONCAT_WS(' ', name, father_last_name, mother_last_name) LIKE ?", [$like])
            ->orWhere('login_user', 'like', $like)
            ->orWhere('email', 'like', $like));
    }

    private function filtrarPorEstado($query, ?string $status): void
    {
        match ($status) {
            null, '', 'active' => $query->activos(),
            'inactive'         => $query->noActivos(),
            default            => $query->where('status', $status),
        };
    }

    private function hideExpedienteFields($items): void
    {
        if (auth()->user()?->can('talento.expediente.view')) {
            return;
        }

        $items->makeHidden(TalentoColaborador::EXPEDIENTE_FIELDS);

        if ($items instanceof \Illuminate\Support\Collection) {
            $items->each(fn ($item) => $item->user?->makeHidden(self::USER_EXPEDIENTE_FIELDS));
        } else {
            $items->user?->makeHidden(self::USER_EXPEDIENTE_FIELDS);
        }
    }

    /**
     * Item roadmap #9990360 (Hijo E3 de #203). Resuelve el `talento_colaboradores.id` de un
     * Vendedor para el card "Documentos" de su ficha (InformationSeller.vue); si el vendedor
     * no tiene expediente RH todavía (caso vendedor externo), lo crea "ligero" al vuelo
     * (decisión ya tomada por Irving en #203, q3). Idempotente vía el UNIQUE existente en
     * `talento_colaboradores.user_id` — llamadas repetidas devuelven siempre la misma fila.
     */
    public function expedienteVendedor($sellerId)
    {
        $this->authorize('talento.expediente.documentos.ver');

        $seller = Seller::findOrFail($sellerId);

        $colaborador = TalentoColaborador::firstOrCreate(
            ['user_id' => $seller->user_id],
            ['type' => 'externo', 'categoria_externo' => 'vendedor_externo']
        );

        return response()->json(['id' => $colaborador->id]);
    }

    /** UNI-T C4b: con el interruptor encendido el departamento sale del catálogo (o conserva su valor actual). */
    private function departmentRules(?string $actual): array
    {
        $reglas = ['nullable', 'string', 'max:100'];
        if (DepartamentoCatalogo::activo()) {
            $reglas[] = Rule::in(array_filter([...DepartamentoCatalogo::lista(), $actual]));
        }

        return $reglas;
    }

    public function departamentos()
    {
        $this->authorize('talento.manage');

        return response()->json([
            'catalogo' => DepartamentoCatalogo::lista(),
            'activo'   => DepartamentoCatalogo::activo(),
        ]);
    }

    public function roleDepartments()
    {
        $this->authorize('talento.manage');

        return response()->json(
            TalentoRoleDepartment::pluck('department', 'role_name')
        );
    }

    public function usersDisponibles(Request $request)
    {
        $this->authorize('talento.colaboradores.create');

        $existingUserIds = TalentoColaborador::pluck('user_id');

        $users = User::whereNotIn('id', $existingUserIds)
            ->when($request->search, fn($q, $s) =>
                $q->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")
            )
            ->with('roles:name')
            ->select('id', 'name', 'email')
            ->limit(30)
            ->get()
            ->map(fn($u) => array_merge(
                $u->only('id', 'name', 'email'),
                ['role_names' => $u->roles->pluck('name')->values()->all()]
            ));

        return response()->json($users);
    }
}
