<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Services\Asistente\Adjuntos\HojaDeCalculo;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Texto de un documento para «Entrenar» la base de conocimiento: TXT/MD, PDF (pdftotext, lo
 * instala «Instalar dependencias» de Asistente IA), Word/ODT y hojas de cálculo (el mismo lector
 * de JARVIS). Lanza \RuntimeException con un mensaje para la persona si no se puede leer.
 */
class LectorDocumentos
{
    public const EXTENSIONES = ['txt', 'md', 'pdf', 'docx', 'odt', 'xlsx', 'xls', 'ods', 'csv'];

    public const MAX_CARACTERES = 60000;

    public function texto(string $ruta, string $extension): string
    {
        $extension = strtolower($extension);
        $texto = match (true) {
            in_array($extension, ['txt', 'md'], true) => (string) file_get_contents($ruta),
            $extension === 'pdf' => $this->pdf($ruta),
            in_array($extension, ['docx', 'odt'], true) => $this->documento($ruta, $extension),
            in_array($extension, ['xlsx', 'xls', 'ods', 'csv'], true) => $this->hoja($ruta, $extension),
            default => throw new \RuntimeException('Ese tipo de archivo no lo puedo leer. Usa PDF, Word, Excel o texto.'),
        };
        $texto = trim(preg_replace("/[ \t]+\n/", "\n", mb_convert_encoding($texto, 'UTF-8', 'UTF-8')));
        if ($texto === '') {
            throw new \RuntimeException('El archivo no tiene texto que se pueda leer (si es un PDF escaneado, pega el texto).');
        }

        return mb_substr($texto, 0, self::MAX_CARACTERES);
    }

    private function pdf(string $ruta): string
    {
        $bin = (new ExecutableFinder())->find('pdftotext', null, ['/usr/bin', '/usr/local/bin', '/bin']);
        if (!$bin) {
            throw new \RuntimeException('Este servidor todavía no lee PDF: corre «Instalar dependencias» de Asistente IA, o pega el texto.');
        }
        $p = new Process([$bin, '-layout', '-enc', 'UTF-8', $ruta, '-']);
        $p->setTimeout(90)->run();

        return $p->isSuccessful() ? $p->getOutput() : '';
    }

    private function documento(string $ruta, string $extension): string
    {
        $zip = new \ZipArchive();
        if ($zip->open($ruta) !== true) {
            throw new \RuntimeException('No pude abrir ese documento. Guárdalo de nuevo como .docx o mándalo en PDF.');
        }
        $xml = (string) $zip->getFromName($extension === 'odt' ? 'content.xml' : 'word/document.xml');
        $zip->close();
        $xml = preg_replace(['#</w:p>|</text:p>|</text:h>|<w:br\s*/>|<text:line-break\s*/>#', '#</w:tc>|</table:table-cell>#', '#<w:tab\s*/>|<text:tab\s*/>#'], ["\n", ' | ', "\t"], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function hoja(string $ruta, string $extension): string
    {
        $salida = [];
        foreach (app(HojaDeCalculo::class)->leer($ruta, $extension) as $hoja) {
            $titulos = array_column($hoja['columnas'], 'titulo', 'id');
            $salida[] = "## {$hoja['nombre']}";
            $salida[] = implode(' | ', $titulos);
            foreach (array_slice($hoja['filas'], 0, 400) as $fila) {
                $salida[] = implode(' | ', array_map(fn ($id) => is_scalar($fila[$id] ?? null) ? (string) $fila[$id] : '', array_keys($titulos)));
            }
        }

        return implode("\n", $salida);
    }
}
