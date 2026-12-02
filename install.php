<?php
/**
 * INSTALADOR — cria o primeiro administrador.
 * Depois de usar, APAGUE este arquivo do servidor.
 */
require __DIR__ . '/app/bootstrap.php';

$msg = '';
$erro = '';
try {
    $temStaff = (int)q('SELECT COUNT(*) FROM staff')->fetchColumn() > 0;
} catch (Throwable $ex) {
    exit('<p style="font-family:sans-serif;padding:30px">Não foi possível acessar o banco de dados. Confira os dados em <b>app/config.php</b> e se o arquivo <b>database.sql</b> foi importado.<br><small>' . e($ex->getMessage()) . '</small></p>');
}

if (!$temStaff && is_post()) {
    csrf_check();
    $nome = post('nome');
    $email = strtolower(post('email'));
    $senha = (string)($_POST['senha'] ?? '');
    if (mb_strlen($nome) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 8) {
        $erro = 'Preencha nome, um e-mail válido e senha com pelo menos 8 caracteres.';
    } else {
        q("INSERT INTO staff (nome, email, senha_hash, papel, ativo, criado_em) VALUES (?, ?, ?, 'admin', 1, ?)",
          [$nome, $email, password_hash($senha, PASSWORD_DEFAULT), agora()]);
        $temStaff = true;
        $msg = 'Administrador criado com sucesso!';
    }
}

admin_header('Instalação');
?>
<div class="card card-frame" style="max-width:460px;width:100%">
  <div class="form-head"><img class="auth-logo" src="<?= e(url('assets/img/logo-paroquia.png')) ?>" alt=""><h1>Instalação</h1><?= ornamento('short') ?></div>
  <?php if ($msg): ?><div class="alert alert-ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($temStaff): ?>
    <div class="alert alert-warn"><strong>Importante:</strong> apague o arquivo <code>install.php</code> do servidor agora (Gerenciador de Arquivos da Hostinger).</div>
    <a class="btn btn-block" href="<?= e(url('admin/login.php')) ?>">Ir para o painel</a>
  <?php else: ?>
    <p class="muted">Banco de dados conectado. Crie a conta do administrador principal.</p>
    <?php if ($erro): ?><div class="alert alert-erro"><?= e($erro) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="field"><label>Nome</label><input type="text" name="nome" required></div>
      <div class="field"><label>E-mail (login)</label><input type="email" name="email" required></div>
      <div class="field"><label>Senha (mín. 8 caracteres)</label><input type="password" name="senha" minlength="8" required></div>
      <button class="btn btn-block" type="submit">Criar administrador</button>
    </form>
  <?php endif; ?>
</div>
<?php admin_footer(); ?>
