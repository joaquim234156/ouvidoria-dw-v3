<?php
/**
 * OUVIDORIA DIGITAL — EEEP Dom Walfrido Teixeira Vieira
 * api/auth.php  v3.0
 *
 * NOVIDADES v3.0:
 *   [FEAT-01] "Esqueci minha senha": handleEsqueciSenha() + handleRedefinirSenha()
 *             — gera token de uso único, envia link por e-mail (Gmail SMTP via
 *             api/_mailer.php) e nunca revela se o e-mail existe ou não na base
 *             (evita enumeração de usuários).
 *   [FEAT-05] handleLogout() — antes o "logout" só limpava o sessionStorage no
 *             navegador; a sessão PHP no servidor continuava viva. Agora
 *             destruímos a sessão do lado do servidor também.
 *
 * REFATORAÇÃO v3.0:
 *   Config, conexão PDO e helpers (sanitize/post/resposta) foram extraídos
 *   para api/_config.php, api/_db.php e api/_helpers.php e agora são
 *   reaproveitados por todos os módulos da API (auth, perfil, chatbot, admin).
 *   [SEC-01] Endpoints autenticados passaram a usar $_SESSION['user_id'] em
 *   vez de confiar no user_id enviado pelo cliente (ver api/_helpers.php).
 *
 * CORREÇÕES DE VERSÕES ANTERIORES MANTIDAS:
 *   [BUG-04] random_int() + retry anti-colisão de protocolo
 *   [BUG-12] sigilo com fallback para 'nao'
 *   [BUG-15] Upload com validação MIME real
 *   [BUG-18] criado_em preenchido explicitamente via PHP
 *   [BUG-19] Roteador com switch/case (compatível com PHP 5.6+)
 *   [SR-04]  Validação de CPF com dígitos verificadores
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_mailer.php';

// CORS restrito à própria aplicação quando APP_URL estiver configurada
if (defined('APP_URL') && APP_URL !== '') {
    header('Access-Control-Allow-Origin: ' . APP_URL);
} else {
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

/* [SR-04] Validação de CPF com dígitos verificadores */
function validarCPF($cpf) {
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
    for ($t = 9; $t <= 10; $t++) {
        $d = 0;
        for ($c = 0; $c < $t; $c++) $d += $cpf[$c] * ($t + 1 - $c);
        if ($cpf[$t] != ((10 * $d % 11) % 10)) return false;
    }
    return true;
}

/* [BUG-04] Protocolo seguro com random_int() + retry anti-colisão */
function gerarProtocolo($pdo) {
    for ($i = 0; $i < 10; $i++) {
        $num   = str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $proto = '#DW-' . date('Y') . '-' . $num;
        $stmt  = $pdo->prepare('SELECT 1 FROM manifestacoes WHERE protocolo = ? LIMIT 1');
        $stmt->execute(array($proto));
        if (!$stmt->fetch()) return $proto;
    }
    return '#DW-' . date('Y') . '-' . date('His') . random_int(0, 9);
}

/* [BUG-15] Upload seguro de anexo */
function processarAnexo() {
    if (empty($_FILES['anexo']['tmp_name'])) return null;

    $file    = $_FILES['anexo'];
    $allowed = array('image/jpeg', 'image/png', 'image/gif', 'application/pdf');
    $finfo   = finfo_open(FILEINFO_MIME_TYPE);
    $mime    = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed, true)) return null;
    if ($file['size'] > UPLOAD_MAX)       return null;

    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0750, true);

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
    $safeName = bin2hex(random_bytes(16)) . '.' . strtolower($ext);
    $dest     = UPLOAD_DIR . $safeName;

    return move_uploaded_file($file['tmp_name'], $dest) ? 'uploads/' . $safeName : null;
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: LOGIN
   ══════════════════════════════════════════════════════════ */
