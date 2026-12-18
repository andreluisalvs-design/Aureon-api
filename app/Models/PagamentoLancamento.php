<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pagamento ao produtor de um lançamento: o recibo do demonstrativo. */
class PagamentoLancamento extends Model
{
    use HasUuids;

    protected $table = 'pagamentos_lancamentos';

    protected $fillable = [
        'data_pagamento', 'forma_pagamento_id', 'numero_documento', 'banco_id',
        'cidade', 'valor', 'valor_abatimentos', 'assinatura', 'assinado_por', 'observacoes',
    ];

    /** A imagem da assinatura é pesada: só vai na consulta de um pagamento e no recibo. */
    protected $hidden = ['assinatura'];

    protected $appends = ['assinado'];

    protected function casts(): array
    {
        return [
            'data_pagamento' => 'date:Y-m-d',
            'valor' => 'decimal:2',
            'valor_abatimentos' => 'decimal:2',
            'assinatura' => 'array',
        ];
    }

    public function getAssinadoAttribute(): bool
    {
        return ! empty($this->assinatura['tracos'] ?? []);
    }

    /**
     * Assinatura como imagem SVG em data URL, para o recibo em PDF.
     * Os traços são só números (validados no controller), então o SVG é montado aqui.
     */
    public function assinaturaSvg(): ?string
    {
        if (! $this->assinado) {
            return null;
        }

        $largura = (float) $this->assinatura['largura'];
        $altura = (float) $this->assinatura['altura'];
        $caminho = collect($this->assinatura['tracos'])
            ->map(fn (array $traco) => collect($traco)
                ->map(fn (array $p, int $i) => ($i === 0 ? 'M' : 'L').round((float) $p[0], 1).' '.round((float) $p[1], 1))
                ->implode(' '))
            ->implode(' ');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$largura.' '.$altura.'" width="'.$largura.'" height="'.$altura.'">'
            .'<path d="'.$caminho.'" fill="none" stroke="#1f2d25" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(Lancamento::class);
    }

    public function formaPagamento(): BelongsTo
    {
        return $this->belongsTo(FormaPagamento::class);
    }

    public function banco(): BelongsTo
    {
        return $this->belongsTo(Banco::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
