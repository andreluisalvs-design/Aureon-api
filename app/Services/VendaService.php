<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Empresa;
use App\Models\User;
use App\Models\Venda;
use Illuminate\Support\Facades\DB;

/**
 * Grava a venda com seus itens. O número é sequencial por empresa e o total é
 * a soma dos itens (o valor de cada item é calculado pelo banco).
 */
class VendaService
{
    public function salvar(Empresa $empresa, User $usuario, array $dados, ?Venda $venda = null): Venda
    {
        return DB::transaction(function () use ($empresa, $usuario, $dados, $venda) {
            $empresa->travar(exclusivo: true);

            if ($venda) {
                $venda = $empresa->vendas()->lockForUpdate()->findOrFail($venda->id);
                if ($venda->status === 'cancelado') {
                    throw new RegraNegocioException('Venda cancelada não pode ser alterada.');
                }
            } else {
                $venda = new Venda;
                $venda->empresa_id = $empresa->id;
                $venda->numero = (int) $empresa->vendas()->max('numero') + 1;
                $venda->registrado_por = $usuario->id;
            }

            $itens = $dados['itens'];
            unset($dados['itens']);

            if (($dados['status'] ?? null) !== 'recebido') {
                $dados['data_recebimento'] = null;
            }

            // Produtos inativos só podem continuar em itens que já estavam na venda.
            $jaUsados = $venda->exists ? $venda->itens()->pluck('produto_id')->all() : [];
            $inativos = $empresa->produtos()->whereIn('id', array_column($itens, 'produto_id'))
                ->where('ativo', false)->whereNotIn('id', $jaUsados)->pluck('nome');
            if ($inativos->isNotEmpty()) {
                throw new RegraNegocioException('Produto inativo: '.$inativos->implode(', ').'. Reative-o no cadastro de produtos.');
            }

            $venda->fill($dados)->save();

            $venda->itens()->delete();
            foreach (array_values($itens) as $ordem => $item) {
                $novo = $venda->itens()->make([...$item, 'ordem' => $ordem]);
                $novo->empresa_id = $empresa->id;
                $novo->save();
            }

            $venda->valor_total = $venda->itens()->sum('valor');
            $venda->save();

            return $this->completa($venda);
        });
    }

    public function receber(Empresa $empresa, Venda $venda, array $dados): Venda
    {
        return DB::transaction(function () use ($empresa, $venda, $dados) {
            $empresa->travar();
            $venda = $empresa->vendas()->lockForUpdate()->findOrFail($venda->id);
            if ($venda->status !== 'a_receber') {
                throw new RegraNegocioException($venda->status === 'recebido' ? 'Esta venda já foi paga.' : 'Venda cancelada não pode ser recebida.');
            }
            if ($dados['data_recebimento'] < $venda->data_venda->toDateString()) {
                throw new RegraNegocioException('O pagamento não pode ser antes da data da venda.');
            }
            $venda->forceFill([
                'status' => 'recebido',
                'data_recebimento' => $dados['data_recebimento'],
                'forma_pagamento_id' => $dados['forma_pagamento_id'] ?? $venda->forma_pagamento_id,
            ])->save();

            return $this->completa($venda);
        });
    }

    public function cancelar(Empresa $empresa, Venda $venda): Venda
    {
        return DB::transaction(function () use ($empresa, $venda) {
            $empresa->travar();
            $venda = $empresa->vendas()->lockForUpdate()->findOrFail($venda->id);
            if ($venda->status === 'cancelado') {
                throw new RegraNegocioException('Esta venda já está cancelada.');
            }
            $venda->forceFill(['status' => 'cancelado', 'data_recebimento' => null])->save();

            return $this->completa($venda);
        });
    }

    public function completa(Venda $venda): Venda
    {
        return $venda->refresh()->load(['itens.produto:id,codigo,nome,unidade', 'cliente:id,codigo,nome', 'formaPagamento:id,nome']);
    }
}
