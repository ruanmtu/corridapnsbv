<?php
/*
 * Nova inscrição pela Gestão da Corrida.
 * Funciona com as inscrições do site encerradas, com a modalidade encerrada e com as vagas esgotadas.
 * Etapa 1: conta do responsável + quantidade por modalidade. Etapa 2: fichas dos atletas + pagamento.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff();

$ano = ano_evento();
$mods = q('SELECT * FROM modalidades WHERE ativo = 1 ORDER BY ordem, id')->fetchAll();
$modPorId = [];
foreach ($mods as $m) $modPorId[(int)$m['id']] = $m;

$etapa = 1;
$erros = [];
$conta = [
    'email' => strtolower(trim(post('conta_email'))),
    'nome' => preg_replace('/\s+/', ' ', trim(post('conta_nome'))),
    'telefone' => trim(post('conta_telefone')),
];
$qtds = [];
foreach ((array)($_POST['qtd'] ?? []) as $mid => $q) {
    $q = max(0, min(20, (int)$q));
    if ($q > 0 && isset($modPorId[(int)$mid])) $qtds[(int)$mid] = $q;
}
$contaExiste = null;
$dados = [];

// Monta as vagas de atleta (uma por inscrição) na ordem das modalidades.
$slots = [];
foreach ($mods as $m) {
    $n = $qtds[(int)$m['id']] ?? 0;
    for ($i = 1; $i <= $n; $i++) $slots[] = ['m' => $m, 'n' => $i, 'qtd' => $n];
}
$total = array_sum(array_map(fn($sl) => (float)$sl['m']['valor'], $slots));

if (is_post()) {
    csrf_check();
    $acao = post('acao');

    // validação da etapa 1 (vale também para a etapa 2)
    if (!filter_var($conta['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'Informe um e-mail válido para a conta do responsável.';
    if ($conta['email'] !== '') $contaExiste = q('SELECT * FROM participantes WHERE email = ?', [$conta['email']])->fetch() ?: null;
    if (!$contaExiste && (mb_strlen($conta['nome']) < 3 || !str_contains($conta['nome'], ' '))) $erros[] = 'Informe o nome completo do responsável (conta nova).';
    if (!$slots) $erros[] = 'Escolha pelo menos 1 inscrição em alguma modalidade.';
    if (count($slots) > 20) $erros[] = 'No máximo 20 atletas por pedido.';
    $etapa = ($erros || post('voltar') === '1') ? 1 : 2;
    if (post('voltar') === '1') $acao = 'voltar';

    if ($acao === 'salvar' && !$erros) {
        $entrada = $_POST['atleta'] ?? [];
        $ignorarIdade = post('ignorar_idade') === '1';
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
            $idade = 0;
            if (!$nasc || $nasc->format('Y-m-d') !== $d['data_nascimento'] || $d['data_nascimento'] > date('Y-m-d')) {
                $erros[] = "$rot: informe uma data de nascimento válida.";
            } else {
                $idade = idade_ate_31dez($d['data_nascimento'], $ano);
                if (!$ignorarIdade) {
                    if ($m['idade_min'] !== null && $idade < (int)$m['idade_min']) $erros[] = "$rot: idade mínima de " . (int)$m['idade_min'] . " anos (até 31/12/$ano). Marque \"aceitar fora da faixa etária\" se for o caso.";
                    if ($m['idade_max'] !== null && $idade > (int)$m['idade_max']) $erros[] = "$rot: idade máxima de " . (int)$m['idade_max'] . " anos (até 31/12/$ano). Marque \"aceitar fora da faixa etária\" se for o caso.";
                }
            }
            if (!in_array($d['tamanho_camisa'], tamanhos_lista($m['tamanhos']), true)) $erros[] = "$rot: escolha o tamanho da camiseta.";
            $extrasSalvar = [];
            foreach (campos_extras($m['campos_extras']) as $c) {
                $v = trim((string)($d['extra'][$c['nome']] ?? ''));
                if (!empty($c['obrigatorio']) && $v === '') $erros[] = "$rot: preencha \"" . $c['label'] . '".';
                if ($v !== '' && stripos($c['label'], 'cpf') !== false && !cpf_valido($v)) $erros[] = "$rot: CPF inválido em \"" . $c['label'] . '".';
                if ($c['tipo'] === 'data' && $v !== '') $v = data_br($v);
                $extrasSalvar[] = ['nome' => $c['nome'], 'label' => $c['label'], 'valor' => mb_substr($v, 0, 255)];
            }
            if (cpf_valido($cpf)) {
                $chave = $cpf . '-' . $m['id'];
                if (isset($cpfsNoPedido[$chave])) $erros[] = "$rot: este CPF já está em outro atleta da mesma modalidade neste pedido.";
                $cpfsNoPedido[$chave] = true;
                if (q("SELECT 1 FROM inscricoes WHERE cpf = ? AND modalidade_id = ? AND status <> 'cancelada'", [$cpf, $m['id']])->fetch()) {
                    $erros[] = "$rot: já existe uma inscrição com este CPF em " . $m['nome'] . '.';
                }
            }
            $validos[] = ['m' => $m, 'nome' => preg_replace('/\s+/', ' ', $d['nome']), 'cpf' => $cpf, 'nasc' => $d['data_nascimento'],
                          'idade' => (int)$idade, 'camisa' => $d['tamanho_camisa'], 'extras' => $extrasSalvar];
        }

        $forma = post('forma');
        if (!in_array($forma, ['pix_gestao', 'dinheiro', 'cortesia', 'pendente'], true)) $erros[] = 'Escolha a forma de pagamento.';
        $temArquivo = ($_FILES['comprovante']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

        if (!$erros) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                // conta do responsável (usa a existente ou cria uma nova com senha aleatória)
                $contaNova = false;
                if ($contaExiste) {
                    $pid = (int)$contaExiste['id'];
                    $contaRow = $contaExiste;
                } else {
                    q('INSERT INTO participantes (nome, email, telefone, senha_hash, criado_em) VALUES (?, ?, ?, ?, ?)',
                      [$conta['nome'], $conta['email'], digitos($conta['telefone']), password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), agora()]);
                    $pid = (int)$pdo->lastInsertId();
                    $contaRow = q('SELECT * FROM participantes WHERE id = ?', [$pid])->fetch();
                    $contaNova = true;
                }
                $valor = $forma === 'cortesia' ? 0.0 : $total;
                $desc = $total - $valor;
                q('INSERT INTO pedidos (participante_id, valor_original, desconto, valor_final, status, observacao_admin, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                  [$pid, $total, $desc, $valor, 'pendente',
                   'Inscrição feita pela Gestão da Corrida (' . $s['nome'] . ')' . (post('observacao') !== '' ? ' — ' . post('observacao') : ''), agora()]);
                $pedidoId = (int)$pdo->lastInsertId();
                foreach ($validos as $v) {
                    $vf = $forma === 'cortesia' ? 0.0 : (float)$v['m']['valor'];
                    q('INSERT INTO inscricoes (participante_id, pedido_id, modalidade_id, nome, cpf, data_nascimento, idade_ano, tamanho_camisa,
                         telefone, email, dados_extras, valor_original, desconto, valor_final, status, criado_em)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                        $pid, $pedidoId, $v['m']['id'], $v['nome'], $v['cpf'], $v['nasc'], $v['idade'], $v['camisa'],
                        digitos((string)$contaRow['telefone']), $contaRow['email'], json_encode($v['extras'], JSON_UNESCAPED_UNICODE),
                        (float)$v['m']['valor'], (float)$v['m']['valor'] - $vf, $vf, 'pendente', agora(),
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }

            if ($forma === 'pix_gestao' && $temArquivo) {
                $pdLinha = q('SELECT * FROM pedidos WHERE id = ?', [$pedidoId])->fetch();
                $arq = upload_comprovante($_FILES['comprovante'], $pedidoId);
                q('UPDATE pedidos SET comprovante_arquivo = ?, comprovante_enviado_em = ? WHERE id = ?', [$arq, agora(), $pedidoId]);
                q('UPDATE inscricoes SET comprovante_arquivo = ?, comprovante_enviado_em = ? WHERE pedido_id = ?', [$arq, agora(), $pedidoId]);
            }
            $enviar = post('enviar_email') === '1';
            $msg = 'Pedido ' . pedido_codigo($pedidoId) . ' criado com ' . count($validos) . ' atleta(s)';
            if ($forma === 'pendente') {
                $msg .= ', aguardando pagamento: o responsável entra no site com a conta e paga pelo Pix.';
            } else {
                confirmar_pedido($pedidoId, $s['nome'], $forma, false);
                // quem lançou já conferiu o pagamento
                conferencia_set($pedidoId, 'ok', $s['nome'], 'Lançado pela gestão (' . gateway_nome($forma) . ')');
                $msg .= ' e confirmado — os números de inscrição já foram gerados.';
                if ($enviar) {
                    if (!email_ativo()) $msg .= ' O e-mail não foi enviado (envio automático desligado).';
                    elseif (email_confirmacao_pedido($pedidoId)) $msg .= ' E-mail de confirmação enviado para ' . $contaRow['email'] . '.';
                    else $msg .= ' Atenção: o e-mail para ' . $contaRow['email'] . ' falhou.';
                }
            }
            if ($contaNova && post('enviar_senha') === '1' && email_ativo()) {
                $token = bin2hex(random_bytes(32));
                q('UPDATE participantes SET reset_hash = ?, reset_expira = ?, reset_pedido_em = ? WHERE id = ?',
                  [hash('sha256', $token), date('Y-m-d H:i:s', time() + 86400), agora(), $pid]);
                if (email_redefinir_senha($contaRow, url('redefinir.php?t=' . $token))) $msg .= ' O responsável recebeu o link para criar a senha da conta.';
            }
            log_acao('nova_inscricao_gestao', pedido_codigo($pedidoId) . ' · ' . count($validos) . ' atleta(s) · ' . gateway_nome($forma));
            flash('ok', $msg);
            redirect('admin/pedido.php?id=' . $pedidoId);
        }
        $etapa = 2;
    }
}

admin_header('Nova inscrição');
?>
<div class="ni-aviso card">
  <?= icone('carrinho-mais', 22) ?>
  <div><strong>Inscrição feita pela gestão.</strong> Funciona mesmo com as inscrições do site encerradas, com modalidade encerrada ou vagas esgotadas.
    <span class="muted">Hoje o site mostra: <b><?= e(inscricoes_situacao()) ?></b>.</span></div>
</div>

<?php foreach ($erros as $er): ?><div class="alert alert-erro"><?= e($er) ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" novalidate class="ni-form">
  <?= csrf_field() ?>

  <?php if ($etapa === 1): ?>
    <input type="hidden" name="acao" value="montar">
    <div class="card">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('contas', 22) ?></span>
        <div><h2>1. Responsável pela inscrição</h2><p>Se o e-mail já tiver conta no site, o pedido entra nela. Se não, criamos a conta.</p></div></div>
      <div class="form-row">
        <div class="field"><label>E-mail <span class="req">*</span></label><input type="email" name="conta_email" value="<?= e($conta['email']) ?>" required placeholder="responsavel@email.com"></div>
        <div class="field"><label>Nome completo <span class="muted small">(conta nova)</span></label><input type="text" name="conta_nome" value="<?= e($conta['nome']) ?>"></div>
        <div class="field"><label>Telefone / WhatsApp</label><input type="tel" name="conta_telefone" data-mask="fone" value="<?= e($conta['telefone']) ?>"></div>
      </div>
    </div>

    <div class="card">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('corrida', 22) ?></span>
        <div><h2>2. Quantas inscrições em cada modalidade</h2><p>Uma ficha por atleta na próxima etapa.</p></div></div>
      <div class="ni-mods">
        <?php foreach ($mods as $m): $ocup = vagas_ocupadas((int)$m['id']); ?>
          <label class="ni-mod">
            <div>
              <strong><?= e($m['nome']) ?></strong> <span class="muted small"><?= e($m['distancia']) ?> · <?= money($m['valor']) ?> · <?= e(faixa_etaria($m)) ?></span>
              <div class="ni-tags">
                <?php if (modalidade_encerrada($m)): ?><span class="badge badge-danger">Encerrada no site</span><?php else: ?><span class="badge badge-ok">Aberta no site</span><?php endif; ?>
                <span class="badge"><?= $ocup ?> inscritos<?= $m['vagas'] !== null ? ' / ' . (int)$m['vagas'] . ' vagas' : '' ?></span>
              </div>
            </div>
            <input type="number" name="qtd[<?= (int)$m['id'] ?>]" min="0" max="20" value="<?= (int)($qtds[(int)$m['id']] ?? 0) ?>" aria-label="Quantidade em <?= e($m['nome']) ?>">
          </label>
        <?php endforeach; ?>
      </div>
      <button class="btn btn-lg mt" type="submit">Preencher as fichas <span class="seta">→</span></button>
    </div>

  <?php else: ?>
    <input type="hidden" name="acao" value="salvar">
    <input type="hidden" name="conta_email" value="<?= e($conta['email']) ?>">
    <input type="hidden" name="conta_nome" value="<?= e($conta['nome']) ?>">
    <input type="hidden" name="conta_telefone" value="<?= e($conta['telefone']) ?>">
    <?php foreach ($qtds as $mid => $q): ?><input type="hidden" name="qtd[<?= (int)$mid ?>]" value="<?= (int)$q ?>"><?php endforeach; ?>

    <div class="card ni-resumo">
      <div><small>Responsável</small><strong><?= e($contaExiste['nome'] ?? $conta['nome']) ?></strong>
        <span class="muted small"><?= e($conta['email']) ?> · <?= $contaExiste ? 'conta já existente' : 'conta nova' ?></span></div>
      <div><small>Inscrições</small><strong><?= count($slots) ?> atleta(s)</strong>
        <span class="muted small"><?= e(implode(' · ', array_map(fn($mid, $q) => $q . '× ' . $modPorId[$mid]['nome'], array_keys($qtds), $qtds))) ?></span></div>
      <div><small>Valor</small><strong><?= money($total) ?></strong></div>
      <button class="btn btn-light btn-sm" type="submit" name="voltar" value="1">← Alterar</button>
    </div>

    <?php foreach ($slots as $k => $sl): $m = $sl['m']; $d = $dados[$k] ?? []; $pre = 'atleta[' . $k . ']'; ?>
      <div class="card atleta" data-ano="<?= $ano ?>" data-min="<?= e((string)$m['idade_min']) ?>" data-max="<?= e((string)$m['idade_max']) ?>">
        <div class="atleta-cab">
          <span class="atleta-num"><?= $k + 1 ?></span>
          <div><h3>Atleta <?= $k + 1 ?></h3><span class="muted small"><?= e($m['nome']) ?><?= $m['distancia'] ? ' · ' . e($m['distancia']) : '' ?> · <?= money($m['valor']) ?><?= $sl['qtd'] > 1 ? ' · ' . $sl['n'] . ' de ' . $sl['qtd'] : '' ?></span></div>
        </div>
        <div class="field"><label>Nome completo do atleta <span class="req">*</span></label>
          <input type="text" name="<?= $pre ?>[nome]" value="<?= e($d['nome'] ?? '') ?>" required></div>
        <div class="form-row">
          <div class="field"><label>CPF <span class="req">*</span></label>
            <input type="text" name="<?= $pre ?>[cpf]" data-mask="cpf" inputmode="numeric" value="<?= e($d['cpf'] ?? '') ?>" placeholder="000.000.000-00" required></div>
          <div class="field"><label>Data de nascimento <span class="req">*</span></label>
            <input type="date" name="<?= $pre ?>[data_nascimento]" value="<?= e($d['data_nascimento'] ?? '') ?>" max="<?= date('Y-m-d') ?>" required data-nasc></div>
          <div class="field"><label>Idade até 31/12/<?= $ano ?></label><input type="text" readonly data-idade tabindex="-1"></div>
          <div class="field"><label>Camiseta <span class="req">*</span></label>
            <select name="<?= $pre ?>[tamanho_camisa]" required><option value="">Tamanho</option>
              <?php foreach (tamanhos_lista($m['tamanhos']) as $t): ?><option value="<?= e($t) ?>" <?= ($d['tamanho_camisa'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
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
      <div class="secao-cab"><span class="kpi-ico"><?= icone('dinheiro', 22) ?></span>
        <div><h2>Pagamento</h2><p>Total das inscrições: <b><?= money($total) ?></b></p></div></div>
      <?php $f = post('forma', 'pix_gestao'); ?>
      <div class="ni-formas">
        <label class="ni-forma"><input type="radio" name="forma" value="pix_gestao" <?= $f === 'pix_gestao' ? 'checked' : '' ?>><span><b>Pix já recebido</b><small>Confirma agora · anexe o comprovante se tiver</small></span></label>
        <label class="ni-forma"><input type="radio" name="forma" value="dinheiro" <?= $f === 'dinheiro' ? 'checked' : '' ?>><span><b>Dinheiro (em mãos)</b><small>Confirma agora</small></span></label>
        <label class="ni-forma"><input type="radio" name="forma" value="cortesia" <?= $f === 'cortesia' ? 'checked' : '' ?>><span><b>Cortesia</b><small>Confirma agora · valor R$ 0,00</small></span></label>
        <label class="ni-forma"><input type="radio" name="forma" value="pendente" <?= $f === 'pendente' ? 'checked' : '' ?>><span><b>Ainda não pagou</b><small>Fica aguardando · o responsável paga pelo site</small></span></label>
      </div>
      <div class="field mt"><label>Comprovante do Pix <span class="muted small">(opcional — imagem ou PDF)</span></label>
        <input type="file" name="comprovante" accept="image/*,application/pdf"></div>
      <div class="field"><label>Observação <span class="muted small">(opcional, só a gestão vê)</span></label>
        <input type="text" name="observacao" maxlength="200" value="<?= e(post('observacao')) ?>" placeholder="Ex.: pago na secretaria da paróquia"></div>
      <label class="switch-linha"><input type="checkbox" name="ignorar_idade" value="1" <?= post('ignorar_idade') === '1' ? 'checked' : '' ?>> <span>Aceitar atleta fora da faixa etária da modalidade</span></label>
      <label class="switch-linha"><input type="checkbox" name="enviar_email" value="1" <?= !is_post() || post('enviar_email') === '1' || post('acao') === 'montar' ? 'checked' : '' ?>> <span>Enviar o e-mail de confirmação com o comprovante de inscrição</span></label>
      <?php if (!$contaExiste): ?>
        <label class="switch-linha"><input type="checkbox" name="enviar_senha" value="1" <?= post('acao') === 'montar' || post('enviar_senha') === '1' ? 'checked' : '' ?>> <span>Enviar ao responsável o link para criar a senha da conta (vale 24 horas)</span></label>
      <?php endif; ?>
      <?php if (!email_ativo()): ?><div class="help">O envio de e-mail está desligado; a inscrição é salva sem enviar.</div><?php endif; ?>
      <button class="btn btn-lg mt" type="submit"><?= icone('check', 20) ?> Salvar inscrição</button>
    </div>
  <?php endif; ?>
</form>
<?php admin_footer(); ?>
