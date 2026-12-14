<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoHallazgo;
use App\Modules\Addons\Talento\Models\TalentoRecorrido;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * El encargado revisa los pines de una carpeta enviada (#1312; 19-nov-2026, plática con el encargado de
 * planta externa): de cada pin saca una orden o lo descarta con un motivo. Cuando ya no quedan pines por
 * revisar, la carpeta queda «Evaluada».
 * 26-nov-2026 (pedido del jefe de planta externa): también lo cierra como «Ya está hecho» cuando el trabajo ya
 * se hizo y no hace falta orden; antes lo tenía que descartar.
 */
class EvaluacionHallazgosService
{
    /** 14-dic-2026: cuántos días atrás entra un pin en el aviso de la app (los más viejos ya se vieron en el mapa). */
    public const DIAS_AVISO_PIN = 3;

    public const PRIORIDAD_POR_SEVERIDAD = ['critica' => 'Alta', 'alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'];

    private ?Collection $familias = null;

    /**
     * Pines por revisar. 23-nov-2026: los pines que el propio encargado ($revisor) puso no necesitan que mande su
     * carpeta. 14-dic-2026: los de los demás tampoco; el jefe los ve desde que se crean (salvo si su carpeta se archivó).
     *
     * @return Collection<int, TalentoHallazgo>|string  los pines, o el motivo por el que no se puede
     */
    public function porRevisar(array $ids, ?User $revisor = null): Collection|string
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $pines = TalentoHallazgo::with('recorrido.colaborador')->whereKey($ids)->get();
        if ($pines->count() !== count($ids)) {
            return 'Uno de los pines ya no existe.';
        }
        $esSuyo = fn (TalentoHallazgo $h) => $revisor && (int) $h->recorrido?->colaborador?->user_id === (int) $revisor->id;
        if ($pines->contains(fn (TalentoHallazgo $h) => $h->recorrido === null)) {
            return 'Uno de los pines ya no existe.';
        }
        if ($pines->contains(fn (TalentoHallazgo $h) => $h->recorrido->esBorrador() && $h->recorrido->archivada_at !== null && ! $esSuyo($h))) {
            return 'El pin es de una carpeta que se archivó.';
        }
        if ($pines->contains(fn (TalentoHallazgo $h) => $h->estado === 'hecho')) {
            return 'Ese pin ya se cerró como hecho.';
        }
        if ($pines->contains(fn (TalentoHallazgo $h) => $h->estado !== 'pendiente')) {
            return 'Ese pin ya tiene orden o se descartó.';
        }

