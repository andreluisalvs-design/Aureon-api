<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmpresaRequest;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Cadastro global de empresas, restrito ao usuário master. */
class EmpresaController extends Controller
{
    /** Relações que impedem excluir a empresa (nesses casos, inative-a). */
    private const VINCULOS = [
        'vinculos', 'fornecedores', 'lancamentos', 'despesas', 'vendas',
        'categoriasDespesas', 'formasPagamento', 'bancos', 'fechamentos', 'contasBancarias', 'centrosCustos',
    ];

    public function index(): JsonResponse
    {
        return response()->json(
            Empresa::withCount(['vinculos as usuarios_count', 'fornecedores'])->orderBy('nome')->get()
        );
    }

    public function store(EmpresaRequest $request): JsonResponse
    {
        return response()->json(Empresa::create($request->validated()), 201);
    }

    public function show(Empresa $empresa): JsonResponse
    {
        return response()->json($empresa->loadCount(['vinculos as usuarios_count', 'fornecedores']));
    }

    public function update(EmpresaRequest $request, Empresa $empresa): JsonResponse
    {
        $empresa->update($request->validated());

        return response()->json($empresa);
    }

    public function destroy(Empresa $empresa): Response
    {
        foreach (self::VINCULOS as $relacao) {
            if ($empresa->{$relacao}()->exists()) {
                throw new RegraNegocioException('Esta empresa possui registros vinculados e não pode ser excluída. Inative-a em vez disso.');
            }
        }

        $empresa->delete();

        return response()->noContent();
    }
}
