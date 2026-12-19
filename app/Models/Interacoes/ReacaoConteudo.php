<?php

declare(strict_types=1);

namespace App\Models\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa uma reação atribuída a uma MetalThursday ou a uma secção.
 *
 * Cada reação pertence exclusivamente a um conteúdo. A integridade e a
 * unicidade por utilizador e conteúdo são garantidas pela base de dados.
 *
 * @property int $id
 * @property int $utilizador_id
 * @property int|null $metal_thursday_id
 * @property int|null $seccao_metal_thursday_id
 * @property TipoReacao $tipo_reacao
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Utilizador $utilizador
 * @property-read MetalThursday|null $metalThursday
 * @property-read SeccaoMetalThursday|null $seccaoMetalThursday
 *
 * @since 2.0.0
 */
class ReacaoConteudo extends Model
{
    /** @var string */
    protected $table = 'reacoes_conteudos';

    /**
     * Os identificadores dos conteúdos são definidos pelas relações.
     *
     * @var list<string>
     */
    protected $fillable = [
        'utilizador_id',
        'tipo_reacao',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'utilizador_id' => 'integer',
            'metal_thursday_id' => 'integer',
            'seccao_metal_thursday_id' => 'integer',
            'tipo_reacao' => TipoReacao::class,
        ];
    }

    /**
     * Obtém o utilizador responsável pela reação.
     *
     * @return BelongsTo<Utilizador, $this>
     */
    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(
            Utilizador::class,
            'utilizador_id',
        );
    }

    /**
     * Obtém a MetalThursday, incluindo conteúdos eliminados logicamente.
     *
     * @return BelongsTo<MetalThursday, $this>
     */
    public function metalThursday(): BelongsTo
    {
        return $this->belongsTo(
            MetalThursday::class,
            'metal_thursday_id',
        )->withTrashed();
    }

    /**
     * Obtém a secção, incluindo conteúdos eliminados logicamente.
     *
     * @return BelongsTo<SeccaoMetalThursday, $this>
     */
    public function seccaoMetalThursday(): BelongsTo
    {
        return $this->belongsTo(
            SeccaoMetalThursday::class,
            'seccao_metal_thursday_id',
        )->withTrashed();
    }
}
