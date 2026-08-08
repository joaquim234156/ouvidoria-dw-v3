<?php
/**
 * OUVIDORIA DIGITAL — admin/index.php  [FEAT-04] · v1.0
 *
 * ═══════════════════════════════════════════════════════════════════
 * COMO FUNCIONA A "ÁREA DO DESENVOLVEDOR" (leia isto antes de tudo)
 * ═══════════════════════════════════════════════════════════════════
 *
 * Você pediu para ensinarmos como fazer "quando eu colocar login x eu ir
 * para a área de desenvolvedor". Vale explicar por que isso NÃO é feito
 * com um usuário/senha mágico tipo "x", e qual é a forma correta — que é
 * exatamente o que este arquivo faz:
 *
 *   ❌ ERRADO (o que várias pessoas tentam fazer):
 *      "if ($usuario == 'admin' && $senha == 'x') { mostra painel; }"
 *      Isso cria uma segunda porta de entrada, sem hash de senha, sem
 *      auditoria, geralmente sem HTTPS obrigatório — é a forma nº1 de
 *      sites de escola/prefeitura serem invadidos. Ferramentas automáticas
 *      varrem a internet inteira testando exatamente esse tipo de login.
 *
 *   ✅ CORRETO (implementado aqui):
 *      1. Não existe login separado para admin. A pessoa faz o MESMO login
 *         normal (login.html → api/auth.php → tabela `usuarios`).
 *      2. Cada usuário tem uma coluna `tipo` no banco (aluno, professor,
 *         gestor, etc). Só quem tem tipo = 'gestor' é administrador.
 *      3. Depois do login, o JavaScript da navbar (session.js) verifica
 *         usuario.tipo — se for 'gestor', mostra o link "Painel Admin".
 *         Mas isso é só uma questão de UX (esconder o link de quem não
 *         precisa dele) — NÃO é segurança de verdade, porque qualquer
 *         pessoa pode digitar a URL admin/index.php direto na barra de
 *         endereço.
 *      4. A segurança de verdade está AQUI, no servidor: este arquivo,
 *         antes de renderizar qualquer HTML, chama requireGestor() —
 *         que olha a sessão PHP (não algo que o navegador possa forjar)
 *         e só deixa passar quem: (a) está logado E (b) tem tipo='gestor'
 *         no banco. Se falhar qualquer uma das duas, a pessoa é
 *         redirecionada para o login, e nem uma linha do HTML do painel
 *         chega a ser enviada.
 *      5. Toda ação de dados (api/admin.php) repete essa mesma checagem
 *         de forma independente — então mesmo que alguém descobrisse um
 *         jeito de ver esta página, não conseguiria buscar dados reais.
 *
 * COMO VIRAR GESTOR (primeira vez):
 *   Cadastre-se normalmente pela tela de cadastro e depois rode no banco:
 *     UPDATE usuarios SET tipo = 'gestor' WHERE email = 'seuemail@escola.edu.br';
 *   Da próxima vez que essa pessoa fizer login, o link "Painel Admin"
 *   aparece na navbar e ela pode acessar esta página normalmente.
 * ═══════════════════════════════════════════════════════════════════
 */

require_once __DIR__ . '/../api/_helpers.php';