function handleLogin() {
    $email = post('email');
    $senha = postRaw('senha', '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        resposta(array('sucesso' => false, 'mensagem' => 'E-mail inválido.'));
    if (empty($senha))
        resposta(array('sucesso' => false, 'mensagem' => 'Senha obrigatória.'));

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare('SELECT id, nome, email, senha_hash, tipo, foto_perfil, ativo FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->execute(array($email));
        $user = $stmt->fetch();

        if (!$user)
            resposta(array('sucesso' => false, 'nao_encontrado' => true, 'mensagem' => 'E-mail não cadastrado.'));

        if (!password_verify($senha, $user['senha_hash']))
            resposta(array('sucesso' => false, 'mensagem' => 'Senha incorreta.'));

        if ((int) $user['ativo'] !== 1)
            resposta(array('sucesso' => false, 'mensagem' => 'Conta desativada. Procure a equipe gestora.'));

        // Evita session fixation: gera novo ID de sessão a cada login
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];

        auditoria('login', 'usuarios', $user['id']);

        resposta(array('sucesso' => true, 'usuario' => array(
            'id'          => $user['id'],
            'nome'        => $user['nome'],
            'email'       => $user['email'],
            'tipo'        => $user['tipo'],
            'foto_perfil' => $user['foto_perfil'],
        )));

    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro interno. Tente novamente.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: LOGOUT  [FEAT-05]
   ══════════════════════════════════════════════════════════ */
function handleLogout() {
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    resposta(array('sucesso' => true));
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: CADASTRO
   ══════════════════════════════════════════════════════════ */
function handleCadastro() {
    $nome  = post('nome');
    $email = post('email');
    $cpf   = post('cpf');
    $tipo  = post('tipo');
    $senha = postRaw('senha', '');

    $tiposValidos = array('aluno', 'professor', 'servidor', 'responsavel', 'comunidade');
    if (!in_array($tipo, $tiposValidos, true)) $tipo = 'comunidade';

    if (empty($nome) || strlen($nome) < 3)
        resposta(array('sucesso' => false, 'mensagem' => 'Nome inválido.'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        resposta(array('sucesso' => false, 'mensagem' => 'E-mail inválido.'));
    if (strlen($senha) < 8)
        resposta(array('sucesso' => false, 'mensagem' => 'Senha deve ter no mínimo 8 caracteres.'));

    if (!empty($cpf) && !validarCPF($cpf))
        resposta(array('sucesso' => false, 'mensagem' => 'CPF inválido.'));

    $hash      = password_hash($senha, PASSWORD_BCRYPT, array('cost' => 12));
    $criado_em = date('Y-m-d H:i:s');

    try {
        $pdo   = conectar();
        $check = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
        $check->execute(array($email));
        if ($check->fetch())
            resposta(array('sucesso' => false, 'email_duplicado' => true, 'mensagem' => 'Este e-mail já está cadastrado.'));

        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (nome, email, cpf, tipo, senha_hash, criado_em)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute(array($nome, $email, $cpf ? $cpf : null, $tipo, $hash, $criado_em));
        $newId = $pdo->lastInsertId();

        session_regenerate_id(true);
        $_SESSION['user_id'] = $newId;

        auditoria('cadastro', 'usuarios', $newId);

        resposta(array('sucesso' => true, 'usuario' => array(
            'id'          => $newId,
            'nome'        => $nome,
            'email'       => $email,
            'tipo'        => $tipo,
            'foto_perfil' => null,
        )));

    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao salvar. Tente novamente.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: ESQUECI MINHA SENHA  [FEAT-01]
   Gera um token de uso único (hash armazenado, valor puro só no e-mail),
   válido por RESET_TOKEN_TTL segundos, e envia o link por e-mail.
   ══════════════════════════════════════════════════════════ */
function handleEsqueciSenha() {
    $email = post('email');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        resposta(array('sucesso' => false, 'mensagem' => 'Informe um e-mail válido.'));

    // Anti-flood: no máximo 3 pedidos a cada 10 minutos por sessão/navegador
    if (!rateLimit('esqueci_senha', 3, 600))
        resposta(array('sucesso' => false, 'mensagem' => 'Muitas tentativas. Aguarde alguns minutos e tente novamente.'));

    // Resposta é SEMPRE genérica — não revela se o e-mail existe (evita enumeração)
    $respostaGenerica = array(
        'sucesso'  => true,
        'mensagem' => 'Se este e-mail estiver cadastrado, enviamos um link de redefinição de senha para ele.',
    );

    // [DEBUG-MAIL] Só preenchido/exibido fora de produção — ajuda a
    // descobrir na hora por que um e-mail "não chega" sem precisar abrir
    // logs. Em produção este bloco nunca é anexado à resposta.
    $debugMail = array(
        'mail_user_configurado' => defined('MAIL_USER') && MAIL_USER !== '',
        'tentativa_envio'       => false,
        'envio_ok'              => null,
        'erro_smtp'             => null,
    );
    $emDev = !defined('APP_ENV') || APP_ENV !== 'production';

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare('SELECT id, nome, email FROM usuarios WHERE email = ? AND ativo = 1 LIMIT 1');
        $stmt->execute(array($email));
        $user = $stmt->fetch();

        if (!$user) {
            if ($emDev) $respostaGenerica['debug_mail'] = $debugMail + array('obs' => 'E-mail não encontrado na base — nenhum envio foi tentado.');
            resposta($respostaGenerica);
        }

        $tokenPuro = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $tokenPuro);
        $expiraEm  = date('Y-m-d H:i:s', time() + RESET_TOKEN_TTL);

        // Invalida tokens anteriores ainda não usados desse usuário
        $pdo->prepare('UPDATE password_resets SET usado = 1 WHERE user_id = ? AND usado = 0')
            ->execute(array($user['id']));

        $ins = $pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expira_em, criado_em)
             VALUES (?, ?, ?, ?)'
        );
        $ins->execute(array($user['id'], $tokenHash, $expiraEm, date('Y-m-d H:i:s')));

        $baseUrl = (defined('APP_URL') && APP_URL !== '') ? rtrim(APP_URL, '/') : '';
        $link = $baseUrl . '/redefinir-senha.html?token=' . $tokenPuro . '&uid=' . $user['id'];

        $corpo = templateEmailRedefinirSenha($user['nome'], $link);
        $resultadoEnvio = enviarEmail($user['email'], $user['nome'], 'Redefinição de senha — Ouvidoria Digital', $corpo);

        $debugMail['tentativa_envio'] = true;
        $debugMail['envio_ok']        = $resultadoEnvio['ok'];
        $debugMail['erro_smtp']       = $resultadoEnvio['erro'];

        auditoria('esqueci_senha_solicitado', 'usuarios', $user['id']);

        if ($emDev) $respostaGenerica['debug_mail'] = $debugMail;
        resposta($respostaGenerica);

    } catch (PDOException $e) {
        if ($emDev) $respostaGenerica['debug_mail'] = $debugMail + array('obs' => 'Erro de banco: ' . $e->getMessage());
        resposta($respostaGenerica);
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: REDEFINIR SENHA (via token recebido por e-mail)  [FEAT-01]
   ══════════════════════════════════════════════════════════ */
function handleRedefinirSenha() {
    $uid       = (int) postRaw('uid', 0);
    $tokenPuro = postRaw('token', '');
    $novaSenha = postRaw('senha', '');

    if (!$uid || empty($tokenPuro))
        resposta(array('sucesso' => false, 'mensagem' => 'Link de redefinição inválido.'));
    if (strlen($novaSenha) < 8)
        resposta(array('sucesso' => false, 'mensagem' => 'A nova senha deve ter no mínimo 8 caracteres.'));

    $tokenHash = hash('sha256', $tokenPuro);

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'SELECT id FROM password_resets
             WHERE user_id = ? AND token_hash = ? AND usado = 0 AND expira_em >= ?
             LIMIT 1'
        );
        $stmt->execute(array($uid, $tokenHash, date('Y-m-d H:i:s')));
        $reset = $stmt->fetch();

        if (!$reset)
            resposta(array('sucesso' => false, 'mensagem' => 'Este link expirou ou já foi utilizado. Solicite um novo.'));

        $hash = password_hash($novaSenha, PASSWORD_BCRYPT, array('cost' => 12));

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute(array($hash, $uid));
        $pdo->prepare('UPDATE password_resets SET usado = 1 WHERE id = ?')->execute(array($reset['id']));
        $pdo->prepare('UPDATE password_resets SET usado = 1 WHERE user_id = ? AND usado = 0')->execute(array($uid));
        $pdo->commit();

        auditoria('senha_redefinida', 'usuarios', $uid);

        resposta(array('sucesso' => true, 'mensagem' => 'Senha redefinida com sucesso! Você já pode entrar com a nova senha.'));

    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao redefinir senha. Tente novamente.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: STATS DO USUÁRIO  [SEC-01] agora via sessão, não via POST
   ══════════════════════════════════════════════════════════ */
function handleStats() {
    $userId = currentUserId();
    if (!$userId) resposta(array('sucesso' => false));

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status IN ("pendente","em_analise") THEN 1 ELSE 0 END) AS pendentes,
                SUM(CASE WHEN status = "resolvido" THEN 1 ELSE 0 END) AS resolvidas
             FROM manifestacoes WHERE user_id = ?'
        );
        $stmt->execute(array($userId));
        $row = $stmt->fetch();
        resposta(array(
            'sucesso'    => true,
            'total'      => (int)(isset($row['total'])      ? $row['total']      : 0),
            'pendentes'  => (int)(isset($row['pendentes'])  ? $row['pendentes']  : 0),
            'resolvidas' => (int)(isset($row['resolvidas']) ? $row['resolvidas'] : 0),
        ));
    } catch (PDOException $e) {
        resposta(array('sucesso' => false));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: STATS PÚBLICAS (homepage)
   ══════════════════════════════════════════════════════════ */
function handleStatsPublicas() {
    try {
        $pdo  = conectar();
        $stmt = $pdo->query(
            'SELECT COUNT(*) AS total,
                SUM(status = "resolvido") AS resolvidas,
                SUM(status IN ("pendente","em_analise")) AS pendentes
             FROM manifestacoes'
        );
        $row        = $stmt->fetch();
        $total      = (int)(isset($row['total'])      ? $row['total']      : 0);
        $resolvidas = (int)(isset($row['resolvidas']) ? $row['resolvidas'] : 0);
        resposta(array(
            'sucesso'    => true,
            'total'      => $total,
            'resolvidas' => $resolvidas,
            'pct'        => $total > 0 ? round(($resolvidas / $total) * 100) : 0,
        ));
    } catch (PDOException $e) {
        resposta(array('sucesso' => false));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: NOVA MANIFESTAÇÃO  [SEC-01] user_id vem da sessão quando não anônimo
   ══════════════════════════════════════════════════════════ */
function handleManifestacao() {
    $userId    = currentUserId();
    $anonimo   = post('anonimo') === '1';
    $categoria = post('categoria');
    $urgencia  = post('urgencia');
    $sigilo    = post('sigilo') ? post('sigilo') : 'nao';
    $assunto   = post('assunto');
    $descricao = post('descricao');

    if (empty($categoria) || empty($assunto) || strlen($descricao) < 20)
        resposta(array('sucesso' => false, 'mensagem' => 'Dados incompletos.'));

    $criado_em = date('Y-m-d H:i:s');

    try {
        $pdo       = conectar();
        $protocolo = gerarProtocolo($pdo);
        $anexoPath = processarAnexo();

        $stmt = $pdo->prepare(
            'INSERT INTO manifestacoes
                (user_id, anonimo, categoria, urgencia, sigilo, assunto,
                 descricao, anexo_path, protocolo, status, criado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pendente", ?)'
        );
        $stmt->execute(array(
            $anonimo ? null : ($userId ? $userId : null),
            $anonimo ? 1 : 0,
            $categoria, $urgencia, $sigilo,
            $assunto, $descricao, $anexoPath,
            $protocolo, $criado_em,
        ));

        auditoria('manifestacao_criada', 'manifestacoes', (int) $pdo->lastInsertId(), $protocolo);

        resposta(array('sucesso' => true, 'protocolo' => $protocolo));

    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao registrar. Tente novamente.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: CONSULTAR PROTOCOLO (pública — não requer login)
   ══════════════════════════════════════════════════════════ */
function handleConsultarProtocolo() {
    $protocolo = post('protocolo');
    if (empty($protocolo))
        resposta(array('sucesso' => false, 'mensagem' => 'Protocolo não informado.'));

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'SELECT protocolo, categoria, urgencia, sigilo, assunto, descricao,
                    status, resposta, criado_em, resolvido_em
             FROM manifestacoes WHERE protocolo = ? LIMIT 1'
        );
        $stmt->execute(array($protocolo));
        $row = $stmt->fetch();

        if (!$row)
            resposta(array('sucesso' => false, 'mensagem' => 'Protocolo não encontrado. Verifique o número e tente novamente.'));

        if ($row['sigilo'] === 'sim')
            $row['descricao'] = '[Manifestação sigilosa — conteúdo restrito]';

        resposta(array('sucesso' => true, 'manifestacao' => $row));

    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao consultar. Tente novamente.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: MINHAS MANIFESTAÇÕES  [SEC-01] via sessão
   ══════════════════════════════════════════════════════════ */
function handleMinhasManifestacoes() {
    $userId = currentUserId();
    if (!$userId)
        resposta(array('sucesso' => false, 'mensagem' => 'Não autenticado.'));

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'SELECT protocolo, categoria, urgencia, sigilo, assunto, descricao,
                    status, resposta, criado_em, resolvido_em
             FROM manifestacoes WHERE user_id = ? ORDER BY criado_em DESC'
        );
        $stmt->execute(array($userId));
        resposta(array('sucesso' => true, 'manifestacoes' => $stmt->fetchAll()));
    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao buscar manifestações.'));
    }
}

/* ══════════════════════════════════════════════════════════
   ROTEADOR  [BUG-19] switch/case — compatível com PHP 5.6+
   ══════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    resposta(array('erro' => 'Método não permitido.'));
}

$action = post('action');

switch ($action) {
    case 'login':
        handleLogin();
        break;
    case 'logout':
        handleLogout();
        break;
    case 'cadastrar':
        handleCadastro();
        break;
    case 'esqueci_senha':
        handleEsqueciSenha();
        break;
    case 'redefinir_senha':
        handleRedefinirSenha();
        break;
    case 'stats':
        handleStats();
        break;
    case 'stats_publicas':
        handleStatsPublicas();
        break;
    case 'manifestacao':
        handleManifestacao();
        break;
    case 'consultar_protocolo':
        handleConsultarProtocolo();
        break;
    case 'minhas_manifestacoes':
        handleMinhasManifestacoes();
        break;
    default:
        resposta(array('erro' => 'Ação desconhecida.'));
}
