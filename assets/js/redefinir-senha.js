/**
 * OUVIDORIA DIGITAL — redefinir-senha.js  [FEAT-01]
 * Lê token+uid da URL e envia a nova senha para api/auth.php (action=redefinir_senha).
 * Reaproveita toast(), btnLoad() e a lógica de força de senha de script.js.
 */
$(function () {
  var params = new URLSearchParams(window.location.search);
  var token  = params.get('token');
  var uid    = params.get('uid');

  if (!token || !uid) {
    $('#formWrap').hide();
    $('#tokenInvalidoBox').show();
    return;
  }

  $('#toggleSenha1').on('click', function () {
    var $i = $('#inputSenha');
    $i.attr('type', $i.attr('type') === 'password' ? 'text' : 'password');
    $(this).toggleClass('bi-eye bi-eye-slash');
  });
  $('#toggleSenha2').on('click', function () {
    var $i = $('#inputConfirma');
    $i.attr('type', $i.attr('type') === 'password' ? 'text' : 'password');
    $(this).toggleClass('bi-eye bi-eye-slash');
  });

  $('#inputSenha').on('input', function () {
    atualizarForcaSenha($(this).val());
    $('#fgSenha').removeClass('has-error');
  });
  $('#inputConfirma').on('input', function () { $('#fgConfirma').removeClass('has-error'); });

  $('#formRedefinirSenha').on('submit', function (e) {
    e.preventDefault();
    var senha    = $('#inputSenha').val();
    var confirma = $('#inputConfirma').val();

    var erro = false;
    if (senha.length < 8) { $('#fgSenha').addClass('has-error'); erro = true; }
    if (senha !== confirma) { $('#fgConfirma').addClass('has-error'); erro = true; }
    if (erro) return;

    var $btn = $('#btnRedefinir');
    btnLoad($btn, true);

    $.ajax({
      url: 'api/auth.php',
      method: 'POST',
      data: { action: 'redefinir_senha', token: token, uid: uid, senha: senha },
      dataType: 'json',
      success: function (res) {
        btnLoad($btn, false);
        if (res.sucesso) {
          toast(res.mensagem || 'Senha redefinida com sucesso!', 'success');
          setTimeout(function () { window.location.href = 'login.html'; }, 1800);
        } else {
          toast(res.mensagem || 'Não foi possível redefinir a senha.', 'error');
        }
      },
      error: function () {
        btnLoad($btn, false);
        toast('Erro de conexão. Verifique o servidor.', 'error');
      }
    });
  });
});
