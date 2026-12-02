<?php
require __DIR__ . '/app/bootstrap.php';
$p = require_participante();
$ano = ano_evento();

/* ================= Ações do carrinho ================= */
if (is_post() && in_array(post('acao'), ['adicionar', 'alterar', 'remover'], true)) {
    csrf_check();
    $mid = (int)post('m');
    $m = q('SELECT * FROM modalidades WHERE id = ? AND ativo = 1', [$mid])->fetch();
    if (!$m) {
        flash('erro', 'Modalidade não encontrada.');
        redirect('painel.php');
    }
    if (!inscricoes_abertas()) {
        flash('erro', inscricoes_situacao() . '.');
        redirect('painel.php');
    }
    if (modalidade_encerrada($m) && post('acao') !== 'remover') {
        carrinho_set($mid, 0);
        flash('erro', 'As inscrições de ' . $m['nome'] . ' estão encerradas.');
        redirect('painel.php#modalidades');
    }
    $atual = (int)(carrinho()[$mid] ?? 0);
    $qtd = max(0, min(CARRINHO_MAX, (int)post('qtd', '1')));
    $nova = match (post('acao')) { 'adicionar' => $atual + max(1, $qtd), 'alterar' => $qtd, default => 0 };
    if ($m['vagas'] !== null) {
        $livres = max(0, (int)$m['vagas'] - vagas_ocupadas($mid));
        if ($nova > $livres) {
            $nova = $livres;
            flash('erro', 'Restam apenas ' . $livres . ' vaga(s) em ' . $m['nome'] . '.');
        }
    }
    carrinho_set($mid, $nova);
    if (post('acao') === 'adicionar' && $nova > $atual) {
        flash('ok', ($nova - $atual) . ' inscrição(ões) de ' . $m['nome'] . ' adicionada(s) ao carrinho.');
        redirect('painel.php#modalidades');
    }
    redirect('carrinho.php');
}

$itens = carrinho_itens();

/* Monta a lista de "vagas" do carrinho: uma por atleta, na ordem das modalidades */
$slots = [];
foreach ($itens as $it) {
    for ($n = 1; $n <= $it['qtd']; $n++) $slots[] = ['m' => $it['m'], 'n' => $n, 'qtd' => $it['qtd']];
}
$total = array_sum(array_column($itens, 'subtotal'));

