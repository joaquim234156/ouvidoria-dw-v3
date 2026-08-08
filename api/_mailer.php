<?php
/**
 * OUVIDORIA DIGITAL — api/_mailer.php  v3.0
 *
 * Envio de e-mail transacional (redefinição de senha, notificações) usando
 * a API SMTP do Gmail, conforme solicitado ("priorizando @gmail.com").
 *
 * POR QUE PHPMailer + SMTP do Gmail (e não a função mail() do PHP)?
 *   - mail() depende de um MTA local (sendmail/postfix) configurado no
 *     servidor, o que raramente funciona em hospedagens compartilhadas e
 *     quase nunca em ambiente de desenvolvimento local (XAMPP/Laragon).
 *   - O Gmail exige autenticação SMTP (usuário + senha de app) e TLS —
 *     PHPMailer lida com handshake, autenticação e formatação MIME de forma
 *     robusta e é o padrão de facto da comunidade PHP para isso.
 *
 * COMO CONFIGURAR (Gmail):
 *   1. Ative a verificação em 2 etapas na conta Google que vai enviar os e-mails.
 *   2. Gere uma "Senha de app" em https://myaccount.google.com/apppasswords
 *      (escolha "Outro" e dê um nome, ex: "Ouvidoria DW").
 *   3. No seu config.php, defina:
 *        define('MAIL_USER', 'sua-conta@gmail.com');
 *        define('MAIL_PASS', 'a senha de app de 16 dígitos, sem espaços');
 *        define('MAIL_FROM', 'sua-conta@gmail.com');
 *        define('MAIL_FROM_NOME', 'Ouvidoria Digital — Dom Walfrido');
 *   NUNCA use a senha normal da conta Google — só a "senha de app".
 *
 * Sem PHPMailer instalado via Composer neste projeto (para funcionar em
 * hospedagens simples sem SSH), a biblioteca já vem vendorizada em
 * api/vendor/phpmailer/ (3 arquivos oficiais do PHPMailer/PHPMailer).
 */

require_once __DIR__ . '/vendor/phpmailer/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Envia um e-mail HTML.
 * @return array ['ok' => bool, 'erro' => string|null]
 */
function enviarEmail($paraEmail, $paraNome, $assunto, $corpoHtml, $corpoTexto = '') {
    if (!defined('MAIL_USER') || MAIL_USER === '' || !defined('MAIL_PASS') || MAIL_PASS === '') {
        $msg = 'MAIL_USER/MAIL_PASS não configurados em config.php';
        error_log('[Ouvidoria] ' . $msg . ' — e-mail NÃO enviado para ' . $paraEmail);
        return array('ok' => false, 'erro' => $msg);
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = defined('MAIL_HOST') ? MAIL_HOST : 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USER;
        $mail->Password   = MAIL_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = defined('MAIL_PORT') ? MAIL_PORT : 587;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 15;

        // [DEBUG-MAIL] Em desenvolvimento, joga o diálogo completo com o
        // servidor SMTP no log de erros — é a forma mais rápida de
        // descobrir POR QUE um e-mail "não chega" (credencial errada,
        // porta bloqueada pelo provedor de hospedagem, etc). Nunca fica
        // ativo em produção (não deve vazar detalhes de infraestrutura).
        if (!defined('APP_ENV') || APP_ENV !== 'production') {
            $mail->SMTPDebug   = 2; // 0=off 1=client 2=client+server
            $mail->Debugoutput = function ($str, $level) {
                error_log('[Ouvidoria][SMTP] ' . trim($str));
            };
        }

        $mail->setFrom(MAIL_FROM, defined('MAIL_FROM_NOME') ? MAIL_FROM_NOME : 'Ouvidoria Digital');
        $mail->addAddress($paraEmail, $paraNome);

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $corpoHtml;
        $mail->AltBody = $corpoTexto !== '' ? $corpoTexto : strip_tags($corpoHtml);

        $mail->send();
        error_log('[Ouvidoria] E-mail enviado com sucesso para ' . $paraEmail);
        return array('ok' => true, 'erro' => null);
    } catch (PHPMailerException $e) {
        error_log('[Ouvidoria] FALHA ao enviar e-mail para ' . $paraEmail . ': ' . $mail->ErrorInfo);
        return array('ok' => false, 'erro' => $mail->ErrorInfo);
    }
}

function templateEmailRedefinirSenha($nome, $linkRedefinicao) {
    $nomeSeguro = htmlspecialchars($nome, ENT_QUOTES, 'UTF-8');
    return '
    <div style="font-family:Poppins,Arial,sans-serif;max-width:520px;margin:0 auto;background:#F8FAFC;padding:32px 24px;border-radius:14px">
      <div style="background:#074027;padding:20px;border-radius:12px;text-align:center;margin-bottom:24px">
        <span style="color:#fff;font-weight:700;font-size:18px">Ouvidoria Digital — Dom Walfrido</span>
      </div>
      <h2 style="color:#1E293B;margin:0 0 12px">Olá, ' . $nomeSeguro . '</h2>
      <p style="color:#475569;line-height:1.6">
        Recebemos uma solicitação para redefinir a senha da sua conta na Ouvidoria Digital.
        Se foi você, clique no botão abaixo para criar uma nova senha. Este link expira em 1 hora.
      </p>
      <div style="text-align:center;margin:28px 0">
        <a href="' . $linkRedefinicao . '"
           style="background:#008542;color:#fff;padding:14px 28px;border-radius:10px;text-decoration:none;font-weight:600;display:inline-block">
           Redefinir minha senha
        </a>
      </div>
      <p style="color:#94A3B8;font-size:13px;line-height:1.5">
        Se você não solicitou isso, pode ignorar este e-mail com segurança — sua senha atual continuará válida.
        Por segurança, nunca compartilhe este link com outras pessoas.
      </p>
    </div>';
}
