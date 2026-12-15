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
    public function __construct(private readonly ChequeService $cheques) {}

    /** Cheques pendentes deixam a venda em aberto: valor que falta cobrir com novos cheques. */
    private function valorSemCheque(Venda $venda): float
    {
        $cobertos = $venda->cheques()->whereNull('devolvido_em')->sum('valor');

        return max(0, round((float) $venda->valor_total - (float) $cobertos, 2));
    }

    /**
     * @param  array<string, mixed>|null  $cheque  dados do cheque quando a venda já paga foi em cheque
     */
    public function salvar(Empresa $empresa, User $usuario, array $dados, ?Venda $venda = null, ?array $cheque = null): Venda
    {
        return DB::transaction(function () use ($empresa, $usuario, $dados, $venda, $cheque) {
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

            // Venda com cheques: quem decide se está paga é a compensação dos cheques.
            $temCheques = $venda->exists && $venda->cheques()->exists();
            $novoCheque = ! $temCheques && $dados['status'] === 'recebido'
                && ChequeService::formaEhCheque($empresa, $dados['forma_pagamento_id'] ?? null);
            if ($temCheques) {
                $dados['status'] = $venda->status;
                $dados['data_recebimento'] = $venda->data_recebimento?->toDateString();
            } elseif ($novoCheque) {
                if (! $cheque) {
                    throw new RegraNegocioException('Pagamento em cheque: informe os dados do cheque.');
                }
                $dados['status'] = 'a_receber';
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

            if ($novoCheque) {
                $this->cheques->registrarRecebido($empresa, $usuario, [
                    ...$cheque,
                    'valor' => $cheque['valor'] ?? $venda->valor_total,
                    'venda_id' => $venda->id,
                ]);
            } elseif ($temCheques) {
                $this->cheques->sincronizarVenda($venda);
            }

            return $this->completa($venda);
        });
    }

    /**
     * @param  array<string, mixed>|null  $cheque  obrigatório quando a forma é cheque: a venda
     *                                             continua a receber até a compensação
     */
    public function receber(Empresa $empresa, Venda $venda, array $dados, ?User $usuario = null, ?array $cheque = null): Venda
    {
        return DB::transaction(function () use ($empresa, $venda, $dados, $usuario, $cheque) {
            $empresa->travar();
            $venda = $empresa->vendas()->lockForUpdate()->findOrFail($venda->id);
            if ($venda->status !== 'a_receber') {
                throw new RegraNegocioException($venda->status === 'recebido' ? 'Esta venda já foi paga.' : 'Venda cancelada não pode ser recebida.');
            }
            if ($dados['data_recebimento'] < $venda->data_venda->toDateString()) {
                throw new RegraNegocioException('O pagamento não pode ser antes da data da venda.');
            }

            if (ChequeService::formaEhCheque($empresa, $dados['forma_pagamento_id'] ?? null)) {
                if (! $cheque || ! $usuario) {
                    throw new RegraNegocioException('Pagamento em cheque: informe os dados do cheque.');
                }
                $venda->forceFill(['forma_pagamento_id' => $dados['forma_pagamento_id']])->save();
                $this->cheques->registrarRecebido($empresa, $usuario, [
                    ...$cheque,
                    'valor' => $cheque['valor'] ?? ($this->valorSemCheque($venda) ?: $venda->valor_total),
                    'venda_id' => $venda->id,
                ]);

                return $this->completa($venda);
            }

            if ($venda->cheques()->whereNull('devolvido_em')->whereNull('compensado_em')->exists()) {
                throw new RegraNegocioException('Esta venda tem cheque aguardando compensação. Marque o cheque em Cheques ou registre a devolução antes.');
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
        return $venda->refresh()->load(['itens.produto:id,codigo,nome,unidade', 'cliente:id,codigo,nome', 'formaPagamento:id,nome', 'cheques:'.self::CAMPOS_CHEQUE]);
    }

    /** Campos dos cheques que acompanham a venda (sem o documento do titular). */
    public const CAMPOS_CHEQUE = 'id,venda_id,tipo,numero,valor,data_bom_para,compensado_em,devolvido_em';
}
