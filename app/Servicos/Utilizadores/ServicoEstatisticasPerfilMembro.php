<?php

declare(strict_types=1);

namespace App\Servicos\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Database\Eloquent\Builder;

/**
 * Calcula as estatísticas pessoais relativas aos conteúdos
 * publicados e disponíveis na comunidade.
 *
 * @since 2.0.0
 */
final class ServicoEstatisticasPerfilMembro
{
    /**
     * @return array{
     *     publicacoes: int,
     *     metal_thursdays_ouvidas: int,
     *     seccoes_ouvidas: int,
     *     avaliacoes: int,
     *     comentarios: int
     * }
     */
    public function obter(
        Utilizador $membro,
        int $quantidadePublicacoes,
    ): array {
        $publicadas = MetalThursday::query()
            ->publicadas()
            ->select('id');

        $seccoesPublicadas = SeccaoMetalThursday::query()
            ->whereIn('metal_thursday_id', $publicadas)
            ->select('id');

        $metalThursdaysOuvidas = $membro->audicoes()
            ->where('tipo_audivel', 'metal_thursday')
            ->whereIn('audivel_id', $publicadas)
            ->count();

        $seccoesOuvidas = $membro->audicoes()
            ->where('tipo_audivel', 'seccao_metal_thursday')
            ->whereIn('audivel_id', $seccoesPublicadas)
            ->count();

        $avaliacoes = $membro->avaliacoes()
            ->where(static function (Builder $consulta) use (
                $publicadas,
                $seccoesPublicadas,
            ): void {
                $consulta
                    ->where(static function (Builder $consulta) use ($publicadas): void {
                        $consulta
                            ->where('tipo_avaliavel', 'metal_thursday')
                            ->whereIn('avaliavel_id', $publicadas);
                    })
                    ->orWhere(static function (Builder $consulta) use ($seccoesPublicadas): void {
                        $consulta
                            ->where('tipo_avaliavel', 'seccao_metal_thursday')
                            ->whereIn('avaliavel_id', $seccoesPublicadas);
                    });
            })
            ->count();

        $comentarios = $membro->comentarios()
            ->whereNull('conteudo_eliminado_em')
            ->where(static function (Builder $consulta) use (
                $publicadas,
                $seccoesPublicadas,
            ): void {
                $consulta
                    ->where(static function (Builder $consulta) use ($publicadas): void {
                        $consulta
                            ->where('tipo_comentavel', 'metal_thursday')
                            ->whereIn('comentavel_id', $publicadas);
                    })
                    ->orWhere(static function (Builder $consulta) use ($seccoesPublicadas): void {
                        $consulta
                            ->where('tipo_comentavel', 'seccao_metal_thursday')
                            ->whereIn('comentavel_id', $seccoesPublicadas);
                    });
            })
            ->count();

        return [
            'publicacoes' => $quantidadePublicacoes,
            'metal_thursdays_ouvidas' => $metalThursdaysOuvidas,
            'seccoes_ouvidas' => $seccoesOuvidas,
            'avaliacoes' => $avaliacoes,
            'comentarios' => $comentarios,
        ];
    }
}