        return $pines;
    }

    /**
     * Pines por revisar, para el mapa del encargado en la app (20-nov-2026). 14-dic-2026 (David: el jefe de planta
     * externa es quien saca las órdenes): también los de carpetas sin enviar, desde que se crean, salvo si su carpeta
     * se archivó o se completó. Los de las carpetas sin enviar del propio $revisor no: ya los ve en las suyas.
     */
    public function pendientes(?User $revisor = null): Collection
    {
        return $this->queryPendientes($revisor)
            ->with(['categoria:id,nombre', 'recorrido.colaborador.user:id,name,father_last_name', 'fotos:id,hallazgo_id'])
            ->orderBy('id')->limit(500)->get();
    }

    public function totalPendientes(?User $revisor = null): int
    {
        return $this->queryPendientes($revisor)->count();
    }

    /**
     * 14-dic-2026: el aviso de la app «Pin nuevo por revisar» (GET /talento/api/avisos → pines). Le llega a quien está al
     * frente de Planta externa (el supervisor del área, sea quien sea) y al jefe directo de quien puso el pin si revisa
     * pines; nunca por su nombre ni a todos los que tienen el permiso. Solo los de los últimos días y nunca los propios.
     *
     * @return list<array{id: int, quien: string, categoria: ?string, carpeta: ?string}>
     */
    public function avisosPara(User $user, TalentoColaborador $colaborador): array
    {
        $area = app(MapaCampoService::class)->area();
        $alFrente = $area !== null && (int) $area->supervisor_colaborador_id === (int) $colaborador->id;
        if (! $alFrente && ! $user->can(MapaCampoService::PERMISO_REVISAR)) {
            return [];
        }

        return $this->queryPendientes($user)
            ->where('created_by', '!=', $user->id)
            ->where('created_at', '>=', now()->subDays(self::DIAS_AVISO_PIN))
            ->when(! $alFrente, fn ($q) => $q->whereHas('recorrido.colaborador', fn ($c) => $c->where('supervisor_id', $colaborador->id)))
            ->with(['categoria:id,nombre', 'recorrido.colaborador.user:id,name,father_last_name'])
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn (TalentoHallazgo $h) => [
                'id'        => (int) $h->id,
                'quien'     => EquiposService::nombreDe($h->recorrido?->colaborador),
                'categoria' => $h->categoria?->nombre,
                'carpeta'   => $h->recorrido?->titulo,
            ])->values()->all();
    }

    private function queryPendientes(?User $revisor = null)
    {
        return TalentoHallazgo::where('estado', 'pendiente')->whereNotNull('lat')
            ->whereHas('recorrido', fn ($q) => $q->where(fn ($w) => $w->where('estado', 'enviado')
                ->orWhere(fn ($b) => $b->where('estado', 'borrador')->whereNull('archivada_at')->whereNull('completada_at')
                    ->when($revisor, fn ($r) => $r->whereDoesntHave('colaborador', fn ($c) => $c->where('user_id', $revisor->id))))));
    }

    /** Liga la orden nueva a sus pines. Corre dentro de la transacción que crea la orden. */
    public function convertir(Collection $pines, int $tareaId, User $por): void
    {
        foreach ($pines as $pin) {
            DB::table('talento_hallazgo_ordenes')->insert([
                'hallazgo_id' => $pin->id, 'tarea_id' => $tareaId, 'created_by' => $por->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $pin->fill(['estado' => 'convertido', 'evaluado_por' => $por->id, 'evaluado_at' => now(), 'updated_by' => $por->id])->save();
        }
        foreach ($pines->pluck('recorrido_id')->unique() as $recorridoId) {
            $this->cerrarSiTermino((int) $recorridoId, $por);
        }
    }

    public function descartar(TalentoHallazgo $pin, string $motivo, User $por): void
    {
        DB::transaction(function () use ($pin, $motivo, $por) {
            $pin->fill([
                'estado' => 'descartado', 'motivo_descarte' => $motivo,
                'evaluado_por' => $por->id, 'evaluado_at' => now(), 'updated_by' => $por->id,
            ])->save();
            $this->cerrarSiTermino($pin->recorrido_id, $por);
        });
    }

    /** Cierra el pin sin orden porque el trabajo ya está hecho. La nota (opcional) va en motivo_descarte. */
    public function marcarHecho(TalentoHallazgo $pin, ?string $nota, User $por): void
    {
        DB::transaction(function () use ($pin, $nota, $por) {
            $pin->fill([
                'estado' => 'hecho', 'motivo_descarte' => $nota,
                'evaluado_por' => $por->id, 'evaluado_at' => now(), 'updated_by' => $por->id,
            ])->save();
            $this->cerrarSiTermino($pin->recorrido_id, $por);
        });
    }

    /** Lo que «Nueva orden» pone de entrada al crear la orden desde un pin. */
    public function paraOrden(TalentoHallazgo $pin): array
    {
        $pin->loadMissing(['categoria:id,nombre,grupo', 'recorrido.colaborador.user:id,name,father_last_name', 'fotos']);
        $quien = $pin->recorrido?->colaborador?->user;

        return [
            'hallazgo_id' => $pin->id,
            'carpeta'     => $pin->recorrido?->titulo,
            'reporto'     => $quien ? trim($quien->name . ' ' . $quien->father_last_name) : null,
            'categoria'   => $pin->categoria?->nombre,
            'descripcion' => $pin->descripcion,
            'lat'         => $pin->lat,
            'lng'         => $pin->lng,
            'familia'     => $this->familiaDe($pin->categoria?->grupo),
            'prioridad'   => self::PRIORIDAD_POR_SEVERIDAD[$pin->severidad] ?? 'Media',
            'fotos'       => $pin->fotos->map(fn ($f) => "/talento/api/recorridos/{$pin->recorrido_id}/fotos/{$f->id}")->values(),
            'estado'      => $pin->estado,
        ];
    }

    /** La actividad del pin del que salió la orden («Corte de FO»), para su título (26-nov-2026). */
    public function actividadDeOrden(int $tareaId): ?string
    {
        return DB::table('talento_hallazgo_ordenes as ho')
            ->join('talento_hallazgos as h', 'h.id', '=', 'ho.hallazgo_id')
            ->join('talento_hallazgo_categorias as c', 'c.id', '=', 'h.categoria_id')
            ->where('ho.tarea_id', $tareaId)->orderBy('ho.id')->value('c.nombre');
    }

    /**
     * La familia de tipos de orden que corresponde a la carpeta de la actividad del pin (26-nov-2026, pedido del jefe
     * de planta externa: al crear la orden, las mismas carpetas que al poner el pin). Los nombres no son idénticos
     * («… de empalme / NAP» y «… de empalme y NAPs»), así que se compara el principio, sin acentos.
     */
    public function familiaDe(?string $grupo): ?string
    {
        $normal = fn (?string $texto) => Str::lower(Str::ascii(trim((string) $texto)));
        $inicio = mb_substr($normal($grupo), 0, 32);
        if ($inicio === '') {
            return null;
        }
        $this->familias ??= TalentoWorkOrderType::where('area', TalentoWorkOrderType::AREA_PLANTA_EXTERNA)->where('active', true)
            ->whereNotNull('familia')->distinct()->pluck('familia');

        return $this->familias->first(fn (string $familia) => str_starts_with($normal($familia), $inicio));
    }

    private function cerrarSiTermino(int $recorridoId, User $por): void
    {
        $quedan = TalentoHallazgo::where('recorrido_id', $recorridoId)->where('estado', 'pendiente')->exists();
        if (! $quedan) {
            TalentoRecorrido::whereKey($recorridoId)->where('estado', 'enviado')
                ->update(['estado' => 'evaluado', 'evaluado_at' => now(), 'evaluado_por' => $por->id, 'updated_by' => $por->id]);
        }
    }
}
