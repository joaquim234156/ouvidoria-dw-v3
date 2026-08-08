# Ouvidoria Digital — EEEP Dom Walfrido Teixeira Vieira

Sistema web de ouvidoria escolar. PHP + jQuery + Bootstrap 5 + MySQL.

**Versão 3.0** — revisão geral de arquitetura/segurança + 4 novas funcionalidades:
esqueci minha senha (e-mail via Gmail), edição de perfil, chat bot com IA, e
painel do desenvolvedor/administrador com gráficos.

📄 Leia **`RELATORIO-REVISAO-E-MELHORIAS.md`** para o relatório completo da
revisão: o que foi encontrado, o que foi corrigido e por quê.

## Estrutura

```
ouvidoria-dw/
  api/
    _config.php        → Configuração central (carrega config.php da raiz)
    _db.php             → Conexão PDO única, reaproveitada por toda a API
    _helpers.php        → sanitize/resposta/sessão/auditoria/rate limit
    _mailer.php         → Envio de e-mail via Gmail SMTP (PHPMailer)
    auth.php            → Login, cadastro, logout, esqueci/redefinir senha
    perfil.php          → [NOVO] Editar perfil (nome, foto, CPF, telefone, senha)
    chatbot.php         → [NOVO] Chat bot (FAQ local + hook opcional de IA real)
    admin.php           → [NOVO] Dados do painel administrativo (protegido)
    vendor/phpmailer/   → PHPMailer vendorizado manualmente (sem Composer)
  admin/
    index.php           → [NOVO] Painel do desenvolvedor/gestor (protegido no servidor)
    admin.css / admin.js
  assets/
    css/                → Estilos por página
    js/
      script.js          → Login e cadastro
      session.js         → [NOVO] Sessão compartilhada entre páginas (DRY)
      chatbot.js         → [NOVO] Widget de chat flutuante (self-contained)
      perfil.js          → [NOVO] Lógica da página Meu Perfil
      esqueci-senha.js   → [NOVO]
      redefinir-senha.js → [NOVO]
      manifestacao.js / consulta.js / minhas-manifestacoes.js
  uploads/               → Anexos e avatars enviados por usuários (protegido por .htaccess)
  logs/                  → Logs de erro do PHP
  partials/
    nav.php              → Navbar em componente PHP (não usado atualmente — veja o relatório)
  manifestacao.html        → Homepage principal
  login.html                → Autenticação
  cadastro.html               → Cadastro multi-step
  esqueci-senha.html            → [NOVO] Solicitar redefinição de senha
  redefinir-senha.html           → [NOVO] Criar nova senha (via link do e-mail)
  perfil.html                     → [NOVO] Meu Perfil
  minhas-manifestacoes.html        → Histórico do usuário
  consulta.html                     → Consulta pública de protocolo
  banco.sql                          → Schema do banco de dados (v3.0)
  config.example.php                  → Template de configuração (copie para config.php)
  .gitignore                           → config.php, uploads e logs protegidos
```

## Configuração inicial

1. Crie o banco: `mysql -u root -p < banco.sql`
   *(se você já tinha o banco na v2.2, veja o bloco de migração no final do `banco.sql`)*
2. Copie o template de config: `cp config.example.php config.php`
3. Edite `config.php` com suas credenciais reais de banco de dados
4. Aponte o servidor (Apache/Nginx com PHP 7.4+) para a pasta raiz do projeto
5. Crie seu primeiro usuário **gestor** (veja `banco.sql`, seção "DADOS DE EXEMPLO")

## Configurando o "Esqueci minha senha" (Gmail)

1. Ative a verificação em 2 etapas na conta Google que vai enviar os e-mails
2. Gere uma **Senha de app** em <https://myaccount.google.com/apppasswords>
3. Em `config.php`, preencha:
   ```php
   define('MAIL_USER', 'sua-conta@gmail.com');
   define('MAIL_PASS', 'xxxxxxxxxxxxxxxx'); // senha de app, sem espaços
   define('MAIL_FROM', 'sua-conta@gmail.com');
   ```
4. Pronto — o link "Esqueceu a senha?" no login já funciona de ponta a ponta.

## Configurando o Chat Bot com IA real (opcional)

Por padrão o chat bot já funciona **sem nenhuma configuração**, usando um motor
local de perguntas frequentes. Para ligar uma IA de verdade, preencha em
`config.php`:
```php
define('CHATBOT_AI_ATIVO', true);
define('CHATBOT_AI_URL',   'https://api.openai.com/v1/chat/completions');
define('CHATBOT_AI_KEY',   'sk-...');
define('CHATBOT_AI_MODEL', 'gpt-4o-mini');
```
Se a chamada à IA falhar por qualquer motivo, o sistema volta automaticamente
para o motor local — o usuário nunca fica sem resposta.

## Acessando o Painel do Desenvolvedor/Administrador

Não existe login separado. Qualquer conta com `tipo = 'gestor'` no banco,
ao fazer o login normal, ganha acesso a `admin/index.php` (o link também
aparece automaticamente na navbar). Veja a explicação completa de por que
isso é feito assim — e não com um usuário/senha fixo — nos comentários do
topo de `admin/index.php` e no relatório de revisão.

## Segurança

- **Nunca versione `config.php`** — já está no `.gitignore`
- Endpoints autenticados usam a sessão do servidor (`$_SESSION`), nunca um
  `user_id` enviado pelo cliente
- `uploads/` tem um `.htaccess` que bloqueia execução de scripts enviados
- Senhas com bcrypt (`cost=12`), tokens de redefinição com hash SHA-256 e
  expiração de 1 hora, sessão regenerada a cada login (anti session-fixation)

## Histórico de revisões

- **v3.0** — Refatoração de arquitetura, correção de falha de controle de
  acesso (IDOR), + 4 funcionalidades novas (veja `RELATORIO-REVISAO-E-MELHORIAS.md`)
- **v2.2** — Correção do erro 1293 do MySQL 5.5 (várias colunas TIMESTAMP automáticas)
- **v2.0** — 16 bugs corrigidos (navbar dessincronizada, CSRF, protocolo
  seguro com `random_int()`, upload de anexo, credenciais externas — veja
  `relatorio-funcionalidades-ouvidoria-dw.txt`)
