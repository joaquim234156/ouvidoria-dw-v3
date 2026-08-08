# Relatório de Revisão e Melhorias — Ouvidoria Digital v3.0

Este documento resume a revisão geral do projeto `ouvidoria-dw` e tudo que
foi adicionado/corrigido na v3.0.

---

## 1. Diagnóstico do projeto original

Stack: PHP puro (sem framework) + jQuery + Bootstrap 5 + MySQL. Frontend em
páginas `.html` estáticas que chamam `api/auth.php` via AJAX. Já havia
passado por duas rodadas de correção de bugs (v2.0 e v2.2), então a base
estava relativamente estável — a revisão desta v3.0 focou em:

### 1.1 Falha de segurança encontrada (corrigida)
**Controle de acesso quebrado (IDOR)** — Os endpoints `stats`,
`manifestacao` (quando logado) e `minhas_manifestacoes` recebiam o
`user_id` diretamente do formulário enviado pelo navegador. Bastava abrir o
DevTools e trocar esse valor para consultar ou (potencialmente) atribuir
manifestações de/para outra conta. **Correção:** todos os endpoints
autenticados agora leem exclusivamente `$_SESSION['user_id']`, que só é
definido no servidor após um login validado com `password_verify()`. Os
campos `user_id` que o JS antigo ainda envia no POST são simplesmente
ignorados pelo backend (mantém compatibilidade, sem risco).

### 1.2 Outros pontos de atenção corrigidos
- **Logout incompleto:** só limpava o `sessionStorage` do navegador; a
  sessão PHP no servidor continuava ativa. Agora existe `action=logout`
  em `api/auth.php`, que destrói a sessão do lado do servidor.
- **`config.example.php` nunca era realmente usado:** o `auth.php`
  original redefinia as constantes de banco direto no código. Criamos
  `api/_config.php`, que carrega `config.php` de verdade (com fallback de
  desenvolvimento), então copiar o template passou a ter efeito real.
- **Duplicação de lógica de sessão/navbar** entre `manifestacao.js`,
  `consulta.js` e `minhas-manifestacoes.js` — extraída para
  `assets/js/session.js` (sem remover o código específico de cada página,
  só o que era repetido).
- **Uploads sem defesa em profundidade:** adicionado `.htaccess` em
  `uploads/` e `uploads/avatars/` bloqueando a execução de qualquer script
  (mesmo que a validação de MIME type seja um dia contornada).
- **`partials/nav.php` é código morto:** o arquivo existe e é bem escrito,
  mas nenhuma página `.html` de fato o inclui (páginas estáticas não
  executam PHP). Deixamos o arquivo no projeto — pode ser adotado se o
  projeto migrar as páginas para `.php` no futuro — mas isso não foi feito
  agora para não arriscar quebrar as páginas existentes sem necessidade.

---

## 2. As 4 funcionalidades novas

### 2.1 "Esqueci minha senha" com envio por e-mail (Gmail)
- **Fluxo:** `login.html` → link "Esqueceu a senha?" → `esqueci-senha.html`
  → usuário informa o e-mail → `api/auth.php` (`action=esqueci_senha`)
  gera um token aleatório de 32 bytes, guarda **só o hash SHA-256** dele
  no banco (tabela `password_resets`), com expiração de 1 hora, e envia o
  link por e-mail via **Gmail SMTP** usando PHPMailer.
- Usuário clica no link → `redefinir-senha.html?token=...&uid=...` →
  `action=redefinir_senha` valida o token contra o hash salvo, troca a
  senha (bcrypt) e invalida o token (uso único).
- **Por que Gmail SMTP e não `mail()` do PHP?** `mail()` depende de um
  servidor de e-mail (MTA) local configurado, o que quase nunca funciona
  em ambiente de desenvolvimento (XAMPP/Laragon) nem em muitas hospedagens
  compartilhadas. O Gmail exige autenticação SMTP com TLS — por isso
  vendorizamos o **PHPMailer** (baixado direto do repositório oficial
  `PHPMailer/PHPMailer` no GitHub, 3 arquivos, sem precisar de Composer)
  em `api/vendor/phpmailer/`.
- **Nunca revela se um e-mail existe:** a resposta da API é sempre a
  mesma mensagem genérica, evitando que alguém descubra quais e-mails
  estão cadastrados testando o formulário.
- Configuração: veja a seção "Configurando o Esqueci minha senha" no
  `README.md`. Resumo: senha de app do Gmail em `config.php`.

### 2.2 Área "Meu Perfil"
- Nova página `perfil.html` (+ `assets/js/perfil.js`, `assets/css/perfil.css`).
- Usuário logado pode trocar: **foto de perfil** (upload com validação de
  MIME real e limite de 2 MB — a foto antiga é apagada do disco ao trocar),
  **nome**, **CPF** (com validação de dígito verificador e checagem de
  duplicidade) e **telefone**, além de **trocar a senha** informando a
  senha atual.
- Backend em `api/perfil.php`, tudo atrás de `requireLogin()` — nunca
  confia em um ID vindo do formulário.
