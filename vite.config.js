import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

/**
 * Entradas de estilos e scripts processadas pelo Vite.
 *
 * @type {ReadonlyArray<string>}
 *
 * @since 1.0.0
 */
const ENTRADAS_APLICACAO = Object.freeze([
    'resources/sass/app.scss',

    'resources/js/app.js',
    'resources/js/convidado.js',

    'resources/js/paginas/aceitarTermos.js',
    'resources/js/paginas/chat.js',
    'resources/js/paginas/criarConvite.js',
    'resources/js/paginas/criarMetalThursday.js',
    'resources/js/paginas/detalhesMetalThursday.js',
    'resources/js/paginas/editarMetalThursday.js',
    'resources/js/paginas/entidades.js',
    'resources/js/paginas/iniciarSessao.js',
    'resources/js/paginas/inicio.js',
    'resources/js/paginas/perfil.js',
    'resources/js/paginas/perfilArtista.js',
    'resources/js/paginas/recuperarPalavraPasse.js',
    'resources/js/paginas/redefinirPalavraPasse.js',
    'resources/js/paginas/reenviarVerificacaoEmail.js',
    'resources/js/paginas/registoConvite.js',
    'resources/js/paginas/utilizadores.js',
]);

/**
 * Exporta a configuração do Vite para a aplicação.
 *
 * @since 1.0.0
 */
export default defineConfig({
    plugins: [
        laravel({
            input: ENTRADAS_APLICACAO,
            refresh: true,
        }),
    ],

    server: {
        host: "127.0.0.1",
        port: 5173,
        strictPort: true,
    },

    css: {
        postcss: {
            plugins: [
                {
                    postcssPlugin: "svg-tom-select-csp",

                    Once(raiz) {
                        const referencias = new Map([
                            [
                                "data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='none' stroke='%23dc3545' viewBox='0 0 12 12'%3E%3Ccircle cx='6' cy='6' r='4.5'/%3E%3Cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3E%3Ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3E%3C/svg%3E",
                                "/resources/icones/validacao-invalida.svg?no-inline",
                            ],
                            [
                                "data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3E%3C/svg%3E",
                                "/resources/icones/seta-selecao-tom-select.svg?no-inline",
                            ],
                            [
                                "data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3E%3Cpath fill='%23198754' d='M2.3 6.73.6 4.53c-.4-1.04.46-1.4 1.1-.8l1.1 1.4 3.4-3.8c.6-.63 1.6-.27 1.2.7l-4 4.6c-.43.5-.8.4-1.1.1'/%3E%3C/svg%3E",
                                "/resources/icones/validacao-valida.svg?no-inline",
                            ],
                        ]);

                        raiz.walkDecls("background-image", (declaracao) => {
                            for (const [origem, destino] of referencias) {
                                declaracao.value = declaracao.value.replaceAll(
                                    origem,
                                    destino,
                                );
                            }
                        });
                    },
                },
            ],
        },

        preprocessorOptions: {
            scss: {
                quietDeps: true,
            },
        },
    },
});
