<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UsuarioRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Cadastro global de usuários, restrito ao master. Não há exclusão: o usuário pode
 * responder por fechamentos e outros registros, então é inativado.
 */
class UsuarioController extends Controller
{
    public function index(): JsonResponse
    {
        $usuarios = User::with('empresas:id,nome')->orderBy('name')->get();

        return response()->json($usuarios->map(fn (User $u) => $this->dados($u)));
    }

    public function show(User $usuario): JsonResponse
    {
        return response()->json($this->dados($usuario->load('empresas:id,nome')));
    }

    public function store(UsuarioRequest $request): JsonResponse
    {
        $usuario = DB::transaction(function () use ($request): User {
            $usuario = User::create($request->safe()->only(['name', 'email', 'password', 'master', 'ativo']));
            $usuario->empresas()->sync($request->vinculos());

            return $usuario;
        });

        return response()->json($this->dados($usuario->load('empresas:id,nome')), 201);
    }

    public function update(UsuarioRequest $request, User $usuario): JsonResponse
    {
        $proprio = $request->user()->is($usuario);

        if ($proprio && (! $request->boolean('ativo') || ! $request->boolean('master'))) {
            throw new RegraNegocioException('Você não pode inativar o próprio usuário nem remover o próprio acesso master.');
        }

        $campos = $request->safe()->only(['name', 'email', 'master', 'ativo']);
        $trocouSenha = $request->validated('password') !== null;

        if ($trocouSenha) {
            $campos['password'] = $request->validated('password');
        }

        DB::transaction(function () use ($usuario, $campos, $request): void {
            $usuario->update($campos);
            $usuario->empresas()->sync($request->vinculos());
        });

        // Inativado ou com senha redefinida pelo master: encerra as sessões abertas dele.
        if (! $proprio && (! $usuario->ativo || $trocouSenha)) {
            $usuario->tokens()->delete();
        }

        return response()->json($this->dados($usuario->load('empresas:id,nome')));
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(User $usuario): array
    {
        return [
            'id' => $usuario->id,
            'name' => $usuario->name,
            'email' => $usuario->email,
            'master' => $usuario->master,
            'ativo' => $usuario->ativo,
            'created_at' => $usuario->created_at,
            'vinculos' => $usuario->empresas
                ->sortBy('nome')
                ->map(fn ($empresa) => [
                    'empresa_id' => $empresa->id,
                    'empresa_nome' => $empresa->nome,
                    'perfil' => $empresa->pivot->perfil,
                    'ativo' => $empresa->pivot->ativo,
                ])
                ->values(),
        ];
    }
}
