<?php
/**
 * OUVIDORIA DIGITAL — Configuração do Servidor  v3.0
 *
 * [BUG-16] Credenciais de banco fora do código-fonte e do controle de versão.
 * [REFACTOR-01] Este arquivo agora é REALMENTE carregado (por api/_config.php).
 *
 * INSTRUÇÕES:
 *   1. Copie este arquivo para config.php  (mesma pasta, raiz do projeto)
 *   2. Preencha com suas credenciais reais
 *   3. Certifique-se que config.php está listado no .gitignore
 *      (nunca versione credenciais reais)
 */

// ── Banco de dados ─────────────────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_PORT',    '3306');
define('DB_NAME',    'ouvidoria_dw');
define('DB_USER',    'seu_usuario');
define('DB_PASS',    'sua_senha_aqui');
define('DB_CHARSET', 'utf8mb4');

// ── Aplicação ──────────────────────────────────────────────────────
// [IMPORTANTE PARA TESTES NO LOCALHOST] Coloque aqui o endereço EXATO que
// você usa no navegador para abrir o projeto — sem barra no final. Esse
// valor é usado para montar o link clicável dentro do e-mail de
// redefinição de senha, então precisa bater com a URL real:
//   - Se o projeto está na raiz do localhost:   'http://localhost'
//   - Se está numa subpasta (ex: XAMPP htdocs): 'http://localhost/ouvidoria-dw'
//   - Em produção:                              'https://seudominio.com.br'
define('APP_URL',  'http://localhost/ouvidoria-dw'); // troque pela sua URL real
// [IMPORTANTE] Comece em 'development' para ver os diagnósticos de e-mail
// (console do navegador + logs/php-error.log). Troque para 'production'
// só quando o site for para o ar de verdade — em produção os detalhes de
// erro do SMTP deixam de aparecer na resposta da API (por segurança).
define('APP_ENV',  'development');               // 'development' | 'production'

// ── E-mail — "Esqueci minha senha" via Gmail SMTP [FEAT-01] ─────────
// 1. Ative a verificação em 2 etapas na conta Google remetente.
// 2. Gere uma "Senha de app" em https://myaccount.google.com/apppasswords
// 3. NUNCA use a senha normal da conta — só a senha de app (16 dígitos).
define('MAIL_HOST',      'smtp.gmail.com');
define('MAIL_PORT',      587);
define('MAIL_USER',      'sua-conta@gmail.com');       // conta Gmail que envia os e-mails
define('MAIL_PASS',      'xxxx xxxx xxxx xxxx');        // senha de app do Gmail (sem espaços)
define('MAIL_FROM',      'sua-conta@gmail.com');
define('MAIL_FROM_NOME', 'Ouvidoria Digital — Dom Walfrido');

// ── Chat Bot com IA (opcional) [FEAT-03] ─────────────────────────────
// Deixe CHATBOT_AI_ATIVO como false para usar só o motor local de FAQ
// (funciona sem custo, sem internet e sem chave de API nenhuma).
// Para ligar uma IA de verdade, defina true e preencha URL/chave de um
// provedor compatível com o formato OpenAI Chat Completions.
define('CHATBOT_AI_ATIVO', false);
define('CHATBOT_AI_URL',   'https://api.openai.com/v1/chat/completions');
define('CHATBOT_AI_KEY',   ''); // sua chave de API
define('CHATBOT_AI_MODEL', 'gpt-4o-mini');

// ── Uploads ────────────────────────────────────────────────────────
// Caminhos absolutos para os diretórios de upload (fora do webroot é mais seguro,
// mas para manter a compatibilidade com o restante do projeto usamos uma
// pasta /uploads dentro da raiz, protegida por .htaccess — veja uploads/.htaccess)
define('UPLOAD_DIR',  __DIR__ . '/uploads/');
define('UPLOAD_MAX',  5 * 1024 * 1024); // 5 MB — anexos de manifestação
define('AVATAR_DIR',  __DIR__ . '/uploads/avatars/');
define('AVATAR_MAX',  2 * 1024 * 1024); // 2 MB — fotos de perfil

// ── Segurança ──────────────────────────────────────────────────────
define('RESET_TOKEN_TTL', 3600); // validade do link de redefinição de senha (segundos)
