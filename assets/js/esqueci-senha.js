/**
 * OUVIDORIA DIGITAL — esqueci-senha.js  [FEAT-01]
 * Envia o pedido de redefinição de senha para api/auth.php (action=esqueci_senha).
 */
$(function () {
  function isEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); }

  $('#formEsqueciSenha').on('submit', function (e) {
    e.preventDefault();
    var email = $('#inputEmail').val().trim();

    if (!isEmail(email)) {
      $('#fgEmail').addClass('has-error');
      return;
    }
    $('#fgEmail').removeClass('has-error');

    var $btn = $('#btnEnviar');
    btnLoad($btn, true);

    $.ajax({
      url: 'api/auth.php',
      method: 'POST',
      data: { action: 'esqueci_senha', email: email },
      dataType: 'json',
      success: function (res) {
        btnLoad($btn, false);
        if (res.sucesso) {
          $('#formEsqueciSenha').hide();
          $('#successBox').fadeIn(200);

          // [DEBUG-MAIL] Só vem preenchido em ambiente de desenvolvimento
          // (config.php com APP_ENV != 'production'). Ajuda a descobrir na
          // hora por que o e-mail não chegou, sem precisar abrir logs.
          if (res.debug_mail) {
            console.log('[Ouvidoria] Diagnóstico do envio de e-mail:', res.debug_mail);
            if (res.debug_mail.tentativa_envio && res.debug_mail.envio_ok === false) {
              toast('DEV: e-mail não configurado ou falhou ao enviar — veja o console (F12) e logs/php-error.log. Erro: ' + res.debug_mail.erro_smtp, 'error', 8000);
            } else if (!res.debug_mail.mail_user_configurado) {
              toast('DEV: MAIL_USER/MAIL_PASS não configurados em config.php — nenhum e-mail será enviado até isso ser preenchido.', 'warning', 8000);
            }
          }
        } else {
          toast(res.mensagem || 'Não foi possível processar o pedido.', 'error');
        }
      },
      error: function () {
        btnLoad($btn, false);
        toast('Erro de conexão. Verifique o servidor.', 'error');
      }
    });
  });

  $('#inputEmail').on('input', function () { $('#fgEmail').removeClass('has-error'); });
});
