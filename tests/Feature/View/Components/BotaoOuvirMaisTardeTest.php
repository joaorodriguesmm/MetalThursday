<?php

declare(strict_types=1);

namespace Tests\Feature\View\Components;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BotaoOuvirMaisTardeTest extends TestCase
{
    /** @return array<string, array{string, string, int, int}> */
    public static function tiposConteudo(): array
    {
        return [
            'metal-thursday' => [
                'metal-thursday',
                'metal_thursday',
                10,
                10,
            ],
            'lancamento' => [
                'seccao-metal-thursday',
                'lancamento',
                20,
                30,
            ],
            'musica' => [
                'seccao-metal-thursday',
                'musica',
                40,
                50,
            ],
        ];
    }

    #[DataProvider('tiposConteudo')]
    public function test_apresenta_identidade_e_endereco_corretos(
        string $tipoOrigem,
        string $tipoConteudo,
        int $identificadorOrigem,
        int $identificadorConteudo,
    ): void {
        $html = $this->renderizarBotao(
            [
                'tipo_conteudo' => $tipoConteudo,
                'identificador_conteudo' => $identificadorConteudo,
                'guardado_para_ouvir_mais_tarde' => false,
            ],
            tipoOrigem: $tipoOrigem,
            identificadorOrigem: $identificadorOrigem,
        );

        self::assertStringContainsString(
            'data-tipo-origem="'.$tipoOrigem.'"',
            $html,
        );

        self::assertStringContainsString(
            'data-identificador-origem="'.$identificadorOrigem.'"',
            $html,
        );

        self::assertStringContainsString(
            'data-tipo-conteudo="'.$tipoConteudo.'"',
            $html,
        );

        self::assertStringContainsString(
            'data-identificador-conteudo="'.$identificadorConteudo.'"',
            $html,
        );

        self::assertStringContainsString(
            'data-endereco-ouvir-mais-tarde="'.route(
                'ouvir-mais-tarde.definir-estado',
                [
                    'tipoOrigem' => $tipoOrigem,
                    'identificadorOrigem' => $identificadorOrigem,
                ],
            ).'"',
            $html,
        );
    }

    public function test_apresenta_estado_nao_guardado(): void
    {
        $html = $this->renderizarBotao([
            'tipo_conteudo' => 'musica',
            'identificador_conteudo' => 50,
            'guardado_para_ouvir_mais_tarde' => false,
        ]);

        self::assertStringContainsString(
            'class="btn btn-sm btn-primary"',
            $html,
        );

        self::assertStringContainsString(
            'class="bi bi-bookmark"',
            $html,
        );

        self::assertStringContainsString(
            'data-estado-ouvir-mais-tarde="false"',
            $html,
        );

        self::assertStringContainsString(
            'aria-pressed="false"',
            $html,
        );

        self::assertStringContainsString(
            'title="Ouvir mais tarde"',
            $html,
        );

        self::assertStringContainsString(
            'aria-label="Ouvir mais tarde: Orion"',
            $html,
        );

        self::assertMatchesRegularExpression(
            '/<span data-texto-ouvir-mais-tarde>\\s*Ouvir mais tarde\\s*<\/span>/u',
            $html,
        );

        self::assertStringContainsString('disabled', $html);
        self::assertStringNotContainsString('btn-outline-', $html);
    }

    public function test_apresenta_estado_guardado(): void
    {
        $html = $this->renderizarBotao([
            'tipo_conteudo' => 'musica',
            'identificador_conteudo' => 50,
            'guardado_para_ouvir_mais_tarde' => true,
        ]);

        self::assertStringContainsString(
            'class="btn btn-sm btn-primary"',
            $html,
        );

        self::assertStringContainsString(
            'class="bi bi-bookmark-fill"',
            $html,
        );

        self::assertStringContainsString(
            'data-estado-ouvir-mais-tarde="true"',
            $html,
        );

        self::assertStringContainsString(
            'aria-pressed="true"',
            $html,
        );

        self::assertStringContainsString(
            'title="Remover dos guardados"',
            $html,
        );

        self::assertStringContainsString(
            'aria-label="Ouvir mais tarde: Orion"',
            $html,
        );

        self::assertMatchesRegularExpression(
            '/<span data-texto-ouvir-mais-tarde>\\s*Guardado para ouvir mais tarde\\s*<\/span>/u',
            $html,
        );
        self::assertStringNotContainsString('btn-outline-', $html);
    }

    public function test_versao_compacta_preserva_acessibilidade(): void
    {
        $html = $this->renderizarBotao(
            [
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => 50,
                'guardado_para_ouvir_mais_tarde' => true,
            ],
            compacto: true,
        );

        self::assertStringNotContainsString(
            'data-texto-ouvir-mais-tarde',
            $html,
        );

        self::assertStringContainsString(
            'aria-label="Ouvir mais tarde: Orion"',
            $html,
        );

        self::assertStringContainsString(
            'aria-pressed="true"',
            $html,
        );

        self::assertStringContainsString(
            'aria-hidden="true"',
            $html,
        );
    }

    public function test_nao_apresenta_botao_sem_estado_disponivel(): void
    {
        $html = $this->renderizarBotao(null);

        self::assertSame('', trim($html));
    }

    public function test_codifica_nome_do_conteudo(): void
    {
        $html = $this->renderizarBotao(
            [
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => 50,
                'guardado_para_ouvir_mais_tarde' => false,
            ],
            nomeConteudo: 'Música "<script>alert(1)</script>"',
        );

        self::assertStringNotContainsString('<script>', $html);

        self::assertStringContainsString(
            '&quot;&lt;script&gt;alert(1)&lt;/script&gt;&quot;',
            $html,
        );
    }

    public function test_nao_executa_consultas_a_base_de_dados(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $this->renderizarBotao([
                'tipo_conteudo' => 'musica',
                'identificador_conteudo' => 50,
                'guardado_para_ouvir_mais_tarde' => true,
            ]);

            $this->renderizarBotao(null);

            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    /**
     * @param  array{
     *     tipo_conteudo: string,
     *     identificador_conteudo: int,
     *     guardado_para_ouvir_mais_tarde: bool
     * }|null  $estado
     */
    private function renderizarBotao(
        ?array $estado,
        string $tipoOrigem = 'seccao-metal-thursday',
        int $identificadorOrigem = 40,
        string $nomeConteudo = 'Orion',
        bool $compacto = false,
    ): string {
        return Blade::render(
            <<<'BLADE'
            <x-metal-thursday.botao-ouvir-mais-tarde
                :estado="$estado"
                :tipo-origem="$tipoOrigem"
                :identificador-origem="$identificadorOrigem"
                :nome-conteudo="$nomeConteudo"
                :compacto="$compacto"
            />
            BLADE,
            compact(
                'estado',
                'tipoOrigem',
                'identificadorOrigem',
                'nomeConteudo',
                'compacto',
            ),
            true,
        );
    }
}
