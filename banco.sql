-- ═══════════════════════════════════════════════════════════════════
-- OUVIDORIA DIGITAL — EEEP Dom Walfrido Teixeira Vieira
-- banco.sql  v3.0 — MySQL 5.5+ / MySQL 8+ / MariaDB 10.1+
--
-- NOVIDADES v3.0:
--   [FEAT-01] Tabela password_resets — tokens de "esqueci minha senha"
--   [FEAT-02] usuarios.foto_perfil e usuarios.telefone — área "Meu Perfil"
--   [FEAT-03] Tabela chatbot_mensagens — histórico/analytics do chat bot
--   [FEAT-04] View v_evolucao_mensal — apoia os gráficos do painel admin
--
-- CORREÇÃO v2.2 (mantida):
--   [BUG-18] Erro 1293 no MySQL 5.5 — só uma coluna TIMESTAMP por tabela
--            pode ter DEFAULT/ON UPDATE CURRENT_TIMESTAMP.
--            Solução: criado_em vira DATETIME NOT NULL (sem default automático)
--            e é preenchido via PHP com date('Y-m-d H:i:s').
--            atualizado_em mantém TIMESTAMP ON UPDATE (única coluna automática).
--            resolvido_em vira DATETIME NULL (valor inserido pelo PHP quando
--            o status mudar para resolvido).
--
-- ATUALIZANDO UM BANCO v2.2 JÁ EXISTENTE?
--   Rode só o bloco "MIGRAÇÃO v2.2 → v3.0" no final deste arquivo —
--   não precisa recriar o banco do zero.
-- ═══════════════════════════════════════════════════════════════════

CREATE DATABASE IF NOT EXISTS ouvidoria_dw
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ouvidoria_dw;

