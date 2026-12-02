<?php
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$intOuNull = fn(string $k) => post($k) === '' ? null : (int)post($k);

if (is_post()) {
    csrf_check();
    $acao = post('acao');
    $id = (int)post('id');

    if ($acao === 'salvar') {
        $extras = json_decode(post('campos_extras', '[]'), true);
        if (!is_array($extras)) $extras = [];
        // garante nomes únicos para os campos
        $usados = [];
        foreach ($extras as &$c) {
            $base = $c['nome'] ?: 'campo';
            $n = $base; $k = 2;
            while (in_array($n, $usados, true)) $n = $base . '_' . $k++;
            $c['nome'] = $n;
            $usados[] = $n;
            $c['tipo'] = in_array($c['tipo'] ?? '', ['texto', 'numero', 'data', 'selecao', 'simnao'], true) ? $c['tipo'] : 'texto';
        }
        unset($c);

        $valor = max(0, (float)str_replace(',', '.', post('valor', '0')));
        $tamanhos = implode(',', tamanhos_lista(strtoupper(post('tamanhos'))));

        $dados = [
            post('nome'), post('descricao'), post('distancia'), $valor,
            $intOuNull('idade_min'), $intOuNull('idade_max'), $intOuNull('vagas'),
            $tamanhos ?: 'P,M,G,GG', json_encode($extras, JSON_UNESCAPED_UNICODE),
            in_array(post('tema'), ['auto', 'azul', 'ceu', 'dourado'], true) ? post('tema') : 'auto',
            trim(post('destaques')),
            post('ativo') === '1' ? 1 : 0, post('encerrada') === '1' ? 1 : 0, (int)post('ordem'),
        ];
        if (post('nome') === '') {
            flash('erro', 'Informe o nome da modalidade.');
            redirect('admin/modalidades.php?editar=' . ($id ?: 'novo'));
        }
        if ($id) {
            $dados[] = $id;
            q('UPDATE modalidades SET nome=?, descricao=?, distancia=?, valor=?, idade_min=?, idade_max=?, vagas=?, tamanhos=?, campos_extras=?, tema=?, destaques=?, ativo=?, encerrada=?, ordem=? WHERE id=?', $dados);
            log_acao('editar_modalidade', post('nome'));
        } else {
            q('INSERT INTO modalidades (nome, descricao, distancia, valor, idade_min, idade_max, vagas, tamanhos, campos_extras, tema, destaques, ativo, encerrada, ordem) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $dados);
            $id = (int)db()->lastInsertId();
            log_acao('criar_modalidade', post('nome'));
        }
        // imagem do card (opcional)
        $atual = q('SELECT imagem FROM modalidades WHERE id = ?', [$id])->fetchColumn();
        if (post('remover_imagem') === '1' && $atual) {
            apagar_arquivo('midia', $atual);
            q('UPDATE modalidades SET imagem = NULL WHERE id = ?', [$id]);
        }
        if (($_FILES['imagem']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $img = salvar_upload($_FILES['imagem'], 'midia', ['jpg', 'png', 'webp'], 4, 'modalidade' . $id);
                apagar_arquivo('midia', $atual);
                q('UPDATE modalidades SET imagem = ? WHERE id = ?', [$img, $id]);
            } catch (RuntimeException $ex) {
                flash('erro', 'A modalidade foi salva, mas a imagem não: ' . $ex->getMessage());
                redirect('admin/modalidades.php?editar=' . $id);
            }
        }
        flash('ok', 'Modalidade salva.');
        redirect('admin/modalidades.php');
    }

    if (in_array($acao, ['encerrar', 'reabrir'], true) && $id) {
        $nome = (string)q('SELECT nome FROM modalidades WHERE id = ?', [$id])->fetchColumn();
        q('UPDATE modalidades SET encerrada = ? WHERE id = ?', [$acao === 'encerrar' ? 1 : 0, $id]);
        log_acao($acao . '_inscricoes_modalidade', $nome);
        flash('ok', $acao === 'encerrar'
            ? 'Inscrições de ' . $nome . ' encerradas. A modalidade continua no site com o aviso "Inscrições encerradas"; as inscrições já feitas não mudam.'
            : 'Inscrições de ' . $nome . ' reabertas.');
        redirect('admin/modalidades.php');
    }

    if ($acao === 'excluir' && $id) {
        $usadas = (int)q('SELECT COUNT(*) FROM inscricoes WHERE modalidade_id = ?', [$id])->fetchColumn();
        if ($usadas) {
            q('UPDATE modalidades SET ativo = 0 WHERE id = ?', [$id]);
            flash('info', 'A modalidade já possui inscrições, então foi apenas desativada.');
        } else {
            q('DELETE FROM modalidades WHERE id = ?', [$id]);
            flash('ok', 'Modalidade excluída.');
        }
        log_acao('excluir_modalidade', '#' . $id);
        redirect('admin/modalidades.php');
    }
}

$editar = get('editar');
$m = null;
if ($editar !== '' && $editar !== 'novo') {
    $m = q('SELECT * FROM modalidades WHERE id = ?', [(int)$editar])->fetch();
}
$lista = q("SELECT m.*, (SELECT COUNT(*) FROM inscricoes i WHERE i.modalidade_id = m.id AND i.status <> 'cancelada') AS total
            FROM modalidades m ORDER BY m.ordem, m.id")->fetchAll();

admin_header('Modalidades');

if ($editar !== ''):
    $m = $m ?: ['id' => 0, 'nome' => '', 'descricao' => '', 'distancia' => '', 'valor' => '0.00', 'idade_min' => null, 'idade_max' => null,
                'vagas' => null, 'tamanhos' => 'PP,P,M,G,GG,XG', 'campos_extras' => '[]', 'tema' => 'auto', 'destaques' => "Camiseta oficial da corrida", 'imagem' => null, 'ativo' => 1, 'encerrada' => 0, 'ordem' => count($lista) + 1];
?>
<p><a href="<?= e(url('admin/modalidades.php')) ?>">← Voltar</a></p>
<form class="card" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="acao" value="salvar">
  <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
  <h2><?= $m['id'] ? 'Editar modalidade' : 'Nova modalidade' ?></h2>

  <div class="form-row">
    <div class="field"><label>Nome <span class="req">*</span></label><input type="text" name="nome" value="<?= e($m['nome']) ?>" required placeholder="Ex.: Caminhada"></div>
    <div class="field"><label>Distância</label><input type="text" name="distancia" value="<?= e($m['distancia']) ?>" placeholder="Ex.: 2 km, 150 m"></div>
    <div class="field"><label>Valor da inscrição (R$)</label><input type="number" step="0.01" min="0" name="valor" value="<?= e($m['valor']) ?>"></div>
  </div>
  <div class="field"><label>Descrição</label><textarea name="descricao" style="min-height:70px"><?= e($m['descricao']) ?></textarea></div>
  <div class="form-row">
    <div class="field"><label>Idade mínima</label><input type="number" min="0" name="idade_min" value="<?= e((string)$m['idade_min']) ?>">
      <div class="help">Idade completada até 31/12. Vazio = sem limite.</div></div>
    <div class="field"><label>Idade máxima</label><input type="number" min="0" name="idade_max" value="<?= e((string)$m['idade_max']) ?>">
      <div class="help">Ex.: 12 para a corrida kids.</div></div>
    <div class="field"><label>Limite de vagas</label><input type="number" min="0" name="vagas" value="<?= e((string)$m['vagas']) ?>">
      <div class="help">Vazio = ilimitado.</div></div>
  </div>
  <div class="form-row">
    <div class="field"><label>Tamanhos de camiseta</label><input type="text" name="tamanhos" value="<?= e($m['tamanhos']) ?>">
      <div class="help">Separe por vírgula. Ex.: PP,P,M,G,GG,XG ou 2,4,6,8,10,12</div></div>
    <div class="field"><label>Ordem de exibição</label><input type="number" name="ordem" value="<?= (int)$m['ordem'] ?>"></div>
    <div class="field"><label>Situação</label>
      <select name="ativo"><option value="1" <?= $m['ativo'] ? 'selected' : '' ?>>Ativa (aparece no site)</option><option value="0" <?= !$m['ativo'] ? 'selected' : '' ?>>Inativa</option></select></div>
    <div class="field"><label>Inscrições</label>
      <select name="encerrada"><option value="0" <?= empty($m['encerrada']) ? 'selected' : '' ?>>Abertas</option><option value="1" <?= !empty($m['encerrada']) ? 'selected' : '' ?>>Encerradas (aparece no site, sem inscrição)</option></select></div>
  </div>

  <fieldset>
    <legend>Card de inscrição (como aparece no site)</legend>
    <div class="form-row">
      <div class="field"><label>Cor do card</label>
        <select name="tema">
          <?php foreach (['auto' => 'Automática', 'azul' => 'Azul mariano', 'ceu' => 'Azul céu', 'dourado' => 'Dourado'] as $k => $t): ?>
            <option value="<?= $k ?>" <?= ($m['tema'] ?? 'auto') === $k ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label>Imagem de fundo do topo (opcional)</label>
        <input type="file" name="imagem" accept="image/jpeg,image/png,image/webp">
        <div class="help">JPG/PNG até 4 MB, de preferência horizontal. Sem imagem, o card usa a cor com o corredor animado.</div>
        <?php if (!empty($m['imagem'])): ?>
          <div class="mt" style="display:flex;gap:10px;align-items:center">
            <img src="<?= e(url('midia/' . $m['imagem'])) ?>" alt="" style="width:120px;height:60px;object-fit:cover;border-radius:8px;border:1px solid var(--line)">
            <label class="check small" style="margin:0"><input type="checkbox" name="remover_imagem" value="1"> Remover imagem</label>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <div class="field"><label>Destaques do card (um por linha)</label>
      <textarea name="destaques" style="min-height:90px" placeholder="Camiseta oficial da corrida&#10;Medalha para todos os concluintes&#10;Hidratação no percurso"><?= e($m['destaques'] ?? '') ?></textarea>
      <div class="help">Aparecem com o ✓ dourado no card. A faixa etária e as vagas restantes são mostradas automaticamente.</div></div>
  </fieldset>

  <fieldset>
    <legend>Campos adicionais do formulário</legend>
    <p class="help" style="margin-top:0">Nome, CPF, nascimento, idade, camiseta, telefone e e-mail já fazem parte de toda inscrição. Adicione aqui outras perguntas desta modalidade (ex.: nome do responsável, equipe, contato de emergência).</p>
    <div class="extra-row muted small" style="font-weight:600"><span>Pergunta</span><span>Tipo</span><span>Opções (se for lista)</span><span>Obrig.</span><span></span></div>
    <div id="extras-box"></div>
    <button type="button" class="btn btn-light btn-sm" id="extra-add">+ Adicionar campo</button>
    <input type="hidden" name="campos_extras" id="campos_extras" value="<?= e($m['campos_extras'] ?: '[]') ?>">
    <template id="extra-tpl">
      <div class="extra-row">
        <input type="text" class="x-label" placeholder="Ex.: Nome do responsável">
        <select class="x-tipo">
          <option value="texto">Texto</option><option value="numero">Número</option><option value="data">Data</option>
          <option value="selecao">Lista de opções</option><option value="simnao">Sim / Não</option>
        </select>
        <input type="text" class="x-opcoes" placeholder="Opção 1, Opção 2">
        <label class="check" style="margin:0"><input type="checkbox" class="x-obrig"></label>
        <button type="button" class="btn btn-light btn-sm x-del" title="Remover">✕</button>
      </div>
    </template>
  </fieldset>

  <button class="btn" type="submit">Salvar modalidade</button>
</form>

<?php else: ?>
<div class="toolbar">
  <p class="muted" style="margin:0">As modalidades ativas aparecem no site para inscrição.</p>
  <a class="btn" href="<?= e(url('admin/modalidades.php?editar=novo')) ?>">+ Nova modalidade</a>
</div>

<?php $ativas = array_values(array_filter($lista, fn($l) => (int)$l['ativo'] === 1)); if ($ativas): ?>
<div class="previa">
  <div class="previa-tit"><?= icone('olho', 16) ?> Prévia dos cards — como aparecem no site</div>
  <div class="mods" style="padding:0 14px 14px">
    <?php foreach ($ativas as $k => $l) echo str_replace('reveal', 'visivel', card_modalidade($l, $k, ['href' => url('admin/modalidades.php?editar=' . $l['id'])])); ?>
  </div>
</div>
<?php endif; ?>

<div class="table-wrap">
  <table class="tbl">
    <thead><tr><th>Ordem</th><th>Modalidade</th><th>Distância</th><th class="r">Valor</th><th>Faixa etária</th><th class="r">Inscritos / vagas</th><th>Campos extras</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($lista as $l): ?>
      <tr>
        <td><?= (int)$l['ordem'] ?></td>
        <td><strong><?= e($l['nome']) ?></strong></td>
        <td><?= e($l['distancia']) ?></td>
        <td class="r"><?= money($l['valor']) ?></td>
        <td><?php
          if ($l['idade_min'] !== null && $l['idade_max'] !== null) echo (int)$l['idade_min'] . ' a ' . (int)$l['idade_max'] . ' anos';
          elseif ($l['idade_max'] !== null) echo 'até ' . (int)$l['idade_max'] . ' anos';
          elseif ($l['idade_min'] !== null) echo 'a partir de ' . (int)$l['idade_min'] . ' anos';
          else echo 'livre'; ?></td>
        <td class="r"><?= (int)$l['total'] ?> / <?= $l['vagas'] === null ? '∞' : (int)$l['vagas'] ?></td>
        <td><?= count(campos_extras($l['campos_extras'])) ?></td>
        <td><?php if (!$l['ativo']): ?><span class="badge badge-danger">Inativa</span>
          <?php elseif (!empty($l['encerrada'])): ?><span class="badge badge-danger">Inscrições encerradas</span>
          <?php else: ?><span class="badge badge-ok">Inscrições abertas</span><?php endif; ?></td>
        <td class="actions">
          <?php if ($l['ativo']): ?>
            <form method="post" data-confirm-submit="<?= !empty($l['encerrada']) ? 'Reabrir as inscrições de ' . e($l['nome']) . '?' : 'Encerrar as inscrições de ' . e($l['nome']) . '? Ninguém mais conseguirá se inscrever nela; as inscrições já feitas continuam valendo.' ?>">
              <?= csrf_field() ?><input type="hidden" name="acao" value="<?= !empty($l['encerrada']) ? 'reabrir' : 'encerrar' ?>"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <button class="btn btn-sm <?= !empty($l['encerrada']) ? 'btn-ok' : 'btn-perigo' ?>" type="submit"><?= !empty($l['encerrada']) ? 'Reabrir inscrições' : 'Encerrar inscrições' ?></button>
            </form>
          <?php endif; ?>
          <a class="btn btn-light btn-sm" href="<?= e(url('admin/modalidades.php?editar=' . $l['id'])) ?>">Editar</a>
          <form method="post" data-confirm-submit="Excluir a modalidade <?= e($l['nome']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-light btn-sm" type="submit">Excluir</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php admin_footer(); ?>
