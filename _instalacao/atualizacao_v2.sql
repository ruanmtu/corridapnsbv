-- =====================================================================
--  ATUALIZAÇÃO v2 — use SOMENTE se o banco já foi instalado antes
--  (phpMyAdmin > selecione o banco > Importar > este arquivo)
--  Novidades: acesso da Gestão da Corrida, carteira e saques,
--  regulamento, integração Efí, modalidades com destaques/imagem.
-- =====================================================================
SET NAMES utf8mb4;

-- Papéis: "operador" passa a ser "gestao" (Gestão da Corrida)
ALTER TABLE staff MODIFY papel ENUM('admin','operador','gestao') NOT NULL DEFAULT 'gestao';
UPDATE staff SET papel = 'gestao' WHERE papel = 'operador';
ALTER TABLE staff MODIFY papel ENUM('admin','gestao') NOT NULL DEFAULT 'gestao';

-- Modalidades: tema de cor, destaques do card e imagem
ALTER TABLE modalidades
  ADD COLUMN tema VARCHAR(10) NOT NULL DEFAULT 'auto' AFTER campos_extras,
  ADD COLUMN destaques TEXT NULL AFTER tema,
  ADD COLUMN imagem VARCHAR(120) NULL AFTER destaques;

-- Inscrições: campos genéricos do gateway (Efí ou Mercado Pago)
ALTER TABLE inscricoes
  CHANGE mp_payment_id gw_id VARCHAR(64) NULL,
  CHANGE mp_qr_code gw_qr_code TEXT NULL,
  CHANGE mp_qr_base64 gw_qr_imagem MEDIUMTEXT NULL;

-- Saques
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

-- Novas configurações
INSERT IGNORE INTO configuracoes (chave, valor) VALUES
('inscricoes_inicio',  ''),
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
('schema_versao',      '2');

-- Se o Mercado Pago estava ligado, mantém
UPDATE configuracoes SET valor = 'mercadopago'
 WHERE chave = 'gateway' AND (SELECT v FROM (SELECT valor AS v FROM configuracoes WHERE chave = 'mp_ativo') t) = '1';
