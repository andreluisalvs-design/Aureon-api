<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\DespesaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Autorização do abatimento de uma despesa (confirmação manual). */
class AbatimentoDespesaController extends Controller
{
    public function __construct(private readonly DespesaService $servico) {}

    public function update(Request $request, Empresa $empresa, string $despesa): JsonResponse
    {
        $dados = $request->validate(['abatimento_confirmado' => ['required', 'boolean']]);
        $modelo = $empresa->despesas()->findOrFail($despesa);

        return response()->json(
            $this->servico->autorizarAbatimento($empresa, $request->user(), $modelo, $dados['abatimento_confirmado'])
        );
    }
}
