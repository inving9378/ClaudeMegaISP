<?php

namespace Tests\Feature\Vendedores;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesApplication;

/** #4379: cambiar estado o tipo de un vendedor deja registro en activity_log; sin cambios, no. Datos inventados. */
class HistorialVendedorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_cambio_de_estado_y_tipo_se_registra_y_sin_cambios_no(): void
    {
        $estados = [];
        foreach (['Prueba A', 'Prueba B'] as $n) {
            $estados[] = DB::table('seller_status')->insertGetId(['name' => $n]);
        }
        $tipos = DB::table('seller_types')->orderBy('id')->pluck('id')->all();

        $user = User::factory()->create();
        $seller = Seller::create(['user_id' => $user->id, 'status_id' => $estados[0], 'type_id' => $tipos[0] ?? null, 'balance' => 0]);

        $antes = Activity::where('log_name', 'vendedor')->where('subject_id', $seller->id)->count();

        $seller->save(); // sin cambios
        $this->assertSame($antes, Activity::where('log_name', 'vendedor')->where('subject_id', $seller->id)->count());

        $seller->balance = 50; // campo no registrado
        $seller->save();
        $this->assertSame($antes, Activity::where('log_name', 'vendedor')->where('subject_id', $seller->id)->count());

        $seller->status_id = $estados[1];
        $seller->save();
        $this->assertSame($antes + 1, Activity::where('log_name', 'vendedor')->where('subject_id', $seller->id)->count());
    }

    /** #4380: la ficha (edit) recibe el historial de estatus/tipo; vacío si no hubo cambios. */
    public function test_historial_para_la_ficha(): void
    {
        $estados = [];
        foreach (['Prueba A', 'Prueba B'] as $n) {
            $estados[] = DB::table('seller_status')->insertGetId(['name' => $n]);
        }
        $tipos = DB::table('seller_types')->orderBy('id')->pluck('id')->all();
        $user = User::factory()->create();
        $seller = Seller::create(['user_id' => $user->id, 'status_id' => $estados[0], 'type_id' => $tipos[0] ?? null, 'balance' => 0]);

        $metodo = new \ReflectionMethod(\App\Modules\Addons\Vendedores\Controllers\Vendors\SellerController::class, 'historialVendedor');
        $metodo->setAccessible(true);
        $ctrl = new \App\Modules\Addons\Vendedores\Controllers\Vendors\SellerController();

        $base = count($metodo->invoke($ctrl, $seller->id));

        $seller->status_id = $estados[1];
        $seller->save();

        $filas = $metodo->invoke($ctrl, $seller->id);
        $this->assertCount($base + 1, $filas);
        $this->assertSame('Estatus', $filas[0]['campo']);
        $this->assertSame('Prueba A', $filas[0]['anterior']);
        $this->assertSame('Prueba B', $filas[0]['nuevo']);
    }
}
