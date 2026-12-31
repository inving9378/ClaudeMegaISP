<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Console\Command;

/**
 * #1391 — UN SOLO INTERRUPTOR para pausar el auto-merge de los items B y C (orden de Irving tras el
 * incidente de la Fase E6, 12-nov, hasta que #1390 y #1231 estén aplicados).
 *
 * Con la pausa puesta, ningún camino automático integra un item que no sea nivel A: ni la vuelta de
 * una terminal (`circuito:integrar`), ni el auto-merge de Jarvis en el destrabe, ni `circuito:integrar
 * --force` desde consola. El item queda «esperando merge» con su rama intacta y lo integra una persona
 * con el botón de la Torre. Los items A siguen igual. Ver `RoadmapCircuitoService::AUTOMERGE_BC_PAUSA_KEY`.
 */
class AutoMergeBCCommand extends Command
{
    protected $signature = 'circuito:automerge-bc
        {accion : pausar | reanudar | estado | habilitar-b | deshabilitar-b}
        {--motivo= : Por qué se pausa o se reanuda (obligatorio para pausar y reanudar)}
        {--quien= : Quién lo mueve (default: el usuario del sistema)}
        {--nivel=bc : bc (B y C, #1391) | a (mezcla automática de nivel A, #1724)}';

    protected $description = 'Pausa o reanuda el auto-merge de items B y C (#1391). Los items A no cambian.';

    public function handle(RoadmapCircuitoService $svc): int
    {
        $accion = (string) $this->argument('accion');
        $quienB = trim((string) $this->option('quien')) ?: ('consola:' . (get_current_user() ?: 'desconocido'));
        if ($accion === 'habilitar-b' || $accion === 'deshabilitar-b') {
            $svc->setAutoMergeBHabilitado($accion === 'habilitar-b', $quienB);
            $this->info($accion === 'habilitar-b'
                ? 'BANDERA B ENCENDIDA: el mezclador automático toma items B que pasen el filtro de exclusiones (C nunca).'
                : 'BANDERA B APAGADA: el mezclador automático vuelve a tomar solo nivel A.');

            return self::SUCCESS;
        }
        $nivel = strtolower((string) $this->option('nivel')) === 'a' ? 'a' : 'bc';
        $pausado = $nivel === 'a' ? $svc->autoMergeAPausado() : $svc->autoMergeBCPausado();
        $etiqueta = $nivel === 'a' ? 'nivel A' : 'items B y C';

        if ($accion === 'estado') {
            $this->line('Bandera mezclador automático para B: ' . ($svc->autoMergeBHabilitado() ? 'ENCENDIDA' : 'apagada'));
            $this->line('Auto-merge de ' . $etiqueta . ': ' . ($pausado ? 'EN PAUSA' : 'activo'));
            if ($d = $svc->autoMergeBCPausaDetalle($nivel)) {
                $this->line('  último cambio: ' . ($d['at'] ?? '?') . ' · por ' . ($d['por'] ?? '?') . ' · ' . ($d['motivo'] ?? ''));
            }

            return self::SUCCESS;
        }

        if (! in_array($accion, ['pausar', 'reanudar'], true)) {
            $this->error('Acción desconocida. Usa: pausar | reanudar | estado | habilitar-b | deshabilitar-b.');

            return self::FAILURE;
        }

        $motivo = trim((string) $this->option('motivo'));
        if ($motivo === '') {
            $this->error('Falta --motivo: queda escrito quién movió el interruptor y por qué.');

            return self::FAILURE;
        }

        $quien = trim((string) $this->option('quien')) ?: ('consola:' . (get_current_user() ?: 'desconocido'));
        $svc->setAutoMergeBCPausado($accion === 'pausar', $quien, $motivo, $nivel);

        $this->info($accion === 'pausar'
            ? "PAUSA PUESTA: {$etiqueta} ya no se auto-integran; los integra una persona desde la Torre."
            : "PAUSA QUITADA: el auto-merge de {$etiqueta} vuelve a sus reglas normales.");

        return self::SUCCESS;
    }
}
