<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FechamentoDespesa extends Model
{
    use HasUuids;

    protected $table = 'fechamentos_despesas';

    protected $fillable = [
        'empresa_id', 'despesa_id', 'descricao', 'categoria_nome',
        'data_competencia', 'valor',
    ];

    protected function casts(): array
    {
        return [
            'data_competencia' => 'date:Y-m-d',
            'valor' => 'decimal:2',
        ];
    }
}
