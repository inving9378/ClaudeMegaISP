<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A quién llama una campaña (27-nov, pedido de Irving): clientes Activos, Bloqueados y/o Inactivos,
 * si se quiere solo los de una zona o una caja, y si se quiere solo los que deben. Antes se elegía
 * por «tipo» y la zona salía de las tablas viejas districts/zones/box_zones, que en dev tienen una
 * sola fila de prueba (zona «54», caja «7»): por eso no aparecían las zonas ni los clientes.
 *
 * La caja del cliente es su nomenclatura `D1Z54C7:3` (distrito · zona · caja : salida). Se toma
 * de la fila de `nomenclatures` que el cliente ocupa (la que muestra la lista de Clientes) y, si no
 * hay, de la que apunta su ficha (`client_additional_information.box_nomenclator`). La nomenclatura
 * vieja (`box_nomenclator_old`, texto libre) no se puede leer: esos clientes salen sin filtrar por
 * zona, y al filtrar no.
 *
 * Se traen todos los candidatos en una consulta (unos 6,000) y lo demás se cuenta aquí: así los
 * números de los estados, de cada zona y de cada caja salen de la misma lista que se llama.
 *
 * El lugar va en cascada (18-dic, pedido de Irving): distrito → zona → caja. La zona se repite en cada
 * distrito (Z1 existe en D1, D2 y D21), así que una zona sola no dice nada: se elige el distrito y
 * dentro de él la zona, y dentro de ella la caja. La salida (lo que va después de «:») está en la casa
 * del cliente y no filtra.
 *
 * La deuda (18-dic, pedido de Irving: «no todas las campañas son para morosos»): a todos, solo a los
 * que deben (`solo_deudores` de la campaña) o solo a los que no deben (`no_deben` de la audiencia).
 * Las dos últimas son complementarias con los mismos días: «deben» = tienen una factura vencida
 * hace N días o más con saldo; «no deben» = no tienen ninguna.
 */
class AudienciaCampana
{
    /** Estado de la ficha => cómo se dice en la pantalla. */
    public const ESTADOS = ['Activo' => 'Activos', 'Bloqueado' => 'Bloqueados', 'Inactivo' => 'Inactivos'];

    public const ESTADOS_POR_OMISION = ['Activo', 'Bloqueado'];

    /**
     * A qué número se le llama (6-dic, pedido de Irving): al «Teléfono» de la ficha, al «Teléfono 2» o a
     * los dos (una llamada a cada uno, cada una con sus reintentos). Si el cliente no tiene el elegido se
     * le llama al otro. Se elige para toda la lista y, si se quiere, cliente por cliente al revisarla.
     */
    public const NUMEROS = ['telefono' => 'Teléfono', 'telefono2' => 'Teléfono 2', 'ambos' => 'Los dos'];

    public const NUMERO_POR_OMISION = 'telefono';

    /**
     * Los dos teléfonos de la ficha, ya listos para marcar (10 dígitos) o null. Si el segundo es el mismo
     * número que el primero, no cuenta como otro. Pura: probada en tests/Unit.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function telefonosDe(?string $phone, ?string $phone2): array
    {
        $t1 = CobranzaLlamada::normalizarTelefono($phone);
        $t2 = CobranzaLlamada::normalizarTelefono($phone2);

        return [$t1, $t2 === $t1 ? null : $t2];
    }

    /** La elección válida (lo que no se reconoce = la de siempre). */
    public static function eleccion(mixed $eleccion): string
    {
        return is_string($eleccion) && isset(self::NUMEROS[$eleccion]) ? $eleccion : self::NUMERO_POR_OMISION;
    }

    /**
     * Los números a los que se le llama a un cliente según lo elegido. Sin el elegido, el otro; «los dos»
     * con uno solo, ese. Pura: probada en tests/Unit.
     *
     * @return string[]
     */
    public static function numerosALlamar(?string $t1, ?string $t2, string $eleccion): array
    {
        $numeros = match (self::eleccion($eleccion)) {
            'telefono2' => [$t2 ?? $t1],
            'ambos'     => [$t1, $t2],
            default     => [$t1 ?? $t2],
        };

        return array_values(array_unique(array_filter($numeros, fn ($n) => $n !== null && $n !== '')));
    }

