<?php

namespace App\Modules\Addons\MapaRed\Console\Concerns;

use App\Modules\Addons\MapaRed\Support\CandadoAplicarProduccion;

/**
 * #2461 — lo que comparten los comandos de datos del mapa que escriben. Cada comando declara en su firma
 * `{--confirmar-produccion= : …}` y en `tablasQueEscribe()` las tablas que cubre el respaldo.
 * En dev `abrirCandado()` siempre deja pasar y `bitacoraCandado()` no escribe nada.
 */
trait ConCandadoProduccion
{
    private ?array $respaldoCandado = null;

    /** @return string[] tablas que el comando escribe: las que debe cubrir el respaldo previo. */
    abstract public function tablasQueEscribe(): array;

    /** Llamar justo antes de escribir. true = puede escribir; false = se imprimió qué falta y no se escribe nada. */
    protected function abrirCandado(): bool
    {
        $c = app(CandadoAplicarProduccion::class);
        if (! $c->protegido()) {
            return true;
        }
        $tablas = $this->tablasQueEscribe();
        $motivos = $c->motivos($this->getName(), $this->option('confirmar-produccion'), $tablas);
        if ($motivos) {
            $this->error('No se escribió nada: entorno protegido ('.$c->entorno().'). Falta:');
            foreach ($motivos as $m) {
                $this->line('  · '.$m);
            }
            $c->registrar($this->getName(), 'negado', ['motivos' => $motivos, 'opciones' => $this->opcionesCandado()]);

            return false;
        }
        $this->respaldoCandado = $c->respaldoVigente($tablas);
        $this->warn('Candado de producción abierto ('.$c->entorno().'). Respaldo verificado: '.$this->respaldoCandado['archivo']);
        $c->registrar($this->getName(), 'autorizado', ['opciones' => $this->opcionesCandado(), 'respaldo' => $this->respaldoCandado['archivo']]);

        return true;
    }

    /** Resultado de una escritura (lote, filas tocadas, comando de reversa). Solo deja rastro en un entorno protegido. */
    protected function bitacoraCandado(array $datos): void
    {
        $c = app(CandadoAplicarProduccion::class);
        if ($c->protegido()) {
            $c->registrar($this->getName(), 'aplicado', $datos + ['respaldo' => $this->respaldoCandado['archivo'] ?? null]);
        }
    }

    /** En un entorno protegido, un comando que escribe por defecto corre en simulación si no trae --aplicar. */
    protected function simulacionForzada(): bool
    {
        return app(CandadoAplicarProduccion::class)->protegido() && ! $this->option('aplicar');
    }

    private function opcionesCandado(): array
    {
        return array_filter(array_merge($this->arguments(), $this->options()), fn ($v) => $v !== null && $v !== false && $v !== []);
    }
}
