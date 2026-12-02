<?php
/* E-mail de envio (somente administrador): conta que manda a confirmação com o comprovante de inscrição
   e o link de "esqueci minha senha". */
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff(true);

if (is_post()) {
    csrf_check();
    $acao = post('acao');
    try {
        if ($acao === 'email') {
            $seg = post('smtp_seguranca') === 'tls' ? 'tls' : 'ssl';
            $porta = (int)post('smtp_porta') ?: ($seg === 'ssl' ? 465 : 587);
            $usuario = strtolower(trim(post('smtp_usuario')));
            if (post('email_ativo') === '1' && (!filter_var($usuario, FILTER_VALIDATE_EMAIL) || trim(post('smtp_host')) === '')) {
                throw new RuntimeException('Para ligar os e-mails, informe o servidor e o endereço da caixa de e-mail.');
            }
            setting_set('email_ativo', post('email_ativo') === '1' ? '1' : '0');
            setting_set('smtp_host', trim(post('smtp_host')));
            setting_set('smtp_porta', (string)$porta);
            setting_set('smtp_seguranca', $seg);
            setting_set('smtp_usuario', $usuario);
            setting_set('email_remetente', $usuario);
            setting_set('email_remetente_nome', trim(post('email_remetente_nome')) ?: 'Corrida da Paróquia');
            if ((string)($_POST['smtp_senha'] ?? '') !== '') setting_set('smtp_senha', (string)$_POST['smtp_senha']);
            if (post('email_ativo') === '1' && setting('smtp_senha') === '') throw new RuntimeException('Informe a senha da caixa de e-mail.');
            log_acao('salvar_email');
            flash('ok', post('email_ativo') === '1' ? 'E-mails automáticos ligados. Mande um teste para conferir.' : 'Configuração de e-mail salva (envio desligado).');
        } elseif ($acao === 'email_teste') {
            $para = strtolower(trim(post('para')));
            if (!filter_var($para, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Digite um e-mail válido para o teste.');
            if (setting('smtp_host') === '' || setting('smtp_usuario') === '' || setting('smtp_senha') === '') throw new RuntimeException('Salve primeiro o servidor, o e-mail e a senha.');
            try {
                email_teste($para);
            } catch (Throwable $ex) {
                throw new RuntimeException('O teste falhou: ' . $ex->getMessage());
            }
            flash('ok', 'E-mail de teste enviado para ' . $para . '. Confira a caixa de entrada (e o spam).');
        }
    } catch (RuntimeException $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect('admin/email.php');
}

$v = fn($k) => e(setting($k));
$ultEmails = q('SELECT * FROM emails ORDER BY id DESC LIMIT 12')->fetchAll();
$tipoEmail = ['confirmacao' => 'Confirmação + comprovante', 'divergencia' => 'Divergência', 'senha' => 'Nova senha', 'atualizacao' => 'Ficha atualizada', 'geral' => 'Aviso'];
$envios = q("SELECT COUNT(*) AS n, COALESCE(SUM(situacao = 'erro'), 0) AS erros FROM emails")->fetch();

admin_header('E-mail de envio');
?>
<div class="kpis kpis-3">
  <div class="kpi <?= email_ativo() ? 'kpi-ok' : 'kpi-warn' ?>"><span class="kpi-ico"><?= icone('email', 24) ?></span><div><small>Envio automático</small><strong style="font-size:1.4rem"><?= email_ativo() ? 'Ligado' : 'Desligado' ?></strong><span><?= email_ativo() ? e(setting('smtp_usuario')) : 'configure abaixo e mande um teste' ?></span></div></div>
  <div class="kpi kpi-info"><span class="kpi-ico"><?= icone('check', 24) ?></span><div><small>E-mails enviados</small><strong><?= (int)$envios['n'] - (int)$envios['erros'] ?></strong><span>confirmações, avisos e senhas</span></div></div>
  <div class="kpi kpi-gold"><span class="kpi-ico"><?= icone('alerta', 24) ?></span><div><small>Falharam</small><strong><?= (int)$envios['erros'] ?></strong><span>veja o motivo nos últimos envios</span></div></div>
</div>

<div class="card mt email-explica">
  <strong>O que é enviado:</strong>
  <span><?= icone('check', 16) ?> <b>Inscrição confirmada</b> com o <b>comprovante de inscrição em PDF</b> anexado, assim que o atleta envia o comprovante do Pix.</span>
  <span><?= icone('alerta', 16) ?> <b>Comprovante com problema</b>, quando a gestão registra uma divergência na Conferência.</span>
  <span><?= icone('cadeado', 16) ?> <b>Criar nova senha</b>, quando o atleta usa "Esqueci minha senha".</span>
</div>

<section class="secao secao-email" id="emails">
  <div class="secao-cab"><span class="kpi-ico"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span>
    <div><h2>E-mails automáticos</h2><p>Confirmação das inscrições, aviso de comprovante com problema e "esqueci minha senha"</p></div>
    <span class="badge <?= email_ativo() ? 'badge-ok' : 'badge-warn' ?>" style="margin-left:auto"><?= email_ativo() ? 'Ligado' : 'Desligado' ?></span></div>

  <div class="email-grid">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="acao" value="email">
      <label class="switch-linha"><input type="checkbox" name="email_ativo" value="1" <?= setting('email_ativo') === '1' ? 'checked' : '' ?>> <span>Enviar e-mails automáticos</span></label>
      <div class="form-row">
        <div class="field"><label>E-mail que envia</label><input type="email" name="smtp_usuario" value="<?= $v('smtp_usuario') ?>" placeholder="inscricoes@corridapnsbv.xyz" autocomplete="off"></div>
        <div class="field"><label>Senha desse e-mail</label><input type="password" name="smtp_senha" value="" placeholder="<?= setting('smtp_senha') !== '' ? '•••••••• guardada' : 'Senha da caixa de e-mail' ?>" autocomplete="new-password"><?php if (setting('smtp_senha') !== ''): ?><div class="help">Deixe vazio para manter a senha guardada.</div><?php endif; ?></div>
      </div>
      <div class="form-row email-servidor">
        <div class="field"><label>Servidor (SMTP)</label><input type="text" name="smtp_host" value="<?= $v('smtp_host') ?>" placeholder="smtp.hostinger.com"></div>
        <div class="field"><label>Porta</label><input type="number" name="smtp_porta" value="<?= $v('smtp_porta') ?>" placeholder="465"></div>
        <div class="field"><label>Segurança</label>
          <select name="smtp_seguranca"><option value="ssl" <?= setting('smtp_seguranca') !== 'tls' ? 'selected' : '' ?>>SSL (465)</option><option value="tls" <?= setting('smtp_seguranca') === 'tls' ? 'selected' : '' ?>>TLS (587)</option></select></div>
      </div>
      <div class="field"><label>Nome do remetente <span class="muted small">(como aparece na caixa de entrada)</span></label><input type="text" name="email_remetente_nome" maxlength="80" value="<?= $v('email_remetente_nome') ?>"></div>
      <div class="help">Na Hostinger: crie a caixa em <b>E-mails › Contas de e-mail</b> (ex.: inscricoes@seudominio) e use o servidor <b>smtp.hostinger.com</b>, porta <b>465</b>, SSL.</div>
      <button class="btn btn-gold mt" type="submit"><?= icone('check', 18) ?> Salvar e-mail</button>
    </form>

    <div>
      <form method="post" class="email-teste">
        <?= csrf_field() ?><input type="hidden" name="acao" value="email_teste">
        <label for="para"><b>Mandar um e-mail de teste</b></label>
        <div class="email-teste-linha">
          <input type="email" id="para" name="para" required placeholder="seu@email.com" value="<?= e(staff()['email'] ?? '') ?>">
          <button class="btn btn-light" type="submit">Testar</button>
        </div>
      </form>
      <h3 class="mt" style="margin-bottom:6px">Últimos envios</h3>
      <?php if (!$ultEmails): ?>
        <p class="muted small">Nenhum e-mail enviado ainda.</p>
      <?php else: ?>
        <ul class="email-log">
          <?php foreach ($ultEmails as $m): ?>
            <li class="<?= $m['situacao'] === 'erro' ? 'is-erro' : '' ?>">
              <span class="badge <?= $m['situacao'] === 'erro' ? 'badge-danger' : 'badge-ok' ?>"><?= $m['situacao'] === 'erro' ? 'Falhou' : 'Enviado' ?></span>
              <div><strong><?= e($tipoEmail[$m['tipo']] ?? $m['tipo']) ?></strong> · <?= e($m['para']) ?><br>
                <span class="small muted"><?= e(datahora_br($m['criado_em'])) ?></span>
                <?php if ($m['erro']): ?><br><span class="small" style="color:var(--danger)"><?= e($m['erro']) ?></span><?php endif; ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php admin_footer(); ?>