    /**
     * Lo que se eligió para cada cliente (solo los que no van con la de toda la lista), limpio: llaves de
     * clientes de la lista y valores válidos. Pura.
     *
     * @param  array<int|string, mixed>  $numeros
     * @param  int[]  $ids  los clientes de la lista
     * @return array<int, string>
     */
    public static function numerosElegidos(array $numeros, string $porOmision, array $ids): array
    {
        $enLista = array_flip(array_map('intval', $ids));
        $limpio = [];
        foreach ($numeros as $id => $eleccion) {
            $id = (int) $id;
            if (isset($enLista[$id]) && is_string($eleccion) && isset(self::NUMEROS[$eleccion]) && $eleccion !== $porOmision) {
                $limpio[$id] = $eleccion;
            }
        }
        ksort($limpio);

        return $limpio;
    }

    /**
     * Filtros limpios. Lo que no se reconoce se descarta, nunca se ensancha: una zona mal escrita
     * no se vuelve «todas las zonas». Distrito, zona y caja van en cascada: la caja dice su zona y la
     * zona su distrito; si no cuadran, se queda el nivel de arriba (una zona de otro distrito se
     * descarta y el distrito sigue).
     *
     * @return array{estados: string[], distrito: ?string, zona: ?string, caja: ?string, no_deben: bool}
     */
    public static function normalizar(?array $a): array
    {
        $a = $a ?? [];
        $estados = array_values(array_intersect(array_keys(self::ESTADOS), (array) ($a['estados'] ?? self::ESTADOS_POR_OMISION)));

        $distrito = self::claveDistrito($a['distrito'] ?? null);
        $zona = self::clave($a['zona'] ?? null, false);
        $caja = self::clave($a['caja'] ?? null, true);
        if ($caja !== null) {
            $deLaCaja = self::zonaDeCaja($caja);
            if ($zona !== null && $zona !== $deLaCaja) {
                $caja = null;   // una caja de otra zona: se queda la zona
            } else {
                $zona = $deLaCaja;
            }
        }
        if ($zona !== null) {
            $delaZona = self::distritoDeZona($zona);
            if ($distrito !== null && $distrito !== $delaZona) {
                $zona = $caja = null;   // una zona de otro distrito: se queda el distrito
            } else {
                $distrito = $delaZona;
            }
        }

        // Llega como true/false (JSON) o «1»/«0» (URL); lo que no se entiende es «no»: a todos.
        $noDeben = filter_var($a['no_deben'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return ['estados' => $estados, 'distrito' => $distrito, 'zona' => $zona, 'caja' => $caja, 'no_deben' => $noDeben];
    }

    /** «Solo los que no deben» cuenta solo sin «solo los que deben»: las dos juntas no tienen a nadie. */
    public static function noDeben(?array $filtros, bool $soloDeudores): bool
    {
        return ! $soloDeudores && self::normalizar($filtros)['no_deben'];
    }

    /**
     * «D1Z54C7:3» → ['clave_distrito' => 'D1', 'zona' => 'D1Z54', 'caja' => 'D1Z54C7', 'distrito' => 1, 'letra' => 'Z', 'z' => 54, 'c' => 7].
     * Las de WiFi llevan W en vez de Z (D1W10C1): son otra zona aunque tengan el mismo número, del mismo distrito.
     *
     * @return array{clave_distrito: string, zona: string, caja: string, distrito: int, letra: string, z: int, c: int}|null
     */
    public static function leerNomenclatura(?string $nombre): ?array
    {
        $base = (string) preg_replace('/\s+/', '', mb_strtoupper(explode(':', (string) $nombre)[0]));
        if (! preg_match('/^D(\d+)([ZW])(\d+)C(\d+)$/', $base, $m)) {
            return null;
        }
        [$d, $l, $z, $c] = [(int) $m[1], $m[2], (int) $m[3], (int) $m[4]];

        return ['clave_distrito' => "D{$d}", 'zona' => "D{$d}{$l}{$z}", 'caja' => "D{$d}{$l}{$z}C{$c}", 'distrito' => $d, 'letra' => $l, 'z' => $z, 'c' => $c];
    }

    /** El estado de la ficha como llave de ESTADOS («activo », «ACTIVO» → «Activo»); null si es otro. */
    public static function estadoDe(?string $estado): ?string
    {
        $e = mb_convert_case(trim((string) $estado), MB_CASE_TITLE);

        return isset(self::ESTADOS[$e]) ? $e : null;
    }

    /**
     * Candidatos: una fila por cliente con estado Activo, Bloqueado o Inactivo, con su nomenclatura,
     * su teléfono y, si `$soloDeudores`, su adeudo vencido (sin adeudo no entra). Sin los que ya
     * tienen una llamada en esta campaña (en cobranza, una abierta: el que pagó puede volver a
     * entrar si vuelve a deber). Sin clientes borrados.
     *
     * La nomenclatura, en este orden:
     * 1. la fila de `nomenclatures` que el cliente ocupa (la de la lista de Clientes);
     * 2. la fila a la que apunta su ficha (`box_nomenclator` es el id) si nadie más la ocupa: muchas
     *    quedaron libres en el catálogo pero siguen siendo la caja del cliente (coinciden caja y
     *    salida con su nomenclatura vieja);
     * 3. si la ficha la escribió Nomenclatura ONU (`tipo_nomenclatura` lleno), `box_nomenclator` es el
     *    texto (D1Z54C7:3), no un id: se lee tal cual. Un número ahí no se toma por id.
     *
     * 4-dic: `$soloIds` = la lista de una campaña fija (esos clientes, con el estado que tengan).
     * `$excluir`: 'todas' = sin los que ya tienen una llamada en la campaña (las que llaman una vez);
     * 'hoy' = sin los que ya tienen una de hoy (las que cargan cada día: mañana se les vuelve a llamar).
     *
     * 18-dic: `$noDeben` (sin `$soloDeudores`) = solo los que no tienen ninguna factura vencida con
     * saldo, con los mismos días que «solo los que deben»: entre las dos está todo el que entra.
     */
    public function candidatos(?CobranzaCampana $campana, bool $soloDeudores, int $diasVencimiento, ?array $soloIds = null, string $excluir = 'todas', bool $noDeben = false): Collection
    {
        $q = DB::table('clients as c')
            ->join('client_main_information as cmi', 'cmi.client_id', '=', 'c.id')
            ->leftJoin('nomenclatures as n1', 'n1.client_id', '=', 'c.id')
            ->leftJoin('client_additional_information as cai', function ($j) {
                $j->on('cai.client_id', '=', 'c.id')->whereNull('cai.deleted_at');
            })
            ->leftJoin('nomenclatures as n2', function ($j) {
                $j->on('n2.id', '=', DB::raw("CAST(cai.box_nomenclator AS UNSIGNED)"))
                    ->whereNull('cai.tipo_nomenclatura')
                    ->whereRaw("cai.box_nomenclator REGEXP '^[0-9]+$'")
                    ->where(fn ($w) => $w->whereNull('n2.client_id')->orWhereColumn('n2.client_id', 'c.id'));
            })
            ->whereNull('c.deleted_at')
            ->when($soloIds === null, fn ($w) => $w->whereIn('cmi.estado', array_keys(self::ESTADOS)))
            ->when($soloIds !== null, fn ($w) => $w->whereIn('c.id', $soloIds ?: [0]))
            ->select(
                'c.id as client_id',
                'cmi.estado',
                'cmi.phone',
                'cmi.phone2',
                DB::raw("TRIM(CONCAT_WS(' ', NULLIF(TRIM(cmi.name), ''), NULLIF(TRIM(cmi.father_last_name), ''), NULLIF(TRIM(cmi.mother_last_name), ''))) as nombre"),
                DB::raw('COALESCE(n1.name, n2.name, CASE WHEN cai.tipo_nomenclatura IS NOT NULL THEN cai.box_nomenclator END) as nomenclatura')
            )
            // Orden fijo: si un cliente tuviera dos filas, siempre gana la misma (revisión = activación).
            ->orderBy('c.id')->orderBy('n1.id')->orderBy('n2.id');

        if ($soloDeudores) {
            $adeudos = CobranzaCampanaService::facturasVencidas($diasVencimiento)
                ->groupBy('client_id')
                ->select('client_id', DB::raw('SUM(pending_balance) as monto'));
            $q->joinSub($adeudos, 'deuda', 'deuda.client_id', '=', 'c.id')->addSelect('deuda.monto');
        } else {
            if ($noDeben) {
                $q->whereNotExists(
                    CobranzaCampanaService::facturasVencidas($diasVencimiento)
                        ->select(DB::raw(1))
                        ->whereColumn('invoices.client_id', 'c.id')
                );
            }
            $q->addSelect(DB::raw('0 as monto'));
        }

        if ($campana && $campana->exists && $excluir !== 'ninguna') {
            $q->whereNotExists(function ($s) use ($campana, $soloDeudores, $excluir) {
                $s->from('cobranza_llamadas')
                    ->whereColumn('cobranza_llamadas.client_id', 'c.id')
                    ->where('cobranza_llamadas.campana_id', $campana->id)
                    ->where('cobranza_llamadas.prueba', false)
                    ->when($excluir === 'hoy', fn ($w) => $w->where('cobranza_llamadas.created_at', '>=', now()->startOfDay()))
                    ->when($soloDeudores, fn ($w) => $w->whereNotIn('cobranza_llamadas.estado', ['pagada', 'excluida']));
            });
        }

        return self::unaPorCliente($q->get());
    }

    /**
     * Lo que ve la pantalla con estos filtros: a cuántos se llama, cuántos por estado, los distritos,
     * zonas y cajas que tienen clientes (con cuántos) y, con `$conLista`, la lista para revisarla.
     * `sin_caja`: los de esos estados sin nomenclatura nueva; al filtrar por distrito no aparecen.
     *
     * Los números de cada estado no dependen de qué estados estén marcados (para saber cuántos
     * entrarían al marcarlo), y los de distritos, zonas y cajas no dependen del lugar elegido.
     */
    public static function resumir(Collection $candidatos, array $filtros, bool $conLista): array
    {
        $f = self::normalizar($filtros);
        $porEstado = array_fill_keys(array_keys(self::ESTADOS), 0);
        $distritos = [];
        $zonas = [];
        $clientes = [];
        $sinTelefono = 0;
        $sinCaja = 0;
        $monto = 0.0;

        foreach ($candidatos as $c) {
            $estado = self::estadoDe($c->estado);
            if ($estado === null) {
                continue;
            }
            $c->estado = $estado;
            $caja = self::leerNomenclatura($c->nomenclatura);
            // Entra con cualquiera de sus dos teléfonos (6-dic: antes solo con el primero).
            [$t1, $t2] = self::telefonosDe($c->phone, $c->phone2 ?? null);
            $telefono = $t1 ?? $t2;
            $enLugar = self::enLugar($caja, $f);

            if ($telefono !== null && $enLugar) {
                $porEstado[$c->estado]++;
            }
            if (! in_array($c->estado, $f['estados'], true)) {
                continue;
            }
            if ($caja === null && $telefono !== null) {
                $sinCaja++;   // con zona o sin ella: es a quien el filtro por zona no puede encontrar
            }
            if ($caja !== null && $telefono !== null) {
                $distritos[$caja['clave_distrito']] ??= ['clave' => $caja['clave_distrito'], 'distrito' => $caja['distrito'], 'clientes' => 0];
                $distritos[$caja['clave_distrito']]['clientes']++;
                $z = &$zonas[$caja['zona']];
                $z ??= ['clave' => $caja['zona'], 'distrito' => $caja['distrito'], 'letra' => $caja['letra'], 'zona' => $caja['z'], 'clientes' => 0, 'cajas' => []];
                $z['clientes']++;
                $z['cajas'][$caja['caja']] ??= ['clave' => $caja['caja'], 'caja' => $caja['c'], 'clientes' => 0];
                $z['cajas'][$caja['caja']]['clientes']++;
                unset($z);
            }
            if (! $enLugar) {
                continue;
            }
            if ($telefono === null) {
                $sinTelefono++;
                continue;
            }
            $monto += (float) $c->monto;
            if ($conLista) {
                $clientes[] = [
                    'id'           => (int) $c->client_id,
                    'nombre'       => trim((string) $c->nombre) !== '' ? trim((string) $c->nombre) : "Cliente {$c->client_id}",
                    'telefono'     => $t1,
                    'telefono2'    => $t2,
                    'estado'       => $c->estado,
                    'nomenclatura' => $caja ? trim((string) $c->nomenclatura) : null,
                    'monto'        => round((float) $c->monto, 2),
                ];
            }
        }

        $distritos = array_values($distritos);
        usort($distritos, fn ($a, $b) => $a['distrito'] <=> $b['distrito']);
        $zonas = array_values($zonas);
        usort($zonas, fn ($a, $b) => [$a['distrito'], $a['letra'], $a['zona']] <=> [$b['distrito'], $b['letra'], $b['zona']]);
        foreach ($zonas as &$z) {
            $z['cajas'] = array_values($z['cajas']);
            usort($z['cajas'], fn ($a, $b) => $a['caja'] <=> $b['caja']);
        }
        unset($z);

        $r = [
            'filtros'      => $f,
            'clientes_n'   => array_sum(array_intersect_key($porEstado, array_flip($f['estados']))),
            'sin_telefono' => $sinTelefono,
            'sin_caja'     => $sinCaja,
            'monto'        => round($monto, 2),
            'por_estado'   => $porEstado,
            'distritos'    => $distritos,
            'zonas'        => $zonas,
        ];
        if ($conLista) {
            $r['clientes'] = $clientes;
        }

        return $r;
    }

    /**
     * Lo que se le llamaría hoy a esta campaña (la lista para revisar y para cargar): la fija con su
     * lista, la temporal con sus condiciones. Las que cargan cada día no cuentan a los que ya tienen
     * una llamada de otro día.
     */
    public function vista(CobranzaCampana $campana, array $filtros, bool $soloDeudores, int $diasVencimiento, bool $conLista): array
    {
        $excluir = $campana->cargaCadaDia() ? 'hoy' : 'todas';
        // La deuda que de verdad se aplicó: es la que se guarda con la campaña al activarla.
        $noDeben = self::noDeben($filtros, $soloDeudores);
        $filtros = ['no_deben' => $noDeben] + $filtros;

        return $campana->clase === 'fija'
            ? self::resumirFija($this->candidatos($campana, $soloDeudores, $diasVencimiento, $campana->idsFijos(), $excluir, $noDeben), $conLista, $noDeben)
            : self::resumir($this->candidatos($campana, $soloDeudores, $diasVencimiento, null, $excluir, $noDeben), $filtros, $conLista);
    }

    /**
     * La lista de una campaña fija (4-dic): los clientes elegidos con el estado que tengan (también
     * Cancelado) y sin filtros de zona. Mismo formato que resumir() para la revisión y la carga.
     * `$noDeben`: los candidatos ya vienen sin los que deben; solo se anota en los filtros.
     */
    public static function resumirFija(Collection $candidatos, bool $conLista, bool $noDeben = false): array
    {
        $porEstado = [];
        $clientes = [];
        $sinTelefono = 0;
        $monto = 0.0;

        foreach ($candidatos as $c) {
            $estado = mb_convert_case(trim((string) $c->estado), MB_CASE_TITLE) ?: 'Sin estado';
            [$t1, $t2] = self::telefonosDe($c->phone, $c->phone2 ?? null);
            if ($t1 === null && $t2 === null) {
                $sinTelefono++;
                continue;
            }
            $porEstado[$estado] = ($porEstado[$estado] ?? 0) + 1;
            $monto += (float) $c->monto;
            if ($conLista) {
                $caja = self::leerNomenclatura($c->nomenclatura);
                $clientes[] = [
                    'id'           => (int) $c->client_id,
                    'nombre'       => trim((string) $c->nombre) !== '' ? trim((string) $c->nombre) : "Cliente {$c->client_id}",
                    'telefono'     => $t1,
                    'telefono2'    => $t2,
                    'estado'       => $estado,
                    'nomenclatura' => $caja ? trim((string) $c->nomenclatura) : null,
                    'monto'        => round((float) $c->monto, 2),
                ];
            }
        }

        $r = [
            'filtros'      => ['estados' => [], 'distrito' => null, 'zona' => null, 'caja' => null, 'no_deben' => $noDeben],
            'clientes_n'   => array_sum($porEstado),
            'sin_telefono' => $sinTelefono,
            'sin_caja'     => 0,
            'monto'        => round($monto, 2),
            'por_estado'   => $porEstado,
            'distritos'    => [],
            'zonas'        => [],
        ];
        if ($conLista) {
            $r['clientes'] = $clientes;
        }

        return $r;
    }

    /**
     * Buscar clientes para la lista de una campaña fija, con el estado que tengan: por número de
     * cliente, nombre o teléfono. Varios números de cliente separados por coma o renglón traen a
     * todos esos (para pegar una lista, p. ej. una columna de Excel).
     *
     * @return array<int, array{id: int, nombre: string, telefono: ?string, estado: string}>
     */
    public function buscarClientes(string $texto, int $limite = 20): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return [];
        }

        $q = DB::table('clients as c')
            ->join('client_main_information as cmi', 'cmi.client_id', '=', 'c.id')
            ->whereNull('c.deleted_at')
            ->select('c.id', 'cmi.estado', 'cmi.phone', 'cmi.phone2',
                DB::raw("TRIM(CONCAT_WS(' ', NULLIF(TRIM(cmi.name), ''), NULLIF(TRIM(cmi.father_last_name), ''), NULLIF(TRIM(cmi.mother_last_name), ''))) as nombre"));

        // Una lista lleva coma, punto y coma o renglón: con solo espacios es un teléfono («55 1234 5678»).
        $numeros = preg_split('/[\s,;]+/', $texto, -1, PREG_SPLIT_NO_EMPTY);
        if (preg_match('/[,;\n]/', $texto) && count($numeros) > 1 && count(array_filter($numeros, 'ctype_digit')) === count($numeros)) {
            // Una lista pegada de números de cliente.
            $q->whereIn('c.id', array_slice(array_map('intval', $numeros), 0, 2000))->orderBy('c.id');
            $limite = 2000;
        } else {
            $digitos = preg_replace('/\D/', '', $texto);
            $q->where(function ($w) use ($texto, $digitos) {
                if (ctype_digit($texto)) {
                    $w->orWhere('c.id', (int) $texto);
                }
                if (strlen($digitos) >= 4) {
                    $w->orWhereRaw("REGEXP_REPLACE(COALESCE(cmi.phone, ''), '[^0-9]', '') LIKE ?", ['%' . $digitos . '%'])
                        ->orWhereRaw("REGEXP_REPLACE(COALESCE(cmi.phone2, ''), '[^0-9]', '') LIKE ?", ['%' . $digitos . '%']);
                }
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $texto) . '%';
                $w->orWhereRaw("CONCAT_WS(' ', cmi.name, cmi.father_last_name, cmi.mother_last_name) LIKE ?", [$like]);
            });
            $q->orderByRaw('c.id = ? DESC', [ctype_digit($texto) ? (int) $texto : 0])->orderBy('cmi.name');
        }

