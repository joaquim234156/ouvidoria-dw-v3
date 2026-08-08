<?php
/**
 * OUVIDORIA DIGITAL — api/admin.php  v1.0  [FEAT-04]
 *
 * Backend do Painel do Desenvolvedor/Administrador. TODA ação aqui passa por
 * requireGestor(), que exige sessão ativa E usuarios.tipo = 'gestor'. Não
 * existe nenhum "login mágico" tipo usuário/senha "x" — veja o comentário
 * completo em admin/index.php sobre por que isso seria inseguro e qual é a
 * forma correta (usada aqui) de ter uma área restrita de administração.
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

/* ══════════════════════════════════════════════════════════
   AÇÃO: VISÃO GERAL (cards + gráficos do dashboard)
   ══════════════════════════════════════════════════════════ */
function handleVisaoGeral() {
    requireGestor();
    $pdo = conectar();

    // Cards principais
    $totais = $pdo->query(
        'SELECT COUNT(*) AS total,
                SUM(status = "pendente")    AS pendentes,
                SUM(status = "em_analise")  AS em_analise,
                SUM(status = "resolvido")   AS resolvidas,
                SUM(status = "arquivado")   AS arquivadas,
                SUM(urgencia = "urgente")   AS urgentes,
                SUM(anonimo = 1)            AS anonimas,
                ROUND(AVG(CASE WHEN resolvido_em IS NOT NULL
                     THEN TIMESTAMPDIFF(HOUR, criado_em, resolvido_em) END), 1) AS media_horas
         FROM manifestacoes'
    )->fetch();

    $totalUsuarios = (int) $pdo->query('SELECT COUNT(*) FROM usuarios WHERE ativo = 1')->fetchColumn();

    // Distribuição por status (gráfico de pizza)
    $porStatus = $pdo->query(
        'SELECT status, COUNT(*) AS qtd FROM manifestacoes GROUP BY status'
    )->fetchAll();

    // Distribuição por categoria (gráfico de barras)
    $porCategoria = $pdo->query(
        'SELECT categoria, COUNT(*) AS qtd FROM manifestacoes GROUP BY categoria ORDER BY qtd DESC'
    )->fetchAll();

    // Evolução mensal — últimos 6 meses (gráfico de linha)
    $evolucao = $pdo->query(
        'SELECT DATE_FORMAT(criado_em, "%Y-%m") AS mes,
                COUNT(*) AS total,
                SUM(status = "resolvido") AS resolvidas
         FROM manifestacoes
         WHERE criado_em >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         GROUP BY mes ORDER BY mes ASC'
    )->fetchAll();

    // Perguntas mais feitas ao chat bot (top 5) — usa a tabela de log do FEAT-03
    $topPerguntas = array();
    try {
        $topPerguntas = $pdo->query(
            'SELECT pergunta, COUNT(*) AS qtd FROM chatbot_mensagens
             GROUP BY pergunta ORDER BY qtd DESC LIMIT 5'
        )->fetchAll();
    } catch (PDOException $e) {
        // tabela pode não existir ainda em bancos antigos não migrados
    }

    resposta(array(
        'sucesso'       => true,
        'totais'        => array(
            'total'          => (int) ($totais['total'] ?? 0),
            'pendentes'      => (int) ($totais['pendentes'] ?? 0),
            'em_analise'     => (int) ($totais['em_analise'] ?? 0),
            'resolvidas'     => (int) ($totais['resolvidas'] ?? 0),
            'arquivadas'     => (int) ($totais['arquivadas'] ?? 0),
            'urgentes'       => (int) ($totais['urgentes'] ?? 0),
            'anonimas'       => (int) ($totais['anonimas'] ?? 0),
            'media_horas'    => $totais['media_horas'] !== null ? (float) $totais['media_horas'] : null,
            'total_usuarios' => $totalUsuarios,
        ),
        'por_status'    => $porStatus,
        'por_categoria' => $porCategoria,
        'evolucao'      => $evolucao,
        'top_perguntas' => $topPerguntas,
    ));
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: LISTAR MANIFESTAÇÕES (com filtros e paginação simples)
   ══════════════════════════════════════════════════════════ */
function handleListarManifestacoes() {
    requireGestor();
    $pdo = conectar();

    $status = post('status');
    $pagina = max(1, (int) postRaw('pagina', 1));
    $porPagina = 20;
    $offset = ($pagina - 1) * $porPagina;

    $where  = array();
    $params = array();
    if (!empty($status) && in_array($status, array('pendente','em_analise','resolvido','arquivado'), true)) {
        $where[] = 'm.status = ?';
        $params[] = $status;
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = $pdo->prepare(
        "SELECT m.id, m.protocolo, m.categoria, m.urgencia, m.sigilo, m.anonimo, m.assunto,
                m.status, m.criado_em, m.resolvido_em,
                u.nome AS solicitante
         FROM manifestacoes m
         LEFT JOIN usuarios u ON u.id = m.user_id AND m.anonimo = 0
         $whereSql
         ORDER BY m.criado_em DESC
         LIMIT $porPagina OFFSET $offset"
    );
    $stmt->execute($params);
    $lista = $stmt->fetchAll();

    $totalStmt = $pdo->prepare("SELECT COUNT(*) FROM manifestacoes m $whereSql");
    $totalStmt->execute($params);
    $total = (int) $totalStmt->fetchColumn();

    resposta(array(
        'sucesso' => true,
        'manifestacoes' => $lista,
        'total' => $total,
        'pagina' => $pagina,
        'total_paginas' => (int) ceil($total / $porPagina),
    ));
}

/* ══════════════════════════════════════════════════════════
   AÇÃO: ATUALIZAR STATUS / RESPONDER MANIFESTAÇÃO
   ══════════════════════════════════════════════════════════ */
function handleAtualizarManifestacao() {
    $gestor = requireGestor();

    $id       = (int) postRaw('id', 0);
    $status   = post('status');
    $resposta = post('resposta');

    $statusValidos = array('pendente', 'em_analise', 'resolvido', 'arquivado');
    if (!$id || !in_array($status, $statusValidos, true)) {
        resposta(array('sucesso' => false, 'mensagem' => 'Dados inválidos.'));
    }

    try {
        $pdo = conectar();
        $resolvidoEm = $status === 'resolvido' ? date('Y-m-d H:i:s') : null;

        $stmt = $pdo->prepare(
            'UPDATE manifestacoes
             SET status = ?, resposta = ?, gestor_id = ?, resolvido_em = COALESCE(?, resolvido_em)
             WHERE id = ?'
        );
        $stmt->execute(array($status, $resposta ?: null, $gestor['id'], $resolvidoEm, $id));

        auditoria('manifestacao_atualizada', 'manifestacoes', $id, $status);

        resposta(array('sucesso' => true, 'mensagem' => 'Manifestação atualizada.'));
    } catch (PDOException $e) {
        resposta(array('sucesso' => false, 'mensagem' => 'Erro ao atualizar.'));
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    resposta(array('erro' => 'Método não permitido.'));
}

$action = post('action');

switch ($action) {
    case 'visao_geral':
        handleVisaoGeral();
        break;
    case 'listar_manifestacoes':
        handleListarManifestacoes();
        break;
    case 'atualizar_manifestacao':
        handleAtualizarManifestacao();
        break;
    default:
        resposta(array('erro' => 'Ação desconhecida.'));
}