- A navbar (via `session.js`) passa a mostrar automaticamente o link
  "Meu Perfil" para qualquer usuário logado.

### 2.3 Chat bot com IA
- Botão flutuante em todas as páginas (`assets/js/chatbot.js` — o script é
  autocontido: injeta seu próprio CSS/HTML, então basta incluir a tag
  `<script>`, sem editar `<head>`/`<body>` de cada página).
- **Duas camadas, para funcionar sem custo desde o primeiro dia:**
  1. Motor local de palavras-chave (`api/chatbot.php`) cobrindo as
     dúvidas mais comuns: protocolo, sigilo/anonimato, prazos,
     categorias, denúncias, senha, cadastro, anexos, perfil, LGPD.
  2. Hook opcional para uma **IA real** (qualquer API compatível com o
     formato OpenAI Chat Completions) — ativada só quando
     `CHATBOT_AI_ATIVO = true` e uma chave é configurada. Se a chamada à
     IA falhar (sem internet, chave inválida, limite excedido), o sistema
     cai automaticamente para o motor local — o usuário nunca fica sem
     resposta.
- Toda conversa é registrada em `chatbot_mensagens` (pergunta, resposta,
  se veio do motor local ou da IA) — isso alimenta o card "Perguntas mais
  feitas" no painel administrativo.
- Limite de 20 perguntas por minuto por sessão, para evitar abuso.

### 2.4 Área do Desenvolvedor/Administrador (com gráficos)
Você pediu para ser ensinado como fazer "quando eu colocar login x eu vou
para a área de desenvolvedor". Aqui está o porquê da forma certa de fazer
isso — e é exatamente o que foi implementado:

**❌ O que não fizemos (e por quê):** um "login mágico" tipo usuário/senha
fixo (`admin` / `x`) verificado direto no código é uma das formas mais
comuns de sites de escola serem invadidos — não tem hash de senha, não
tem auditoria, e ferramentas automáticas na internet inteira varrem sites
testando exatamente esse tipo de credencial fraca.

**✅ O que foi implementado:**
1. **Não existe um segundo login.** A pessoa faz o mesmo login normal de
   sempre, em `login.html`.
2. A tabela `usuarios` já tinha uma coluna `tipo` (aluno, professor,
   servidor, responsável, comunidade, **gestor**). Só quem tem
   `tipo = 'gestor'` é administrador.
3. Depois do login, a navbar mostra o link **"Painel Admin"** automatica-
   mente para quem é gestor (isso é só conveniência visual).
4. A segurança de verdade está no servidor: `admin/index.php` chama
   `requireGestor()` **antes de renderizar qualquer HTML** — se a pessoa
   não estiver logada ou não for gestora, ela é redirecionada e nenhuma
   linha do painel chega a ser enviada ao navegador, mesmo que ela digite
   a URL direto na barra de endereço.
5. `api/admin.php` repete essa checagem de forma independente em toda
   ação — então mesmo burlando a página, não dá para puxar dados reais.

**Como virar gestor pela primeira vez:**
```sql
UPDATE usuarios SET tipo = 'gestor' WHERE email = 'seuemail@escola.edu.br';
```
Depois disso, o próximo login já dá acesso ao painel.

**O que o painel mostra:**
- Cards: total de manifestações, pendentes, resolvidas, urgentes, tempo
  médio de resolução (calculado com `TIMESTAMPDIFF` no MySQL) e total de
  usuários cadastrados.
- Gráfico de pizza: distribuição por status.
- Gráfico de barras: manifestações por categoria.
- Gráfico de linha: evolução mensal (registradas vs. resolvidas) nos
  últimos 6 meses.
- Lista das perguntas mais feitas ao chat bot.
- Tabela de gestão: lista/filtra manifestações por status e permite abrir
  um modal para mudar o status e escrever a resposta oficial (que passa a
  aparecer para o usuário na consulta de protocolo).
- Gráficos feitos com **Chart.js** (CDN, sem instalação).

---

## 3. O que ficou de fora (e por quê)

- **Migração das páginas `.html` para `.php` usando `partials/nav.php`:**
  o arquivo já existe e está pronto, mas convertê-lo exigiria testar todas
  as páginas de novo (roteamento, extensões em links, etc.) — deixamos
  documentado como próximo passo, sem arriscar quebrar o que já funciona.
- **Fila assíncrona de e-mails:** hoje o envio do e-mail de redefinição
  acontece de forma síncrona dentro da própria requisição. Para o volume
  de uma ouvidoria escolar isso é perfeitamente aceitável; se o volume
  crescer muito, o próximo passo natural seria uma fila (ex. tabela
  `emails_pendentes` + um cron que processa).
- **2FA (autenticação em duas etapas):** não foi pedido, mas seria uma
  extensão natural da área de perfil/segurança no futuro.

---

## 4. Checklist de instalação (v3.0)

1. `mysql -u root -p < banco.sql` (ou o bloco de migração, se já tinha o
   banco v2.2)
