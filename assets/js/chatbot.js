/**
 * OUVIDORIA DIGITAL — chatbot.js  [FEAT-03] · v1.0
 *
 * Widget de chat flutuante, autocontido: basta incluir
 *   <script src="assets/js/chatbot.js"></script>
 * em qualquer página que ele injeta seu próprio CSS e HTML, sem precisar
 * editar o <head> nem o <body> de cada página manualmente.
 *
 * Fala com api/chatbot.php (action=perguntar). O backend decide se usa o
 * motor local de FAQ ou uma IA real configurada em config.php — o widget
 * não precisa saber qual dos dois respondeu.
 */
(function () {
  'use strict';

  var CSS = '' +
    '.dw-chat-fab{position:fixed;bottom:22px;right:22px;width:58px;height:58px;border-radius:50%;' +
    'background:linear-gradient(135deg,#008542,#074027);color:#fff;border:none;box-shadow:0 8px 24px rgba(0,0,0,.25);' +
    'font-size:1.5rem;cursor:pointer;z-index:9998;display:flex;align-items:center;justify-content:center;' +
    'transition:transform .25s ease;}' +
    '.dw-chat-fab:hover{transform:scale(1.08);}' +
    '.dw-chat-fab .badge-dot{position:absolute;top:6px;right:6px;width:11px;height:11px;background:#F47920;' +
    'border-radius:50%;border:2px solid #fff;}' +
    '.dw-chat-panel{position:fixed;bottom:92px;right:22px;width:340px;max-width:92vw;height:460px;max-height:70vh;' +
    'background:#fff;border-radius:16px;box-shadow:0 16px 48px rgba(0,0,0,.22);z-index:9999;display:none;' +
    'flex-direction:column;overflow:hidden;font-family:Poppins,Arial,sans-serif;}' +
    '.dw-chat-panel.open{display:flex;}' +
    '.dw-chat-head{background:#074027;color:#fff;padding:14px 16px;display:flex;align-items:center;gap:10px;}' +
    '.dw-chat-head .ttl{font-weight:600;font-size:.92rem;flex:1;}' +
    '.dw-chat-head .sub{font-size:.7rem;color:#a8d5bd;display:block;}' +
    '.dw-chat-head .close{cursor:pointer;opacity:.8;font-size:1.1rem;}' +
    '.dw-chat-head .close:hover{opacity:1;}' +
    '.dw-chat-body{flex:1;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:10px;background:#F8FAFC;}' +
    '.dw-msg{max-width:82%;padding:9px 12px;border-radius:12px;font-size:.83rem;line-height:1.45;white-space:pre-line;}' +
    '.dw-msg.bot{background:#fff;border:1px solid #E2E8F0;color:#1E293B;align-self:flex-start;border-bottom-left-radius:3px;}' +
    '.dw-msg.user{background:#008542;color:#fff;align-self:flex-end;border-bottom-right-radius:3px;}' +
    '.dw-msg.typing{display:flex;gap:4px;align-items:center;padding:11px 14px;}' +
    '.dw-msg.typing span{width:6px;height:6px;border-radius:50%;background:#94A3B8;animation:dwTypingBlink 1.2s infinite ease-in-out;}' +
    '.dw-msg.typing span:nth-child(2){animation-delay:.15s;} .dw-msg.typing span:nth-child(3){animation-delay:.3s;}' +
    '@keyframes dwTypingBlink{0%,80%,100%{opacity:.25;}40%{opacity:1;}}' +
    '.dw-chat-suggestions{display:flex;flex-wrap:wrap;gap:6px;padding:0 14px 10px;background:#F8FAFC;}' +
    '.dw-chip{background:#fff;border:1px solid #E2E8F0;color:#074027;font-size:.72rem;padding:5px 10px;' +
    'border-radius:20px;cursor:pointer;transition:.2s;}' +
    '.dw-chip:hover{background:#008542;color:#fff;border-color:#008542;}' +
    '.dw-chat-foot{display:flex;gap:8px;padding:12px;border-top:1px solid #E2E8F0;background:#fff;}' +
    '.dw-chat-foot input{flex:1;border:1px solid #E2E8F0;border-radius:10px;padding:9px 12px;font-size:.83rem;outline:none;}' +
    '.dw-chat-foot input:focus{border-color:#008542;}' +
    '.dw-chat-foot button{background:#008542;color:#fff;border:none;width:38px;border-radius:10px;cursor:pointer;font-size:1rem;}' +
    '.dw-chat-foot button:hover{background:#074027;}' +
    '@media(max-width:480px){.dw-chat-panel{right:10px;left:10px;width:auto;bottom:82px;}.dw-chat-fab{right:16px;bottom:16px;}}';

  var HTML = '' +
    '<button class="dw-chat-fab" id="dwChatFab" title="Fale com a Ouvidoria"><i class="bi bi-chat-dots-fill"></i><span class="badge-dot"></span></button>' +
    '<div class="dw-chat-panel" id="dwChatPanel">' +
      '<div class="dw-chat-head">' +
        '<i class="bi bi-robot" style="font-size:1.3rem"></i>' +
        '<div class="ttl">Assistente da Ouvidoria<span class="sub">Tira dúvidas rápidas • IA</span></div>' +
        '<i class="bi bi-x-lg close" id="dwChatClose"></i>' +
      '</div>' +
      '<div class="dw-chat-body" id="dwChatBody"></div>' +
      '<div class="dw-chat-suggestions" id="dwChatSuggestions"></div>' +
      '<div class="dw-chat-foot">' +
        '<input type="text" id="dwChatInput" placeholder="Digite sua pergunta..." maxlength="500">' +
        '<button id="dwChatSend"><i class="bi bi-send-fill"></i></button>' +
      '</div>' +
    '</div>';

  function injetarUmaVez() {
    if (document.getElementById('dwChatFab')) return;

    var style = document.createElement('style');
    style.textContent = CSS;
    document.head.appendChild(style);

    var wrap = document.createElement('div');
    wrap.innerHTML = HTML;
    while (wrap.firstChild) document.body.appendChild(wrap.firstChild);

    iniciar();
  }

  function iniciar() {
    var historico = []; // [{role:'user'|'bot', texto:'...'}]
    var $ = window.jQuery;

    var sugestoes = [
      'Como consultar meu protocolo?',
      'O que é sigilo?',
      'Qual o prazo de resposta?',
      'Como faço uma denúncia?'
    ];

    function addMsg(texto, quem) {
      var div = document.createElement('div');
      div.className = 'dw-msg ' + quem;
      div.textContent = texto;
      document.getElementById('dwChatBody').appendChild(div);
      var body = document.getElementById('dwChatBody');
      body.scrollTop = body.scrollHeight;
    }

    function addTyping() {
      var div = document.createElement('div');
      div.className = 'dw-msg bot typing';
      div.id = 'dwTypingIndicator';
      div.innerHTML = '<span></span><span></span><span></span>';
      document.getElementById('dwChatBody').appendChild(div);
      var body = document.getElementById('dwChatBody');
      body.scrollTop = body.scrollHeight;
    }

    function removeTyping() {
      var el = document.getElementById('dwTypingIndicator');
      if (el) el.remove();
    }

    function renderSugestoes() {
      var box = document.getElementById('dwChatSuggestions');
      box.innerHTML = '';
      sugestoes.forEach(function (s) {
        var chip = document.createElement('span');
        chip.className = 'dw-chip';
        chip.textContent = s;
        chip.onclick = function () { enviar(s); };
        box.appendChild(chip);
      });
    }

    function enviar(textoForcado) {
      var input = document.getElementById('dwChatInput');
      var pergunta = (textoForcado != null ? textoForcado : input.value).trim();
      if (!pergunta) return;

      addMsg(pergunta, 'user');
      historico.push({ role: 'user', texto: pergunta });
      input.value = '';
      addTyping();

      $.ajax({
        url: 'api/chatbot.php',
        method: 'POST',
        data: { action: 'perguntar', pergunta: pergunta, historico: JSON.stringify(historico) },
        dataType: 'json',
        success: function (res) {
          var texto = (res && res.sucesso) ? res.resposta : (res && res.mensagem) || 'Não consegui responder agora. Tente novamente em instantes.';

          // [UX-CHAT-01] O motor local de FAQ responde quase instantaneamente
          // (é só busca de palavra-chave), o que fazia o bot parecer "robótico
          // demais" — a bolha de "digitando..." piscava e sumia rápido demais.
          // Simulamos um tempo de "leitura + digitação" proporcional ao
          // tamanho da resposta (como um humano digitando), com um mínimo e
          // um máximo para não ficar nem instantâneo nem exagerado.
          var msSimulados = Math.min(2200, Math.max(700, texto.length * 18));
          setTimeout(function () {
            removeTyping();
            addMsg(texto, 'bot');
            historico.push({ role: 'bot', texto: texto });
          }, msSimulados);
        },
        error: function () {
          setTimeout(function () {
            removeTyping();
            addMsg('Erro de conexão com o servidor. Tente novamente em instantes.', 'bot');
          }, 500);
        }
      });
    }

    document.getElementById('dwChatFab').addEventListener('click', function () {
      var panel = document.getElementById('dwChatPanel');
      panel.classList.toggle('open');
      if (panel.classList.contains('open') && document.getElementById('dwChatBody').children.length === 0) {
        addTyping();
        setTimeout(function () {
          removeTyping();
          addMsg('Olá! 👋 Sou o assistente virtual da Ouvidoria Digital. Posso ajudar com dúvidas sobre protocolo, sigilo, prazos, categorias e mais. O que você quer saber?', 'bot');
          renderSugestoes();
        }, 650);
      }
    });
    document.getElementById('dwChatClose').addEventListener('click', function () {
      document.getElementById('dwChatPanel').classList.remove('open');
    });
    document.getElementById('dwChatSend').addEventListener('click', function () { enviar(); });
    document.getElementById('dwChatInput').addEventListener('keypress', function (e) {
      if (e.key === 'Enter') enviar();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', injetarUmaVez);
  } else {
    injetarUmaVez();
  }
})();
