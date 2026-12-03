<?php
declare(strict_types=1);

/**
 * E-mails automáticos (confirmação de inscrição, divergência no comprovante e "esqueci minha senha").
 * Envia pelo servidor SMTP da caixa de e-mail da Hostinger (ou outro), configurado em
 * Gestão da Corrida › Dados da corrida › E-mails automáticos. Não depende de biblioteca externa.
 */

function email_ativo(): bool
{
    return setting('email_ativo') === '1' && setting('smtp_host') !== '' && setting('smtp_usuario') !== '' && setting('smtp_senha') !== '';
}

/** Envia um e-mail e registra o resultado. Nunca interrompe a página: devolve true/false. */
function email_enviar(string $para, string $nome, string $assunto, string $html, string $texto, string $tipo = 'geral', array $anexos = []): bool
{
    $para = trim($para);
    if (!email_ativo() || !filter_var($para, FILTER_VALIDATE_EMAIL)) return false;
    $erro = null;
    try {
        smtp_enviar($para, $nome, $assunto, $html, $texto, $anexos);
    } catch (Throwable $ex) {
        $erro = mb_substr($ex->getMessage(), 0, 250);
    }
    try {
        q('INSERT INTO emails (para, assunto, tipo, situacao, erro, criado_em) VALUES (?, ?, ?, ?, ?, ?)',
          [$para, mb_substr($assunto, 0, 190), $tipo, $erro ? 'erro' : 'enviado', $erro, agora()]);
    } catch (Throwable $ex) {
        // o registro é só informativo
    }
    return $erro === null;
}

