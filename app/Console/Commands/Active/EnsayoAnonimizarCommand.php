<?php

namespace App\Console\Commands\Active;

use App\Services\Ensayo\Anonimizador;
use App\Services\Ensayo\GuardaBaseEnsayo;
use App\Services\Ensayo\RevisionColumnas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;

/**
 * #1998 — sustituye datos personales en la base de ENSAYO (conexión `ensayo`). No admite elegir
 * otra conexión, y aborta si la base no termina en `_ensayo`. Para escribir exige además que la
 * lista de campos esté aprobada (`config/ensayo.php` → `huella_aprobada`).
 */
class EnsayoAnonimizarCommand extends Command
{
    public const CONEXION = 'ensayo';

    protected $signature = 'ensayo:anonimizar
        {--dry-run : Solo cuenta lo que se cambiaría y busca columnas fuera de la lista}
        {--lista : Imprime la lista de campos, el método y su huella (no abre ninguna base)}
        {--confirmar= : Huella aprobada; obligatoria para escribir}
        {--muestra=200 : Filas por columna que revisa la búsqueda de datos fuera de la lista}';

    protected $description = 'Sustituye nombres, teléfonos, correos y demás datos personales en la base de ensayo';

    public function handle(GuardaBaseEnsayo $guarda): int
    {
        $lista = (array) config('ensayo');
        $anonimizador = new Anonimizador($guarda, $lista, hash_hmac('sha256', 'ensayo-anonimizado', (string) config('app.key')));
        $huella = $anonimizador->huella();

        if ($this->option('lista')) {
            return $this->imprimirLista($lista, $huella);
        }

        $base = config('database.connections.' . self::CONEXION . '.database');

        try {
            $guarda->exigirNombre($base);

            if (! $this->option('dry-run') && ! $this->aprobada($lista, $huella)) {
                $this->error('La lista de campos no está aprobada: en esta situación solo se admite --dry-run.');
                $this->line("Huella actual: {$huella}. Para escribir, esa huella debe estar en config/ensayo.php (huella_aprobada) y pasarse en --confirmar.");

                return self::FAILURE;
            }

            $db = DB::connection(self::CONEXION);

            if ($this->option('dry-run')) {
                $this->info("DRY-RUN sobre «{$base}»: no se escribe nada.");
                $this->imprimirPlan($anonimizador->plan($db));
            } else {
                $this->warn("Sustituyendo datos en «{$base}»…");
                $this->imprimirPlan($anonimizador->aplicar($db));
            }

            $this->imprimirPendientes((new RevisionColumnas($anonimizador, $lista))->pendientes($db, (int) $this->option('muestra')));
        } catch (PDOException $e) {
            // QueryException extiende PDOException. El mensaje del driver puede traer valores: no se imprime.
            $this->error("No se pudo trabajar con «{$base}» (SQLSTATE {$e->getCode()}).");
            $this->line('Si la base no existe o el usuario no tiene permiso, ver docs/ensayo-bd-anonimizada.md (GRANT).');

            return self::FAILURE;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function aprobada(array $lista, string $huella): bool
    {
        return ($lista['huella_aprobada'] ?? '') === $huella && $this->option('confirmar') === $huella;
    }

    private function imprimirLista(array $lista, string $huella): int
    {
        $filas = [];
        foreach ($lista['columnas'] as $tabla => $columnas) {
            foreach ($columnas as $columna => $metodo) {
                $filas[] = [$tabla, $columna, $metodo];
            }
        }
        $this->table(['Tabla', 'Columna', 'Método'], $filas);
        $this->line('Tablas que se vacían (' . count($lista['vaciar']) . '): ' . implode(', ', $lista['vaciar']));
        $this->line('También las que cumplan: ' . ($lista['vaciar_patron'] ?? '(ninguna)'));
        $this->line('Se conserva:');
        foreach ($lista['conservar'] as $linea) {
            $this->line("  - {$linea}");
        }
        $this->info('Columnas: ' . count($filas) . ' · tablas: ' . count($lista['columnas']) . " · huella: {$huella}"
            . (($lista['huella_aprobada'] ?? '') === $huella ? ' (aprobada)' : ' (SIN aprobar)'));

        return self::SUCCESS;
    }

    private function imprimirPlan(array $plan): void
    {
        $this->table(['Tabla a vaciar', 'Filas'], collect($plan['vaciar'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->table(['Tabla', 'Columna', 'Método', 'Filas'], array_map(
            fn ($c) => [$c['tabla'], $c['columna'], $c['metodo'], $c['filas']],
            $plan['columnas']
        ));
        $this->line('Filas a borrar: ' . array_sum($plan['vaciar']) . ' · valores a sustituir: ' . array_sum(array_column($plan['columnas'], 'filas')));
        if ($plan['ausentes'] !== []) {
            $this->warn('En la lista pero no en la base: ' . implode(', ', $plan['ausentes']));
        }
    }

    private function imprimirPendientes(array $pendientes): void
    {
        if ($pendientes === []) {
            $this->info('Revisión: ninguna columna fuera de la lista parece traer datos personales.');

            return;
        }
        $this->warn(count($pendientes) . ' columna(s) fuera de la lista para revisar (solo conteos de la muestra):');
        $this->table(['Tabla', 'Columna', 'Por nombre', 'Con correo', 'Con teléfono'], array_map(
            fn ($p) => [$p['tabla'], $p['columna'], $p['por_nombre'] ? 'sí' : '', $p['correos'] ?: '', $p['telefonos'] ?: ''],
            $pendientes
        ));
    }
}
