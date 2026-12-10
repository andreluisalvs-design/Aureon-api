<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Policies\EmpresaPolicy;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'dispositivo' => ['nullable', 'string', 'max:100'],
        ]);

        $usuario = User::where('email', mb_strtolower($dados['email']))->first();

        if (! $usuario || ! $usuario->ativo || ! Hash::check($dados['password'], $usuario->password)) {
            throw ValidationException::withMessages([
                'email' => 'Não foi possível entrar. Verifique suas credenciais.',
            ]);
        }

        $token = $usuario->createToken($dados['dispositivo'] ?? 'aureon-web')->plainTextToken;

        return response()->json(['token' => $token, ...$this->perfil($usuario)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sessão encerrada.']);
    }

    /** Usuário logado, se é master e as empresas a que tem acesso. */
    public function me(Request $request): JsonResponse
    {
        return response()->json($this->perfil($request->user()));
    }

    private function perfil(User $usuario): array
    {
        $empresas = $usuario->ehMaster()
            ? Empresa::where('ativa', true)->orderBy('nome')->get()
            : $usuario->empresas()
                ->where('empresas.ativa', true)
                ->wherePivot('ativo', true)
                ->orderBy('nome')
                ->get();

        /** @var EmpresaPolicy $politica */
        $politica = Gate::getPolicyFor(Empresa::class);

        return [
            'usuario' => $usuario->only(['id', 'name', 'email']),
            'master' => $usuario->ehMaster(),
            'empresas' => $empresas->map(fn (Empresa $empresa) => [
                'empresa_id' => $empresa->id,
                'empresa_nome' => $empresa->nome,
                'perfil' => $usuario->ehMaster() ? 'administrador' : $empresa->pivot->perfil,
                'permissoes' => $politica->permissoesDe($usuario, $empresa),
            ])->values(),
        ];
    }
}
