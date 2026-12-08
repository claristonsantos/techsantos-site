<?php
declare(strict_types=1);

// Lista de posts publicados — array simples, sem banco. Pra adicionar um
// post novo: cria o arquivo blog/<slug>.php e adiciona uma entrada aqui.
$posts = [
    [
        'slug' => 'novidades-power-bi-outubro-2026',
        'eyebrow' => 'Power BI',
        'title' => '6 novidades do Power BI em outubro de 2026 que valem testar',
        'excerpt' => 'Gantt nativo, segmentação suspensa, fundo da área de plotagem, favoritos que guardam colunas e ícone de página mobile.',
        'date' => '2026-11-16',
    ],
    [
        'slug' => 'tabela-de-datas-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Marcar como tabela de datas: quando é obrigatório e como fazer',
        'excerpt' => 'O passo que muita gente pula: quando marcar a tabela calendário, quais validações a coluna precisa passar e o que muda no modelo.',
        'date' => '2026-11-16',
    ],
    [
        'slug' => 'linha-de-media-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Linha de média no gráfico do Power BI em 2 cliques',
        'excerpt' => 'Use o painel Análise para adicionar média, mediana, mínimo, máximo ou constante ao gráfico, sem escrever DAX.',
        'date' => '2026-11-16',
    ],
    [
        'slug' => 'arvore-de-decomposicao-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Árvore de decomposição: descubra por que o número caiu',
        'excerpt' => 'Abra uma métrica por várias dimensões e deixe a IA apontar onde está o maior ou o menor valor.',
        'date' => '2026-11-16',
    ],
    [
        'slug' => 'python-no-excel',
        'eyebrow' => 'Excel',
        'title' => 'Python no Excel: a nova integração nativa, direto na célula',
        'excerpt' => 'Python no Excel roda scripts direto na célula da planilha, sem instalar nada, integrado com fórmulas nativas. Veja como funciona e quando usar.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'lambda-excel-funcao-personalizada',
        'eyebrow' => 'Excel',
        'title' => 'LAMBDA no Excel: crie sua própria função sem abrir o VBA',
        'excerpt' => 'A função LAMBDA permite nomear e reutilizar uma fórmula complexa como se fosse uma função nativa do Excel, sem escrever macro em VBA.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'field-parameters-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Field parameters no Power BI: um slicer que troca a métrica inteira do gráfico',
        'excerpt' => 'Field parameters permitem trocar a métrica exibida num visual através de um slicer, sem duplicar gráficos para cada indicador. Veja como criar.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'seguranca-nivel-linha-rls-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Segurança em nível de linha (RLS) no Power BI: cada vendedor só vê o que é dele',
        'excerpt' => 'Row-Level Security (RLS) restringe o que cada usuário enxerga no mesmo relatório, sem depender de filtro manual. Veja como funciona e quando aplicar.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'copilot-resumo-relatorio-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Copilot no Power BI: resuma um relatório inteiro em linguagem natural',
        'excerpt' => 'O Copilot do Power BI descreve páginas e visuais em texto corrido, destacando tendências e pontos fora do padrão sem você abrir cada gráfico.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'copilot-dax-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Copilot no Power BI: como pedir uma medida DAX em português',
        'excerpt' => 'O Copilot do Power BI sugere fórmulas DAX a partir de uma descrição em linguagem natural. Veja como usar e por que ainda vale revisar antes de aplicar.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'dataflows-gen2-fabric-etl-sem-codigo',
        'eyebrow' => 'Microsoft Fabric',
        'title' => 'Dataflows Gen2 no Microsoft Fabric: ETL sem escrever pipeline do zero',
        'excerpt' => 'Dataflows Gen2 usa o Power Query pra transformar dados e envia direto pro Lakehouse, Warehouse ou outro destino, sem escrever um pipeline de ETL na mão.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'direct-lake-power-bi-microsoft-fabric',
        'eyebrow' => 'Microsoft Fabric',
        'title' => 'Direct Lake no Power BI: o modo de storage que não é Import nem DirectQuery',
        'excerpt' => 'Direct Lake lê os dados do OneLake direto em memória, sem cópia nem consulta em tempo real na fonte. Entenda quando usar no Microsoft Fabric.',
        'date' => '2026-09-16',
    ],
    [
        'slug' => 'novidades-power-bi-agosto-2026',
        'eyebrow' => 'Power BI',
        'title' => '5 novidades do Power BI em agosto de 2026 que valem testar',
        'excerpt' => 'Copilot, atualização seletiva, imagens do OneLake, valor central na rosca e matriz expansível explicados na prática.',
        'date' => '2026-09-02',
    ],
    [
        'slug' => 'pipeline-dados-vs-pipeline-implantacao-microsoft-fabric',
        'eyebrow' => 'Microsoft Fabric',
        'title' => 'Pipeline de dados ou pipeline de implantação no Microsoft Fabric?',
        'excerpt' => 'Um executa e movimenta dados. O outro promove conteúdo entre desenvolvimento, teste e produção. Compare os dois recursos.',
        'date' => '2026-08-27',
    ],
    [
        'slug' => 'microsoft-fabric-guia',
        'eyebrow' => 'Microsoft Fabric',
        'title' => 'Microsoft Fabric: guia para quem já usa Power BI',
        'excerpt' => 'Entenda OneLake, Lakehouse, Dataflow Gen2, pipelines e como o Power BI se conecta à plataforma de dados da Microsoft.',
        'date' => '2026-08-12',
    ],
    ['slug'=>'preenchimento-relampago-excel','eyebrow'=>'Excel','title'=>'Preenchimento Relâmpago no Excel: separe e combine dados com Ctrl+E','excerpt'=>'Separe nomes, combine textos e padronize dados em segundos, sem criar fórmulas.','date'=>'2026-08-10'],
    ['slug'=>'formatacao-condicional-linha-inteira-excel','eyebrow'=>'Excel','title'=>'Como destacar uma linha inteira com Formatação Condicional no Excel','excerpt'=>'Use uma regra baseada em fórmula para colorir o registro completo quando uma condição for atendida.','date'=>'2026-08-10'],
    ['slug'=>'f4-excel-repetir-comando-travar-referencia','eyebrow'=>'Excel','title'=>'F4 no Excel: repetir a última ação e travar referências em fórmulas','excerpt'=>'Conheça os dois usos do F4: repetir comandos e alternar referências relativas, absolutas e mistas.','date'=>'2026-08-10'],
    ['slug'=>'remover-duplicados-excel','eyebrow'=>'Excel','title'=>'Como remover dados duplicados no Excel sem apagar registros errados','excerpt'=>'Escolha as colunas que identificam a duplicidade e limpe a base sem excluir registros válidos.','date'=>'2026-08-10'],
    ['slug'=>'selecionar-linha-coluna-excel-atalho','eyebrow'=>'Excel','title'=>'Como selecionar linhas e colunas inteiras no Excel sem usar o mouse','excerpt'=>'Use Ctrl+Espaço e Shift+Espaço para selecionar colunas e linhas inteiras pelo teclado.','date'=>'2026-08-10'],
    ['slug'=>'funcao-seerro-excel','eyebrow'=>'Excel','title'=>'Função SEERRO no Excel: como tratar erros sem esconder problemas','excerpt'=>'Trate #N/D, #DIV/0! e outros erros com mensagens claras sem mascarar defeitos da planilha.','date'=>'2026-08-10'],
    ['slug'=>'quebrar-linha-celula-excel-alt-enter','eyebrow'=>'Excel','title'=>'Alt+Enter no Excel: como quebrar linha dentro da mesma célula','excerpt'=>'Organize endereços, observações e descrições em várias linhas sem sair da mesma célula.','date'=>'2026-08-10'],
    ['slug'=>'nomear-intervalos-excel','eyebrow'=>'Excel','title'=>'Como nomear intervalos no Excel e deixar fórmulas mais fáceis','excerpt'=>'Troque referências difíceis por nomes claros e deixe suas fórmulas mais fáceis de manter.','date'=>'2026-08-10'],
    ['slug'=>'congelar-paineis-excel','eyebrow'=>'Excel','title'=>'Como congelar linhas e colunas no Excel do jeito certo','excerpt'=>'Mantenha cabeçalhos e colunas importantes visíveis enquanto navega por planilhas grandes.','date'=>'2026-08-10'],
    ['slug'=>'transpor-linhas-colunas-excel','eyebrow'=>'Excel','title'=>'Como transpor linhas e colunas no Excel sem redigitar dados','excerpt'=>'Transforme linhas em colunas e entenda quando usar Colar Transpor ou a função TRANSPOR.','date'=>'2026-08-10'],
    [
        'slug' => 'multi-moeda-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Relatório em dólar não bate? Modelagem multi-moeda no Power BI',
        'excerpt' => 'Não existe uma fórmula universal de conversão de moeda. Veja os 3 cenários de modelagem multi-moeda e qual abordagem usar em cada um.',
        'date' => '2026-08-03',
    ],
    [
        'slug' => 'segmentar-por-faixa-preco-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Como agrupar vendas por faixa de preço no Power BI',
        'excerpt' => 'Preço exato não agrupa nada sozinho. Veja como criar uma tabela de faixas de preço e relacionar por intervalo pra segmentar vendas.',
        'date' => '2026-08-03',
    ],
    [
        'slug' => 'dimensao-que-muda-devagar-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Gerente mudou e o relatório antigo quebrou? É dimensão que muda devagar',
        'excerpt' => 'Cliente mudou de gerente e o relatório do mês passado ficou errado? Isso tem nome: dimensão que muda devagar (SCD). Veja quando sobrescrever ou guardar histórico.',
        'date' => '2026-08-03',
    ],
    [
        'slug' => 'cabecalho-detalhe-tabela-fato-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Cabeçalho e item de pedido são duas tabelas fato, não uma',
        'excerpt' => 'Pedido (cabeçalho) e item do pedido (detalhe) têm granularidades diferentes e não devem virar uma tabela fato só. Veja como modelar certo.',
        'date' => '2026-08-03',
    ],
    [
        'slug' => 'granularidade-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Power BI lento? Pode ser granularidade errada, não falta de RAM',
        'excerpt' => 'Linha redundante deixa o modelo pesado à toa. Veja o que é granularidade de uma tabela fato e como pré-agregar sem perder informação.',
        'date' => '2026-08-03',
    ],
    [
        'slug' => 'saldo-nao-soma-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Por que somar saldo dá número errado no Power BI',
        'excerpt' => 'Somar o saldo de uma conta mês a mês costuma dar número errado. O motivo é o tipo de fato: instantâneo (snapshot) não soma como evento.',
        'date' => '2026-08-03',
    ],
    [
        'slug' => 'import-ou-directquery-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Import ou DirectQuery no Power BI: qual escolher?',
        'excerpt' => 'Import copia os dados pro arquivo — mais rápido, mas precisa de atualização. DirectQuery consulta a fonte em tempo real — mais lento, sempre atual.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'tooltip-personalizado-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Tooltip personalizado no Power BI: mais detalhe sem poluir o relatório',
        'excerpt' => 'Cansou de lotar o relatório de gráfico só pra mostrar um detalhe a mais? Veja como criar Tooltip Personalizado no Power BI passo a passo.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'medidas-rapidas-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Medida Rápida no Power BI: como criar DAX sem escrever do zero',
        'excerpt' => 'Travou na hora de escrever uma fórmula DAX? A Medida Rápida monta o cálculo pronto pra você estudar. Veja como usar e quando vale escrever na mão.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'relacionamento-power-bi-1-para-n',
        'eyebrow' => 'Power BI',
        'title' => 'Relacionamento no Power BI: por que sempre 1 pra muitos',
        'excerpt' => 'Modelo travando ou contando duplicado no Power BI? Confira o relacionamento: a tabela de dimensão precisa ter valor único, ligada à fato em 1:N.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'medida-ou-coluna-calculada-power-bi',
        'eyebrow' => 'Power BI',
        'title' => 'Medida ou coluna calculada no Power BI: qual usar?',
        'excerpt' => 'Coluna calculada ocupa espaço linha por linha; medida calcula na hora, só quando o gráfico pede. Veja quando usar cada uma no Power BI e por quê.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'somase-somases-excel',
        'eyebrow' => 'Excel',
        'title' => 'SOMASE e SOMASES no Excel: como somar só o que interessa',
        'excerpt' => 'SOMASE soma um intervalo só na parte que bate com um critério; SOMASES faz o mesmo com várias condições. Veja a sintaxe e exemplos práticos.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'validacao-de-dados-excel',
        'eyebrow' => 'Excel',
        'title' => 'Validação de Dados no Excel: como travar o que a pessoa digita',
        'excerpt' => 'Validação de Dados trava a célula numa lista de opções e evita erro de digitação em planilha compartilhada. Veja como configurar passo a passo.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'control-t-excel',
        'eyebrow' => 'Excel',
        'title' => 'Control T no Excel: pra que serve e por que usar sempre',
        'excerpt' => 'Control T transforma um intervalo em Tabela do Excel: fórmula copia sozinha, filtro já vem pronto e cabeçalho trava ao rolar. Veja como e quando usar.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'tabela-dinamica-excel',
        'eyebrow' => 'Excel',
        'title' => 'Tabela Dinâmica no Excel: como resumir dados sem fórmula',
        'excerpt' => 'A Tabela Dinâmica resume, soma e agrupa milhares de linhas sem fórmula — só arrastando campos. Veja como montar a sua e evitar os erros mais comuns.',
        'date' => '2026-07-19',
    ],
    [
        'slug' => 'procv-ou-procx',
        'eyebrow' => 'Excel',
        'title' => 'PROCV ou PROCX: qual usar no Excel em 2026?',
        'excerpt' => 'PROCX substituiu o PROCV no Excel 2021 e no Microsoft 365 — mas o PROCV ainda é necessário em versões mais antigas. Veja quando usar cada um.',
        'date' => '2026-07-17',
    ],
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<link rel="canonical" href="https://techsantos.com.br/blog/" />
<meta property="og:type" content="website" />
<meta property="og:locale" content="pt_BR" />
<meta property="og:url" content="https://techsantos.com.br/blog/" />
<meta property="og:title" content="Blog de Excel, Power BI e Microsoft Fabric — TECH SANTOS BR" />
<meta property="og:description" content="Tutoriais práticos de Excel, Power BI, Microsoft Fabric, DAX, modelagem de dados e dashboards." />
<meta property="og:image" content="https://techsantos.com.br/assets/img/promo-curso-1.jpg" />
<meta name="twitter:card" content="summary_large_image" />
<script type="application/ld+json">
{"@context":"https://schema.org","@type":"Blog","name":"Blog de Excel, Power BI e Microsoft Fabric — TECH SANTOS BR","url":"https://techsantos.com.br/blog/","inLanguage":"pt-BR","publisher":{"@type":"Organization","name":"TECH SANTOS BR","url":"https://techsantos.com.br/"}}
</script>
<title>Blog — Excel, Power BI e Microsoft Fabric — TECH SANTOS BR</title>
<meta name="description" content="Artigos práticos de Excel, Power BI e Microsoft Fabric: fórmulas, modelagem de dados, Dataflow Gen2, pipelines, DAX e dashboards." />
<link rel="icon" type="image/png" href="/assets/img/favicon-32.png" />
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png" />
<link rel="stylesheet" href="/assets/css/style.css?v=20261204" />
<?php require_once __DIR__ . '/../inc/meta-pixel.php'; ?>
<?php require_once __DIR__ . '/../inc/google-analytics.php'; ?>
</head>
<body>

<header class="site">
  <div class="nav-row">
    <a class="brand" href="/">
      <img src="/assets/img/logo.jpg" alt="Tech Santos BR" />
      <span>TECH <em>SANTOS BR</em></span>
    </a>
    <nav class="links">
      <a href="/">Home</a>
      <a href="/cursos.php">Cursos</a>
      <a href="/trilhas/">Trilhas</a>
      <a href="/blog/" aria-current="page">Blog</a>
      <a href="/contato.html">Contato</a>
      <a href="/login.php">Área do Aluno</a>
    </nav>
    <div class="nav-actions">
      <a class="btn btn-primary desktop-only" href="https://wa.me/5564992905785" target="_blank" rel="noopener">Falar no WhatsApp</a>
      <button class="nav-toggle" aria-label="Abrir menu" aria-expanded="false">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>
  </div>
</header>

<main>
  <section class="page-hero">
    <div class="page-hero-inner">
      <p class="eyebrow on-dark">Blog</p>
      <h1>Excel, Power BI e Microsoft Fabric, direto ao ponto</h1>
      <p class="lead">Artigos práticos para quem trabalha com dados: da planilha ao modelo semântico, do Power Query aos pipelines no Fabric.</p>
    </div>
  </section>

  <section>
    <div class="container">
      <div class="blog-list">
        <?php foreach ($posts as $p): ?>
        <a class="blog-card" href="/blog/<?= htmlspecialchars($p['slug']) ?>.php">
          <span class="blog-card-eyebrow"><?= htmlspecialchars($p['eyebrow']) ?></span>
          <h3><?= htmlspecialchars($p['title']) ?></h3>
          <p><?= htmlspecialchars($p['excerpt']) ?></p>
          <span class="blog-card-meta"><?= date('d/m/Y', strtotime($p['date'])) ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section>
    <div class="container">
      <div class="contact-panel">
        <div>
          <p class="eyebrow on-dark">Quer ir além dos artigos?</p>
          <h2>Aprenda Power BI do zero, com certificado</h2>
          <p class="lead">13 módulos, do primeiro conceito de modelagem até dashboards publicados de verdade.</p>
          <div class="hero-cta">
            <a class="btn btn-primary" href="/aula-gratis.php">Assistir aula grátis</a>
            <a class="btn btn-ghost" href="/curso-power-bi.php">Conhecer o curso</a>
          </div>
        </div>
      </div>
    </div>
  </section>
</main>

<footer class="site footer-wide">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <a class="brand" href="/">
          <img src="/assets/img/logo.jpg" alt="Tech Santos BR" />
          <span>TECH <em>SANTOS BR</em></span>
        </a>
        <p>Consultoria e treinamento em Power BI e Excel, com mais de 50 projetos de BI implementados. Itumbiara-GO, atendimento para todo o Brasil.</p>
        <div class="footer-social">
          <a href="https://www.instagram.com/tech_santos_br/" target="_blank" rel="noopener" aria-label="TECH SANTOS BR no Instagram">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
          </a>
          <a href="https://www.facebook.com/techsantosbr/" target="_blank" rel="noopener" aria-label="TECH SANTOS BR no Facebook">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3l-.5 3H13v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>
          </a>
          <a href="https://br.linkedin.com/company/techsantos-br" target="_blank" rel="noopener" aria-label="TECH SANTOS BR no LinkedIn">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor"><path d="M6.94 8.5H3.56V20h3.38V8.5zM5.25 3.5a1.96 1.96 0 100 3.92 1.96 1.96 0 000-3.92zM20.44 20h-3.37v-5.6c0-1.34-.03-3.06-1.87-3.06-1.87 0-2.16 1.46-2.16 2.96V20H9.68V8.5h3.24v1.57h.05c.45-.85 1.55-1.74 3.19-1.74 3.41 0 4.04 2.24 4.04 5.16V20z"/></svg>
          </a>
        </div>
      </div>
      <div class="footer-col">
        <h4>Cursos</h4>
        <a href="/cursos.php">Todos os cursos</a>
        <a href="/curso-power-bi.php">Curso completo de Power BI</a>
        <a href="/curso-excel.php">Curso Excel do zero ao avançado (MO-210 e MO-211)</a>
        <a href="/curso-microsoft-fabric.php">Curso Microsoft Fabric (DP-600 e DP-700)</a>
        <a href="/aula-gratis.php">Assistir aula grátis</a>
        <a href="/trilhas/">Trilhas grátis</a>
        <a href="/cursos.php">Matricule-se</a>
        <a href="/login.php">Área do Aluno</a>
      </div>
      <div class="footer-col">
        <h4>Empresa</h4>
        <a href="/sobre.html">Sobre</a>
        <a href="/servicos.html">Serviços</a>
        <a href="/treinamentos.html">Treinamentos</a>
        <a href="/projetos.html">Projetos</a>
        <a href="/blog/">Blog</a>
      </div>
      <div class="footer-col">
        <h4>Contato</h4>
        <a href="mailto:claristonsantos@techsantos.com.br">claristonsantos@techsantos.com.br</a>
        <a href="https://wa.me/5564992905785" target="_blank" rel="noopener">(64) 99290-5785</a>
        <span>Itumbiara-GO</span>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© 2026 TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29 · Simples Nacional</span>
      <a href="/admin/login.php">Login Administrador</a>
    </div>
  </div>
</footer>
<script src="/assets/js/nav.js"></script>
</body>
</html>
