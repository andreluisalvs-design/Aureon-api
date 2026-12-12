<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Produto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cadastro dos produtos vendidos pela empresa. */
class ProdutoController extends Controller
{
    public function index(Empresa $empresa): JsonResponse
    {
        return response()->json($empresa->produtos()->orderBy('nome')->get());
    }

    public function store(Request $request, Empresa $empresa): JsonResponse
    {
        $produto = $empresa->produtos()->create($this->validar($request, $empresa));

        return response()->json($produto->refresh(), 201);
    }

    public function update(Request $request, Empresa $empresa, string $produto): JsonResponse
    {
        $modelo = $empresa->produtos()->findOrFail($produto);
        $modelo->update($this->validar($request, $empresa, $modelo));

        return response()->json($modelo);
    }

    private function validar(Request $request, Empresa $empresa, ?Produto $produto = null): array
    {
        $request->merge([
            'codigo' => is_string($request->input('codigo')) ? mb_strtoupper(trim($request->input('codigo'))) : $request->input('codigo'),
            'nome' => is_string($request->input('nome')) ? trim($request->input('nome')) : $request->input('nome'),
            'preco' => $request->input('preco') === '' ? null : $request->input('preco'),
        ]);

        $unico = fn (string $coluna) => Rule::unique('produtos', $coluna)->where('empresa_id', $empresa->id)->ignore($produto?->id);

        return $request->validate([
            'codigo' => ['required', 'string', 'max:30', $unico('codigo')],
            'nome' => ['required', 'string', 'max:120', function ($atributo, $valor, $falhar) use ($empresa, $produto) {
                $existe = $empresa->produtos()->whereRaw('lower(nome) = ?', [mb_strtolower((string) $valor)])
                    ->when($produto, fn ($q) => $q->whereKeyNot($produto->id))->exists();
                if ($existe) {
                    $falhar('Já existe um produto com este nome.');
                }
            }],
            'unidade' => ['required', Rule::in(Produto::UNIDADES)],
            'preco' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'ativo' => ['sometimes', 'boolean'],
        ], [
            'codigo.unique' => 'Já existe um produto com este código.',
        ]);
    }
}