        return $q->limit($limite)->get()->unique('id')->map(fn ($c) => self::filaCliente($c))->values()->all();
    }

    /**
     * Nombre, teléfono y estado de estos clientes (la lista de una fija), en el orden dado.
     *
     * @return array<int, array{id: int, nombre: string, telefono: ?string, estado: string}>
     */
    public function datosDeClientes(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $datos = [];
        foreach (array_chunk($ids, 1000) as $lote) {
            DB::table('clients as c')
                ->join('client_main_information as cmi', 'cmi.client_id', '=', 'c.id')
                ->whereIn('c.id', $lote)
                ->select('c.id', 'cmi.estado', 'cmi.phone', 'cmi.phone2',
                    DB::raw("TRIM(CONCAT_WS(' ', NULLIF(TRIM(cmi.name), ''), NULLIF(TRIM(cmi.father_last_name), ''), NULLIF(TRIM(cmi.mother_last_name), ''))) as nombre"))
                ->get()
                ->each(function ($c) use (&$datos) {
                    $datos[(int) $c->id] ??= self::filaCliente($c);
                });
        }

        return array_values(array_filter(array_map(fn ($id) => $datos[$id] ?? null, $ids)));
    }

    private static function filaCliente(object $c): array
    {
        [$t1, $t2] = self::telefonosDe($c->phone, $c->phone2 ?? null);

        return [
            'id'        => (int) $c->id,
            'nombre'    => trim((string) $c->nombre) !== '' ? trim((string) $c->nombre) : "Cliente {$c->id}",
            // El que se muestra: el primero o, si no tiene, el segundo (6-dic: con el segundo ya se le puede llamar).
            'telefono'  => $t1 ?? $t2,
            'telefono2' => $t1 !== null ? $t2 : null,
            'estado'    => mb_convert_case(trim((string) $c->estado), MB_CASE_TITLE) ?: 'Sin estado',
        ];
    }

    /** El mismo cliente con dos filas (dos nomenclaturas o dos fichas): se queda la primera. */
    private static function unaPorCliente(Collection $filas): Collection
    {
        return $filas->unique('client_id')->values();
    }

    private static function enLugar(?array $caja, array $f): bool
    {
        if ($f['caja'] !== null) {
            return $caja !== null && $caja['caja'] === $f['caja'];
        }
        if ($f['zona'] !== null) {
            return $caja !== null && $caja['zona'] === $f['zona'];
        }
        if ($f['distrito'] !== null) {
            return $caja !== null && $caja['clave_distrito'] === $f['distrito'];
        }

        return true;
    }

    /** «d01» → «D1»; lo que no es un distrito, null. */
    private static function claveDistrito(mixed $valor): ?string
    {
        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }

        return preg_match('/^D(\d+)$/', mb_strtoupper(trim((string) $valor)), $m) ? 'D' . (int) $m[1] : null;
    }

    /** «D1Z54» / «D1W10» → «D1». */
    private static function distritoDeZona(string $zona): string
    {
        return (string) preg_replace('/[ZW].*$/', '', $zona);
    }

    private static function clave(mixed $valor, bool $conCaja): ?string
    {
        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }
        $v = mb_strtoupper(trim((string) $valor));
        $patron = $conCaja ? '/^D(\d+)([ZW])(\d+)C(\d+)$/' : '/^D(\d+)([ZW])(\d+)$/';
        if (! preg_match($patron, $v, $m)) {
            return null;
        }

        return 'D' . (int) $m[1] . $m[2] . (int) $m[3] . ($conCaja ? 'C' . (int) $m[4] : '');
    }

    private static function zonaDeCaja(string $caja): string
    {
        return substr($caja, 0, strrpos($caja, 'C'));
    }
}
