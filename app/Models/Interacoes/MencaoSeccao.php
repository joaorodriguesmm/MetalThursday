<?php

declare(strict_types=1);

namespace App\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Regista as ocorrências atuais e o histórico de uma menção.
 *
 * @property int $id
 * @property int $seccao_metal_thursday_id
 * @property int $utilizador_id
 * @property int|null $causador_id
 * @property list<array{inicio: int, comprimento: int, texto: string}> $ocorrencias
 * @property CarbonInterface|null $removida_em
 * @property CarbonInterface|null $notificada_em
 * @property-read Utilizador $utilizador
 * @property-read Utilizador|null $causador
 * @property-read SeccaoMetalThursday|null $seccao
 *
 * @since 2.0.0
 */
final class MencaoSeccao extends Model
{
    protected $table = 'mencoes_seccoes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'seccao_metal_thursday_id' => 'integer',
            'utilizador_id' => 'integer',
            'causador_id' => 'integer',
            'ocorrencias' => 'array',
            'removida_em' => 'datetime',
            'notificada_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function causador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'causador_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'utilizador_id');
    }

    /** @return BelongsTo<SeccaoMetalThursday, $this> */
    public function seccao(): BelongsTo
    {
        return $this->belongsTo(SeccaoMetalThursday::class, 'seccao_metal_thursday_id');
    }
}
