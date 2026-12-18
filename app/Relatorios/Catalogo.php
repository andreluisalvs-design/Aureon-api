<?php

namespace App\Relatorios;

use App\Models\Empresa;
use App\Models\User;
use App\Relatorios\Tipos\Cheques;
use App\Relatorios\Tipos\ContasPagar;
use App\Relatorios\Tipos\Despesas;
use App\Relatorios\Tipos\DespesasCategoria;
use App\Relatorios\Tipos\FechamentoMensal;
use App\Relatorios\Tipos\Fornecedores;
use App\Relatorios\Tipos\Lancamentos;
use App\Relatorios\Tipos\PagamentosLeite;
use App\Relatorios\Tipos\ProducaoFornecedores;
use App\Relatorios\Tipos\Vendas;
use App\Relatorios\Tipos\VendasProdutos;
use Illuminate\Support\Facades\Gate;

/** Relatórios disponíveis, na ordem em que aparecem no menu. */
class Catalogo
{
    /** @var list<class-string<Relatorio>> */
    private const RELATORIOS = [
        ProducaoFornecedores::class,
        Lancamentos::class,
        PagamentosLeite::class,
        Despesas::class,
        DespesasCategoria::class,
        ContasPagar::class,
        Cheques::class,
        Vendas::class,
        VendasProdutos::class,
        FechamentoMensal::class,
        Fornecedores::class,
    ];

    /** @return list<Relatorio> */
    public function todos(): array
    {
        return array_map(fn (string $classe) => app($classe), self::RELATORIOS);
    }

    public function encontrar(string $chave): ?Relatorio
    {
        return collect($this->todos())->first(fn (Relatorio $r) => $r->chave() === $chave);
    }

    /** O usuário pode gerar o relatório nesta empresa? */
    public function permitido(User $usuario, Empresa $empresa, Relatorio $relatorio): bool
    {
        $permissao = $relatorio->permissao();

        return $permissao === null || Gate::forUser($usuario)->allows('executar', [$empresa, $permissao]);
    }

    /** @return list<Relatorio> */
    public function disponiveis(User $usuario, Empresa $empresa): array
    {
        return array_values(array_filter($this->todos(), fn (Relatorio $r) => $this->permitido($usuario, $empresa, $r)));
    }
}
