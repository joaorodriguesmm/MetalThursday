<?php

declare(strict_types=1);

namespace App\Models\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Audicao;
use App\Models\Interacoes\Avaliacao;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\ReacaoConteudo;
use App\Traits\Auditoria\RegistaAutoria;
use App\Traits\Interacoes\TemAudicoes;
use App\Traits\Interacoes\TemAvaliacoes;
use App\Traits\Interacoes\TemComentarios;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\MetalThursday\MetalThursdayFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Representa uma MetalThursday.
 *
 * Cada MetalThursday pertence a uma edição, pode possuir um autor e um
 * próximo utilizador nomeado, contém várias secções e suporta comentários,
 * avaliações e registos de audição através de relações polimórficas.
 *
 * A data é única em toda a aplicação, incluindo entre registos eliminados
 * logicamente, conforme garantido pela base de dados.
 *
 * @property int $id
 * @property int $versao_edicao
 * @property string|null $nome
 * @property CarbonImmutable $data
 * @property CarbonImmutable|null $publicacao_notificada_em
 * @property int $edicao_id
 * @property int|null $autor_id
 * @property int|null $proximo_nomeado_id
 * @property int|null $criado_por_id
 * @property int|null $atualizado_por_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property-read Edicao $edicao
 * @property-read Utilizador|null $autor
 * @property-read Utilizador|null $proximoNomeado
 * @property-read Collection<int, SeccaoMetalThursday> $seccoes
 * @property-read Collection<int, Comentario> $comentarios
 * @property-read Collection<int, ReacaoConteudo> $reacoes
 * @property-read Collection<int, Avaliacao> $avaliacoes
 * @property-read Collection<int, Audicao> $audicoes
 * @property-read Avaliacao|null $avaliacaoUtilizadorAutenticado
 * @property-read Audicao|null $audicaoUtilizadorAutenticado
 * @property-read int|null $numero_semana_na_edicao
 * @property-read float $pontuacao_utilizador_autenticado
 * @property-read bool $ouvido_pelo_utilizador_autenticado
 *
 * @since 1.0.0
 */
class MetalThursday extends Model
{
    /** @use HasFactory<MetalThursdayFactory> */
    use HasFactory;

    use RegistaAutoria;
    use SoftDeletes;
    use TemAudicoes;
    use TemAvaliacoes;
    use TemComentarios;

    /**
     * Comprimento máximo permitido para o nome.
     *
     * @since 2.0.0
     */
    public const COMPRIMENTO_MAXIMO_NOME = 255;

    /**
     * Alias do número sequencial da MetalThursday dentro da edição.
     *
     * @since 2.0.0
     */
    public const COLUNA_NUMERO_SEMANA_NA_EDICAO =
        'numero_semana_na_edicao';

    /**
     * Coluna que regista quando a publicação foi notificada.
     *
     * Um valor nulo indica que a publicação ainda necessita de processamento.
     *
     * @since 2.0.0
     */
    public const COLUNA_PUBLICACAO_NOTIFICADA_EM =
        'publicacao_notificada_em';

    /**
     * Nome físico da tabela associada ao modelo.
     *
     * @var string
     *
     * @since 1.0.0
     */
    protected $table = 'metal_thursdays';

    /** @var array<string, mixed> */
    protected $attributes = [
        'versao_edicao' => 0,
    ];

    /**
     * Atributos permitidos em operações de atribuição em massa.
     *
     * Os identificadores relacionais são recebidos exclusivamente através de
     * dados validados e aplicados pelo serviço responsável pela persistência.
     *
     * Os identificadores de auditoria são preenchidos automaticamente pelo
     * trait {@see RegistaAutoria}.
     *
     * @var list<string>
     *
     * @since 1.0.0
     */
    protected $fillable = [
        'nome',
        'data',
        'edicao_id',
        'autor_id',
        'proximo_nomeado_id',
    ];

