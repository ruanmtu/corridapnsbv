<?php
declare(strict_types=1);

/**
 * Atualização automática do banco de dados.
 * Roda uma única vez por versão (controle em "schema_versao"):
 *   v2 — gestão da corrida, carteira/saques, regulamento, modalidades editáveis
 *   v3 — pagamento direto na conta da paróquia (Pix + comprovante obrigatório)
 *   v4 — pedidos com carrinho (vários atletas, um pagamento e um comprovante)
 *   v5 — inscrição confirmada ao anexar o comprovante + aba de conferência da gestão
 *   v6 — e-mails automáticos (confirmação, divergência) e "esqueci minha senha"
 *   v7 — destinatário do Pix fixo: Paróquia Nossa Senhora da Boa Viagem
 *   v8 — encerrar as inscrições de uma modalidade (sem tirá-la do site)
 * Pode rodar mais de uma vez sem estragar nada.
 */
const SCHEMA_VERSAO = 8;

function migrar_banco(): void
{
    try {
        $v = (int)q("SELECT valor FROM configuracoes WHERE chave = 'schema_versao'")->fetchColumn();
    } catch (Throwable $ex) {
        return; // banco ainda não instalado: o install.php / database.sql cuidam disso
    }
    if ($v >= SCHEMA_VERSAO) return;

    $pdo = db();
    if ($v < 2) migrar_v2($pdo);
    if ($v < 3) migrar_v3($pdo);
    if ($v < 4) migrar_v4($pdo);
    if ($v < 5) migrar_v5($pdo);
    if ($v < 6) migrar_v6($pdo);
    if ($v < 7) migrar_v7($pdo);
    if ($v < 8) migrar_v8($pdo);
    setting_set('schema_versao', (string)SCHEMA_VERSAO);
    setting('__reload__');
}

