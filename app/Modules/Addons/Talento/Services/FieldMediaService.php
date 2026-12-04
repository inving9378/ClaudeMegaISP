<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoWorkOrder;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class FieldMediaService
{
    private const SENSITIVE_TYPES = ['ine_front', 'ine_back', 'proof_address'];

    /** type de FieldMediaService -> talento_evidence_types.id (Foto antes, Foto después, Serial). */
    private const TYPE_TO_EVIDENCE = ['presentation' => 11, 'completion' => 12, 'modem_sn' => 5];

    private function flaggedRadius(): float
    {
        return (float) (DB::table('settings')->where('key', 'talento_media_flagged_radius_m')->value('value') ?? 500);
    }

    /**
     * Store uploaded evidence photo with optional watermark.
     * The physical path written to DB is the real storage path.
     * For sensitive types the path itself is encrypted at rest using Laravel's Crypt.
     *
     * @param  UploadedFile  $file
     * @param  string        $origen        'work_order' | 'task' (ver FieldFlowEntity::resolve)
     * @param  int           $entityId      id de talento_work_orders o de tasks, según $origen
     * @param  string        $type
     * @param  float|null    $capturedLat   From app (trusted), NOT EXIF
     * @param  float|null    $capturedLng   From app (trusted), NOT EXIF
     * @param  string|null   $capturedAt    ISO datetime from app
     * @return TalentoWorkOrderMedia
     */
    public function store(
        UploadedFile $file,
        string       $origen,
        int          $entityId,
        string       $type,
        ?float       $capturedLat = null,
        ?float       $capturedLng = null,
        ?string      $capturedAt  = null
    ): TalentoWorkOrderMedia {
        $isSensitive = in_array($type, self::SENSITIVE_TYPES);
        $disk        = $isSensitive ? 'local' : 'local'; // private disk; serve via signed URL
        $isTask      = $origen === 'task';

        // Carpeta distinta para tasks: work_order_id y tarea_id son secuencias
        // de ids independientes (mismo patrón que SignatureService::store()),
        // así una OT #12 y una tarea #12 nunca comparten directorio.
        $folder = $isTask ? "tarea_{$entityId}" : $entityId;
        $dir  = "talento/media/{$folder}";
        $ext  = $file->getClientOriginalExtension() ?: 'jpg';
        $name = Str::uuid() . '.' . $ext;
        $path = $file->storeAs($dir, $name, $disk);

        // heic/heif → jpg, best-effort (David, 30-sep: "que se conviertan
        // automáticamente para que sí lleven el sello"). GD no puede leer
        // heic/heif directo; heif-convert (paquete Debian
        // libheif-examples) sí. Si el binario no está instalado en este
        // servidor, sigue exactamente como antes: se guarda el .heic/.heif
        // original, sin watermark (GD no lo puede decodificar), pero SIN
        // fallar la subida — es un best-effort, no un requisito.
        if (in_array(strtolower($ext), ['heic', 'heif'])) {
            $jpgPath = $this->convertHeicToJpeg($disk, $path);
            if ($jpgPath) {
                Storage::disk($disk)->delete($path);
                $path = $jpgPath;
                $ext  = 'jpg';
            }
        }

        // Apply watermark if image and not sensitive doc. avif ya lo
        // decodifica GD nativo en este servidor (PHP 8.2 con libavif);
        // heic/heif que no se pudieron convertir arriba quedan sin
        // watermark visible. La marca real contra fraude (GPS/timestamp en
        // captured_lat/captured_lng/captured_at, más abajo) no depende del
        // watermark y se registra siempre, sin importar el formato.
        $watermarkApplied = false;
        $foto = null;
        if (!$isSensitive && in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'webp', 'avif'])) {
            // #1733: servicio común (EXIF → reducir → marca proporcional). Reduce a JPEG en sitio.
            $ts  = $capturedAt ? \Carbon\Carbon::parse($capturedAt)->format('d/m/Y H:i:s') : now()->format('d/m/Y H:i:s');
            $gps = ($capturedLat && $capturedLng) ? round($capturedLat, 5) . ', ' . round($capturedLng, 5) : '—';
            // 4-dic-2026: con el logo y quién la subió, igual que las demás fotos de campo.
            $u = auth()->user();
            $tecnico = $u ? trim($u->name . ' ' . $u->father_last_name) : '';
            $foto = \App\Services\Fotos\FotoComunService::procesar(
                Storage::disk($disk)->path($path),
                ($isTask ? 'Orden #' : 'OT #') . $entityId . ($tecnico !== '' ? " · {$tecnico}" : '') . "\nMeganet ISP · {$ts} · {$gps}",
                logo: true
            );
            $watermarkApplied = $foto !== null;
        }

        // Check location proximity to order — solo aplica a work_order: tasks
        // no tienen columnas latitude/longitude propias, así que para ellas
        // esto queda deshabilitado (no hay contra qué comparar).
        $locationFlagged  = false;
        $distanceM        = null;
        if (! $isTask) {
            $order = TalentoWorkOrder::find($entityId);
            if ($order && $order->latitude && $order->longitude && $capturedLat && $capturedLng) {
                $distanceM = AttendanceService::haversineMeters(
                    $capturedLat, $capturedLng,
                    (float)$order->latitude, (float)$order->longitude
                );
                $locationFlagged = $distanceM > $this->flaggedRadius();
            }
        }

        // Encrypt the stored path for sensitive documents (LFPDPPP)
        $storedPath = $isSensitive ? Crypt::encryptString($path) : $path;

        $fkCol = $isTask ? 'tarea_id' : 'work_order_id';

        return TalentoWorkOrderMedia::create([
            $fkCol                => $entityId,
            'type'               => $type,
            // D6: mismo clasificador que la matriz de evidencias (null = sin equivalente).
            'evidence_type_id'   => config('unificacion.interruptores.evidencias_d6')
                ? (self::TYPE_TO_EVIDENCE[$type] ?? null) : null,
            'file_path'          => $storedPath,
            'captured_lat'       => $capturedLat,
            'captured_lng'       => $capturedLng,
            'captured_at'        => $capturedAt ? \Carbon\Carbon::parse($capturedAt) : null,
            'captured_in_app'    => true,
            'watermark_applied'  => $watermarkApplied,
            'location_flagged'   => $locationFlagged,
            'location_distance_m'=> $distanceM !== null ? round($distanceM, 1) : null,
            'created_by'         => auth()->id(),
        ] + \App\Services\Fotos\FotoComunService::columnas('talento_work_order_media', $foto));
    }

    /**
     * Resolve the real disk path for a media record.
     * For sensitive types, decrypts the stored path.
     */
    public function resolvePath(TalentoWorkOrderMedia $media): string
    {
        if ($media->isSensitive()) {
            return Crypt::decryptString($media->file_path);
        }
        return $media->file_path;
    }

    /**
     * Convierte un heic/heif ya guardado a jpg usando el binario `heif-convert`
     * (paquete Debian libheif-examples). Best-effort: si el binario no está
     * instalado o la conversión falla, devuelve null y el llamador conserva
     * el archivo original tal cual (sin watermark, pero sin fallar la subida).
     * Devuelve el path RELATIVO (al disco) del .jpg resultante, o null.
     */
    private function convertHeicToJpeg(string $disk, string $relativeSrcPath): ?string
    {
        $binary = '/usr/bin/heif-convert';
        if (! is_executable($binary)) {
            return null;
        }

        $srcFullPath = Storage::disk($disk)->path($relativeSrcPath);
        if (! file_exists($srcFullPath)) {
            return null;
        }

        $relativeDstPath = preg_replace('/\.(heic|heif)$/i', '.jpg', $relativeSrcPath);
        $dstFullPath     = Storage::disk($disk)->path($relativeDstPath);

        try {
            $process = new Process([$binary, $srcFullPath, $dstFullPath]);
            $process->setTimeout(20);
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        return ($process->isSuccessful() && file_exists($dstFullPath)) ? $relativeDstPath : null;
    }
}
