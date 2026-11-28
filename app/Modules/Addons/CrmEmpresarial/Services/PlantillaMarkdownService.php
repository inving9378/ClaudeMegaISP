<?php

namespace App\Modules\Addons\CrmEmpresarial\Services;

use App\Modules\Addons\CrmEmpresarial\Models\CrmDocumentTemplateVersion;
use App\Modules\Addons\CrmEmpresarial\Models\DocumentoEmision;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;

/**
 * Plantillas Markdown de Internet dedicado (item #561, épica #554).
 *
 * Reutiliza document_templates + document_template_versions (#560) y las emisiones
 * inmutables (#604); las variables salen SOLO de RegistroVariablesDocumento (lista
 * blanca, sin evaluar nada). Toda plantilla importada nace `borrador`: aquí no hay
 * camino de publicación (requiere revisión jurídica), y todo lo emitido de un
 * borrador lleva la marca BORRADOR.
 */
class PlantillaMarkdownService
{
    public const TIPOS = ['propuesta' => 'propuesta_dedicado_md', 'contrato' => 'contrato_dedicado_md'];
    public const NOTA_BORRADOR = 'BORRADOR SUJETO A REVISIÓN JURÍDICA';
    private const DISK = 'local';

    public function __construct(private RegistroVariablesDocumento $registro = new RegistroVariablesDocumento())
    {
    }

