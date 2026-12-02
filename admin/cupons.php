<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff();

if (is_post()) {
    csrf_check();
    $acao = post('acao');
    $id = (int)post('id');

    if ($acao === 'salvar') {
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', post('codigo')) ?? '');
        $pct = (float)str_replace(',', '.', post('percentual'));
        if ($codigo === '' || $pct <= 0 || $pct > 100) {
            flash('erro', 'Informe o código (letras e números) e um percentual entre 1 e 100.');
            redirect('admin/cupons.php' . ($id ? '?editar=' . $id : ''));
        }
        $dup = q('SELECT id FROM cupons WHERE codigo = ? AND id <> ?', [$codigo, $id])->fetch();
        if ($dup) {
            flash('erro', 'Já existe um cupom com este código.');
            redirect('admin/cupons.php' . ($id ? '?editar=' . $id : ''));
        }
        $dados = [
            $codigo, $pct,
            post('limite_usos') === '' ? null : (int)post('limite_usos'),
            post('validade') === '' ? null : post('validade'),
            (int)post('modalidade_id') ?: null,
            post('ativo') === '0' ? 0 : 1,
        ];
        if ($id) {
            $dados[] = $id;
            q('UPDATE cupons SET codigo=?, percentual=?, limite_usos=?, validade=?, modalidade_id=?, ativo=? WHERE id=?', $dados);
        } else {
            $dados[] = $s['id'];
            $dados[] = agora();
            q('INSERT INTO cupons (codigo, percentual, limite_usos, validade, modalidade_id, ativo, criado_por, criado_em) VALUES (?,?,?,?,?,?,?,?)', $dados);
        }
        log_acao('salvar_cupom', $codigo . ' ' . $pct . '%');
        flash('ok', 'Cupom ' . $codigo . ' salvo.');
        redirect('admin/cupons.php');
    }

    if ($acao === 'alternar' && $id) {
        q('UPDATE cupons SET ativo = 1 - ativo WHERE id = ?', [$id]);
        redirect('admin/cupons.php');
    }

    if ($acao === 'excluir' && $id) {
        $usos = (int)q('SELECT COUNT(*) FROM inscricoes WHERE cupom_id = ?', [$id])->fetchColumn();
        if ($usos) {
            q('UPDATE cupons SET ativo = 0 WHERE id = ?', [$id]);
            flash('info', 'O cupom já foi usado, então foi apenas desativado.');
        } else {
            q('DELETE FROM cupons WHERE id = ?', [$id]);
            flash('ok', 'Cupom excluído.');
        }
        redirect('admin/cupons.php');
    }
}

$modalidades = q('SELECT id, nome FROM modalidades ORDER BY ordem, id')->fetchAll();
$c = ['id' => 0, 'codigo' => '', 'percentual' => '10', 'limite_usos' => null, 'validade' => null, 'modalidade_id' => null, 'ativo' => 1];
if (get('editar')) {
    $c = q('SELECT * FROM cupons WHERE id = ?', [(int)get('editar')])->fetch() ?: $c;
}
$lista = q("SELECT c.*, m.nome AS modalidade,
              (SELECT COUNT(*) FROM inscricoes i WHERE i.cupom_id = c.id AND i.status <> 'cancelada') AS usos,
              (SELECT COUNT(*) FROM inscricoes i WHERE i.cupom_id = c.id AND i.status = 'confirmada') AS usos_conf
            FROM cupons c LEFT JOIN modalidades m ON m.id = c.modalidade_id ORDER BY c.id DESC")->fetchAll();

admin_header('Cupons de desconto');
?>
<form class="card" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="acao" value="salvar">
  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
  <h2><?= $c['id'] ? 'Editar cupom' : 'Criar cupom' ?></h2>
  <div class="form-row">
    <div class="field"><label>Código <span class="req">*</span></label><input type="text" name="codigo" value="<?= e($c['codigo']) ?>" placeholder="Ex.: PAROQUIA10" style="text-transform:uppercase" required></div>
    <div class="field"><label>Desconto (%) <span class="req">*</span></label><input type="number" name="percentual" min="1" max="100" step="0.01" value="<?= e((string)(float)$c['percentual']) ?>" required>
      <div class="help">100% torna a inscrição gratuita.</div></div>
    <div class="field"><label>Limite de usos</label><input type="number" min="1" name="limite_usos" value="<?= e((string)$c['limite_usos']) ?>"><div class="help">Vazio = ilimitado.</div></div>
  </div>
  <div class="form-row">
    <div class="field"><label>Válido até</label><input type="date" name="validade" value="<?= e((string)$c['validade']) ?>"></div>
    <div class="field"><label>Vale para</label>
      <select name="modalidade_id"><option value="0">Todas as modalidades</option>
        <?php foreach ($modalidades as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)$c['modalidade_id'] === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['nome']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label>Situação</label>
      <select name="ativo"><option value="1" <?= $c['ativo'] ? 'selected' : '' ?>>Ativo</option><option value="0" <?= !$c['ativo'] ? 'selected' : '' ?>>Inativo</option></select></div>
  </div>
  <button class="btn" type="submit"><?= $c['id'] ? 'Salvar alterações' : 'Criar cupom' ?></button>
  <?php if ($c['id']): ?><a class="btn btn-light" href="<?= e(url('admin/cupons.php')) ?>">Cancelar</a><?php endif; ?>
</form>

<div class="table-wrap mt">
  <table class="tbl">
    <thead><tr><th>Código</th><th class="r">Desconto</th><th>Modalidade</th><th class="r">Usos</th><th>Validade</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($lista as $l): ?>
      <tr>
        <td><strong><?= e($l['codigo']) ?></strong></td>
        <td class="r"><?= e(rtrim(rtrim(number_format((float)$l['percentual'], 2, ',', ''), '0'), ',')) ?>%</td>
        <td><?= e($l['modalidade'] ?: 'Todas') ?></td>
        <td class="r"><?= (int)$l['usos'] ?><?= $l['limite_usos'] !== null ? ' / ' . (int)$l['limite_usos'] : '' ?><br><span class="muted small"><?= (int)$l['usos_conf'] ?> confirmadas</span></td>
        <td><?= $l['validade'] ? e(data_br($l['validade'])) : '—' ?></td>
        <td><?= $l['ativo'] ? '<span class="badge badge-ok">Ativo</span>' : '<span class="badge badge-danger">Inativo</span>' ?></td>
        <td class="actions">
          <a class="btn btn-light btn-sm" href="<?= e(url('admin/cupons.php?editar=' . $l['id'])) ?>">Editar</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-light btn-sm" type="submit"><?= $l['ativo'] ? 'Desativar' : 'Ativar' ?></button></form>
          <form method="post" data-confirm-submit="Excluir o cupom <?= e($l['codigo']) ?>?"><?= csrf_field() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-light btn-sm" type="submit">Excluir</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$lista): ?><tr><td colspan="7" class="muted center">Nenhum cupom criado.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
