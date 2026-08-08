<?php
/**
 * OUVIDORIA DIGITAL — api/chatbot.php  v1.0  [FEAT-03]
 *
 * Chat bot que responde perguntas básicas sobre a ouvidoria (o que é sigilo,
 * como consultar protocolo, prazos, categorias, etc).
 *
 * COMO FUNCIONA (2 camadas, para o projeto já sair funcionando sem custo):
 *
 *   1) MOTOR LOCAL (padrão, sempre ativo, sem custo, sem internet):
 *      Casamento de palavras-chave contra uma base de perguntas frequentes
 *      (array $FAQ abaixo). Cobre as dúvidas mais comuns de um sistema de
 *      ouvidoria escolar. Nenhuma chave de API é necessária para isso.
 *
 *   2) MOTOR DE IA REAL (opcional — "esse bot é uma IA"):
 *      Se você configurar uma chave de API de um provedor compatível com o
 *      formato OpenAI Chat Completions (OpenAI, ou qualquer serviço que
 *      exponha a mesma interface) em config.php:
 *
 *          define('CHATBOT_AI_ATIVO',   true);
 *          define('CHATBOT_AI_URL',     'https://api.openai.com/v1/chat/completions');
 *          define('CHATBOT_AI_KEY',     'sk-...sua chave...');
 *          define('CHATBOT_AI_MODEL',   'gpt-4o-mini');
 *
 *      ...o bot passa a chamar essa API de verdade, com um "system prompt"
 *      que restringe as respostas ao contexto da ouvidoria escolar. Se a
 *      chamada falhar (sem internet, chave inválida, limite excedido), o
 *      sistema cai automaticamente de volta para o motor local — o usuário
 *      nunca fica sem resposta.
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

/* ── Base de perguntas frequentes (motor local) ──────────────────────
   Cada entrada tem palavras-chave (gatilhos) e uma resposta pronta.
   A ordem importa: a primeira que bater em todas as palavras vence. */
function faqBase() {
    return array(
        array(
            'chaves'   => array('protocolo', 'consultar', 'acompanhar'),
            'resposta' => 'Para acompanhar sua manifestação, acesse a página "Consultar Protocolo" no menu e informe o número que começa com #DW- que você recebeu ao registrar. Você verá o status atual e, se já houver, a resposta da equipe gestora.',
        ),
        array(
            'chaves'   => array('sigilo', 'sigiloso', 'anonim'),
            'resposta' => 'Você pode registrar uma manifestação de forma anônima (sem se identificar) ou marcar "sigilo" para que o conteúdo só seja visível à equipe gestora responsável. Mesmo anônima, você recebe um protocolo para acompanhar o andamento.',
        ),
        array(
            'chaves'   => array('prazo', 'tempo', 'demora', 'quanto tempo'),
            'resposta' => 'O prazo médio de resposta é de até 48 horas para casos normais. Manifestações marcadas como "urgente" são priorizadas pela equipe gestora. Você pode ver o status a qualquer momento na consulta de protocolo.',
        ),
        array(
            'chaves'   => array('categoria', 'categorias', 'tipo de manifesta'),
            'resposta' => 'As categorias disponíveis são: Infraestrutura, Ensino, Convivência, Elogio, Sugestão, Denúncia e Outros. Escolha a que melhor descreve o assunto ao registrar sua manifestação.',
        ),
        array(
            'chaves'   => array('denunc'),
            'resposta' => 'Denúncias podem ser feitas de forma anônima e sigilosa. Selecione a categoria "Denúncia" no formulário, descreva os fatos com o máximo de detalhes possível e, se quiser, anexe um documento ou imagem como prova.',
        ),
        array(
            'chaves'   => array('senha', 'esqueci', 'redefinir', 'recuperar'),
            'resposta' => 'Se você esqueceu sua senha, clique em "Esqueceu a senha?" na tela de login. Você receberá um e-mail com um link seguro, válido por 1 hora, para criar uma nova senha.',
        ),
        array(
            'chaves'   => array('cadastr', 'criar conta', 'como me registro'),
            'resposta' => 'Para criar uma conta, clique em "Criar conta agora" na tela de login e preencha nome, e-mail, tipo de vínculo com a escola (aluno, professor, servidor, etc.) e uma senha. Leva menos de um minuto.',
        ),
        array(
            'chaves'   => array('anexo', 'anexar', 'arquivo', 'foto', 'documento', 'comprovante'),
            'resposta' => 'É possível anexar um arquivo (imagem JPG/PNG/GIF ou PDF) de até 5 MB junto com sua manifestação, como prova ou complemento do que está sendo relatado.',
        ),
        array(
            'chaves'   => array('perfil', 'meus dados', 'trocar foto', 'editar nome'),
            'resposta' => 'Você pode editar nome, foto de perfil, CPF e telefone na página "Meu Perfil", disponível no menu quando você está logado(a).',
        ),
        array(
            'chaves'   => array('lgpd', 'privacidade', 'dados protegidos'),
            'resposta' => 'A Ouvidoria Digital segue a LGPD: seus dados pessoais são usados apenas para processar sua manifestação e nunca são compartilhados publicamente. Manifestações marcadas como sigilosas têm o conteúdo restrito até mesmo em consultas públicas.',
        ),
        array(
            'chaves'   => array('elogio', 'elogiar'),
            'resposta' => 'Elogios também são muito bem-vindos! Use a categoria "Elogio" para reconhecer um profissional, projeto ou iniciativa da escola.',
        ),
        array(
            'chaves'   => array('gestor', 'administrador', 'quem responde', 'quem analisa'),
            'resposta' => 'As manifestações são analisadas pela equipe gestora da escola (direção/coordenação), que atualiza o status e registra uma resposta oficial para cada protocolo.',
        ),
        array(
            'chaves'   => array('oi', 'ola', 'olá', 'bom dia', 'boa tarde', 'boa noite'),
            'resposta' => 'Olá! 👋 Sou o assistente virtual da Ouvidoria Digital. Posso te ajudar com dúvidas sobre como registrar uma manifestação, consultar protocolo, sigilo, prazos e mais. O que você gostaria de saber?',
        ),
        array(
            'chaves'   => array('obrigad', 'valeu', 'ajudou'),
            'resposta' => 'Por nada! Se precisar de mais alguma coisa, é só perguntar. 😊',
        ),
    );
}

