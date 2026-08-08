<?php
/**
 * OUVIDORIA DIGITAL — api/_helpers.php  v3.0
 *
 * [SEC-01] CORREÇÃO CRÍTICA DE SEGURANÇA:
 *   Na v2.2, endpoints como `stats`, `manifestacao` e `minhas_manifestacoes`
 *   confiavam em um `user_id` enviado pelo próprio cliente no POST. Isso é uma
 *   falha de IDOR/broken-access-control: qualquer pessoa podia trocar o valor
 *   de `user_id` no DevTools e ler/gerar manifestações em nome de outro usuário.
 *   Agora TODO endpoint autenticado usa exclusivamente `$_SESSION['user_id']`,
 *   que só é definido no servidor após login/cadastro validados.
 */

require_once __DIR__ . '/_db.php';

if (session_status() === PHP_SESSION_NONE) {
    // Cookies de sessão mais seguros (mitiga XSS/roubo de cookie)
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

function resposta($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function sanitize($v) {
    return htmlspecialchars(strip_tags(trim($v)), ENT_QUOTES, 'UTF-8');
}

function post($key, $default = '') {
    return isset($_POST[$key]) ? sanitize($_POST[$key]) : $default;
}

function postRaw($key, $default = '') {
    return isset($_POST[$key]) ? $_POST[$key] : $default;
}

/* ── [SEC-01] Sessão é a única fonte confiável de identidade ────────── */
function currentUserId() {
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
}

function currentUser() {
    $id = currentUserId();
    if (!$id) return null;
    static $cache = null;
    if ($cache !== null) return $cache;
    $pdo  = conectar();
    $stmt = $pdo->prepare('SELECT id, nome, email, tipo, foto_perfil FROM usuarios WHERE id = ? AND ativo = 1 LIMIT 1');
    $stmt->execute(array($id));
    $cache = $stmt->fetch();
    return $cache ?: null;
}

function requireLogin() {
    $user = currentUser();
    if (!$user) {
        resposta(array('sucesso' => false, 'nao_autenticado' => true, 'mensagem' => 'Sessão expirada. Faça login novamente.'));
    }
    return $user;
}

/* [SEC-02] Gate de administrador — só usuários tipo=gestor acessam o painel */
function requireGestor() {
    $user = requireLogin();
    if ($user['tipo'] !== 'gestor') {
        http_response_code(403);
        resposta(array('sucesso' => false, 'acesso_negado' => true, 'mensagem' => 'Acesso restrito à equipe gestora.'));
    }
    return $user;
}

function auditoria($acao, $entidade = null, $entidadeId = null, $detalhes = null) {
    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'INSERT INTO auditoria (user_id, acao, entidade, entidade_id, ip, user_agent, detalhes)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute(array(
            currentUserId() ?: null,
            $acao,
            $entidade,
            $entidadeId,
            isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : null,
            isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 300) : null,
            $detalhes
        ));
    } catch (PDOException $e) {
        // Auditoria nunca deve derrubar a requisição principal
    }
}

/* [SEC-03] Limitador simples baseado em sessão — evita flood de
   "esqueci minha senha" ou perguntas ao chatbot vindas do mesmo navegador. */
function rateLimit($chave, $maxTentativas, $janelaSegundos) {
    $agora = time();
    $bucket = isset($_SESSION['_rl_' . $chave]) ? $_SESSION['_rl_' . $chave] : array();
    $bucket = array_filter($bucket, function ($t) use ($agora, $janelaSegundos) {
        return ($agora - $t) < $janelaSegundos;
    });
    if (count($bucket) >= $maxTentativas) {
        return false;
    }
    $bucket[] = $agora;
    $_SESSION['_rl_' . $chave] = array_values($bucket);
    return true;
}
