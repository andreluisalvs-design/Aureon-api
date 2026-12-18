<?php

namespace App\Http\Requests;

use App\Models\Fornecedor;
use App\Rules\Cnpj;
use App\Rules\Cpf;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FornecedorRequest extends RequisicaoEmpresa
{
    public function authorize(): bool
    {
        return ! $this->has('dados_bancarios') || Gate::allows('administrar', $this->empresa());
    }

    protected function prepareForValidation(): void
    {
        $this->textosOpcionais([
            'linha', 'telefone', 'observacoes', 'documento', 'rg', 'razao_social', 'inscricao_estadual',
            'cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf',
            'email', 'celular', 'contato', 'data_nascimento',
        ]);

        if (is_string($this->input('dados_bancarios'))) {
            $this->textosOpcionais(['dados_bancarios']);
        }

        // Preço do litro só importa para produtor; nos demais tipos vale zero.
        $tipo = $this->input('tipo', Fornecedor::PRODUTOR);
        if ($tipo !== Fornecedor::PRODUTOR && blank($this->input('preco_litro'))) {
            $this->merge(['preco_litro' => 0]);
        }

        // Documento e CEP chegam com ou sem máscara: guarda só letras e números.
        foreach (['documento', 'cep'] as $campo) {
            if (is_string($valor = $this->input($campo))) {
                $this->merge([$campo => strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $valor))]);
            }
        }

        if (is_string($uf = $this->input('uf'))) {
            $this->merge(['uf' => strtoupper($uf)]);
        }
        if (is_string($email = $this->input('email'))) {
            $this->merge(['email' => strtolower($email)]);
        }
    }

    public function rules(): array
    {
        $juridica = $this->input('natureza') === Fornecedor::JURIDICA;

        return [
            // Opcional para manter compatível quem ainda não envia o tipo (vale "produtor").
            'tipo' => ['sometimes', 'required', 'string', $this->tipoDaEmpresa(...)],
            'natureza' => ['sometimes', 'required', Rule::in(Fornecedor::NATUREZAS)],
            'documento' => [
                'nullable', 'string',
                $juridica ? new Cnpj(alfanumerico: true) : new Cpf,
                Rule::unique('fornecedores')
                    ->where('empresa_id', $this->empresa()->id)
                    ->ignore($this->route('fornecedor')),
            ],
            'codigo' => [
                'required', 'string', 'max:20',
                Rule::unique('fornecedores')
                    ->where('empresa_id', $this->empresa()->id)
                    ->ignore($this->route('fornecedor')),
            ],
            'nome' => ['required', 'string', 'max:255'],
            'linha' => ['nullable', 'string', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:30'],
            'preco_litro' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,4'],
            // Data a partir da qual o preço informado vale (padrão: hoje).
            'preco_vigente_desde' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'dados_bancarios' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['required', 'boolean'],
            'observacoes' => ['nullable', 'string', 'max:2000'],

            'rg' => ['nullable', 'string', 'max:20'],
            'data_nascimento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'razao_social' => ['nullable', 'string', 'max:255'],
            'inscricao_estadual' => ['nullable', 'string', 'max:20'],

            'cep' => ['nullable', 'string', 'regex:/^[0-9]{8}$/D'],
            'logradouro' => ['nullable', 'string', 'max:255'],
            'numero' => ['nullable', 'string', 'max:20'],
            'complemento' => ['nullable', 'string', 'max:120'],
            'bairro' => ['nullable', 'string', 'max:120'],
            'cidade' => ['nullable', 'string', 'max:120'],
            'uf' => ['nullable', Rule::in(Fornecedor::UFS)],

            'email' => ['nullable', 'string', 'email', 'max:255'],
            'celular' => ['nullable', 'string', 'max:30'],
            'contato' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * O tipo precisa ser da empresa e estar ativo. Quem já tem um tipo que foi
     * inativado pode continuar com ele ao editar outros dados.
     */
    private function tipoDaEmpresa(string $atributo, mixed $valor, Closure $falhar): void
    {
        $tipo = $this->empresa()->tiposPessoa()->where('chave', $valor)->first();
        $atual = $this->route('fornecedor')
            ? $this->empresa()->fornecedores()->whereKey($this->route('fornecedor'))->value('tipo')
            : null;

        if (! $tipo || (! $tipo->ativo && $valor !== $atual)) {
            $falhar('Selecione um tipo de cadastro válido.');
        }
    }

    /** Dados do cadastro, sem a data de vigência do preço e sem os campos da outra categoria. */
    public function cadastro(): array
    {
        $dados = collect($this->validated())->except('preco_vigente_desde');

        if ($dados->has('natureza')) {
            $outros = $dados->get('natureza') === Fornecedor::JURIDICA ? Fornecedor::CAMPOS_FISICA : Fornecedor::CAMPOS_JURIDICA;
            $dados = $dados->merge(array_fill_keys($outros, null));
        }

        return $dados->all();
    }

    public function messages(): array
    {
        return [
            'codigo.unique' => 'Já existe um fornecedor com este código.',
            'documento.unique' => 'Já existe uma pessoa com este CPF/CNPJ nesta empresa.',
            'natureza.in' => 'Escolha Pessoa Física ou Pessoa Jurídica.',
            'cep.regex' => 'Informe um CEP com 8 dígitos.',
            'uf.in' => 'Selecione uma UF válida.',
            'email.email' => 'Informe um e-mail válido.',
            'data_nascimento.before_or_equal' => 'A data de nascimento não pode ser futura.',
        ];
    }

    public function attributes(): array
    {
        return [
            'documento' => $this->input('natureza') === Fornecedor::JURIDICA ? 'CNPJ' : 'CPF',
            'preco_vigente_desde' => 'data de início do preço',
            'data_nascimento' => 'data de nascimento',
            'razao_social' => 'razão social',
            'inscricao_estadual' => 'inscrição estadual',
        ];
    }
}
