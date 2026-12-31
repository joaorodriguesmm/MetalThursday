<x-layout-legal>
    <x-slot name="titulo">Normas da comunidade</x-slot>

    <p class="text-muted small">Versão {{ config('legal.versoes.normas_da_comunidade') }}</p>
    <p class="texto-justificado">A MetalThursday é um espaço de descoberta e discussão musical. O respeito mútuo aplica-se às publicações, comentários, perfis, chat geral e conversas privadas.</p>

    <h2 class="h4 mt-4">1. Respeito e convivência</h2>
    <ul class="ps-4">
        <li class="texto-justificado">Respeita as opiniões e preferências musicais dos outros membros.</li>
        <li class="texto-justificado">Não pratiques assédio, intimidação, ameaças, discriminação ou perseguição.</li>
        <li class="texto-justificado">Não divulgues conteúdos de exploração ou abuso, nem incites à violência ou a atividades ilícitas.</li>
        <li class="texto-justificado">Não publiques conteúdo sexual explícito ou conteúdo inadequado para menores.</li>
    </ul>

    <h2 class="h4 mt-4">2. Privacidade e segurança</h2>
    <ul class="ps-4">
        <li class="texto-justificado">Não divulgues dados pessoais, mensagens privadas ou imagens de terceiros sem autorização ou outro fundamento legítimo.</li>
        <li class="texto-justificado">Não solicites informações íntimas nem contactos pessoais de menores, nem os exponhas a situações impróprias.</li>
        <li class="texto-justificado">Não te faças passar por outras pessoas, partilhes credenciais ou contornes bloqueios de utilizadores.</li>
        <li class="texto-justificado">Não envies spam, ligações maliciosas, mensagens fraudulentas ou conteúdo repetitivo destinado a perturbar a comunidade.</li>
    </ul>

    <h2 class="h4 mt-4">3. Direitos de autor</h2>
    <p class="texto-justificado">Partilha conteúdos originais ou materiais cuja utilização esteja autorizada, respeita a autoria e privilegia ligações legítimas para música e outros materiais de terceiros. O responsável pode ser contactado para comunicar uma eventual infração.</p>

    <h2 class="h4 mt-4">4. Denúncias e moderação</h2>
    <p class="texto-justificado">Utiliza as ferramentas de denúncia para sinalizar comportamentos ou conteúdos contrários às normas. Podes ainda comunicar uma situação para <a href="mailto:joao@joaorodrigues.eu">joao@joaorodrigues.eu</a>, indicando apenas a informação necessária para a identificar e analisar.</p>
    <p class="texto-justificado">As denúncias devem ser apresentadas de boa-fé. A administração pode remover conteúdos ou suspender acessos atendendo à gravidade, repetição e contexto da situação. É possível pedir esclarecimentos ou reapreciação através do contacto indicado.</p>
    <p class="mb-0 texto-justificado">Estas normas complementam os <a href="{{ route('legal.termos-e-condicoes') }}">Termos e condições</a> e devem ser interpretadas respeitando a legislação aplicável.</p>
</x-layout-legal>
