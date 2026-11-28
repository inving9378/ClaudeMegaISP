<?php

namespace App\Modules\Addons\Finanzas\Controllers\GeneralAccounting\Operation;

use App\Http\Controllers\Controller;
use App\Http\HelpersModule\module\finance\GeneralAccountingOperationDatatableHelper;
use App\Models\GeneralAccountingCategory;
use App\Models\GeneralAccountingOperation;
use App\Services\Finance\GeneralAccounting\GeneralAccountingService;
use App\Services\LogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GeneralAccountingOperationController extends Controller
{

    private $helper;
    private $data;
    private $logService;
    public function __construct(GeneralAccountingOperationDatatableHelper $helper)
    {
        $this->logService = new LogService();
        $model = 'GeneralAccountingOperation';
        $this->data['url'] = 'meganet.module.finance.general_accounting.operation';
        $this->data['module'] = 'GeneralAccountingOperation';
        $this->data['model'] = 'App\Models\\' . $model;
        $this->data['group'] = 'finance';
        $this->helper = $helper;
    }

    public function store(Request $request)
    {
        try {
            DB::beginTransaction();
            $generalAccountingService = new GeneralAccountingService();
            $category = GeneralAccountingCategory::find($request->general_accounting_category_id);
            $type = $category->general_accounting_type->type;
            $data = [
                'amount' => $request->amount,
                'description' => $request->description,
                'created_by' => auth()->user()->id,
                'general_accounting_category_id' => $request->general_accounting_category_id,
                'operation_date' => $request->operation_date
            ];
            $model = $generalAccountingService->setNewGeneralAccountingOperationByData($data);

            if ($type === 'income') {
                $data = [
                    'amount' => $request->amount,
                    'description' => $request->description,
                    'created_by' => auth()->user()->id,
                    'category' => $category->name,
                    'reference_number' => $generalAccountingService->generateReferenceNumber(),
                    'operation_id' => $model->id,
                    'operation_date' => $request->operation_date
                ];
                $generalAccountingService->setNewGeneralAccountingIncomeByData($data);
            }

            if ($type === 'expense') {
                $data = [
                    'amount' => $request->amount,
                    'description' => $request->description,
                    'created_by' => auth()->user()->id,
                    'category' => $category->name,
                    'reference_number' => $generalAccountingService->generateReferenceNumber('EXP'),
                    'operation_id' => $model->id,
                    'operation_date' => $request->operation_date
                ];
                $generalAccountingService->setNewGeneralAccountingExpenseByData($data);
            }
            DB::commit();
            $this->logService->log($model, 'Se ha creado una nueva Operacion. Cantidad: '.$data['amount']);
            return response()->json([
                'success' => true,
                'message' => 'La solicitud se ha procesado con exito.',
                'data' => $model,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error al guardar Gasto: ' . $e->getMessage());
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Ocurrio un error al procesar la solicitud',
            ], 500);
        }
    }

    public function update (Request $request, $id)
    {
        $model = $this->data['model']::find($id);
        if (!$model) {
            return response()->json([
                'success' => false,
                'message' => 'No se encontro el registro solicitado',
            ], 404);
        }
        $this->exigirPermisoDeEdicionDelTipo($model);
        try {
            DB::beginTransaction();
            $data = [
                'amount' => $request->amount,
                'description' => $request->description,
                'updated_by' => auth()->user()->id,
                'operation_date' => $request->operation_date
            ];
            $model->update($data);
            $type = $model->general_accounting_category->general_accounting_type->type;
            if ($type === 'expense') {
                $data = [
                    'amount' => $request->amount,
                    'description' => $request->description,
                    'operation_date' => $request->operation_date
                ];
                $model->general_accounting_expense->update($data);
            }

            if ($type === 'income') {
                $data = [
                    'amount' => $request->amount,
                    'description' => $request->description,
                    'operation_date' => $request->operation_date
                ];
                $model->general_accounting_income->update($data);
            }

            DB::commit();
            $this->logService->log($model, 'Se ha actualizado la operacion '.$id.' .Cantidad: '.$data['amount']);
            return response()->json([
                'success' => true,
                'message' => 'La solicitud se ha procesado con exito.',
                'data' => $model,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error al guardar Gasto: ' . $e->getMessage());
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Ocurrio un error al procesar la solicitud',
            ], 500);
        }
    }

    /**
     * La ruta es común a ingresos y gastos, así que el middleware deja pasar con cualquiera de los
     * dos permisos (#2007). Aquí se exige el del tipo de la operación; los roles exentos pasan.
     */
    private function exigirPermisoDeEdicionDelTipo($model): void
    {
        $user = auth()->user();
        if ($user->isAdmin() || $user->isDevelopment() || $user->isSuperAdmin()) {
            return;
        }
        $tipo = $model->general_accounting_category->general_accounting_type->type;
        abort_unless($user->can("finance_edit_general_accounting_{$tipo}"), 403);
    }

    public function destroy($id){
        $_data = $this->data['model']::findOrFail($id);
        if($_data){
            $_data->delete();
            $this->logService->log($_data, 'Se ha eliminado la operacion '.$id);
        }
        return redirect()->back()->with('message', Str::title($this->data['module']) . ' Eliminado Correctamente');
    }
}
