<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Services\EncuestaAtencionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Página pública de la encuesta de atención (23-nov-2026): el cliente la abre desde la liga del correo, sin
 * sesión. El token de 48 caracteres es la única llave; no muestra datos del cliente ni de quién lo atendió.
 */
class EncuestaAtencionPublicaController extends Controller
{
    public function show(string $token)
    {
        return view('addon-talento::encuesta.publica', $this->datos($this->encuesta($token), $token));
    }

    public function responder(Request $request, string $token, EncuestaAtencionService $encuestas)
    {
        $encuesta = $this->encuesta($token);
        if ($encuesta->estado !== TalentoEncuestaAtencion::PENDIENTE) {
            return redirect('/encuesta/' . $token);
        }
        $data = $request->validate([
            'calificacion' => 'required|integer|between:1,5',
            'resuelto'     => 'required|in:' . implode(',', array_keys(TalentoEncuestaAtencion::RESUELTO)),
            'comentario'   => 'nullable|string|max:1000',
        ], [
            'calificacion.required' => 'Elige de 1 a 5 estrellas.',
            'resuelto.required'     => 'Dinos si se resolvió lo que necesitabas.',
        ]);
        $encuestas->responder($encuesta, (int) $data['calificacion'], $data['resuelto'], $data['comentario'] ?? null, null);

        return redirect('/encuesta/' . $token);
    }

    private function encuesta(string $token): TalentoEncuestaAtencion
    {
        abort_unless(strlen($token) === 48 && ctype_alnum($token), 404);

        return TalentoEncuestaAtencion::where('token', $token)->firstOrFail();
    }

    private function datos(TalentoEncuestaAtencion $encuesta, string $token): array
    {
        $ticket = DB::table('tickets')->where('id', $encuesta->ticket_id)->first(['topic', 'created_at']);
        $empresa = DB::table('company_information')->first(['company_name', 'atention_client_phone']);

        return [
            'token'    => $token,
            'estado'   => match ($encuesta->estado) {
                TalentoEncuestaAtencion::PENDIENTE  => 'pendiente',
                TalentoEncuestaAtencion::RESPONDIDA => 'respondida',
                default                             => 'cerrada',
            },
            'empresa'  => $empresa->company_name ?? config('app.name'),
            'telefono' => $empresa->atention_client_phone ?? null,
            'tema'     => trim((string) ($ticket->topic ?? '')),
            'fecha'    => Carbon::parse($ticket->created_at ?? $encuesta->created_at),
            'opciones' => TalentoEncuestaAtencion::RESUELTO,
        ];
    }
}
