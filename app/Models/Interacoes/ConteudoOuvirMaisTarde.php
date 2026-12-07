<?php

declare(strict_types=1);

namespace App\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa um conteúdo guardado numa lista pessoal de audição.
 *
 * Cada registo pertence exclusivamente a um utilizador e referencia
 * uma MetalThursday, um lançamento ou uma música do catálogo.
 *
 * @property int $id
 * @property int $utilizador_id
 * @property int|null $metal_thursday_id
 * @property int|null $lancamento_id
 * @property int|null $musica_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Utilizador|null $utilizador
 * @property-read MetalThursday|null $metalThursday
 * @property-read Lancamento|null $lancamento
 * @property-read Musica|null $musica
 *
 * @since 2.0.0
 */
class ConteudoOuvirMaisTarde extends Model
{
    /** @var string */
    protected $table = 'conteudos_ouvir_mais_tarde';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'utilizador_id' => 'integer',
            'metal_thursday_id' => 'integer',
            'lancamento_id' => 'integer',
            'musica_id' => 'integer',
        ];
    }

    /**
     * Obtém o proprietário da lista pessoal.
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
     * Obtém a MetalThursday guardada.
     *
     * @return BelongsTo<MetalThursday, $this>
     */
    public function metalThursday(): BelongsTo
    {
        return $this->belongsTo(
            MetalThursday::class,
            'metal_thursday_id',
        );
    }

    /**
     * Obtém o lançamento guardado.
     *
     * @return BelongsTo<Lancamento, $this>
     */
    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(
            Lancamento::class,
            'lancamento_id',
        );
    }

    /**
     * Obtém a música guardada.
     *
     * @return BelongsTo<Musica, $this>
     */
    public function musica(): BelongsTo
    {
        return $this->belongsTo(
            Musica::class,
            'musica_id',
        );
    }
}
