/**
 * OUVIDORIA DIGITAL — perfil.js  [FEAT-02] · v1.0
 * Carrega e atualiza os dados do usuário logado (nome, foto, CPF, telefone)
 * e permite trocar a senha. Fala com api/perfil.php.
 */
$(function () {

  var usuario = (window.DWSession && DWSession.getUser) ? DWSession.getUser() : null;
  if (!usuario || !usuario.id) {
    window.location.href = 'login.html';
    return;
  }

  var fotoSelecionadaBase64 = null;

  /* ── Navbar ───────────────────────────────────────── */
  function esc(s) { return $('<span>').text(s || '').html(); }
  $('#navLoginBtn')
    .html('<i class="bi bi-person-circle me-1"></i>' + esc((usuario.nome || '').split(' ')[0]))
    .attr('href', '#')
    .addClass('logado');
  if (!$('#navLogoutBtn').length) {
    $('#navLoginBtn').after(
      '<a id="navLogoutBtn" href="#" ' +
      'style="color:rgba(255,255,255,.55);font-size:.83rem;padding:7px 12px;border-radius:8px;text-decoration:none">' +
      '<i class="bi bi-box-arrow-right"></i> Sair</a>'
    );
    $('#navLogoutBtn').on('click', function (e) {
      e.preventDefault();
      DWSession.logoutServidor(function () { window.location.href = 'manifestacao.html'; });
    });
  }
  DWSession.injectNavExtras(usuario);

  var tipoLabels = {
    aluno: 'Aluno(a)', professor: 'Professor(a)', servidor: 'Servidor(a)',
    responsavel: 'Responsável', comunidade: 'Comunidade', gestor: 'Gestor(a)'
  };

  function maskTelefone(v) {
    return v.replace(/\D/g, '')
      .replace(/(\d{2})(\d)/, '($1) $2')
      .replace(/(\d{5})(\d)/, '$1-$2')
      .slice(0, 15);
  }

  /* ── Carregar perfil atual ──────────────────────────── */
  function carregarPerfil() {
    $.ajax({
      url: 'api/perfil.php', method: 'POST',
      data: { action: 'obter_perfil' }, dataType: 'json',
      success: function (res) {
        if (!res.sucesso) { toast('Não foi possível carregar seu perfil.', 'error'); return; }
        var u = res.usuario;
        $('#inputNome').val(u.nome);
        $('#inputEmailPerfil').val(u.email);
        $('#inputCpf').val(u.cpf ? maskCPF(u.cpf) : '');
        $('#inputTelefone').val(u.telefone ? maskTelefone(u.telefone) : '');
        $('#inputTipo').val(tipoLabels[u.tipo] || u.tipo);
        if (u.foto_perfil) {
          $('#avatarPreview').html('<img src="' + u.foto_perfil + '" alt="Foto de perfil">');
        }
      },
      error: function () { toast('Erro de conexão ao carregar perfil.', 'error'); }
    });
  }
  carregarPerfil();

  /* ── Máscaras ───────────────────────────────────────── */
  $('#inputCpf').on('input', function () { $(this).val(maskCPF($(this).val())); });
  $('#inputTelefone').on('input', function () { $(this).val(maskTelefone($(this).val())); });
  $('input').on('input', function () { $(this).closest('.field-group').removeClass('has-error'); });

  /* ── Preview de nova foto ───────────────────────────── */
  var arquivoFoto = null;
  $('#inputFoto').on('change', function () {
    var file = this.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      toast('A imagem deve ter no máximo 2 MB.', 'error');
      this.value = '';
      return;
    }
    arquivoFoto = file;
    var reader = new FileReader();
    reader.onload = function (e) {
      $('#avatarPreview').html('<img src="' + e.target.result + '" alt="Prévia da foto">');
    };
    reader.readAsDataURL(file);
  });

  /* ── Salvar perfil ──────────────────────────────────── */
  $('#formPerfil').on('submit', function (e) {
    e.preventDefault();

    var nome = $('#inputNome').val().trim();
    var cpf = $('#inputCpf').val().trim();
    var telefone = $('#inputTelefone').val().trim();

    var ok = true;
    if (nome.length < 3) { $('#inputNome').closest('.field-group').addClass('has-error'); ok = false; }
    if (!ok) return;

    var $btn = $('#btnSalvarPerfil');
    btnLoad($btn, true);

    var fd = new FormData();
    fd.append('action', 'atualizar_perfil');
    fd.append('nome', nome);
    fd.append('cpf', cpf);
    fd.append('telefone', telefone);
    if (arquivoFoto) fd.append('foto', arquivoFoto);

    $.ajax({
      url: 'api/perfil.php', method: 'POST',
      data: fd, processData: false, contentType: false, dataType: 'json',
      success: function (res) {
        btnLoad($btn, false);
        if (res.sucesso) {
          toast(res.mensagem || 'Perfil atualizado!', 'success');
          // Mantém sessionStorage sincronizado (nome/foto exibidos na navbar)
          var atual = DWSession.getUser() || {};
          atual.nome = res.usuario.nome;
          atual.foto_perfil = res.usuario.foto_perfil;
          sessionStorage.setItem('dw_user', JSON.stringify(atual));
          $('#navLoginBtn').html('<i class="bi bi-person-circle me-1"></i>' + esc(atual.nome.split(' ')[0]));
        } else {
          toast(res.mensagem || 'Não foi possível salvar.', 'error');
        }
      },
      error: function () {
        btnLoad($btn, false);
        toast('Erro de conexão com o servidor.', 'error');
      }
    });
  });

  /* ── Trocar senha ───────────────────────────────────── */
  $('#toggleAtual').on('click', function () {
    var $i = $('#inputSenhaAtual');
    $i.attr('type', $i.attr('type') === 'password' ? 'text' : 'password');
    $(this).toggleClass('bi-eye bi-eye-slash');
  });
  $('#toggleNova').on('click', function () {
    var $i = $('#inputSenhaNova');
    $i.attr('type', $i.attr('type') === 'password' ? 'text' : 'password');
    $(this).toggleClass('bi-eye bi-eye-slash');
  });

  $('#formSenha').on('submit', function (e) {
    e.preventDefault();
    var atual = $('#inputSenhaAtual').val();
    var nova = $('#inputSenhaNova').val();

    if (nova.length < 8) {
      $('#inputSenhaNova').closest('.field-group').addClass('has-error');
      return;
    }
    $('#inputSenhaNova').closest('.field-group').removeClass('has-error');

    var $btn = $('#btnSalvarSenha');
    btnLoad($btn, true);

    $.ajax({
      url: 'api/perfil.php', method: 'POST',
      data: { action: 'alterar_senha', senha_atual: atual, senha_nova: nova },
      dataType: 'json',
      success: function (res) {
        btnLoad($btn, false);
        if (res.sucesso) {
          toast(res.mensagem || 'Senha alterada com sucesso!', 'success');
          $('#formSenha')[0].reset();
        } else {
          toast(res.mensagem || 'Não foi possível alterar a senha.', 'error');
        }
      },
      error: function () {
        btnLoad($btn, false);
        toast('Erro de conexão com o servidor.', 'error');
      }
    });
  });

  /* ── Hamburger (navbar mobile) ──────────────────────── */
  $('#navHamburger').on('click', function () {
    $('#navLinks').toggleClass('open');
    $(this).find('i').toggleClass('bi-list bi-x');
  });
});