/** Cliente SMTP mínimo: SSL (porta 465) ou STARTTLS (porta 587), autenticação LOGIN. $anexos = [nome => bytes] */
function smtp_enviar(string $para, string $nome, string $assunto, string $html, string $texto, array $anexos = []): void
{
    $host = setting('smtp_host');
    $porta = (int)setting('smtp_porta') ?: 465;
    $seg = setting('smtp_seguranca') ?: 'ssl';
    $usuario = setting('smtp_usuario');
    $senha = setting('smtp_senha');
    $remetente = setting('email_remetente') ?: $usuario;
    $remNome = setting('email_remetente_nome') ?: 'Corrida da Paróquia';
    foreach ([$para, $nome, $remetente, $remNome, $assunto] as $v) {
        if (preg_match('/[\r\n]/', $v)) throw new RuntimeException('Endereço ou assunto inválido.');
    }

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $alvo = ($seg === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $porta;
    $fp = @stream_socket_client($alvo, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException('Não foi possível conectar ao servidor de e-mail (' . ($errstr ?: 'erro ' . $errno) . ').');
    stream_set_timeout($fp, 20);

    $ler = function () use ($fp): string {
        $r = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        return $r;
    };
    $cmd = function (?string $c, array $ok, bool $oculto = false) use ($fp, $ler): string {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $ler();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) {
            $mostra = $oculto ? '(credencial)' : (string)$c;
            throw new RuntimeException('Servidor de e-mail recusou ' . ($c === null ? 'a conexão' : $mostra) . ': ' . trim($r ?: 'sem resposta'));
        }
        return $r;
    };

    try {
        $cmd(null, [220]);
        $ehlo = 'EHLO ' . (parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost');
        $cmd($ehlo, [250]);
        if ($seg === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Falha ao iniciar a conexão segura (TLS).');
            $cmd($ehlo, [250]);
        }
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($usuario), [334], true);
        try {
            $cmd(base64_encode($senha), [235], true);
        } catch (RuntimeException $ex) {
            throw new RuntimeException('Usuário ou senha do e-mail incorretos. Confira a caixa de e-mail na Hostinger.');
        }
        $cmd('MAIL FROM:<' . $remetente . '>', [250]);
        $cmd('RCPT TO:<' . $para . '>', [250, 251]);
        $cmd('DATA', [354]);

        $enc = fn(string $t) => '=?UTF-8?B?' . base64_encode($t) . '?=';
        $limite = 'b' . bin2hex(random_bytes(12));
        $misto = 'm' . bin2hex(random_bytes(12));
        $dominio = substr(strrchr($remetente, '@') ?: '@localhost', 1);
        $msg = 'Date: ' . date('r') . "\r\n"
             . 'From: ' . $enc($remNome) . ' <' . $remetente . ">\r\n"
             . 'To: ' . ($nome !== '' ? $enc($nome) . ' ' : '') . '<' . $para . ">\r\n"
             . 'Subject: ' . $enc($assunto) . "\r\n"
             . 'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $dominio . ">\r\n"
             . "MIME-Version: 1.0\r\n";
        $alt = 'Content-Type: multipart/alternative; boundary="' . $limite . "\"\r\n\r\n"
             . '--' . $limite . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
             . chunk_split(base64_encode($texto)) . "\r\n"
             . '--' . $limite . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
             . chunk_split(base64_encode($html)) . "\r\n"
             . '--' . $limite . "--\r\n";
        if ($anexos) {
            $msg .= 'Content-Type: multipart/mixed; boundary="' . $misto . "\"\r\n\r\n--" . $misto . "\r\n" . $alt;
            foreach ($anexos as $arq => $bytes) {
                $arq = preg_replace('/[^A-Za-z0-9._-]/', '-', (string)$arq);
                $msg .= "\r\n--" . $misto . "\r\nContent-Type: application/pdf; name=\"" . $arq . "\"\r\n"
                      . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $arq . "\"\r\n\r\n"
                      . chunk_split(base64_encode($bytes));
            }
            $msg .= "\r\n--" . $misto . "--\r\n";
        } else {
            $msg .= $alt;
        }
        $cmd($msg . "\r\n.", [250]);
        fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

/* ================================================================
 * Modelo visual (cores da festa) — tabelas e estilos inline para funcionar em qualquer app de e-mail
 * ================================================================ */
function email_layout(string $titulo, string $corpo, ?array $botao = null): string
{
    $logo = url('assets/img/logo-paroquia-branco.png');
    $evento = e(setting('evento_nome'));
    $zap = digitos(setting('contato_whatsapp'));
    $btn = '';
    if ($botao) {
        $btn = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:26px auto 6px"><tr><td style="border-radius:999px;background:#c9a64b">'
             . '<a href="' . e($botao[1]) . '" style="display:inline-block;padding:14px 30px;font:bold 16px Arial,Helvetica,sans-serif;color:#1f1606;text-decoration:none;border-radius:999px">'
             . e($botao[0]) . '</a></td></tr></table>';
    }
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($titulo) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#eef2f8">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f8"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #dfe6f1">'
        . '<tr><td align="center" style="background:#0a2a52;padding:26px 20px 22px;border-bottom:4px solid #c9a64b">'
        . '<img src="' . e($logo) . '" width="72" height="72" alt="Paróquia Nossa Senhora da Boa Viagem" style="display:block;margin:0 auto 10px;width:72px;height:72px">'
        . '<div style="font:bold 12px Arial,Helvetica,sans-serif;letter-spacing:2px;text-transform:uppercase;color:#e7cf8a">' . $evento . '</div>'
        . '<div style="font:13px Arial,Helvetica,sans-serif;color:#c9d5e8;margin-top:4px">Paróquia Nossa Senhora da Boa Viagem</div></td></tr>'
        . '<tr><td style="padding:30px 30px 10px;font:16px/1.55 Arial,Helvetica,sans-serif;color:#24324a">'
        . '<h1 style="margin:0 0 14px;font:bold 24px Georgia,\'Times New Roman\',serif;color:#0a2a52">' . e($titulo) . '</h1>'
        . $corpo . $btn . '</td></tr>'
        . '<tr><td align="center" style="padding:18px 30px 26px;font:13px/1.5 Arial,Helvetica,sans-serif;color:#7a879c">'
        . '<div style="color:#b08a2e;font-style:italic;margin-bottom:6px">✦ Que Nossa Senhora da Boa Viagem nos acompanhe ✦</div>'
        . ($zap ? 'Dúvidas? Fale com a organização pelo WhatsApp ' . e(fone_fmt($zap)) . '.<br>' : '')
        . 'Este é um e-mail automático, não precisa responder.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** E-mail de inscrições confirmadas, com os números de cada atleta. */
function email_confirmacao_pedido(int $pedidoId): bool
{
    $pd = pedido_carregar($pedidoId);
    if (!$pd || $pd['status'] !== 'confirmado') return false;
    $ativos = array_values(array_filter($pd['atletas'], fn($a) => $a['status'] !== 'cancelada'));
    $linhas = ''; $txt = '';
    foreach ($ativos as $a) {
        $linhas .= '<tr><td style="padding:10px 12px;border-bottom:1px solid #e6ecf5;white-space:nowrap;font:bold 18px Arial,Helvetica,sans-serif;color:#0a2a52">Nº ' . e(numero_fmt($a['numero'])) . '</td>'
                 . '<td style="padding:10px 12px;border-bottom:1px solid #e6ecf5;font:15px Arial,Helvetica,sans-serif;color:#24324a"><b>' . e($a['nome']) . '</b><br>'
                 . '<span style="color:#6b7a93;font-size:13px">' . e($a['modalidade']) . ($a['distancia'] ? ' · ' . e($a['distancia']) : '') . ' · Camiseta ' . e($a['tamanho_camisa']) . '</span></td></tr>';
        $txt .= '- Nº ' . numero_fmt($a['numero']) . ' · ' . $a['nome'] . ' (' . $a['modalidade'] . ', camiseta ' . $a['tamanho_camisa'] . ")\n";
    }
    $quando = data_br(setting('evento_data')) . (setting('evento_hora') ? ' às ' . setting('evento_hora') : '');
    $info = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;background:#f6f8fc;border-radius:12px">'
          . '<tr><td style="padding:14px 16px;font:14px/1.7 Arial,Helvetica,sans-serif;color:#24324a">'
          . '<b>Data:</b> ' . e($quando) . '<br><b>Local de largada:</b> ' . e(setting('evento_local'))
          . '<br><b>Pedido:</b> ' . e(pedido_codigo($pedidoId)) . ' · ' . money($pd['valor_final']) . '</td></tr></table>';
    $corpo = '<p style="margin:0 0 12px">Olá, ' . e(explode(' ', trim($pd['conta_nome']))[0]) . '! Suas inscrições estão <b style="color:#2e8b57">confirmadas</b>. '
           . 'Guarde os números abaixo: eles serão pedidos na retirada dos kits.</p>'
           . '<p style="margin:0 0 14px;background:#faf3df;border-radius:10px;padding:10px 12px;font-size:14px;color:#6b5418">📎 O <b>comprovante de inscrição em PDF</b> vai anexado a este e-mail. Apresente-o na retirada do kit.</p>'
           . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6ecf5;border-radius:12px;border-collapse:separate;overflow:hidden">' . $linhas . '</table>'
           . $info
           . ($pd['conferencia'] === 'ok' ? '' : '<p style="margin:16px 0 0;font-size:14px;color:#6b7a93">A organização ainda confere o comprovante do Pix. Se houver algum problema, avisaremos por aqui.</p>');
    $link = url('pagamento.php?pedido=' . $pedidoId);
    $html = email_layout('Inscrições confirmadas!', $corpo, ['Ver minhas inscrições', $link]);
    $texto = "Olá! Suas inscrições na " . setting('evento_nome') . " estão confirmadas. O comprovante de inscrição em PDF vai anexado.\n\n" . $txt
           . "\nData: $quando\nLocal: " . setting('evento_local') . "\nPedido: " . pedido_codigo($pedidoId) . "\n\nVer inscrições: $link\n";
    $anexos = [];
    try {
        $pdf = comprovante_inscricao_pdf($pedidoId);
        if ($pdf) $anexos[comprovante_nome_arquivo($pd)] = $pdf;
    } catch (Throwable $ex) {
        // sem o anexo, o e-mail ainda vai com os números e o link
    }
    return email_enviar($pd['conta_email'], $pd['conta_nome'], 'Inscrições confirmadas · ' . setting('evento_nome'), $html, $texto, 'confirmacao', $anexos);
}

/**
 * Reenvio manual (Gestão) do e-mail de confirmação com o comprovante de inscrição em PDF atualizado.
 * Devolve [ok, mensagem para mostrar na tela].
 */
function email_reenviar_confirmacao(int $pedidoId): array
{
    $pd = pedido_carregar($pedidoId);
    if (!$pd || $pd['status'] !== 'confirmado') return [false, 'Só é possível reenviar o e-mail de pedidos confirmados.'];
    if (!email_ativo()) return [false, 'O envio de e-mail está desligado. O administrador liga em Administração › E-mail de envio.'];
    if (email_confirmacao_pedido($pedidoId)) {
        log_acao('reenviar_email_confirmacao', pedido_codigo($pedidoId) . ' → ' . $pd['conta_email']);
        return [true, 'E-mail de confirmação reenviado para ' . $pd['conta_email'] . ', com o comprovante de inscrição atualizado em anexo.'];
    }
    return [false, 'Não foi possível enviar o e-mail para ' . $pd['conta_email'] . '. Veja o motivo em Administração › E-mail de envio › Últimos envios.'];
}

/** Ficha corrigida pela organização: manda o comprovante de inscrição novo daquele atleta. */
function email_inscricao_atualizada(int $pedidoId, int $inscricaoId): bool
{
    $pd = pedido_carregar($pedidoId);
    if (!$pd) return false;
    $a = null;
    foreach ($pd['atletas'] as $x) if ((int)$x['id'] === $inscricaoId) $a = $x;
    if (!$a || $a['status'] !== 'confirmada') return false;
    $pdf = comprovante_inscricao_pdf($pedidoId, $inscricaoId);
    if (!$pdf) return false;
    $link = url('pagamento.php?pedido=' . $pedidoId);
    $corpo = '<p style="margin:0 0 12px">Olá, ' . e(explode(' ', trim($pd['conta_nome']))[0]) . '! A organização <b>atualizou os dados</b> de uma inscrição do seu pedido <b>' . e(pedido_codigo($pedidoId)) . '</b>.</p>'
           . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e6ecf5;border-radius:12px;border-collapse:separate"><tr>'
           . '<td style="padding:12px 14px;white-space:nowrap;font:bold 20px Arial,Helvetica,sans-serif;color:#0a2a52">Nº ' . e(numero_fmt($a['numero'])) . '</td>'
           . '<td style="padding:12px 14px;font:15px Arial,Helvetica,sans-serif;color:#24324a"><b>' . e($a['nome']) . '</b><br><span style="color:#6b7a93;font-size:13px">'
           . e($a['modalidade']) . ' · Camiseta ' . e($a['tamanho_camisa']) . '</span></td></tr></table>'
           . '<p style="margin:14px 0 0;background:#faf3df;border-radius:10px;padding:10px 12px;font-size:14px;color:#6b5418">📎 O <b>novo comprovante de inscrição</b> vai anexado. Use este no lugar do anterior na retirada do kit.</p>';
    $html = email_layout('Inscrição atualizada', $corpo, ['Ver minhas inscrições', $link]);
    $texto = 'A organização atualizou os dados da inscrição Nº ' . numero_fmt($a['numero']) . ' (' . $a['nome'] . ', ' . $a['modalidade'] . ').'
           . "\nO novo comprovante de inscrição vai anexado. Ver inscrições: $link\n";
    return email_enviar($pd['conta_email'], $pd['conta_nome'], 'Inscrição atualizada · Nº ' . numero_fmt($a['numero']) . ' · ' . setting('evento_nome'),
        $html, $texto, 'atualizacao', [comprovante_nome_arquivo($pd, $a) => $pdf]);
}

/** Aviso de que o comprovante não confere, com o motivo e o link para enviar outro. */
function email_divergencia(int $pedidoId): bool
{
    $pd = pedido_carregar($pedidoId);
    if (!$pd || $pd['conferencia'] !== 'divergente') return false;
    $link = url('pagamento.php?pedido=' . $pedidoId);
    $titular = pix_destinatario();
    $corpo = '<p style="margin:0 0 12px">Olá, ' . e(explode(' ', trim($pd['conta_nome']))[0]) . '. Ao conferir o comprovante do pedido <b>' . e(pedido_codigo($pedidoId)) . '</b>, a organização encontrou um problema:</p>'
           . '<div style="background:#fff3f2;border-left:4px solid #c0392b;border-radius:8px;padding:12px 14px;color:#8a2a20;margin:0 0 14px">' . e($pd['conferencia_obs'] ?: 'O comprovante não confere.') . '</div>'
           . '<p style="margin:0">O Pix deve ser de <b>' . money($pd['valor_final']) . '</b> para <b>' . e($titular) . '</b> (chave ' . e(pix_chave_exibir()) . '). '
           . 'Envie o comprovante correto pelo botão abaixo.</p>';
    $html = email_layout('Precisamos de outro comprovante', $corpo, ['Enviar comprovante', $link]);
    $texto = 'A organização encontrou um problema no comprovante do pedido ' . pedido_codigo($pedidoId) . ': ' . ($pd['conferencia_obs'] ?: 'não confere')
           . "\nO Pix deve ser de " . strip_tags(money($pd['valor_final'])) . " para $titular.\nEnvie o comprovante correto: $link\n";
    return email_enviar($pd['conta_email'], $pd['conta_nome'], 'Comprovante com problema · pedido ' . pedido_codigo($pedidoId), $html, $texto, 'divergencia');
}

/** Link para criar uma nova senha (vale por 1 hora). */
function email_redefinir_senha(array $conta, string $link): bool
{
    $corpo = '<p style="margin:0 0 12px">Olá, ' . e(explode(' ', trim($conta['nome']))[0]) . '! Recebemos um pedido para criar uma nova senha na sua conta de inscrições.</p>'
           . '<p style="margin:0">Clique no botão para escolher a nova senha. O link vale por <b>1 hora</b> e só pode ser usado uma vez.</p>';
    $corpo2 = '<p style="margin:18px 0 0;font-size:13px;color:#6b7a93">Se não foi você, ignore este e-mail: sua senha continua a mesma.<br>'
            . 'Se o botão não abrir, copie o endereço: <span style="word-break:break-all;color:#0a2a52">' . e($link) . '</span></p>';
    $html = email_layout('Criar nova senha', $corpo . '%%BOTAO%%' . $corpo2, null);
    $btn = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px auto 6px"><tr><td style="border-radius:999px;background:#c9a64b">'
         . '<a href="' . e($link) . '" style="display:inline-block;padding:14px 30px;font:bold 16px Arial,Helvetica,sans-serif;color:#1f1606;text-decoration:none;border-radius:999px">Criar nova senha</a></td></tr></table>';
    $html = str_replace('%%BOTAO%%', $btn, $html);
    $texto = "Recebemos um pedido para criar uma nova senha na sua conta.\nAbra o link (vale por 1 hora): $link\n\nSe não foi você, ignore este e-mail.\n";
    return email_enviar($conta['email'], $conta['nome'], 'Criar nova senha · ' . setting('evento_nome'), $html, $texto, 'senha');
}

/** E-mail de teste mandado pela Gestão para conferir a configuração. Lança o erro para mostrar na tela. */
function email_teste(string $para): void
{
    $html = email_layout('Teste de e-mail', '<p style="margin:0">Tudo certo! Os e-mails automáticos da plataforma estão funcionando.</p>');
    smtp_enviar($para, '', 'Teste de e-mail · ' . setting('evento_nome'), $html, "Tudo certo! Os e-mails automáticos estão funcionando.\n");
}