/* v4: pedidos (carrinho). Cada inscrição antiga vira um pedido de 1 atleta. */
function migrar_v4(PDO $pdo): void
{
    if (!(bool)$pdo->query("SHOW TABLES LIKE 'pedidos'")->fetchColumn()) {
        $pdo->exec("CREATE TABLE pedidos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            participante_id INT UNSIGNED NOT NULL,
            valor_original DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            desconto DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            valor_final DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cupom_id INT UNSIGNED NULL,
            cupom_codigo VARCHAR(40) NULL,
            status ENUM('pendente','em_analise','confirmado','cancelado') NOT NULL DEFAULT 'pendente',
            comprovante_arquivo VARCHAR(120) NULL,
            comprovante_enviado_em DATETIME NULL,
            confirmado_em DATETIME NULL,
            confirmado_por VARCHAR(120) NULL,
            observacao_admin TEXT NULL,
            criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_pedido_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $cols = array_column($pdo->query('SHOW COLUMNS FROM inscricoes')->fetchAll(), 'Field');
    if (!in_array('pedido_id', $cols, true)) {
        $pdo->exec('ALTER TABLE inscricoes ADD COLUMN pedido_id INT UNSIGNED NULL AFTER participante_id, ADD KEY idx_pedido (pedido_id)');
    }
    $mapa = ['pendente' => 'pendente', 'em_analise' => 'em_analise', 'confirmada' => 'confirmado', 'cancelada' => 'cancelado'];
    $ins = $pdo->prepare('INSERT INTO pedidos (participante_id, valor_original, desconto, valor_final, cupom_id, cupom_codigo, status,
        comprovante_arquivo, comprovante_enviado_em, confirmado_em, confirmado_por, observacao_admin, criado_em)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($pdo->query('SELECT * FROM inscricoes WHERE pedido_id IS NULL')->fetchAll() as $i) {
        $ins->execute([$i['participante_id'], $i['valor_original'], $i['desconto'], $i['valor_final'], $i['cupom_id'], $i['cupom_codigo'],
            $mapa[$i['status']] ?? 'pendente', $i['comprovante_arquivo'], $i['comprovante_enviado_em'], $i['confirmado_em'],
            $i['confirmado_por'], $i['observacao_admin'], $i['criado_em']]);
        $pdo->prepare('UPDATE inscricoes SET pedido_id = ? WHERE id = ?')->execute([(int)$pdo->lastInsertId(), $i['id']]);
    }
    // destinatário do Pix: a paróquia
    setting_set('pix_titular_exibir', 'Paróquia Nossa Senhora da Boa Viagem');
    setting_set('pix_recebedor', 'PAROQUIA N S BOA VIAGEM');
}

/* v3: pagamento direto na conta da paróquia (Pix manual + comprovante obrigatório) */
function migrar_v3(PDO $pdo): void
{
    $ins = $pdo->prepare('INSERT IGNORE INTO configuracoes (chave, valor) VALUES (?, ?)');
    $ins->execute(['pix_titular_exibir', 'Paróquia Nossa Senhora da Boa Viagem']);
    // chave Pix da paróquia informada pela organização
    setting_set('pix_tipo', 'telefone');
    setting_set('pix_chave', '88988187915');
    setting_set('pix_recebedor', 'PAROQUIA N S BOA VIAGEM');
    setting_set('pix_cidade', 'BOA VIAGEM');
    setting_set('gateway', 'manual');
}

function migrar_v2(PDO $pdo): void
{
    $colunas = function (string $tabela) use ($pdo): array {
        $out = [];
        foreach ($pdo->query('SHOW COLUMNS FROM `' . $tabela . '`')->fetchAll() as $c) {
            $out[$c['Field']] = strtolower((string)$c['Type']);
        }
        return $out;
    };
    $tabelaExiste = fn(string $t): bool => (bool)$pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetchColumn();

    // 1) papéis: operador → gestao
    $st = $colunas('staff');
    if (isset($st['papel']) && !str_contains($st['papel'], 'gestao')) {
        $pdo->exec("ALTER TABLE staff MODIFY papel ENUM('admin','operador','gestao') NOT NULL DEFAULT 'gestao'");
        $pdo->exec("UPDATE staff SET papel = 'gestao' WHERE papel = 'operador'");
        $pdo->exec("ALTER TABLE staff MODIFY papel ENUM('admin','gestao') NOT NULL DEFAULT 'gestao'");
    }

    // 2) modalidades: tema, destaques, imagem
    $md = $colunas('modalidades');
    if (!isset($md['tema']))      $pdo->exec("ALTER TABLE modalidades ADD COLUMN tema VARCHAR(10) NOT NULL DEFAULT 'auto'");
    if (!isset($md['destaques'])) $pdo->exec("ALTER TABLE modalidades ADD COLUMN destaques TEXT NULL");
    if (!isset($md['imagem']))    $pdo->exec("ALTER TABLE modalidades ADD COLUMN imagem VARCHAR(120) NULL");

    // 3) inscrições: campos genéricos do gateway
    $ic = $colunas('inscricoes');
    if (!isset($ic['gw_id'])) {
        $pdo->exec(isset($ic['mp_payment_id'])
            ? 'ALTER TABLE inscricoes CHANGE mp_payment_id gw_id VARCHAR(64) NULL'
            : 'ALTER TABLE inscricoes ADD COLUMN gw_id VARCHAR(64) NULL');
    }
    if (!isset($ic['gw_qr_code'])) {
        $pdo->exec(isset($ic['mp_qr_code'])
            ? 'ALTER TABLE inscricoes CHANGE mp_qr_code gw_qr_code TEXT NULL'
            : 'ALTER TABLE inscricoes ADD COLUMN gw_qr_code TEXT NULL');
    }
    if (!isset($ic['gw_qr_imagem'])) {
        $pdo->exec(isset($ic['mp_qr_base64'])
            ? 'ALTER TABLE inscricoes CHANGE mp_qr_base64 gw_qr_imagem MEDIUMTEXT NULL'
            : 'ALTER TABLE inscricoes ADD COLUMN gw_qr_imagem MEDIUMTEXT NULL');
        // QR antigo do Mercado Pago era só o base64: vira imagem completa
        $pdo->exec("UPDATE inscricoes SET gw_qr_imagem = CONCAT('data:image/png;base64,', gw_qr_imagem)
                    WHERE gw_qr_imagem IS NOT NULL AND gw_qr_imagem <> '' AND gw_qr_imagem NOT LIKE 'data:%'");
    }

    // 4) saques
    if (!$tabelaExiste('saques')) {
        $pdo->exec("CREATE TABLE saques (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            valor DECIMAL(10,2) NOT NULL,
            chave_tipo VARCHAR(20) NOT NULL,
            chave VARCHAR(140) NOT NULL,
            titular VARCHAR(140) NOT NULL,
            observacao TEXT NULL,
            status ENUM('solicitado','pago','recusado') NOT NULL DEFAULT 'solicitado',
            solicitado_por INT UNSIGNED NULL,
            solicitado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            processado_por INT UNSIGNED NULL,
            processado_em DATETIME NULL,
            comprovante_arquivo VARCHAR(120) NULL,
            motivo_recusa TEXT NULL,
            KEY idx_saque_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // 5) novas configurações
    $novas = [
        'inscricoes_inicio' => '', 'evento_largada_obs' => '', 'regulamento_arquivo' => '', 'regulamento_atualizado' => '',
        'gateway' => q("SELECT valor FROM configuracoes WHERE chave = 'mp_ativo'")->fetchColumn() === '1' ? 'mercadopago' : 'manual',
        'efi_ambiente' => 'producao', 'efi_client_id' => '', 'efi_client_secret' => '', 'efi_chave' => '',
        'efi_certificado' => '', 'efi_webhook_token' => '', 'taxa_percentual' => '0', 'taxa_fixa' => '0', 'email_avisos' => '',
    ];
    $ins = $pdo->prepare('INSERT IGNORE INTO configuracoes (chave, valor) VALUES (?, ?)');
    foreach ($novas as $k => $val) $ins->execute([$k, $val]);
}

/* v5: o comprovante confirma a inscrição; a gestão marca depois o que já conferiu. */
function migrar_v5(PDO $pdo): void
{
    $cols = array_column($pdo->query('SHOW COLUMNS FROM pedidos')->fetchAll(), 'Field');
    if (!in_array('conferencia', $cols, true)) {
        $pdo->exec("ALTER TABLE pedidos
            ADD COLUMN conferencia VARCHAR(20) NULL AFTER observacao_admin,
            ADD COLUMN conferido_em DATETIME NULL AFTER conferencia,
            ADD COLUMN conferido_por VARCHAR(120) NULL AFTER conferido_em,
            ADD COLUMN conferencia_obs VARCHAR(255) NULL AFTER conferido_por");
    }
    // Pedidos que já estavam confirmados pela gestão contam como conferidos.
    $pdo->exec("UPDATE pedidos SET conferencia = 'ok', conferido_em = confirmado_em, conferido_por = confirmado_por
                WHERE status = 'confirmado' AND conferencia IS NULL");
    // Comprovantes que esperavam análise passam a confirmar a inscrição (e entram na conferência).
    foreach ($pdo->query("SELECT id FROM pedidos WHERE status = 'em_analise'")->fetchAll() as $r) {
        confirmar_pedido((int)$r['id'], 'Comprovante anexado pelo atleta');
    }
}

/* v6: e-mails automáticos e redefinição de senha por e-mail. */
function migrar_v6(PDO $pdo): void
{
    $cols = array_column($pdo->query('SHOW COLUMNS FROM participantes')->fetchAll(), 'Field');
    if (!in_array('reset_hash', $cols, true)) {
        $pdo->exec('ALTER TABLE participantes
            ADD COLUMN reset_hash CHAR(64) NULL AFTER senha_hash,
            ADD COLUMN reset_expira DATETIME NULL AFTER reset_hash,
            ADD COLUMN reset_pedido_em DATETIME NULL AFTER reset_expira');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS emails (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        para VARCHAR(160) NOT NULL,
        assunto VARCHAR(190) NOT NULL,
        tipo VARCHAR(20) NOT NULL DEFAULT 'geral',
        situacao VARCHAR(10) NOT NULL,
        erro VARCHAR(255) NULL,
        criado_em DATETIME NOT NULL,
        KEY idx_email_data (criado_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $padrao = ['email_ativo' => '0', 'smtp_host' => 'smtp.hostinger.com', 'smtp_porta' => '465', 'smtp_seguranca' => 'ssl',
               'smtp_usuario' => '', 'smtp_senha' => '', 'email_remetente' => '', 'email_remetente_nome' => 'Corrida da Paróquia N. Sra. da Boa Viagem'];
    $ins = $pdo->prepare('INSERT IGNORE INTO configuracoes (chave, valor) VALUES (?, ?)');
    foreach ($padrao as $k => $v) $ins->execute([$k, $v]);
}

/* v7: o destinatário do Pix é sempre a paróquia (remove qualquer nome de pessoa salvo antes). */
function migrar_v7(PDO $pdo): void
{
    $up = $pdo->prepare('UPDATE configuracoes SET valor = ? WHERE chave = ?');
    $up->execute(['Paróquia Nossa Senhora da Boa Viagem', 'pix_titular_exibir']);
    $up->execute(['PAROQUIA N S BOA VIAGEM', 'pix_recebedor']);
}

/* v8: cada modalidade pode ter as inscrições encerradas, continuando visível no site. */
function migrar_v8(PDO $pdo): void
{
    $cols = array_column($pdo->query('SHOW COLUMNS FROM modalidades')->fetchAll(), 'Field');
    if (!in_array('encerrada', $cols, true)) {
        $pdo->exec('ALTER TABLE modalidades ADD COLUMN encerrada TINYINT(1) NOT NULL DEFAULT 0 AFTER ativo');
    }
}
