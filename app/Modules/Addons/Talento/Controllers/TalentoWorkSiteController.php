<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoWorkSite;
use App\Modules\Addons\Talento\Services\OrigenDeMarcaService;
use App\Modules\Addons\Talento\Support\Actor;
use Illuminate\Http\Request;

class TalentoWorkSiteController extends Controller
{
    public function data(Request $request)
    {
        $this->authorize('talento.work_sites.view');

        $q = TalentoWorkSite::when($request->active, fn($q) => $q->active())
            ->when($request->type, fn($q, $t) => $q->where('type', $t))
            ->when($request->search, fn($q, $s) => $q->where('name', 'like', "%$s%"))
            ->orderBy('name')
            ->get();
        if ($this->administraRedes()) {
            $q->makeVisible('networks');
        }

        return response()->json($q);
    }

    public function store(Request $request)
    {
        $this->authorize('talento.work_sites.manage');
        $redes = $this->redes($request);

        $data = $request->validate([
            'name'      => 'required|string|max:120',
            'type'      => 'required|in:bodega,oficina,predio,otro',
            'latitude'  => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_m'  => 'required|integer|min:10|max:5000',
            'active'    => 'boolean',
        ]);

        return response()->json(TalentoWorkSite::create($data + $redes), 201);
    }

    public function update(Request $request, $id)
    {
        $this->authorize('talento.work_sites.manage');

        $site = TalentoWorkSite::findOrFail($id);
        $redes = $this->redes($request);

        $data = $request->validate([
            'name'      => 'sometimes|string|max:120',
            'type'      => 'sometimes|in:bodega,oficina,predio,otro',
            'latitude'  => 'sometimes|numeric|between:-90,90',
            'longitude' => 'sometimes|numeric|between:-180,180',
            'radius_m'  => 'sometimes|integer|min:10|max:5000',
            'active'    => 'sometimes|boolean',
        ]);

        $site->update($data + $redes);
        return response()->json($site);
    }

    public function destroy($id)
    {
        $this->authorize('talento.work_sites.manage');

        $site = TalentoWorkSite::findOrFail($id);
        $site->delete();

        return response()->json(['ok' => true]);
    }

    /** La red de quien pide, para registrarla como la de un sitio sin escribirla. */
    public function miRed(Request $request, OrigenDeMarcaService $origen)
    {
        abort_unless($this->administraRedes(), 403);

        return response()->json($origen->redDe($request));
    }

    /**
     * Las redes de un sitio deciden quién cuenta como «en la oficina»: solo las toca un administrador del sistema.
     * talento.work_sites.manage no basta: lo pueden tener puestos que también marcan su entrada.
     */
    private function administraRedes(): bool
    {
        return Actor::for(auth()->user())->esSuperAdminTalento();
    }

    /** @return array{networks?: ?array} las redes que vienen en la petición, ya revisadas */
    private function redes(Request $request): array
    {
        if (! $request->has('networks')) {
            return [];
        }
        abort_unless($this->administraRedes(), 403, 'Solo un administrador puede cambiar las redes de un sitio.');
        $request->validate([
            'networks'   => 'nullable|array|max:20',
            'networks.*' => [fn ($campo, $red, $falla) => OrigenDeMarcaService::redValida($red)
                || $falla(is_string($red) ? "«{$red}» no es una red válida, o abarca demasiados equipos." : 'Hay una red que no es válida.')],
        ]);
        $redes = array_values(array_unique($request->input('networks') ?? []));

        return ['networks' => $redes ?: null];
    }

    public function defaultRadius()
    {
        $this->authorize('talento.work_sites.view');

        $radius = (int) (\Illuminate\Support\Facades\DB::table('settings')
            ->where('key', 'talento_checkin_default_radius_m')
            ->value('value') ?? 300);

        return response()->json(['default_radius_m' => $radius]);
    }

    public function updateDefaultRadius(Request $request)
    {
        $this->authorize('talento.work_sites.manage');

        $data = $request->validate(['radius_m' => 'required|integer|min:10|max:5000']);

        \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(
            ['key' => 'talento_checkin_default_radius_m'],
            ['value' => (string)$data['radius_m'], 'updated_at' => now()]
        );

        return response()->json(['default_radius_m' => $data['radius_m']]);
    }
}