/* ================= Finalizar: cria o pedido ================= */
$erros = [];
$dados = [];
if (is_post() && post('acao') === 'finalizar') {
    csrf_check();
    if (!$slots) redirect('painel.php');
    if (!inscricoes_abertas()) {
        flash('erro', inscricoes_situacao() . '.');
        redirect('painel.php');
    }
    $entrada = $_POST['atleta'] ?? [];
    $cpfsNoPedido = [];
    $validos = [];
    foreach ($slots as $k => $sl) {
        $m = $sl['m'];
        $a = is_array($entrada[$k] ?? null) ? $entrada[$k] : [];
        $d = [
            'nome' => trim((string)($a['nome'] ?? '')),
            'cpf' => trim((string)($a['cpf'] ?? '')),
            'data_nascimento' => trim((string)($a['data_nascimento'] ?? '')),
            'tamanho_camisa' => trim((string)($a['tamanho_camisa'] ?? '')),
            'extra' => is_array($a['extra'] ?? null) ? $a['extra'] : [],
        ];
        $dados[$k] = $d;
        $rot = 'Atleta ' . ($k + 1) . ' (' . $m['nome'] . ')';

        if (mb_strlen($d['nome']) < 3 || !str_contains($d['nome'], ' ')) $erros[] = "$rot: informe o nome completo.";
        $cpf = digitos($d['cpf']);
        if (!cpf_valido($cpf)) $erros[] = "$rot: CPF inválido.";
        $nasc = DateTime::createFromFormat('Y-m-d', $d['data_nascimento']);
        $idade = null;
        if (!$nasc || $nasc->format('Y-m-d') !== $d['data_nascimento'] || $d['data_nascimento'] > date('Y-m-d')) {
            $erros[] = "$rot: informe uma data de nascimento válida.";
        } else {
            $idade = idade_ate_31dez($d['data_nascimento'], $ano);
            if ($m['idade_min'] !== null && $idade < (int)$m['idade_min']) $erros[] = "$rot: idade mínima de " . (int)$m['idade_min'] . " anos (até 31/12/$ano).";
            if ($m['idade_max'] !== null && $idade > (int)$m['idade_max']) $erros[] = "$rot: idade máxima de " . (int)$m['idade_max'] . " anos (até 31/12/$ano).";
        }
        if (!in_array($d['tamanho_camisa'], tamanhos_lista($m['tamanhos']), true)) $erros[] = "$rot: escolha o tamanho da camiseta.";

        $extrasSalvar = [];
        foreach (campos_extras($m['campos_extras']) as $c) {
            $v = trim((string)($d['extra'][$c['nome']] ?? ''));
            if (!empty($c['obrigatorio']) && $v === '') $erros[] = "$rot: preencha \"" . $c['label'] . '".';
            if ($c['tipo'] === 'selecao' && $v !== '' && !in_array($v, $c['opcoes'] ?? [], true)) $erros[] = "$rot: opção inválida em \"" . $c['label'] . '".';
            if ($v !== '' && stripos($c['label'], 'cpf') !== false && !cpf_valido($v)) $erros[] = "$rot: CPF inválido em \"" . $c['label'] . '".';
            if ($c['tipo'] === 'data' && $v !== '') $v = data_br($v);
            $extrasSalvar[] = ['nome' => $c['nome'], 'label' => $c['label'], 'valor' => mb_substr($v, 0, 255)];
        }

        if ($cpf !== '' && cpf_valido($cpf)) {
            $chave = $cpf . '-' . $m['id'];
            if (isset($cpfsNoPedido[$chave])) $erros[] = "$rot: este CPF já está em outro atleta da mesma modalidade neste pedido.";
            $cpfsNoPedido[$chave] = true;
            if (q("SELECT 1 FROM inscricoes WHERE cpf = ? AND modalidade_id = ? AND status <> 'cancelada'", [$cpf, $m['id']])->fetch()) {
                $erros[] = "$rot: já existe uma inscrição com este CPF em " . $m['nome'] . '.';
            }
        }
        $validos[$k] = ['m' => $m, 'nome' => preg_replace('/\s+/', ' ', $d['nome']), 'cpf' => $cpf, 'nasc' => $d['data_nascimento'],
                        'idade' => (int)$idade, 'camisa' => $d['tamanho_camisa'], 'extras' => $extrasSalvar];
    }
    foreach ($itens as $it) {
        $m = $it['m'];
        if ($m['vagas'] !== null && vagas_ocupadas((int)$m['id']) + $it['qtd'] > (int)$m['vagas']) {
            $erros[] = 'Não há vagas suficientes em ' . $m['nome'] . '.';
        }
    }
    if (empty($_POST['termo'])) $erros[] = 'É necessário aceitar o termo de participação.';

    if (!$erros) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q('INSERT INTO pedidos (participante_id, valor_original, desconto, valor_final, status, criado_em) VALUES (?, ?, 0, ?, ?, ?)',
              [$p['id'], $total, $total, 'pendente', agora()]);
            $pid = (int)$pdo->lastInsertId();
            foreach ($validos as $v) {
                q('INSERT INTO inscricoes (participante_id, pedido_id, modalidade_id, nome, cpf, data_nascimento, idade_ano, tamanho_camisa,
                     telefone, email, dados_extras, valor_original, desconto, valor_final, status, criado_em)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)', [
                    $p['id'], $pid, $v['m']['id'], $v['nome'], $v['cpf'], $v['nasc'], $v['idade'], $v['camisa'],
                    digitos((string)$p['telefone']), $p['email'], json_encode($v['extras'], JSON_UNESCAPED_UNICODE),
                    (float)$v['m']['valor'], (float)$v['m']['valor'], 'pendente', agora(),
                ]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        carrinho_limpar();
        flash('ok', 'Pedido criado com ' . count($validos) . ' atleta(s)! Agora faça o Pix e envie o comprovante.');
        redirect('pagamento.php?pedido=' . $pid);
    }
}