    /**
     * Define as conversões automáticas dos atributos.
     *
     * @return array<string, string> Conversões dos atributos.
     *
     * @since 1.0.0
     */
    protected function casts(): array
    {
        return [
            'data' => 'immutable_date',

            'versao_edicao' => 'integer',

            self::COLUNA_PUBLICACAO_NOTIFICADA_EM => 'immutable_datetime',

            self::COLUNA_NUMERO_SEMANA_NA_EDICAO => 'integer',

            'edicao_id' => 'integer',

            'autor_id' => 'integer',

            'proximo_nomeado_id' => 'integer',

            'criado_por_id' => 'integer',

            'atualizado_por_id' => 'integer',
        ];
    }

    /**
     * Reabre a notificação de uma publicação reagendada para o futuro.
     *
     * O marcador é atualizado após a alteração da data porque a instância
     * recebida pode estar desatualizada: o serviço de publicação escreve o
     * marcador diretamente na base de dados. A operação decorre dentro da
     * transação do saveOrFail/serviço de persistência.
     *
     * @since 2.0.0
     */
    protected static function booted(): void
    {
        static::updated(
            static function (self $metalThursday): void {
                if (
                    ! $metalThursday->wasChanged('data')
                    || ! $metalThursday->estaPreparada()
                ) {
                    return;
                }

                DB::table($metalThursday->getTable())
                    ->where('id', $metalThursday->getKey())
                    ->whereNotNull(self::COLUNA_PUBLICACAO_NOTIFICADA_EM)
                    ->update([
                        self::COLUNA_PUBLICACAO_NOTIFICADA_EM => null,
                    ]);

                $metalThursday->setAttribute(
                    self::COLUNA_PUBLICACAO_NOTIFICADA_EM,
                    null,
                );
            },
        );
    }

    /**
     * Cria a factory associada ao modelo.
     *
     * @return MetalThursdayFactory Factory das MetalThursdays.
     *
     * @since 2.0.0
     */
    protected static function newFactory(): MetalThursdayFactory
    {
        return MetalThursdayFactory::new();
    }

    /**
     * Normaliza e valida o nome opcional da MetalThursday.
     *
     * Um valor nulo ou vazio representa a ausência de um nome específico.
     * Espaços exteriores e consecutivos são normalizados. Caracteres de
     * controlo, incluindo tabulações e quebras de linha, não são aceites.
     *
     * @return Attribute<string|null, string|null> Atributo do nome.
     *
     * @throws InvalidArgumentException Quando o nome não é válido.
     *
     * @since 2.0.0
     */
    protected function nome(): Attribute
    {
        return Attribute::make(
            set: static function (
                mixed $valor,
            ): ?string {
                if ($valor === null) {
                    return null;
                }

                if (! is_string($valor)) {
                    throw new InvalidArgumentException(
                        'O nome da MetalThursday deve ser uma sequência de caracteres.',
                    );
                }

                if (
                    preg_match(
                        '//u',
                        $valor,
                    ) !== 1
                ) {
                    throw new InvalidArgumentException(
                        'O nome da MetalThursday contém texto inválido.',
                    );
                }

                if (
                    preg_match(
                        '/[\x00-\x1F\x7F]/',
                        $valor,
                    ) === 1
                ) {
                    throw new InvalidArgumentException(
                        'O nome da MetalThursday contém caracteres inválidos.',
                    );
                }

                $nomeNormalizado = preg_replace(
                    '/\s+/u',
                    ' ',
                    $valor,
                );

                if (! is_string($nomeNormalizado)) {
                    throw new InvalidArgumentException(
                        'Não foi possível normalizar o nome da MetalThursday.',
                    );
                }

                $nomeNormalizado = trim(
                    $nomeNormalizado,
                );

                if ($nomeNormalizado === '') {
                    return null;
                }

                if (
                    mb_strlen(
                        $nomeNormalizado,
                    ) > self::COMPRIMENTO_MAXIMO_NOME
                ) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'O nome da MetalThursday não pode ter mais de %d caracteres.',
                            self::COMPRIMENTO_MAXIMO_NOME,
                        ),
                    );
                }