$usuario = currentUser();
if (!$usuario) {
    header('Location: ../login.html');
    exit;
}
if ($usuario['tipo'] !== 'gestor') {
    // Usuário autenticado, mas sem permissão — manda para a home, não para
    // o login (repetir o login não vai mudar o tipo dele no banco).
    header('Location: ../manifestacao.html');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Painel do Desenvolvedor — Ouvidoria Digital</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../assets/css/style.css">
  <link rel="stylesheet" href="../assets/css/manifestacao.css">
  <link rel="stylesheet" href="admin.css">
</head>
<body>

  <nav class="home-nav" id="homeNav">
    <div class="nav-inner">
      <a href="../manifestacao.html" class="nav-logo-wrap">
        <img src="../assets/img/logo2 (2).jpeg" alt="Logo EEEP Dom Walfrido" class="nav-logo-img">
        <div class="nav-logo-text">
          <strong>Ouvidoria Digital</strong>
          <span>Painel do Desenvolvedor</span>
        </div>
      </a>
      <div class="nav-links" id="navLinks">
        <a href="../manifestacao.html">Site Público</a>
        <a href="#" class="nav-extra-admin" style="border-radius:8px" id="navSairAdmin">
          <i class="bi bi-box-arrow-right me-1"></i>Sair
        </a>
      </div>
      <button class="nav-hamburger" id="navHamburger" aria-label="Menu">
        <i class="bi bi-list"></i>
      </button>
    </div>
  </nav>

  <div class="painel-header">
    <h1><i class="bi bi-speedometer2 me-2"></i>Painel do Desenvolvedor</h1>
    <p>Olá, <?php echo htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8'); ?> — visão geral da Ouvidoria Digital em tempo real.</p>
  </div>

  <div class="admin-wrap">

    <!-- ── CARDS DE RESUMO ─────────────────────────────── -->
    <div class="admin-cards" id="adminCards">
      <div class="admin-card"><div class="ac-icon" style="background:var(--green-soft);color:var(--green)"><i class="bi bi-inbox-fill"></i></div><div><div class="ac-num" id="cardTotal">—</div><div class="ac-label">Total de manifestações</div></div></div>
      <div class="admin-card"><div class="ac-icon" style="background:var(--orange-soft);color:var(--orange)"><i class="bi bi-hourglass-split"></i></div><div><div class="ac-num" id="cardPendentes">—</div><div class="ac-label">Pendentes + em análise</div></div></div>
      <div class="admin-card"><div class="ac-icon" style="background:rgba(34,197,94,.1);color:#22c55e"><i class="bi bi-check-circle-fill"></i></div><div><div class="ac-num" id="cardResolvidas">—</div><div class="ac-label">Resolvidas</div></div></div>
      <div class="admin-card"><div class="ac-icon" style="background:rgba(220,38,38,.09);color:#dc2626"><i class="bi bi-exclamation-triangle-fill"></i></div><div><div class="ac-num" id="cardUrgentes">—</div><div class="ac-label">Urgentes</div></div></div>
      <div class="admin-card"><div class="ac-icon" style="background:rgba(100,116,139,.1);color:#64748B"><i class="bi bi-clock-history"></i></div><div><div class="ac-num" id="cardTempoMedio">—</div><div class="ac-label">Tempo médio de resolução</div></div></div>
      <div class="admin-card"><div class="ac-icon" style="background:rgba(0,133,66,.09);color:var(--green)"><i class="bi bi-people-fill"></i></div><div><div class="ac-num" id="cardUsuarios">—</div><div class="ac-label">Usuários cadastrados</div></div></div>
    </div>

    <!-- ── GRÁFICOS ─────────────────────────────────────── -->
    <div class="admin-charts-grid">
      <div class="admin-chart-card">
        <h3><i class="bi bi-pie-chart-fill me-2"></i>Distribuição por status</h3>
        <canvas id="chartStatus"></canvas>
      </div>
      <div class="admin-chart-card">
        <h3><i class="bi bi-bar-chart-fill me-2"></i>Manifestações por categoria</h3>
        <canvas id="chartCategoria"></canvas>
      </div>
      <div class="admin-chart-card admin-chart-wide">
        <h3><i class="bi bi-graph-up me-2"></i>Evolução mensal (últimos 6 meses)</h3>
        <canvas id="chartEvolucao"></canvas>
      </div>
    </div>

    <!-- ── PERGUNTAS MAIS FEITAS AO CHAT BOT ────────────── -->
    <div class="admin-chart-card" id="topPerguntasCard" style="display:none">
      <h3><i class="bi bi-robot me-2"></i>Perguntas mais feitas ao chat bot</h3>
      <ul class="top-perguntas-list" id="topPerguntasList"></ul>
    </div>

    <!-- ── LISTA DE MANIFESTAÇÕES (gestão) ──────────────── -->
    <div class="admin-table-card">
      <div class="admin-table-head">
        <h3><i class="bi bi-list-check me-2"></i>Gerenciar manifestações</h3>
        <select id="filtroStatus">
          <option value="">Todos os status</option>
          <option value="pendente">Pendente</option>
          <option value="em_analise">Em análise</option>
          <option value="resolvido">Resolvido</option>
          <option value="arquivado">Arquivado</option>
        </select>
      </div>
      <div class="table-responsive">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Protocolo</th><th>Assunto</th><th>Categoria</th>
              <th>Solicitante</th><th>Status</th><th>Data</th><th></th>
            </tr>
          </thead>
          <tbody id="tbodyManifestacoes">
            <tr><td colspan="7" class="text-center text-muted py-4">Carregando...</td></tr>
          </tbody>
        </table>
      </div>
      <div class="admin-pagination" id="adminPagination"></div>
    </div>

  </div>

  <!-- ── MODAL: RESPONDER MANIFESTAÇÃO ───────────────────── -->
  <div class="admin-modal-overlay" id="modalOverlay">
    <div class="admin-modal">
      <div class="admin-modal-head">
        <h4>Atualizar manifestação</h4>
        <i class="bi bi-x-lg" id="modalClose"></i>
      </div>
      <div class="admin-modal-body">
        <p class="modal-protocolo" id="modalProtocolo"></p>
        <div class="field-group">
          <label>Status</label>
          <div class="input-wrap no-icon">
            <select id="modalStatus">
              <option value="pendente">Pendente</option>
              <option value="em_analise">Em análise</option>
              <option value="resolvido">Resolvido</option>
              <option value="arquivado">Arquivado</option>
            </select>
          </div>
        </div>
        <div class="field-group">
          <label>Resposta oficial</label>
          <div class="input-wrap no-icon">
            <textarea id="modalResposta" rows="4" placeholder="Escreva a resposta que será exibida na consulta de protocolo..."></textarea>
          </div>
        </div>
        <button class="btn-dw btn-dw-primary w-full" id="btnSalvarModal">
          <span class="btn-text"><i class="bi bi-check-circle me-2"></i>Salvar</span>
          <span class="btn-spinner"></span>
        </button>
      </div>
    </div>
  </div>

  <div class="dw-toast-container" id="toastContainer"></div>

  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script src="../assets/js/script.js"></script>
  <script src="admin.js"></script>
</body>
</html>