2. `cp config.example.php config.php` e preencher credenciais
3. Gerar a senha de app do Gmail e preencher `MAIL_USER`/`MAIL_PASS`
4. (Opcional) Preencher `CHATBOT_AI_*` se quiser IA real no chat bot
5. Criar seu usuário e promovê-lo a gestor via `UPDATE usuarios SET tipo='gestor' ...`
6. Testar: cadastro → login → esqueci senha → perfil → chat bot → painel admin

## 5. Changelog v3.1 (ajustes pós-entrega)

- **[FIX-NAV-01] Navbar quebrando linha quando logado:** os itens extras
  (Meu Perfil, nome do usuário, Sair) deixavam a barra sem espaço e o
  texto de cada link quebrava em duas linhas dentro do próprio botão.
  `session.js` agora adiciona a classe `nav-compact` em `#navLinks`
  assim que detecta login, reduzindo fonte/padding só nesse estado
  (a navbar de visitante não logado continua do tamanho original).
- **[FIX-MAIL-01] "Esqueci minha senha" sem enviar e-mail de verdade:**
  na prática isso quase sempre é falta de configuração real do Gmail em
  `config.php` (o projeto nunca falha "visivelmente" de propósito, para
  não revelar se um e-mail existe no banco). Agora:
  - `config.example.php` vem com `APP_ENV = 'development'` por padrão —
    nesse modo, a resposta da API passa a incluir um bloco `debug_mail`
    (se o e-mail foi encontrado, se a MAIL_USER/MAIL_PASS estão
    preenchidas, se o envio foi tentado e qual foi o erro exato do SMTP).
  - `esqueci-senha.js` mostra esse diagnóstico no console (F12) e, se o
    envio falhar, um aviso na tela com o motivo.
  - `api/_mailer.php` ativa `SMTPDebug` do PHPMailer em desenvolvimento,
    gravando a conversa completa com o servidor Gmail em
    `logs/php-error.log` — a forma mais rápida de achar a causa real
    (senha de app errada, verificação em 2 etapas não ativada, ou a
    porta 587 bloqueada pelo provedor de hospedagem/rede, o que é comum
    em redes escolares e em alguns ambientes locais como XAMPP).
  - **Lembre-se de voltar `APP_ENV` para `'production'`** quando o site
    for para o ar de verdade — em produção esses detalhes de diagnóstico
    somem da resposta da API por segurança.
- **[UX-CHAT-01] Chat bot respondendo rápido demais:** o motor local de
  FAQ é só uma busca por palavra-chave, então respondia quase
  instantaneamente, o que parecia pouco natural. Adicionado um tempo de
  "digitação" simulado (proporcional ao tamanho da resposta, entre 0,7s
  e 2,2s) antes de a mensagem aparecer — tanto na primeira saudação
  quanto nas respostas seguintes.
- **[FIX-ADMIN-01] Cards do painel sobrepondo o texto do cabeçalho:**
  `.painel-header` foi originalmente desenhado (em `minhas-manifestacoes.css`)
  para uma saudação curta de uma linha, com os cards logo abaixo usando
  margem negativa para "encostar" no cabeçalho verde. No painel do
  desenvolvedor a saudação é bem mais longa ("Olá, Nome Completo — visão
  geral..."), e essa margem negativa acabava puxando os cards por cima do
  texto. Corrigido trocando a margem negativa de `.admin-wrap` por um
  espaçamento positivo — os cards agora sempre ficam abaixo do cabeçalho,
  sem risco de sobreposição, não importa o tamanho do nome/saudação.
- **[FIX-ADMIN-02] Números "0" parecendo a letra "O":** a fonte de
  destaque do site (Syne) desenha o algarismo 0 como um círculo perfeito,
  sem nenhum traço que o diferencie da letra O maiúscula — em cards como
  "Urgentes" ou "Tempo médio de resolução" com valor zero, ficava
  ambíguo (parecia "oh"). Os números dos cards do painel passaram a usar
  a fonte do corpo do site (Poppins), que não tem essa ambiguidade.
- **[FIX-MAIL-02] Link do e-mail quebrado se `APP_URL` fosse exatamente
  `'http://localhost'`:** o código usava essa string literal como
  "sentinela" para detectar "config.php não configurado" e, nesse caso,
  gerava um link relativo (`/redefinir-senha.html?...`) em vez de
  absoluto — o que não abre corretamente a partir de um cliente de
  e-mail. O problema é que `'http://localhost'` também é um valor real e
  válido para quem testa o projeto na raiz do XAMPP/Laragon (sem
  subpasta), então esse caso legítimo era tratado como "não configurado"
  por engano. Trocado o valor sentinela para string vazia (`''`), que só
  acontece quando `config.php` realmente não existe — agora qualquer
  `APP_URL` que você configurar, incluindo `http://localhost` puro, gera
  um link de e-mail correto. Corrigido em `api/_config.php`, `api/auth.php`,
  `api/perfil.php`, `api/chatbot.php` e `api/admin.php` (CORS).
  `config.example.php` também ganhou instruções mais claras de qual
  valor usar em cada cenário (raiz do localhost, subpasta, produção).
