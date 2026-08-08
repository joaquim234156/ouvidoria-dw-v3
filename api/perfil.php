<?php
/**
 * OUVIDORIA DIGITAL — api/perfil.php  v1.0  [FEAT-02]
 *
 * Área "Meu Perfil": usuários já cadastrados podem atualizar nome, foto e
 * dados pessoais (CPF, telefone) usados na ouvidoria, além de trocar a senha.
 *
 * Toda ação aqui exige sessão válida (requireLogin) — nunca confia em um
 * user_id vindo do formulário, seguindo o mesmo princípio de [SEC-01].
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/_helpers.php';

if (defined('APP_URL') && APP_URL !== '') {
    header('Access-Control-Allow-Origin: ' . APP_URL);
} else {
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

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

/* Upload seguro do avatar — mesma técnica de validação MIME real do anexo
   de manifestações [BUG-15], mas com pasta e limite de tamanho próprios. */
function processarAvatar() {
    if (empty($_FILES['foto']['tmp_name'])) return null;

    $file    = $_FILES['foto'];
    $allowed = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp');
    $finfo   = finfo_open(FILEINFO_MIME_TYPE);
    $mime    = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowed[$mime])) return null;
    if ($file['size'] > AVATAR_MAX) return null;

    if (!is_dir(AVATAR_DIR)) mkdir(AVATAR_DIR, 0750, true);

    $safeName = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dest     = AVATAR_DIR . $safeName;

    return move_uploaded_file($file['tmp_name'], $dest) ? 'uploads/avatars/' . $safeName : null;
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: OBTER PERFIL
   ══════════════════════════════════════════════════════════ */
function handleObterPerfil() {
    $user = requireLogin();

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'SELECT id, nome, email, cpf, telefone, tipo, foto_perfil, criado_em
             FROM usuarios WHERE id = ? LIMIT 1'
        );
        $stmt->execute(array($user['id']));
        $dados = $stmt->fetch();

        resposta(array('sucesso' => true, 'usuario' => $dados));
    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao carregar perfil.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: ATUALIZAR PERFIL (nome, foto, CPF, telefone)
   ══════════════════════════════════════════════════════════ */
function handleAtualizarPerfil() {
    $user = requireLogin();

    $nome     = post('nome');
    $cpf      = post('cpf');
    $telefone = post('telefone');

    if (empty($nome) || strlen($nome) < 3)
        resposta(array('sucesso' => false, 'mensagem' => 'Nome inválido.'));
    if (!empty($cpf) && !validarCPF($cpf))
        resposta(array('sucesso' => false, 'mensagem' => 'CPF inválido.'));
    if (!empty($telefone) && strlen(preg_replace('/\D/', '', $telefone)) < 10)
        resposta(array('sucesso' => false, 'mensagem' => 'Telefone inválido.'));

    try {
        $pdo = conectar();

        // CPF único: garante que não colide com outro usuário
        if (!empty($cpf)) {
            $chk = $pdo->prepare('SELECT id FROM usuarios WHERE cpf = ? AND id != ? LIMIT 1');
            $chk->execute(array($cpf, $user['id']));
            if ($chk->fetch())
                resposta(array('sucesso' => false, 'mensagem' => 'Este CPF já está associado a outra conta.'));
        }

        $novaFoto = processarAvatar();

        if ($novaFoto) {
            // Remove avatar antigo do disco (mantém apenas o mais recente)
            $stmtOld = $pdo->prepare('SELECT foto_perfil FROM usuarios WHERE id = ?');
            $stmtOld->execute(array($user['id']));
            $antiga = $stmtOld->fetchColumn();
            if ($antiga) {
                $caminhoAntigo = __DIR__ . '/../' . $antiga;
                if (is_file($caminhoAntigo)) @unlink($caminhoAntigo);
            }

            $stmt = $pdo->prepare('UPDATE usuarios SET nome = ?, cpf = ?, telefone = ?, foto_perfil = ? WHERE id = ?');
            $stmt->execute(array($nome, $cpf ?: null, $telefone ?: null, $novaFoto, $user['id']));
        } else {
            $stmt = $pdo->prepare('UPDATE usuarios SET nome = ?, cpf = ?, telefone = ? WHERE id = ?');
            $stmt->execute(array($nome, $cpf ?: null, $telefone ?: null, $user['id']));
        }

        auditoria('perfil_atualizado', 'usuarios', $user['id']);

        $stmtFoto = $pdo->prepare('SELECT foto_perfil FROM usuarios WHERE id = ?');
        $stmtFoto->execute(array($user['id']));
        $fotoAtual = $stmtFoto->fetchColumn();

        resposta(array(
            'sucesso' => true,
            'mensagem' => 'Perfil atualizado com sucesso!',
            'usuario' => array(
                'id'          => $user['id'],
                'nome'        => $nome,
                'email'       => $user['email'],
                'tipo'        => $user['tipo'],
                'foto_perfil' => $fotoAtual,
            ),
        ));

    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao atualizar perfil.'));
    }
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: ALTERAR SENHA (usuário já logado, informando a senha atual)
   ══════════════════════════════════════════════════════════ */
function handleAlterarSenha() {
    $user = requireLogin();

    $senhaAtual = postRaw('senha_atual', '');
    $novaSenha  = postRaw('senha_nova', '');

    if (strlen($novaSenha) < 8)
        resposta(array('sucesso' => false, 'mensagem' => 'A nova senha deve ter no mínimo 8 caracteres.'));

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare('SELECT senha_hash FROM usuarios WHERE id = ?');
        $stmt->execute(array($user['id']));
        $hashAtual = $stmt->fetchColumn();

        if (!password_verify($senhaAtual, $hashAtual))
            resposta(array('sucesso' => false, 'mensagem' => 'Senha atual incorreta.'));

        $novoHash = password_hash($novaSenha, PASSWORD_BCRYPT, array('cost' => 12));
        $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute(array($novoHash, $user['id']));

        auditoria('senha_alterada_pelo_usuario', 'usuarios', $user['id']);

        resposta(array('sucesso' => true, 'mensagem' => 'Senha alterada com sucesso!'));
    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao alterar senha.'));
    }
}

/* ══════════════════════════════════════════════════════════
   ROTEADOR
   ══════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    resposta(array('erro' => 'Método não permitido.'));
}

$action = post('action');

switch ($action) {
    case 'obter_perfil':
        handleObterPerfil();
        break;
    case 'atualizar_perfil':
        handleAtualizarPerfil();
        break;
    case 'alterar_senha':
        handleAlterarSenha();
        break;
    default:
        resposta(array('erro' => 'Ação desconhecida.'));
}
