<?php

declare(strict_types=1);

namespace App\Servicos\MetalThursday;

use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Artista;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Consolida os créditos musicais de conteúdos manuais já publicados.
 *
 * Nunca deduz créditos de faixas importadas nem substitui créditos existentes.
 *
 * @since 2.0.0
 */
final class ServicoCreditosMusicaisPublicados
{
    public function associar(MetalThursday $metalThursday): void
    {
        if (! $metalThursday->estaPublicada() || $metalThursday->trashed()) {
            return;
        }

        if (DB::transactionLevel() < 1) {
            throw new LogicException('A associação de créditos exige uma transação ativa.');
        }

        foreach ($metalThursday->seccoes()->with('tipoSeccao')->get() as $seccao) {
            $tipo = $seccao->tipoSeccao;

            if (! $tipo->exige_detalhes || $seccao->artista_id === null) {
                continue;
            }

            $artista = Artista::query()
                ->whereKey($seccao->artista_id)
                ->lockForUpdate()
                ->first();

            if (! $artista instanceof Artista) {
                continue;
            }

            if ($tipo->identificador === 'musica' && $seccao->musica_id !== null) {
                $musica = Musica::query()->whereKey($seccao->musica_id)->lockForUpdate()->first();

                if ($musica instanceof Musica) {
                    $this->associarMusica($musica, $artista);
                }
            }

            if ($tipo->identificador === 'lancamento' && $seccao->lancamento_id !== null) {
                $lancamento = Lancamento::query()
                    ->whereKey($seccao->lancamento_id)
                    ->whereNull('discogs_release_id')
                    ->lockForUpdate()
                    ->first();

                if ($lancamento instanceof Lancamento) {
                    $this->associarLancamento($lancamento, $artista);
                }
            }
        }
    }

    private function associarLancamento(Lancamento $lancamento, Artista $artista): void
    {
        // Uma seleção na publicação não é suficiente para substituir créditos
        // existentes ou atribuir faixas a um artista num lançamento ambíguo.
        if (
            DB::table('artista_lancamento')
                ->where('lancamento_id', $lancamento->id)
                ->where('artista_id', '<>', $artista->id)
                ->lockForUpdate()
                ->first(['artista_id']) !== null
            || DB::table('seccoes_metal_thursday')
                ->where('lancamento_id', $lancamento->id)
                ->where('artista_id', '<>', $artista->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first(['id']) !== null
        ) {
            return;
        }

        $lancamento->artistas()->syncWithoutDetaching([$artista->id]);

        $musicas = Musica::query()
            ->whereIn('id', DB::table('faixas_lancamento')
                ->where('lancamento_id', $lancamento->id)
                ->select('musica_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($musicas as $musica) {
            $this->associarMusica($musica, $artista);
        }
    }

    private function associarMusica(Musica $musica, Artista $artista): void
    {
        if (
            DB::table('artista_musica')
                ->where('musica_id', $musica->id)
                ->where('artista_id', '<>', $artista->id)
                ->lockForUpdate()
                ->first(['artista_id']) !== null
        ) {
            return;
        }

        $musica->artistas()->syncWithoutDetaching([$artista->id]);
    }
}
