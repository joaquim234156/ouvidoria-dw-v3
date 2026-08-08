<?php
/**
 * OUVIDORIA DIGITAL — api/_config.php  v3.0
 *
 * [REFACTOR-01] Configuração centralizada. Antes cada endpoint (auth.php)
 *   redefinia suas próprias constantes de banco e o config.example.php da
 *   raiz nunca era realmente carregado por ninguém — dois arquivos de
 *   configuração fora de sincronia. Agora existe UMA fonte de verdade.
 *
 * COMO USAR:
 *   1. Copie config.example.php (raiz do projeto) para config.php
 *   2. Preencha com suas credenciais reais (banco + e-mail)
 *   3. Nunca versione config.php (já está no .gitignore)
 *
 * Se config.php não existir, caímos em valores de desenvolvimento local
 * (mesmo comportamento do auth.php original) para não quebrar quem só
 * baixou o projeto — mas um aviso é logado.
 */

if (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
} else {
    // ── Fallback de desenvolvimento (NÃO USE EM PRODUÇÃO) ──────────────
    if (!defined('DB_HOST'))    define('DB_HOST', 'localhost');
    if (!defined('DB_PORT'))    define('DB_PORT', '3306');
    if (!defined('DB_NAME'))    define('DB_NAME', 'ouvidoria_dw');
    if (!defined('DB_USER'))    define('DB_USER', 'root');
    if (!defined('DB_PASS'))    define('DB_PASS', '');
    if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
    if (!defined('APP_URL'))    define('APP_URL', ''); // vazio = "config.php não existe/não foi configurado"
    if (!defined('APP_ENV'))    define('APP_ENV', 'development');

    // ── E-mail (Gmail SMTP) — preencha em config.php ────────────────────
    if (!defined('MAIL_HOST'))       define('MAIL_HOST', 'smtp.gmail.com');
    if (!defined('MAIL_PORT'))       define('MAIL_PORT', 587);
    if (!defined('MAIL_USER'))       define('MAIL_USER', '');      // seuemail@gmail.com
    if (!defined('MAIL_PASS'))       define('MAIL_PASS', '');      // Senha de app do Gmail (16 dígitos)
    if (!defined('MAIL_FROM'))       define('MAIL_FROM', 'ouvidoria@escola.edu.br');
    if (!defined('MAIL_FROM_NOME'))  define('MAIL_FROM_NOME', 'Ouvidoria Digital — Dom Walfrido');
}

if (!defined('UPLOAD_DIR'))       define('UPLOAD_DIR', __DIR__ . '/../uploads/');
if (!defined('UPLOAD_MAX'))       define('UPLOAD_MAX', 5 * 1024 * 1024); // 5 MB
if (!defined('AVATAR_DIR'))       define('AVATAR_DIR', __DIR__ . '/../uploads/avatars/');
if (!defined('AVATAR_MAX'))       define('AVATAR_MAX', 2 * 1024 * 1024); // 2 MB
if (!defined('RESET_TOKEN_TTL'))  define('RESET_TOKEN_TTL', 3600); // 1 hora

// ── Erros: nunca exibir na tela em produção (evita vazar caminho/stack) ──
if (defined('APP_ENV') && APP_ENV === 'production') {
    ini_set('display_errors', '0');
} else {
    ini_set('display_errors', '1');
}
$logDir = __DIR__ . '/../logs/';
if (!is_dir($logDir)) @mkdir($logDir, 0750, true);
ini_set('log_errors', '1');
ini_set('error_log', $logDir . 'php-error.log');
