-- =====================================================================
--  Plataforma de Inscrições - Corrida da Festa da Padroeira
--  Banco de dados MySQL / MariaDB (utf8mb4)
--  Importe este arquivo pelo phpMyAdmin da Hostinger.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Configurações gerais (editáveis no painel do administrador)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS configuracoes (
  chave  VARCHAR(60)  NOT NULL PRIMARY KEY,
  valor  TEXT         NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Usuários do painel:
--   admin  = administração da plataforma (desenvolvedores)
--   gestao = gestão da corrida (organização da paróquia)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS staff (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome          VARCHAR(120) NOT NULL,
  email         VARCHAR(160) NOT NULL UNIQUE,
  senha_hash    VARCHAR(255) NOT NULL,
  papel         ENUM('admin','gestao') NOT NULL DEFAULT 'gestao',
  ativo         TINYINT(1)   NOT NULL DEFAULT 1,
  ultimo_login  DATETIME     NULL,
  criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Contas dos participantes (site público)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS participantes (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome        VARCHAR(120) NOT NULL,
  email       VARCHAR(160) NOT NULL UNIQUE,
  telefone    VARCHAR(20)  NULL,
  senha_hash  VARCHAR(255) NOT NULL,
  reset_hash  CHAR(64)     NULL,
  reset_expira DATETIME    NULL,
  reset_pedido_em DATETIME NULL,
  criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Modalidades (criadas pelo administrador)
--   campos_extras: JSON com campos adicionais do formulário
--   tamanhos: lista separada por vírgula (ex.: P,M,G,GG)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modalidades (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome           VARCHAR(120) NOT NULL,
  descricao      TEXT         NULL,
  distancia      VARCHAR(40)  NULL,
  valor          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  idade_min      INT          NULL,
  idade_max      INT          NULL,
  vagas          INT          NULL,
  tamanhos       VARCHAR(255) NOT NULL DEFAULT 'P,M,G,GG',
  campos_extras  TEXT         NULL,
  tema           VARCHAR(10)  NOT NULL DEFAULT 'auto',
  destaques      TEXT         NULL,
  imagem         VARCHAR(120) NULL,
  ativo          TINYINT(1)   NOT NULL DEFAULT 1,
  encerrada      TINYINT(1)   NOT NULL DEFAULT 0,
  ordem          INT          NOT NULL DEFAULT 0,
  criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Cupons de desconto (percentual sobre o valor da modalidade)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cupons (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo         VARCHAR(40)  NOT NULL UNIQUE,
  percentual     DECIMAL(5,2) NOT NULL,
  limite_usos    INT          NULL,
  validade       DATE         NULL,
  modalidade_id  INT UNSIGNED NULL,
  ativo          TINYINT(1)   NOT NULL DEFAULT 1,
  criado_por     INT UNSIGNED NULL,
  criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cupom_modalidade FOREIGN KEY (modalidade_id) REFERENCES modalidades(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Pedidos: uma conta pode inscrever vários atletas de uma vez.
-- Um pedido = um pagamento Pix + um comprovante.
--   status: pendente (aguardando Pix/comprovante), em_analise (comprovante
--           enviado), confirmado, cancelado
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pedidos (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  participante_id         INT UNSIGNED NOT NULL,
  valor_original          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  desconto                DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  valor_final             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  cupom_id                INT UNSIGNED NULL,
  cupom_codigo            VARCHAR(40)  NULL,
  status                  ENUM('pendente','em_analise','confirmado','cancelado') NOT NULL DEFAULT 'pendente',
  comprovante_arquivo     VARCHAR(120) NULL,
  comprovante_enviado_em  DATETIME     NULL,
  confirmado_em           DATETIME     NULL,
  confirmado_por          VARCHAR(120) NULL,
  observacao_admin        TEXT         NULL,
  conferencia             VARCHAR(20)  NULL,
  conferido_em            DATETIME     NULL,
  conferido_por           VARCHAR(120) NULL,
  conferencia_obs         VARCHAR(255) NULL,
  criado_em               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pedido_status (status),
  CONSTRAINT fk_pedido_participante FOREIGN KEY (participante_id) REFERENCES participantes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Inscrições
--   status: pendente (aguardando pagamento), em_analise (comprovante
--           enviado), confirmada, cancelada
--   numero: número da inscrição, gerado na ordem de confirmação
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS inscricoes (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  participante_id         INT UNSIGNED NOT NULL,
  pedido_id               INT UNSIGNED NULL,
  modalidade_id           INT UNSIGNED NOT NULL,
  nome                    VARCHAR(120) NOT NULL,
  cpf                     CHAR(11)     NOT NULL,
  data_nascimento         DATE         NOT NULL,
  idade_ano               INT          NOT NULL,
  tamanho_camisa          VARCHAR(10)  NOT NULL,
  telefone                VARCHAR(20)  NOT NULL,
  email                   VARCHAR(160) NOT NULL,
  dados_extras            TEXT         NULL,
  valor_original          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  desconto                DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  valor_final             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  cupom_id                INT UNSIGNED NULL,
  cupom_codigo            VARCHAR(40)  NULL,
  status                  ENUM('pendente','em_analise','confirmada','cancelada') NOT NULL DEFAULT 'pendente',
  metodo_pagamento        VARCHAR(20)  NULL,
  pix_txid                VARCHAR(35)  NULL,
  gw_id                   VARCHAR(64)  NULL,
  gw_qr_code              TEXT         NULL,
  gw_qr_imagem            MEDIUMTEXT   NULL,
  comprovante_arquivo     VARCHAR(120) NULL,
  comprovante_enviado_em  DATETIME     NULL,
  numero                  INT UNSIGNED NULL UNIQUE,
  confirmado_em           DATETIME     NULL,
  confirmado_por          VARCHAR(120) NULL,
  observacao_admin        TEXT         NULL,
  criado_em               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em           DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_status (status),
  KEY idx_cpf (cpf),
  KEY idx_modalidade (modalidade_id),
  KEY idx_pedido (pedido_id),
  CONSTRAINT fk_insc_participante FOREIGN KEY (participante_id) REFERENCES participantes(id) ON DELETE CASCADE,
  CONSTRAINT fk_insc_modalidade   FOREIGN KEY (modalidade_id)   REFERENCES modalidades(id),
  CONSTRAINT fk_insc_cupom        FOREIGN KEY (cupom_id)        REFERENCES cupons(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Saques solicitados pela gestão da corrida (pagos manualmente via Pix
-- pela administração, que anexa o comprovante)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS saques (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  valor                DECIMAL(10,2) NOT NULL,
  chave_tipo           VARCHAR(20)  NOT NULL,
  chave                VARCHAR(140) NOT NULL,
  titular              VARCHAR(140) NOT NULL,
  observacao           TEXT         NULL,
  status               ENUM('solicitado','pago','recusado') NOT NULL DEFAULT 'solicitado',
  solicitado_por       INT UNSIGNED NULL,
  solicitado_em        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processado_por       INT UNSIGNED NULL,
  processado_em        DATETIME     NULL,
  comprovante_arquivo  VARCHAR(120) NULL,
  motivo_recusa        TEXT         NULL,
  KEY idx_saque_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Registro de ações da equipe (auditoria)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS emails (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  para       VARCHAR(160) NOT NULL,
  assunto    VARCHAR(190) NOT NULL,
  tipo       VARCHAR(20)  NOT NULL DEFAULT 'geral',
  situacao   VARCHAR(10)  NOT NULL,
  erro       VARCHAR(255) NULL,
  criado_em  DATETIME     NOT NULL,
  KEY idx_email_data (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS logs (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  staff_id   INT UNSIGNED NULL,
  acao       VARCHAR(80)  NOT NULL,
  detalhe    TEXT         NULL,
  criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- DADOS INICIAIS
-- =====================================================================
INSERT IGNORE INTO configuracoes (chave, valor) VALUES
('evento_nome',        '1ª Corrida da Paróquia'),
('evento_subtitulo',   'Caminhada e Corrida Kids em louvor a Nossa Senhora da Boa Viagem, nossa Padroeira.'),
('festa_periodo',      '2026 · 13 a 23 de dezembro'),
('evento_data',        '2026-12-20'),
('evento_hora',        '06:00'),
('evento_local',       'Saída em frente à Igreja Matriz de Boa Viagem'),
('evento_descricao',   'Venha participar com sua família! Toda a renda será revertida para a Festa de Nossa Senhora da Boa Viagem.'),
('contato_whatsapp',   ''),
('inscricoes_abertas', '1'),
('inscricoes_inicio',  ''),
('inscricoes_ate',     '2026-12-18'),
('evento_largada_obs', ''),
('regulamento_arquivo',''),
('regulamento_atualizado',''),
('gateway',            'manual'),
('efi_ambiente',       'producao'),
('efi_client_id',      ''),
('efi_client_secret',  ''),
('efi_chave',          ''),
('efi_certificado',    ''),
('efi_webhook_token',  ''),
('taxa_percentual',    '0'),
('taxa_fixa',          '0'),
('email_avisos',       ''),
('schema_versao', '8'),
('email_ativo', '0'),
('smtp_host', 'smtp.hostinger.com'),
('smtp_porta', '465'),
('smtp_seguranca', 'ssl'),
('smtp_usuario', ''),
('smtp_senha', ''),
('email_remetente', ''),
('email_remetente_nome', 'Corrida da Paróquia N. Sra. da Boa Viagem'),
('pix_tipo',           'telefone'),
('pix_chave',          '88988187915'),
('pix_titular_exibir', 'Paróquia Nossa Senhora da Boa Viagem'),
('pix_recebedor',      'PAROQUIA N S BOA VIAGEM'),
('pix_cidade',         'BOA VIAGEM'),
('mp_ativo',           '0'),
('mp_access_token',    ''),
('termo_texto',        'Declaro que estou em boas condições de saúde para participar do evento e autorizo o uso da minha imagem em fotos e vídeos do evento. Para menores de idade, o responsável declara estar de acordo.');

INSERT INTO modalidades (nome, descricao, distancia, valor, idade_min, idade_max, vagas, tamanhos, campos_extras, tema, destaques, ativo, ordem) VALUES
('Caminhada', 'Caminhada pelas ruas da cidade, aberta a todas as idades.', '2 km', 40.00, NULL, NULL, NULL,
 'PP,P,M,G,GG,XG', '[]', 'azul', 'Camiseta oficial da corrida\nRitmo livre, para toda a família', 1, 1),
('Corrida Kids', 'Corridinha infantil para crianças de até 12 anos (idade completada até 31/12).', '150 m', 25.00, NULL, 12, NULL,
 '2,4,6,8,10,12,14,PP',
 '[{"nome":"responsavel_nome","label":"Nome do responsável","tipo":"texto","obrigatorio":true,"opcoes":[]},{"nome":"responsavel_cpf","label":"CPF do responsável","tipo":"texto","obrigatorio":true,"opcoes":[]},{"nome":"responsavel_telefone","label":"Telefone do responsável","tipo":"texto","obrigatorio":true,"opcoes":[]}]',
 'dourado', 'Camiseta oficial da corrida\nIdade completada até 31/12', 1, 2);
