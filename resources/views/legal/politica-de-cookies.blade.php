<x-layout-legal>
    <x-slot name="titulo">Política de cookies</x-slot>

    <p class="text-muted small">Versão {{ config('legal.versoes.politica_de_cookies') }}</p>

    <h2 class="h4 mt-4">1. O que são cookies?</h2>
    <p class="texto-justificado">Os cookies são pequenos dados armazenados no navegador. Existem também outras tecnologias de armazenamento ou acesso a informação no equipamento, com funções semelhantes.</p>

    <h2 class="h4 mt-4">2. Cookies próprios</h2>
    <p class="texto-justificado">A MetalThursday utiliza mecanismos necessários à autenticação, gestão da sessão e segurança das operações:</p>

    <div class="table-responsive">
        <table class="table table-dark table-bordered align-middle">
            <caption>Cookies utilizados pelo funcionamento da aplicação.</caption>
            <thead>
                <tr>
                    <th scope="col">Cookie</th>
                    <th scope="col">Finalidade</th>
                    <th scope="col">Duração</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code class="text-white text-break">{{ config('session.cookie') }}</code></td>
                    <td>Gestão da sessão e autenticação.</td>
                    <td>{{ config('session.lifetime') }} minutos de inatividade, salvo encerramento ao fechar o navegador se configurado.</td>
                </tr>
                <tr>
                    <td><code class="text-white text-break">XSRF-TOKEN</code></td>
                    <td>Proteção dos pedidos contra falsificação de pedidos entre sites.</td>
                    <td>{{ config('session.lifetime') }} minutos de acordo com a configuração da sessão.</td>
                </tr>
                <tr>
                    <td><code class="text-white text-break">remember_sessao_*</code></td>
                    <td>Manutenção da autenticação quando o membro escolhe permanecer autenticado.</td>
                    <td>Até expirar a autenticação persistente ou ser revogada.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="texto-justificado">As preferências da aplicação podem ser guardadas na conta. Os mecanismos estritamente necessários a um serviço solicitado não dependem de aceitação de cookies opcionais.</p>

    <h2 class="h4 mt-4">3. Analítica e publicidade</h2>
    <p class="texto-justificado">A MetalThursday não apresenta publicidade comercial. Nesta versão não existe uma ferramenta dedicada de analítica integrada. Caso venha a ser introduzida, a presente política será atualizada com a respetiva finalidade, funcionamento, duração de armazenamento e opções de escolha.</p>

    <h2 class="h4 mt-4">4. Conteúdos de terceiros</h2>
    <p class="texto-justificado">As publicações podem incluir leitores do YouTube, Spotify ou Apple Music. A apresentação desses leitores pode originar pedidos aos servidores externos, independentemente da reprodução do conteúdo. Estes prestadores podem tratar dados técnicos e utilizar mecanismos próprios de armazenamento.</p>
    <ul class="ps-4">
        <li class="texto-justificado"><a href="https://policies.google.com/privacy?hl=pt-PT" rel="noopener noreferrer">Política de privacidade da Google (YouTube)</a></li>
        <li class="texto-justificado"><a href="https://www.spotify.com/pt/legal/privacy-policy/" rel="noopener noreferrer">Política de privacidade do Spotify</a></li>
        <li class="texto-justificado"><a href="https://www.apple.com/pt/legal/privacy/" rel="noopener noreferrer">Política de privacidade da Apple</a></li>
    </ul>

    <h2 class="h4 mt-4">5. Gestão de cookies</h2>
    <p class="texto-justificado">Podes gerir ou eliminar cookies através das definições do navegador, bem como utilizar ligações externas em vez de leitores incorporados quando essa opção estiver disponível. A eliminação dos cookies necessários pode terminar a sessão ou impedir algumas operações de segurança.</p>
    <p class="texto-justificado">Para obter informações sobre o tratamento dos dados e os teus direitos, consulta a <a href="{{ route('legal.politica-de-privacidade') }}">Política de privacidade</a> ou contacta <a href="mailto:joao@joaorodrigues.eu">joao@joaorodrigues.eu</a>.</p>
</x-layout-legal>
