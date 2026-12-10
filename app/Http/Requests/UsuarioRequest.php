<?php

namespace App\Http\Requests;

use App\Models\UsuarioEmpresa;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Cadastro de usuários pelo master. A autorização (somente master) fica na rota. */
class UsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'password' => filled($this->input('password')) ? $this->input('password') : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $editando = $this->route('usuario') !== null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->route('usuario'))],
            'password' => [$editando ? 'nullable' : 'required', 'string', Password::min(8)],
            'master' => ['required', 'boolean'],
            'ativo' => ['required', 'boolean'],
            'vinculos' => ['present', 'array'],
            'vinculos.*.empresa_id' => ['required', 'uuid', 'distinct', 'exists:empresas,id'],
            'vinculos.*.perfil' => ['required', Rule::in(UsuarioEmpresa::PERFIS)],
            'vinculos.*.ativo' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Já existe um usuário com este e-mail.',
            'password.required' => 'Informe a senha inicial do usuário.',
            'vinculos.*.empresa_id.distinct' => 'A mesma empresa foi informada mais de uma vez.',
            'vinculos.*.empresa_id.exists' => 'Empresa não encontrada.',
            'vinculos.*.perfil.in' => 'Perfil inválido.',
        ];
    }

    /**
     * Vínculos no formato do sync da relação empresas.
     *
     * @return array<string, array{perfil: string, ativo: bool}>
     */
    public function vinculos(): array
    {
        return collect($this->validated('vinculos'))
            ->mapWithKeys(fn (array $v) => [$v['empresa_id'] => ['perfil' => $v['perfil'], 'ativo' => (bool) $v['ativo']]])
            ->all();
    }
}