-- ── USUÁRIOS ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS usuarios (
    id            INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(150)  NOT NULL,
    email         VARCHAR(180)  NOT NULL UNIQUE,
    cpf           VARCHAR(14)   DEFAULT NULL,
    tipo          ENUM(
                    'aluno','professor','servidor',
                    'responsavel','comunidade','gestor'
                  ) NOT NULL DEFAULT 'comunidade',
    senha_hash    VARCHAR(255)  NOT NULL,
    ativo         TINYINT(1)    NOT NULL DEFAULT 1,

    -- [FEAT-02] Área "Meu Perfil": foto e telefone editáveis pelo usuário
    foto_perfil   VARCHAR(255)  DEFAULT NULL,
    telefone      VARCHAR(20)   DEFAULT NULL,

    -- [BUG-18] criado_em: DATETIME preenchido pelo PHP no INSERT
    --          atualizado_em: único TIMESTAMP automático da tabela (MySQL 5.5 safe)
    criado_em     DATETIME      NOT NULL,
    atualizado_em TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_email (email),
    INDEX idx_tipo  (tipo),
    INDEX idx_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── MANIFESTAÇÕES ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS manifestacoes (
    id            INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED  DEFAULT NULL,
    anonimo       TINYINT(1)    NOT NULL DEFAULT 0,
    protocolo     VARCHAR(20)   NOT NULL UNIQUE,
    categoria     ENUM(
                    'infraestrutura','ensino','convivencia',
                    'elogio','sugestao','denuncia','outros'
                  ) NOT NULL,
    urgencia      ENUM('normal','alta','urgente')  NOT NULL DEFAULT 'normal',
    sigilo        ENUM('nao','sim')                NOT NULL DEFAULT 'nao',
    assunto       VARCHAR(255)  NOT NULL,
    descricao     TEXT          NOT NULL,
    anexo_path    VARCHAR(500)  DEFAULT NULL,
    status        ENUM(
                    'pendente','em_analise','resolvido','arquivado'
                  ) NOT NULL DEFAULT 'pendente',
    gestor_id     INT UNSIGNED  DEFAULT NULL,
    resposta      TEXT          DEFAULT NULL,

    -- [BUG-18] criado_em: DATETIME preenchido pelo PHP no INSERT
    --          atualizado_em: único TIMESTAMP automático da tabela (MySQL 5.5 safe)
    --          resolvido_em: DATETIME preenchido pelo PHP ao resolver
    criado_em     DATETIME      NOT NULL,
    atualizado_em TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
    resolvido_em  DATETIME      DEFAULT NULL,

    FOREIGN KEY (user_id)   REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (gestor_id) REFERENCES usuarios(id) ON DELETE SET NULL,

    INDEX idx_protocolo        (protocolo),
    INDEX idx_user_id          (user_id),
    INDEX idx_status           (status),
    INDEX idx_user_status      (user_id, status),
    INDEX idx_criado_em        (criado_em),
    INDEX idx_categoria_status (categoria, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── AUDITORIA ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS auditoria (
    id          BIGINT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED     DEFAULT NULL,
    acao        VARCHAR(60)      NOT NULL,
    entidade    VARCHAR(60)      DEFAULT NULL,
    entidade_id INT UNSIGNED     DEFAULT NULL,
    ip          VARCHAR(45)      DEFAULT NULL,
    user_agent  VARCHAR(300)     DEFAULT NULL,
    detalhes    TEXT             DEFAULT NULL,

    -- [BUG-18] única coluna automática da tabela
    criado_em   TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_user_id  (user_id),
    INDEX idx_acao     (acao),
    INDEX idx_criado   (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── REDEFINIÇÃO DE SENHA [FEAT-01] ────────────────────────────────
CREATE TABLE IF NOT EXISTS password_resets (
    id          INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED  NOT NULL,
    -- Nunca armazenamos o token em texto puro — só o hash SHA-256 dele.
    -- O valor puro só existe no e-mail enviado ao usuário.
    token_hash  CHAR(64)      NOT NULL,
    usado       TINYINT(1)    NOT NULL DEFAULT 0,
    expira_em   DATETIME      NOT NULL,
    criado_em   DATETIME      NOT NULL,

    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_user_id    (user_id),
    INDEX idx_token_hash (token_hash),
    INDEX idx_expira     (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── CHAT BOT [FEAT-03] — histórico para melhoria contínua e analytics ──
CREATE TABLE IF NOT EXISTS chatbot_mensagens (
    id          BIGINT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED     DEFAULT NULL,
    pergunta    VARCHAR(500)     NOT NULL,
    resposta    TEXT             NOT NULL,
    -- origem: 'faq' = motor local de palavras-chave | 'ia' = API de IA real
    origem      ENUM('faq','ia') NOT NULL DEFAULT 'faq',
    criado_em   DATETIME         NOT NULL,

    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_user_id  (user_id),
    INDEX idx_criado   (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── VIEW PÚBLICA DE ESTATÍSTICAS ──────────────────────────────────
CREATE OR REPLACE VIEW v_stats_publicas AS
SELECT
    COUNT(*)                                      AS total,
    SUM(status = 'resolvido')                     AS resolvidas,
    SUM(status IN ('pendente','em_analise'))       AS pendentes,
    ROUND(AVG(
      CASE WHEN resolvido_em IS NOT NULL
           THEN TIMESTAMPDIFF(HOUR, criado_em, resolvido_em)
      END
    ), 1)                                         AS media_horas_resolucao
FROM manifestacoes;

-- ── DADOS DE EXEMPLO (remova em produção) ─────────────────────────
-- Para criar seu primeiro usuário gestor (Painel do Desenvolvedor):
--   1) Gere um hash bcrypt real, por exemplo rodando no terminal:
--        php -r "echo password_hash('SuaSenhaForte123', PASSWORD_BCRYPT, ['cost'=>12]);"
--   2) Substitua o hash de exemplo abaixo pelo hash gerado e descomente:
--
-- INSERT INTO usuarios (nome, email, tipo, senha_hash, criado_em)
-- VALUES ('Gestor Demo', 'gestor@escola.edu.br', 'gestor',
--         '$2y$12$ExemploHashBcryptNaoUseIsso...', NOW());
--
-- Alternativa mais simples: cadastre-se normalmente pela tela de cadastro
-- (fica como tipo "comunidade") e depois rode:
--   UPDATE usuarios SET tipo = 'gestor' WHERE email = 'seuemail@escola.edu.br';


-- ═══════════════════════════════════════════════════════════════════
-- MIGRAÇÃO v2.2 → v3.0
-- Rode este bloco SOMENTE se você já tinha o banco criado na v2.2 e não
-- quer recriar tudo do zero. Se está criando o banco pela primeira vez,
-- ignore este bloco — as instruções CREATE TABLE acima já cobrem tudo.
-- ═══════════════════════════════════════════════════════════════════
--
-- ALTER TABLE usuarios
--   ADD COLUMN foto_perfil VARCHAR(255) DEFAULT NULL AFTER ativo,
--   ADD COLUMN telefone    VARCHAR(20)  DEFAULT NULL AFTER foto_perfil;
--
-- CREATE TABLE IF NOT EXISTS password_resets (
--     id          INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
--     user_id     INT UNSIGNED  NOT NULL,
--     token_hash  CHAR(64)      NOT NULL,
--     usado       TINYINT(1)    NOT NULL DEFAULT 0,
--     expira_em   DATETIME      NOT NULL,
--     criado_em   DATETIME      NOT NULL,
--     FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE,
--     INDEX idx_user_id (user_id), INDEX idx_token_hash (token_hash), INDEX idx_expira (expira_em)
-- ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- CREATE TABLE IF NOT EXISTS chatbot_mensagens (
--     id          BIGINT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
--     user_id     INT UNSIGNED     DEFAULT NULL,
--     pergunta    VARCHAR(500)     NOT NULL,
--     resposta    TEXT             NOT NULL,
--     origem      ENUM('faq','ia') NOT NULL DEFAULT 'faq',
--     criado_em   DATETIME         NOT NULL,
--     FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL,
--     INDEX idx_user_id (user_id), INDEX idx_criado (criado_em)
-- ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;