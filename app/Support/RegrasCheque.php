<?php

namespace App\Support;

use App\Models\Empresa;
use App\Rules\CpfOuCnpj;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Validação dos dados de um cheque, usada no cadastro de cheques e nos
 * formulários que recebem ou pagam em cheque (venda, despesa, leite).
 * $prefixo é o caminho dos campos no corpo: '' (raiz) ou 'cheque.'.
 */
final class RegrasCheque
{
    private const TEXTOS = ['numero', 'agencia', 'conta', 'titular_nome', 'observacoes', 'banco_id', 'pessoa_id', 'venda_id', 'data_emissao'];

    /** Tira espaços, troca texto vazio por nulo e deixa só os dígitos do CPF/CNPJ. */
    public static function normalizar(Request $request, string $prefixo = ''): void
    {
        $dados = $prefixo === '' ? $request->all() : $request->input(rtrim($prefixo, '.'));
        if (! is_array($dados)) {
            return;
        }

        foreach (self::TEXTOS as $campo) {
            if (isset($dados[$campo]) && is_string($dados[$campo])) {
                $dados[$campo] = trim($dados[$campo]) === '' ? null : trim($dados[$campo]);
            }
        }
        if (isset($dados['titular_documento']) && is_string($dados['titular_documento'])) {
            $digitos = preg_replace('/\D/', '', $dados['titular_documento']);
            $dados['titular_documento'] = $digitos === '' ? null : $digitos;
        }

        $request->merge($prefixo === '' ? $dados : [rtrim($prefixo, '.') => $dados]);
    }

    /**
     * @param  'recebido'|'emitido'  $tipo
     * @return array<string, mixed>
     */
    public static function regras(Empresa $empresa, string $tipo, string $prefixo = '', bool $obrigatorio = true, ?Request $request = null): array
    {
        $exigido = $obrigatorio ? 'required' : 'nullable';
        $recebido = $tipo === 'recebido';

        return [
            "{$prefixo}numero" => [$exigido, 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/'],
            "{$prefixo}banco_id" => ['nullable', 'uuid', Rule::exists('bancos', 'id')],
            "{$prefixo}agencia" => ['nullable', 'string', 'max:10'],
            "{$prefixo}conta" => ['nullable', 'string', 'max:20'],
            "{$prefixo}valor" => [$recebido && $obrigatorio ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'],
            "{$prefixo}data_emissao" => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            "{$prefixo}data_bom_para" => [$exigido, 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31', function (string $atributo, mixed $valor, \Closure $falhar) use ($request, $prefixo) {
                $emissao = $request?->input("{$prefixo}data_emissao");
                if (is_string($emissao) && is_string($valor) && $valor < $emissao) {
                    $falhar('A data "bom para" não pode ser antes da emissão.');
                }
            }],
            "{$prefixo}titular_nome" => [$recebido && $obrigatorio ? 'required' : 'nullable', 'string', 'max:160'],
            "{$prefixo}titular_documento" => [$recebido && $obrigatorio ? 'required' : 'nullable', 'string', new CpfOuCnpj],
            "{$prefixo}pessoa_id" => ['nullable', 'uuid', Rule::exists('fornecedores', 'id')->where('empresa_id', $empresa->id)],
            "{$prefixo}observacoes" => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(string $prefixo = ''): array
    {
        return [
            "{$prefixo}numero.required" => 'Informe o número do cheque.',
            "{$prefixo}numero.regex" => 'O número do cheque aceita só letras, números, ponto e hífen.',
            "{$prefixo}valor.required" => 'Informe o valor do cheque.',
            "{$prefixo}valor.gt" => 'O valor do cheque precisa ser maior que zero.',
            "{$prefixo}data_bom_para.required" => 'Informe para quando é o cheque (bom para).',
            "{$prefixo}data_bom_para.after_or_equal" => 'Confira o ano da data "bom para".',
            "{$prefixo}data_bom_para.before_or_equal" => 'Confira o ano da data "bom para".',
            "{$prefixo}data_emissao.after_or_equal" => 'Confira o ano da data de emissão.',
            "{$prefixo}titular_nome.required" => 'Informe o nome do dono do cheque.',
            "{$prefixo}titular_documento.required" => 'Informe o CPF ou CNPJ do dono do cheque.',
            "{$prefixo}banco_id.exists" => 'Escolha um banco da lista.',
            "{$prefixo}pessoa_id.exists" => 'Escolha uma pessoa cadastrada nesta empresa.',
        ];
    }

    /** Só os campos do cheque, já validados, sem o prefixo. */
    public static function extrair(array $validados, string $prefixo = ''): array
    {
        $dados = $prefixo === '' ? $validados : ($validados[rtrim($prefixo, '.')] ?? []);

        return array_intersect_key($dados, array_flip([
            'numero', 'banco_id', 'agencia', 'conta', 'valor', 'data_emissao', 'data_bom_para',
            'titular_nome', 'titular_documento', 'pessoa_id', 'observacoes',
        ]));
    }
}
