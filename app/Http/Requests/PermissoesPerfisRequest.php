<?php

namespace App\Http\Requests;

use App\Enums\Permissao;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Permissões de operador e consulta numa empresa. A autorização fica na rota. */
class PermissoesPerfisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'operador' => ['present', 'array'],
            'operador.*' => ['string', 'distinct', Rule::enum(Permissao::class)],
            'consulta' => ['present', 'array'],
            'consulta.*' => ['string', 'distinct', Rule::enum(Permissao::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'operador.*.enum' => 'Permissão desconhecida para o operador.',
            'consulta.*.enum' => 'Permissão desconhecida para o perfil consulta.',
        ];
    }

    /** @return list<Permissao> */
    public function permissoesDo(string $perfil): array
    {
        return array_map(Permissao::from(...), $this->validated($perfil));
    }
}