public_header('Carrinho');
?>
<section class="section">
  <div class="wrap mid">
    <div class="steps">
      <div class="step on">1. Carrinho e atletas</div>
      <div class="step">2. Pagamento</div>
      <div class="step">3. Confirmação</div>
    </div>
    <?= flashes() ?>

<?php if (!$slots): ?>
    <div class="card center">
      <?= icone('carrinho', 44) ?>
      <h2 class="mt">Seu carrinho está vazio</h2>
      <p class="muted">Escolha as modalidades e quantas inscrições quer em cada uma.</p>
      <a class="btn" href="<?= e(url('painel.php#modalidades')) ?>">Escolher modalidades</a>
    </div>
<?php else: ?>
    <div class="card card-frame">
      <h2>Seu carrinho</h2>
      <?= ornamento('left') ?>
      <div class="carrinho-itens">
        <?php foreach ($itens as $it): $m = $it['m']; ?>
          <div class="ci">
            <div class="ci-info">
              <strong><?= e($m['nome']) ?><?= $m['distancia'] ? ' · ' . e($m['distancia']) : '' ?></strong>
              <span><?= money($m['valor']) ?> por atleta · <?= e(faixa_etaria($m)) ?></span>
            </div>
            <form method="post" class="ci-qtd">
              <?= csrf_field() ?><input type="hidden" name="acao" value="alterar"><input type="hidden" name="m" value="<?= (int)$m['id'] ?>">
              <div class="stepper" data-stepper data-auto-submit>
                <button type="button" data-step="-1" aria-label="Menos">−</button>
                <input type="number" name="qtd" value="<?= $it['qtd'] ?>" min="0" max="<?= CARRINHO_MAX ?>" inputmode="numeric">
                <button type="button" data-step="1" aria-label="Mais">+</button>
              </div>
            </form>
            <div class="ci-sub"><?= money($it['subtotal']) ?></div>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="acao" value="remover"><input type="hidden" name="m" value="<?= (int)$m['id'] ?>">
              <button class="ci-del" type="submit" title="Remover">✕</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="ci-total"><span>Total (<?= count($slots) ?> atleta<?= count($slots) > 1 ? 's' : '' ?>)</span><b><?= money($total) ?></b></div>
      <p class="small muted" style="margin:6px 0 0">Tem cupom de desconto? Você aplica na próxima etapa, antes de pagar. <a href="<?= e(url('painel.php#modalidades')) ?>">+ Adicionar outra modalidade</a></p>
    </div>

    <?php foreach ($erros as $er): ?><div class="alert alert-erro"><?= e($er) ?></div><?php endforeach; ?>

    <form method="post" novalidate class="mt">
      <?= csrf_field() ?><input type="hidden" name="acao" value="finalizar">
      <?php foreach ($slots as $k => $sl): $m = $sl['m']; $d = $dados[$k] ?? []; $pre = 'atleta[' . $k . ']'; ?>
        <div class="card atleta" data-ano="<?= $ano ?>" data-min="<?= e((string)$m['idade_min']) ?>" data-max="<?= e((string)$m['idade_max']) ?>">
          <div class="atleta-cab">
            <span class="atleta-num"><?= $k + 1 ?></span>
            <div><h3>Atleta <?= $k + 1 ?></h3><span class="muted small"><?= e($m['nome']) ?><?= $m['distancia'] ? ' · ' . e($m['distancia']) : '' ?> · <?= money($m['valor']) ?><?= $sl['qtd'] > 1 ? ' · ' . $sl['n'] . ' de ' . $sl['qtd'] : '' ?></span></div>
            <?php if ($k === 0): ?>
              <button type="button" class="btn btn-light btn-sm" data-preencher-eu
                data-nome="<?= e($p['nome']) ?>">Sou eu</button>
            <?php endif; ?>
          </div>
          <div class="field"><label>Nome completo <span class="req">*</span></label>
            <input type="text" name="<?= $pre ?>[nome]" value="<?= e($d['nome'] ?? '') ?>" required data-campo-nome></div>
          <div class="form-row">
            <div class="field"><label>CPF <span class="req">*</span></label>
              <input type="text" name="<?= $pre ?>[cpf]" data-mask="cpf" inputmode="numeric" value="<?= e($d['cpf'] ?? '') ?>" placeholder="000.000.000-00" required></div>
            <div class="field"><label>Data de nascimento <span class="req">*</span></label>
              <input type="date" name="<?= $pre ?>[data_nascimento]" value="<?= e($d['data_nascimento'] ?? '') ?>" max="<?= date('Y-m-d') ?>" required data-nasc></div>
            <div class="field"><label>Idade até 31/12/<?= $ano ?></label>
              <input type="text" readonly data-idade tabindex="-1"></div>
            <div class="field"><label>Camiseta <span class="req">*</span></label>
              <select name="<?= $pre ?>[tamanho_camisa]" required>
                <option value="">Tamanho</option>
                <?php foreach (tamanhos_lista($m['tamanhos']) as $t): ?>
                  <option value="<?= e($t) ?>" <?= ($d['tamanho_camisa'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
              </select></div>
          </div>
          <div class="alert alert-warn hidden" data-idade-aviso style="margin:0 0 12px">Idade fora da faixa desta modalidade (<?= e(faixa_etaria($m)) ?>).</div>
          <?php $extras = campos_extras($m['campos_extras']); if ($extras): ?>
            <div class="form-row">
            <?php foreach ($extras as $c): $nm = $pre . '[extra][' . $c['nome'] . ']'; $val = (string)($d['extra'][$c['nome']] ?? ''); $ob = !empty($c['obrigatorio']); ?>
              <div class="field"><label><?= e($c['label']) ?> <?= $ob ? '<span class="req">*</span>' : '' ?></label>
                <?php if ($c['tipo'] === 'selecao' || $c['tipo'] === 'simnao'): $ops = $c['tipo'] === 'simnao' ? ['Sim', 'Não'] : ($c['opcoes'] ?? []); ?>
                  <select name="<?= e($nm) ?>"><option value="">Selecione</option>
                    <?php foreach ($ops as $op): ?><option <?= $val === $op ? 'selected' : '' ?>><?= e($op) ?></option><?php endforeach; ?></select>
                <?php else:
                    $type = ['numero' => 'number', 'data' => 'date'][$c['tipo']] ?? 'text';
                    $mask = stripos($c['label'], 'cpf') !== false ? 'data-mask="cpf"' : (preg_match('/telefone|whats|celular|contato/i', $c['label']) ? 'data-mask="fone"' : ''); ?>
                  <input type="<?= $type ?>" name="<?= e($nm) ?>" value="<?= e($val) ?>" <?= $mask ?>>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>

      <div class="card">
        <?php if (setting('termo_texto')): ?><div class="terms"><?= nl2br(e(setting('termo_texto'))) ?></div><?php endif; ?>
        <label class="check"><input type="checkbox" name="termo" value="1" <?= !empty($_POST['termo']) ? 'checked' : '' ?>> Li e aceito o termo de participação em nome de todos os atletas deste pedido.</label>
        <div class="finalizar-linha mt">
          <div><small class="muted">Total do pedido</small><b><?= money($total) ?></b></div>
          <button class="btn btn-gold btn-lg" type="submit">Confirmar inscrições e ir para o pagamento <span class="seta">→</span></button>
        </div>
      </div>
    </form>
<?php endif; ?>
  </div>
</section>
<?php public_footer(); ?>
