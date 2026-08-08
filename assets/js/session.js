/**
 * OUVIDORIA DIGITAL — session.js  [REFACTOR-02] · v1.0
 *
 * Antes, a lógica de "usuário logado" (ler sessionStorage, montar o botão
 * de logout) estava duplicada em manifestacao.js, minhas-manifestacoes.js
 * e consulta.js, cada uma com uma pequena variação. Este arquivo centraliza
 * o que é comum e adiciona os novos itens de navbar (Meu Perfil / Painel
 * Admin) das versões v3.0 sem precisar reescrever as três páginas do zero.
 *
 * Uso (chamado a partir dos scripts de cada página, depois de montar o
 * botão #navLoginBtn com o nome do usuário):
 *   DWSession.injectNavExtras(usuario);
 *   DWSession.bindLogout(function(){ ... depois de sair ... });
 */
var DWSession = (function () {

  function getUser() {
    try { return JSON.parse(sessionStorage.getItem('dw_user')); }
    catch (e) { return null; }
  }

  function clearLocal() {
    sessionStorage.removeItem('dw_user');
  }

  /* [FEAT-05] Encerra também a sessão do lado do servidor (antes só o
     sessionStorage do navegador era limpo — a sessão PHP continuava viva). */
  function logoutServidor(done) {
    $.ajax({
      url: 'api/auth.php',
      method: 'POST',
      data: { action: 'logout' },
      dataType: 'json',
      complete: function () {
        clearLocal();
        if (typeof done === 'function') done();
      }
    });
  }

  /* Insere "Meu Perfil" (todo usuário logado) e, se for gestor,
     "Painel Admin" — sempre antes do botão de nome/logout.
     [FIX-NAV-01] Também ativa o modo compacto da navbar (fonte/padding
     menores) para todos os itens caberem em uma única linha, já que
     logado a barra ganha itens extras (Meu Perfil, nome, Sair). */
  function injectNavExtras(usuario) {
    if (!usuario) return;

    $('#navLinks').addClass('nav-compact');

    if (!$('#navPerfilBtn').length) {
      $('#navLoginBtn').before(
        '<a id="navPerfilBtn" href="perfil.html" class="nav-extra-link">' +
        '<i class="bi bi-person-gear"></i> Meu Perfil</a>'
      );
    }

    if (usuario.tipo === 'gestor' && !$('#navAdminBtn').length) {
      $('#navLoginBtn').before(
        '<a id="navAdminBtn" href="admin/index.php" class="nav-extra-link nav-extra-admin">' +
        '<i class="bi bi-speedometer2"></i> Painel Admin</a>'
      );
    }
  }

  return {
    getUser: getUser,
    clearLocal: clearLocal,
    logoutServidor: logoutServidor,
    injectNavExtras: injectNavExtras
  };
})();
