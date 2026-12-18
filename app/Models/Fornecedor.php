<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Fornecedor extends Model
{
    use HasFactory, HasUuids;

    /**
     * Chave do tipo do sistema: só o produtor recebe lançamentos de leite.
     * Os tipos de pessoa são um cadastro de cada empresa (TipoPessoa).
     */
    public const PRODUTOR = 'produtor';

    /** Categoria da pessoa: física (CPF) ou jurídica (CNPJ). */
    public const NATUREZAS = ['fisica', 'juridica'];

    public const FISICA = 'fisica';

    public const JURIDICA = 'juridica';

    /** Campos que só existem em cada categoria (os da outra são limpos ao salvar). */
    public const CAMPOS_FISICA = ['rg', 'data_nascimento'];

    public const CAMPOS_JURIDICA = ['razao_social', 'inscricao_estadual'];

    /** Seções opcionais do cadastro ("cadastrar mais dados"). */
    public const CAMPOS_ENDERECO = ['cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf'];

    public const CAMPOS_CONTATOS = ['email', 'celular', 'contato'];

    public const UFS = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA',
        'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    protected $table = 'fornecedores';

    protected $fillable = [
        'tipo', 'natureza', 'documento', 'codigo', 'nome', 'linha', 'telefone', 'preco_litro',
        'dados_bancarios', 'ativo', 'observacoes',
        'rg', 'data_nascimento', 'razao_social', 'inscricao_estadual',
        'cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf',
        'email', 'celular', 'contato',
    ];

    protected $hidden = ['dados_bancarios'];

    /** Mesmo padrão do banco, para a resposta de criação já trazer o tipo. */
    protected $attributes = ['tipo' => self::PRODUTOR, 'natureza' => self::FISICA];

    protected function casts(): array
    {
        return [
            'preco_litro' => 'decimal:4',
            'ativo' => 'boolean',
            'data_nascimento' => 'date:Y-m-d',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    /** Acrescenta "tipo_nome": o nome do tipo no cadastro de tipos da empresa. */
    public function scopeComNomeDoTipo(Builder $query): void
    {
        $query->select('fornecedores.*')->selectSub(
            fn ($q) => $q->from('tipos_pessoa as t')->select('t.nome')
                ->whereColumn('t.empresa_id', 'fornecedores.empresa_id')
                ->whereColumn('t.chave', 'fornecedores.tipo'),
            'tipo_nome',
        );
    }

    /** Histórico do preço do litro, do mais recente para o mais antigo. */
    public function precosLitro(): HasMany
    {
        return $this->hasMany(PrecoLitro::class)->orderByDesc('vigente_desde');
    }

    /**
     * Preço do litro que vale na data: o último com início até ela.
     * Antes do primeiro registro vale o mais antigo; sem histórico, o do cadastro.
     */
    public function precoVigenteEm(Carbon|string|null $data = null): string
    {
        $dia = Carbon::parse($data ?? Carbon::now('America/Sao_Paulo'))->toDateString();
        $precos = $this->relationLoaded('precosLitro') ? $this->precosLitro : $this->precosLitro()->get();

        $vigente = $precos->first(fn (PrecoLitro $p) => $p->vigente_desde->toDateString() <= $dia) ?? $precos->last();

        return (string) ($vigente->preco_litro ?? $this->preco_litro);
    }

    /** Despesas a abater no pagamento deste produtor. */
    public function despesasAbatidas(): HasMany
    {
        return $this->hasMany(Despesa::class, 'fornecedor_id');
    }
}
