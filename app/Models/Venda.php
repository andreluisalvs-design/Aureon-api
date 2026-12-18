<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Venda de produtos a um cliente. O total é a soma dos itens. */
class Venda extends Model
{
    use HasUuids;

    public const STATUS = ['a_receber', 'recebido', 'cancelado'];

    protected $table = 'vendas';

    protected $fillable = [
        'data_venda', 'data_vencimento', 'cliente_id', 'cliente_nome', 'forma_pagamento_id',
        'status', 'data_recebimento', 'observacoes',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'data_venda' => 'date:Y-m-d',
            'data_vencimento' => 'date:Y-m-d',
            'data_recebimento' => 'date:Y-m-d',
            'valor_total' => 'decimal:2',
        ];
    }

    public function itens(): HasMany
    {
        return $this->hasMany(VendaItem::class)->orderBy('ordem');
    }

    /** Cheques recebidos por esta venda: ela só fica paga quando forem compensados. */
    public function cheques(): HasMany
    {
        return $this->hasMany(Cheque::class)->orderBy('data_bom_para');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class, 'cliente_id');
    }

    public function formaPagamento(): BelongsTo
    {
        return $this->belongsTo(FormaPagamento::class);
    }
}
