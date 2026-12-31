<x-layout-legal>
    <x-slot name="titulo">Termos e condições</x-slot>

    <p class="text-muted small">Versão {{ config('legal.versoes.termos_e_condicoes') }}</p>

    <h2 class="h4 mt-4">1. Identificação e finalidade</h2>
    <p class="texto-justificado">A MetalThursday é uma iniciativa pessoal, gratuita e sem fins comerciais, dedicada à descoberta, partilha e discussão de música. O responsável pelo website é João Rodrigues, em nome individual, contactável através de <a href="mailto:joao@joaorodrigues.eu">joao@joaorodrigues.eu</a>. Não há subscrições pagas nem publicidade comercial.</p>

    <h2 class="h4 mt-4">2. Acesso à comunidade</h2>
    <p class="texto-justificado">A participação é reservada a membros admitidos por convite. A idade mínima de participação é de {{ config('legal.idade_minima') }} anos. Os menores devem possuir a autorização do representante legal quando exigida pela legislação aplicável. O membro deve prestar informações corretas no registo, manter as suas credenciais em segurança e não partilhar a conta com terceiros.</p>
    <p class="texto-justificado">As condições de acesso são aplicáveis a todos os membros, independentemente do papel que lhes tenha sido atribuído. Os convites não conferem um direito incondicional de acesso.</p>

    <h2 class="h4 mt-4">3. Participação e conteúdos</h2>
    <p class="texto-justificado">Os membros podem publicar textos, recomendações musicais, comentários, avaliações, reações e outras interações disponibilizadas pela plataforma, bem como utilizar o chat, de acordo com as suas permissões. A participação está sujeita às <a href="{{ route('legal.normas-da-comunidade') }}">Normas da comunidade</a>.</p>
    <p class="texto-justificado">O membro mantém os direitos sobre os conteúdos originais que partilha e autoriza a sua apresentação, armazenamento e tratamento técnico na MetalThursday, na medida necessária ao funcionamento da comunidade, sem transferência de autoria. Esta autorização não afasta os direitos legais de proteção de dados nem habilita a exploração comercial externa dos conteúdos.</p>
    <p class="texto-justificado">Os membros só podem partilhar conteúdos que tenham o direito de divulgar. As músicas, capas, fotografias, nomes e demais materiais de terceiros permanecem sujeitos aos direitos dos respetivos titulares. A disponibilização de uma ligação ou de um leitor externo não constitui uma autorização de reprodução ou distribuição.</p>

    <h2 class="h4 mt-4">4. Comunicação e moderação</h2>
    <p class="texto-justificado">O chat da comunidade destina-se à comunicação entre membros. As conversas privadas são acessíveis aos participantes autorizados e podem ser denunciadas. A moderação da conversa privada limita-se ao conteúdo denunciado no âmbito das funcionalidades de denúncia, sem acesso ao histórico privado através dessa funcionalidade.</p>
    <p class="texto-justificado">Os membros podem denunciar conteúdos, bloquear outros utilizadores e gerir as preferências de receção de mensagens privadas. A administração pode analisar denúncias, remover conteúdos e suspender contas, respeitando a proporcionalidade e os direitos dos envolvidos. Os pedidos de esclarecimento ou reapreciação podem ser enviados para o contacto indicado acima.</p>

    <h2 class="h4 mt-4">5. Disponibilidade e serviços externos</h2>
    <p class="texto-justificado">A MetalThursday é disponibilizada como iniciativa pessoal, sem garantia de disponibilidade ininterrupta. Poderá sofrer alterações, indisponibilidades por manutenção ou ser descontinuada. As limitações técnicas e as condições dos serviços externos não excluem direitos ou responsabilidades que resultem imperativamente da lei.</p>
    <p class="texto-justificado">Os leitores e ligações para serviços de terceiros estão sujeitos às respetivas condições. A MetalThursday não controla o funcionamento nem o conteúdo desses serviços.</p>

    <h2 class="h4 mt-4">6. Encerramento da conta</h2>
    <p class="texto-justificado">O membro pode deixar de participar e solicitar o encerramento da conta através do e-mail de contacto. Os pedidos de apagamento ou anonimização de dados serão analisados nos termos da <a href="{{ route('legal.politica-de-privacidade') }}">Política de privacidade</a> e da legislação aplicável, tendo em conta os direitos de terceiros e as obrigações de conservação que se apliquem.</p>

    <h2 class="h4 mt-4">7. Alterações e lei aplicável</h2>
    <p class="texto-justificado">As alterações relevantes a estes termos serão comunicadas aos membros de forma adequada. Aplica-se a legislação portuguesa, sem prejuízo das normas imperativas aplicáveis aos membros e do direito de recorrer às entidades e tribunais competentes.</p>
</x-layout-legal>