    /** Importa un Markdown: crea la plantilla (o una versión nueva si ya existe ese nombre+tipo). */
    public function importar(string $nombre, string $tipo, string $markdown, ?int $userId = null): CrmDocumentTemplateVersion
    {
        abort_unless(isset(self::TIPOS[$tipo]), 422, 'Tipo inválido: propuesta o contrato.');
        $markdown = trim($markdown);
        abort_if($markdown === '' || strlen($markdown) > 500_000, 422, 'El Markdown está vacío o excede 500 KB.');
        $nombre = Str::limit(trim($nombre), 200, '');
        abort_if($nombre === '', 422, 'Falta el nombre de la plantilla.');

        return DB::transaction(function () use ($nombre, $tipo, $markdown, $userId) {
            $tpl = DB::table('document_templates')
                ->where('name', $nombre)->where('tipo_documento', self::TIPOS[$tipo])->whereNull('deleted_at')->first();
            $tplId = $tpl->id ?? DB::table('document_templates')->insertGetId([
                'name' => $nombre,
                'html' => '',
                'type' => 'crm_empresarial',
                'status' => 'borrador',
                'tipo_documento' => self::TIPOS[$tipo],
                'categoria' => 'markdown',
                'created_by' => (string) ($userId ?? 'sistema'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $n = (int) CrmDocumentTemplateVersion::where('template_id', $tplId)->max('version') + 1;
            $rel = "private/crm-empresarial/plantillas/t{$tplId}-v{$n}.md";
            Storage::disk(self::DISK)->put($rel, $markdown);

            return CrmDocumentTemplateVersion::create([
                'template_id' => $tplId, 'version' => $n, 'formato' => 'html',
                'archivo_path' => $rel, 'archivo_sha256' => hash('sha256', $markdown),
                'variables_requeridas' => $this->registro->encontrar($markdown),
                'estado' => 'borrador', 'nota' => self::NOTA_BORRADOR,
            ]);
        });
    }

    public function markdown(CrmDocumentTemplateVersion $v): string
    {
        abort_unless($v->archivo_path && Storage::disk(self::DISK)->exists($v->archivo_path), 422, 'La versión no tiene su archivo Markdown.');

        return Storage::disk(self::DISK)->get($v->archivo_path);
    }

    /** Cliente FICTICIO de prueba (marcado demo). Mismo contexto para propuesta y contrato. */
    public function contextoDemo(string $folio): array
    {
        return [
            'demo' => true,
            'cliente' => [
                'razon_social' => 'EMPRESA DEMO SA DE CV (FICTICIA)', 'nombre' => 'Empresa Demo', 'rfc' => 'XAXX010101000',
                'domicilio' => 'Calle Ficticia 123, Colonia Demo, Ciudad Demo', 'representante' => 'Persona Demo Apellido',
                'cargo_representante' => 'Apoderado legal', 'telefono' => '5500000000', 'correo' => 'demo@example.com',
            ],
            'servicio' => [
                'nombre' => 'Internet Dedicado Empresarial', 'tipo_enlace' => 'fibra óptica', 'ancho_banda' => '100 Mbps',
                'ip_publicas' => '1 dirección IP pública', 'direccion_instalacion' => 'Calle Ficticia 123, Ciudad Demo',
                'sla_disponibilidad' => '99.5 %', 'tiempo_respuesta' => '4 horas', 'plazo_instalacion' => '15 días hábiles',
                'precio_instalacion' => 1000, 'precio_mensual' => 2500, 'precio_penalizacion' => 5000,
            ],
            'documento' => ['folio' => $folio, 'fecha' => now()->toDateString(), 'vigencia_meses' => 12, 'vigencia_dias' => 30, 'ciudad' => 'Ciudad Demo'],
            'meganet' => ['razon_social' => 'PRESTADOR DEMO SA DE CV', 'rfc' => 'XEXX010101000', 'representante' => 'Representante Demo', 'domicilio' => 'Av. Demo 1, Ciudad Demo'],
        ];
    }

    /** Markdown -> HTML seguro, variables de la lista blanca sustituidas, desconocidas/sin dato MARCADAS. */
    public function renderizar(string $markdown, array $contexto): array
    {
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false], [new GithubFlavoredMarkdownExtension()]);
        $r = $this->registro->renderizar($html, $contexto);
        $texto = preg_replace_callback(
            '/\{\{\s*([a-z_]+\.[a-z_]+)\s*\}\}/',
            fn ($m) => '<mark class="falta">[falta: ' . e($m[1]) . ']</mark>',
            $r['texto']
        );

        return ['html' => $texto, 'faltantes' => $r['faltantes']];
    }

    public function paginaHtml(string $cuerpo, bool $borrador): string
    {
        $marca = $borrador ? '<div class="marca">BORRADOR</div>' : '';

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>'
            . 'body{font-family:DejaVu Sans,sans-serif;font-size:11px;line-height:1.5;color:#222}'
            . 'h1{font-size:18px}h2{font-size:14px;margin-top:18px}table{border-collapse:collapse;width:100%}'
            . 'td,th{border:1px solid #999;padding:4px 6px;text-align:left}th{background:#eee}'
            . 'blockquote{border-left:3px solid #c00;margin:8px 0;padding:4px 10px;color:#c00;font-weight:bold}'
            . 'mark.falta{background:#fff3a0}.marca{position:fixed;top:40%;left:8%;font-size:110px;color:#ddd;transform:rotate(-30deg);z-index:-1}'
            . '</style></head><body>' . $marca . $cuerpo . '</body></html>';
    }

    /** Emite (propuesta o contrato) con el cliente demo: PDF + copia inmutable. */
    public function emitirDemo(CrmDocumentTemplateVersion $v, ?int $userId = null): DocumentoEmision
    {
        $tipo = array_search(DB::table('document_templates')->where('id', $v->template_id)->value('tipo_documento'), self::TIPOS, true);
        abort_unless($tipo, 422, 'La versión no es de una plantilla Markdown de propuesta/contrato.');

        $md = $this->markdown($v);
        $folio = $this->siguienteFolio($tipo);
        $ctx = $this->contextoDemo($folio);
        $r = $this->renderizar($md, $ctx);
        $borrador = $v->estado !== 'publicada';
        $pdf = Pdf::loadHTML($this->paginaHtml($r['html'], $borrador))->setPaper('letter')->output();

        $rel = "private/crm-empresarial/emisiones/{$folio}.pdf";
        Storage::disk(self::DISK)->put($rel, $pdf);

        return DocumentoEmision::create([
            'folio' => $folio, 'plantilla_version_id' => $v->id,
            'entidad_tipo' => 'plantilla_md_demo', 'entidad_id' => $v->template_id,
            'datos_snapshot' => [
                'demo' => true, 'tipo' => $tipo, 'borrador' => $borrador,
                'plantilla' => ['id' => $v->template_id, 'version' => $v->version, 'sha256' => $v->archivo_sha256, 'nota' => $v->nota],
                'precios' => $ctx['servicio'] + ['vigencia_meses' => $ctx['documento']['vigencia_meses']],
                'contexto' => $ctx, 'markdown' => $md, 'html' => $r['html'], 'faltantes' => $r['faltantes'],
            ],
            'pdf_path' => $rel, 'pdf_sha256' => hash('sha256', $pdf), 'emitido_por' => $userId,
        ]);
    }

    private function siguienteFolio(string $tipo): string
    {
        $pref = $tipo === 'contrato' ? 'CONT' : 'PROP';
        $base = $pref . '-DEMO-' . now()->format('Ymd') . '-';
        $n = DocumentoEmision::where('folio', 'like', $base . '%')->count() + 1;
        while (DocumentoEmision::where('folio', $base . sprintf('%04d', $n))->exists()) {
            $n++;
        }

        return $base . sprintf('%04d', $n);
    }

    public function versiones(): \Illuminate\Support\Collection
    {
        return CrmDocumentTemplateVersion::query()
            ->join('document_templates as t', 't.id', '=', 'document_template_versions.template_id')
            ->whereIn('t.tipo_documento', array_values(self::TIPOS))
            ->orderByDesc('document_template_versions.id')
            ->get(['document_template_versions.*', 't.name as plantilla', 't.tipo_documento']);
    }

    public function historial(): \Illuminate\Support\Collection
    {
        return DocumentoEmision::where('entidad_tipo', 'plantilla_md_demo')->orderByDesc('id')->limit(100)
            ->get(['id', 'uuid', 'folio', 'plantilla_version_id', 'datos_snapshot', 'emitido_at']);
    }
}