                return $nomeNormalizado;
            },
        );
    }

    /**
     * Obtém a edição à qual pertence a MetalThursday.
     *
     * A edição continua acessível quando foi eliminada logicamente,
     * preservando o contexto histórico da MetalThursday.
     *
     * @return BelongsTo<Edicao, $this> Relação com a edição.
     *
     * @since 1.0.0
     */
    public function edicao(): BelongsTo
    {
        return $this
            ->belongsTo(
                Edicao::class,
                'edicao_id',
            )
            ->withTrashed();
    }

    /**
     * Obtém o autor da MetalThursday.
     *
     * A relação pode ser nula quando não foi definido um autor ou quando o
     * utilizador foi posteriormente eliminado.
     *
     * @return BelongsTo<Utilizador, $this> Relação com o autor.
     *
     * @since 1.0.0
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(
            Utilizador::class,
            'autor_id',
        );
    }

    /**
     * Obtém o próximo utilizador nomeado.
     *
     * A relação pode ser nula quando ainda não existe uma nomeação ou quando
     * o utilizador nomeado foi posteriormente eliminado.
     *
     * @return BelongsTo<Utilizador, $this> Relação com o próximo nomeado.
     *
     * @since 1.0.0
     */
    public function proximoNomeado(): BelongsTo
    {
        return $this->belongsTo(
            Utilizador::class,
            'proximo_nomeado_id',
        );
    }

    /**
     * Obtém as secções da MetalThursday pela ordem definida.
     *
     * O identificador é utilizado como segundo critério para garantir uma
     * ordenação determinística.
     *
     * As secções eliminadas logicamente não são incluídas.
     *
     * @return HasMany<SeccaoMetalThursday, $this> Relação com as secções.
     *
     * @since 1.0.0
     */
    public function seccoes(): HasMany
    {
        return $this
            ->hasMany(
                SeccaoMetalThursday::class,
                'metal_thursday_id',
            )
            ->orderBy(
                'ordem',
            )
            ->orderBy(
                'id',
            );
    }

    /**
     * Obtém as reações atribuídas diretamente à MetalThursday.
     *
     * @return HasMany<ReacaoConteudo, $this>
     *
     * @since 2.0.0
     */
    public function reacoes(): HasMany
    {
        return $this->hasMany(
            ReacaoConteudo::class,
            'metal_thursday_id',
        );
    }

    /**
     * Limita a consulta às MetalThursdays já publicadas.
     *
     * A publicação é derivada exclusivamente da data da MetalThursday. No
     * próprio dia, a MetalThursday considera-se publicada desde as 00:00 no
     * fuso horário configurado pela aplicação.
     *
     * @param  Builder<MetalThursday>  $construtor  Consulta das
     *                                              MetalThursdays.
     * @param  CarbonInterface|null  $referencia  Instante utilizado como
     *                                            referência opcional.
     * @return Builder<MetalThursday> Consulta limitada às publicadas.
     *
     * @since 2.0.0
     */
    public function scopePublicadas(
        Builder $construtor,
        ?CarbonInterface $referencia = null,
    ): Builder {
        return $construtor->where(
            $construtor
                ->getModel()
                ->qualifyColumn(
                    'data',
                ),
            '<=',
            self::obterDataReferenciaPublicacao(
                $referencia,
            ),
        );
    }

    /**
     * Limita a consulta às MetalThursdays preparadas mas ainda não publicadas.
     *
     * @param  Builder<MetalThursday>  $construtor  Consulta das
     *                                              MetalThursdays.
     * @param  CarbonInterface|null  $referencia  Instante utilizado como
     *                                            referência opcional.
     * @return Builder<MetalThursday> Consulta limitada às preparadas.
     *
     * @since 2.0.0
     */
    public function scopePreparadasPorPublicar(
        Builder $construtor,
        ?CarbonInterface $referencia = null,
    ): Builder {
        return $construtor->where(
            $construtor
                ->getModel()
                ->qualifyColumn(
                    'data',
                ),
            '>',
            self::obterDataReferenciaPublicacao(
                $referencia,
            ),
        );
    }

    /**
     * Restringe a consulta às MetalThursdays já publicadas cuja notificação de
     * publicação ainda não foi processada.
     *
     * Registos eliminados logicamente continuam excluídos pelo comportamento
     * normal do modelo.
     *
     * @param  Builder<MetalThursday>  $construtor  Consulta modificada.
     * @return Builder<MetalThursday> Consulta das publicações por notificar.
     *
     * @since 2.0.0
     */
    public function scopePublicadasPorNotificar(
        Builder $construtor,
    ): Builder {
        return $construtor
            ->publicadas()
            ->whereNull(
                $construtor
                    ->getModel()
                    ->qualifyColumn(
                        self::COLUNA_PUBLICACAO_NOTIFICADA_EM,
                    ),
            );
    }

    /**
     * Indica se esta MetalThursday já se encontra publicada.
     *
     * @param  CarbonInterface|null  $referencia  Instante utilizado como
     *                                            referência opcional.
     * @return bool Verdadeiro quando a data já chegou.
     *
     * @throws LogicException Quando o modelo não possui uma data válida.
     *
     * @since 2.0.0
     */
    public function estaPublicada(
        ?CarbonInterface $referencia = null,
    ): bool {
        $data =
            $this->data;

        if (! $data instanceof CarbonInterface) {
            throw new LogicException(
                'A MetalThursday não possui uma data válida.',
            );
        }

        return $data->format(
            'Y-m-d',
        ) <= self::obterDataReferenciaPublicacao(
            $referencia,
        );
    }

    /**
     * Indica se esta MetalThursday está preparada para publicação futura.
     *
     * @param  CarbonInterface|null  $referencia  Instante utilizado como
     *                                            referência opcional.
     * @return bool Verdadeiro quando a data ainda não chegou.
     *
     * @throws LogicException Quando o modelo não possui uma data válida.
     *
     * @since 2.0.0
     */
    public function estaPreparada(
        ?CarbonInterface $referencia = null,
    ): bool {
        return ! $this->estaPublicada(
            $referencia,
        );
    }

    /**
     * Obtém a data local utilizada na decisão de publicação.
     *
     * Um instante explícito é convertido para o fuso horário da aplicação antes
     * da comparação. Sem referência, é utilizado o instante atual nesse mesmo
     * fuso horário.
     *
     * @param  CarbonInterface|null  $referencia  Instante de referência.
     * @return string Data no formato AAAA-MM-DD.
     *
     * @since 2.0.0
     */
    private static function obterDataReferenciaPublicacao(
        ?CarbonInterface $referencia = null,
    ): string {
        $fusoHorario =
            config(
                'app.timezone',
            );

        if (! is_string($fusoHorario)) {
            throw new LogicException(
                'O fuso horário da aplicação não é válido.',
            );
        }

        $instante =
            $referencia instanceof CarbonInterface
            ? CarbonImmutable::instance(
                $referencia,
            )->setTimezone(
                $fusoHorario,
            )
            : CarbonImmutable::now(
                $fusoHorario,
            );

        return $instante->format(
            'Y-m-d',
        );
    }

    /**
     * Acrescenta à consulta o número sequencial de cada MetalThursday na
     * respetiva edição.
     *
     * O cálculo é executado pela base de dados na mesma consulta dos
     * registos. São consideradas as MetalThursdays ativas da mesma edição
     * e as reservas pendentes anteriores pertencentes ao período da edição
     * que ainda não correspondam a uma MetalThursday ativa.
     *
     * Uma publicação tardia substitui a posição anteriormente ocupada pela
     * reserva, sem alterar a numeração das MetalThursdays posteriores.
     *
     * @param  Builder<MetalThursday>  $construtor  Consulta das
     *                                              MetalThursdays.
     * @return Builder<MetalThursday> Consulta com o agregado acrescentado.
     *
     * @since 2.0.0
     */
    public function scopeComNumeroSemanaNaEdicao(
        Builder $construtor,
    ): Builder {
        $modelo = $construtor->getModel();

        if ($construtor->getQuery()->columns === null) {
            $construtor->select(
                $modelo->qualifyColumn(
                    '*',
                ),
            );
        }

        return $construtor->selectRaw(
            <<<'SQL'
            (
                SELECT COUNT(*)
                FROM metal_thursdays AS metal_thursdays_anteriores
                WHERE metal_thursdays_anteriores.edicao_id = metal_thursdays.edicao_id
                  AND metal_thursdays_anteriores.data <= metal_thursdays.data
                  AND metal_thursdays_anteriores.deleted_at IS NULL
            ) + (
                SELECT COUNT(*)
                FROM reservas_metal_thursday
                INNER JOIN edicoes
                    ON edicoes.id = metal_thursdays.edicao_id
                WHERE edicoes.deleted_at IS NULL
                  AND reservas_metal_thursday.metal_thursday_id IS NULL
                  AND reservas_metal_thursday.data < metal_thursdays.data
                  AND reservas_metal_thursday.data >= edicoes.data_inicio
                  AND (
                      edicoes.data_fim IS NULL
                      OR reservas_metal_thursday.data <= edicoes.data_fim
                  )
                  AND NOT EXISTS (
                      SELECT 1
                      FROM metal_thursdays AS publicacoes_reservadas
                      WHERE publicacoes_reservadas.data = reservas_metal_thursday.data
                        AND publicacoes_reservadas.deleted_at IS NULL
                  )
            ) AS numero_semana_na_edicao
            SQL,
        );
    }

    /**
     * Carrega em lote o número sequencial das MetalThursdays recebidas.
     *
     * O cálculo é executado numa única consulta apenas para os registos
     * apresentados. Coleções vazias não originam qualquer consulta.
     *
     * @param  Collection<int, MetalThursday>  $registos  Registos a completar.
     *
     * @since 2.0.0
     */
    public static function carregarNumerosSemanaNaEdicao(
        Collection $registos,
    ): void {
        if ($registos->isEmpty()) {
            return;
        }

        $identificadores =
            $registos
                ->filter(
                    static fn (
                        self $metalThursday,
                    ): bool => $metalThursday->exists
                        && ! $metalThursday->trashed(),
                )
                ->map(
                    static fn (
                        self $metalThursday,
                    ): int => $metalThursday->id,
                )
                ->values()
                ->all();

        if ($identificadores === []) {
            foreach ($registos as $metalThursday) {
                $metalThursday->setAttribute(
                    self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
                    null,
                );

                $metalThursday->syncOriginalAttribute(
                    self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
                );
            }

            return;
        }

        $registosNumerados =
            self::query()
                ->select([
                    'id',
                ])
                ->comNumeroSemanaNaEdicao()
                ->whereKey(
                    $identificadores,
                )
                ->get()
                ->keyBy(
                    'id',
                );

        foreach ($registos as $metalThursday) {
            $registoNumerado =
                $registosNumerados->get(
                    $metalThursday->id,
                );

            $valor =
                $registoNumerado instanceof self
                ? $registoNumerado->getAttribute(
                    self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
                )
                : null;

            $metalThursday->setAttribute(
                self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
                is_numeric($valor)
                    ? (int) $valor
                    : null,
            );

            $metalThursday->syncOriginalAttribute(
                self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
            );
        }
    }

    /**
     * Carrega explicitamente o número sequencial desta MetalThursday na
     * respetiva edição.
     *
     * O valor calculado é sincronizado como atributo original para impedir
     * que uma gravação posterior tente persistir o alias da consulta.
     *
     * @return $this Modelo com o número da semana carregado.
     *
     * @since 2.0.0
     */
    public function carregarNumeroSemanaNaEdicao(): self
    {
        $numeroSemana = null;

        if (
            $this->exists
            && ! $this->trashed()
            && is_numeric(
                $this->getKey(),
            )
        ) {
            $registoNumerado = self::query()
                ->select([
                    $this->getQualifiedKeyName(),
                ])
                ->comNumeroSemanaNaEdicao()
                ->whereKey(
                    $this->getKey(),
                )
                ->first();

            if ($registoNumerado instanceof self) {
                $valor = $registoNumerado->getAttribute(
                    self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
                );

                if (is_numeric($valor)) {
                    $numeroSemana = (int) $valor;
                }
            }
        }

        $this->setAttribute(
            self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
            $numeroSemana,
        );

        $this->syncOriginalAttribute(
            self::COLUNA_NUMERO_SEMANA_NA_EDICAO,
        );

        return $this;
    }
}
