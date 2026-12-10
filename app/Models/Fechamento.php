<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fechamento extends Model
{
    use HasUuids;

    protected $table = 'fechamentos';

    protected $fillable = [
        'competencia', 'periodo_inicio', 'periodo_fim', 'status', 'observacoes',
        'criado_por', 'fechado_em', 'fechado_por',
    ];

    /** Quem fechou sai só pela relação responsavel, que a API filtra (o master fica oculto). */
    protected $hidden = ['criado_por', 'fechado_por'];

    protected function casts(): array
    {
        return [
            'competencia' => 'date:Y-m-d',
            'periodo_inicio' => 'date:Y-m-d',
            'periodo_fim' => 'date:Y-m-d',
            'fechado_em' => 'datetime',
        ];
    }

    /** Fechamentos efetivados cujo ciclo cruza o período informado. */
    public function scopeFechadoNoPeriodo(Builder $query, string $inicio, string $fim): void
    {
        $query->where('status', 'fechado')
            ->whereDate('periodo_inicio', '<=', $fim)
            ->whereDate('periodo_fim', '>=', $inicio);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function fornecedores(): HasMany
    {
        return $this->hasMany(FechamentoFornecedor::class);
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fechado_por');
    }
}