function normalizar($texto) {
    $texto = mb_strtolower($texto, 'UTF-8');
    $mapa  = array('á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','õ'=>'o','ô'=>'o','ú'=>'u','ç'=>'c');
    return strtr($texto, $mapa);
}

/* Motor local: casamento simples de palavras-chave */
function responderComFaq($pergunta) {
    $texto = normalizar($pergunta);
    foreach (faqBase() as $item) {
        foreach ($item['chaves'] as $chave) {
            if (strpos($texto, normalizar($chave)) !== false) {
                return $item['resposta'];
            }
        }
    }
    return 'Ainda não tenho uma resposta pronta para essa pergunta específica. '
         . 'Você pode reformular, ou registrar sua dúvida como uma manifestação na categoria "Sugestão" '
         . 'para que a equipe gestora responda diretamente. Também posso ajudar com: protocolo, sigilo, prazos, '
         . 'categorias, denúncias, senha, cadastro, anexos e perfil.';
}

/* Motor de IA real (opcional) — API compatível com OpenAI Chat Completions */
function responderComIA($pergunta, $historico) {
    if (!defined('CHATBOT_AI_ATIVO') || CHATBOT_AI_ATIVO !== true) return null;
    if (!defined('CHATBOT_AI_URL') || !defined('CHATBOT_AI_KEY') || CHATBOT_AI_KEY === '') return null;

    $systemPrompt = 'Você é o assistente virtual da Ouvidoria Digital da EEEP Dom Walfrido Teixeira Vieira. '
        . 'Responda SOMENTE perguntas relacionadas ao funcionamento da ouvidoria escolar (como registrar '
        . 'manifestações, protocolos, sigilo/anonimato, prazos, categorias, LGPD, cadastro, perfil, senha). '
        . 'Seja breve, gentil e objetivo, em português do Brasil. Se a pergunta não tiver relação com a '
        . 'ouvidoria, explique educadamente que você só pode ajudar com assuntos da ouvidoria.';

    $mensagens = array(array('role' => 'system', 'content' => $systemPrompt));
    foreach ($historico as $h) {
        $mensagens[] = array('role' => $h['role'] === 'bot' ? 'assistant' : 'user', 'content' => $h['texto']);
    }
    $mensagens[] = array('role' => 'user', 'content' => $pergunta);

    $payload = json_encode(array(
        'model'       => defined('CHATBOT_AI_MODEL') ? CHATBOT_AI_MODEL : 'gpt-4o-mini',
        'messages'    => $mensagens,
        'max_tokens'  => 300,
        'temperature' => 0.4,
    ));

    $ch = curl_init(CHATBOT_AI_URL);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . CHATBOT_AI_KEY,
        ),
        CURLOPT_TIMEOUT => 12,
    ));
    $raw = curl_exec($ch);
    $err = curl_errno($ch);
    curl_close($ch);

    if ($err || !$raw) return null;
    $data = json_decode($raw, true);
    if (!isset($data['choices'][0]['message']['content'])) return null;

    return trim($data['choices'][0]['message']['content']);
}

function handlePerguntar() {
    $pergunta = post('pergunta');
    if (empty($pergunta)) {
        resposta(array('sucesso' => false, 'mensagem' => 'Digite uma pergunta.'));
    }
    if (mb_strlen($pergunta) > 500) {
        resposta(array('sucesso' => false, 'mensagem' => 'Pergunta muito longa. Tente resumir.'));
    }

    // Anti-flood: no máximo 20 perguntas por minuto por sessão
    if (!rateLimit('chatbot', 20, 60)) {
        resposta(array('sucesso' => false, 'mensagem' => 'Muitas mensagens seguidas. Aguarde um instante.'));
    }

    // Histórico curto opcional enviado pelo front (últimas mensagens da conversa)
    $historicoRaw = postRaw('historico', '[]');
    $historico    = json_decode($historicoRaw, true);
    if (!is_array($historico)) $historico = array();
    $historico = array_slice($historico, -6); // limita contexto

    $origem   = 'faq';
    $respostaTexto = responderComIA($pergunta, $historico);
    if ($respostaTexto === null) {
        $respostaTexto = responderComFaq($pergunta);
    } else {
        $origem = 'ia';
    }

    try {
        $pdo  = conectar();
        $stmt = $pdo->prepare(
            'INSERT INTO chatbot_mensagens (user_id, pergunta, resposta, origem, criado_em)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute(array(
            currentUserId() ?: null,
            $pergunta,
            $respostaTexto,
            $origem,
            date('Y-m-d H:i:s'),
        ));
    } catch (PDOException $e) {
        // Log de conversa é analítico — não deve travar a resposta ao usuário
    }

    resposta(array('sucesso' => true, 'resposta' => $respostaTexto, 'origem' => $origem));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    resposta(array('erro' => 'Método não permitido.'));
}

$action = post('action');

switch ($action) {
    case 'perguntar':
        handlePerguntar();
        break;
    default:
        resposta(array('erro' => 'Ação desconhecida.'));
}
