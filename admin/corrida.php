<?php
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$campos = [
    'evento_nome', 'evento_subtitulo', 'festa_periodo', 'evento_data', 'evento_hora', 'evento_local', 'evento_largada_obs',
    'evento_descricao', 'inscricoes_abertas', 'inscricoes_inicio', 'inscricoes_ate', 'contato_whatsapp', 'termo_texto',
    'pix_tipo', 'pix_chave', 'pix_cidade',
];

if (is_post()) {
    csrf_check();
    $acao = post('acao');
    try {
        if ($acao === 'dados') {
            if (post('inscricoes_inicio') && post('inscricoes_ate') && post('inscricoes_inicio') > post('inscricoes_ate')) {
                throw new RuntimeException('A abertura das inscrições deve ser antes do encerramento.');
            }
            if (!in_array(post('pix_tipo'), ['cpf', 'cnpj', 'email', 'telefone', 'aleatoria'], true) || post('pix_chave') === '') {
                throw new RuntimeException('Informe o tipo e a chave Pix que recebe as inscrições.');
            }
            $_POST['pix_cidade'] = mb_substr(strtoupper(ascii(post('pix_cidade'))), 0, 15);
            foreach ($campos as $c) setting_set($c, post($c));
            log_acao('salvar_dados_corrida');
            flash('ok', 'Dados da corrida atualizados. O site já mostra as novas informações.');
        } elseif ($acao === 'regulamento') {
            $novo = salvar_upload($_FILES['regulamento'] ?? [], 'midia', ['pdf'], 15, 'regulamento');
            apagar_arquivo('midia', setting('regulamento_arquivo'));
            setting_set('regulamento_arquivo', $novo);
            setting_set('regulamento_atualizado', agora());
            log_acao('enviar_regulamento', $novo);
            flash('ok', 'Regulamento publicado! Ele aparece na página inicial e na área do participante.');
        } elseif ($acao === 'remover_regulamento') {
            apagar_arquivo('midia', setting('regulamento_arquivo'));
            setting_set('regulamento_arquivo', '');
            setting_set('regulamento_atualizado', '');
            flash('info', 'Regulamento removido do site.');
        }
    } catch (RuntimeException $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect('admin/corrida.php');
}

$v = fn($k) => e(setting($k));
$reg = setting('regulamento_arquivo');
$nMods = (int)q('SELECT COUNT(*) FROM modalidades WHERE ativo = 1')->fetchColumn();


admin_header('Dados da corrida');
?>
<div class="previa">
  <div class="previa-tit"><?= icone('olho', 16) ?> Prévia — é assim que aparece na página inicial do site</div>
  <?= infobar_corrida(true) ?>
</div>

<form method="post" id="form-dados">
  <?= csrf_field() ?><input type="hidden" name="acao" value="dados">
  <div class="secoes">
    <section class="secao">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('relogio', 22) ?></span>
        <div><h2>Largada</h2><p>Dia, horário e local de saída da corrida</p></div></div>
      <div class="form-row">
        <div class="field"><label>Data da corrida</label><input type="date" name="evento_data" value="<?= $v('evento_data') ?>"></div>
        <div class="field"><label>Horário da largada</label><input type="time" name="evento_hora" value="<?= $v('evento_hora') ?>"></div>
      </div>
      <div class="field"><label>Local de saída</label><input type="text" name="evento_local" value="<?= $v('evento_local') ?>" placeholder="Ex.: Em frente à Igreja Matriz"></div>
      <div class="field"><label>Observação da largada <span class="muted small">(opcional)</span></label><input type="text" name="evento_largada_obs" value="<?= $v('evento_largada_obs') ?>" placeholder="Ex.: Concentração e aquecimento a partir das 5h30">
        <div class="help">Aparece embaixo do local, na página inicial.</div></div>
    </section>

    <section class="secao">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('calendario', 22) ?></span>
        <div><h2>Período de inscrições</h2><p>Quando o site aceita novas inscrições</p></div></div>
      <div class="form-row">
        <div class="field"><label>Abertura</label><input type="date" name="inscricoes_inicio" value="<?= $v('inscricoes_inicio') ?>"><div class="help">Vazio = já abertas.</div></div>
        <div class="field"><label>Encerramento</label><input type="date" name="inscricoes_ate" value="<?= $v('inscricoes_ate') ?>"><div class="help">Último dia para se inscrever.</div></div>
      </div>
      <div class="field"><label>Situação</label>
        <select name="inscricoes_abertas"><option value="1" <?= setting('inscricoes_abertas') === '1' ? 'selected' : '' ?>>Seguir as datas acima</option><option value="0" <?= setting('inscricoes_abertas') !== '1' ? 'selected' : '' ?>>Pausar / encerrar agora</option></select></div>
      <div class="alert <?= inscricoes_abertas() ? 'alert-ok' : 'alert-warn' ?>" style="margin:0">Hoje o site mostra: <?= e(inscricoes_situacao()) ?></div>
    </section>

    <section class="secao">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('texto', 22) ?></span>
        <div><h2>Textos do site</h2><p>Nome e frases da página inicial</p></div></div>
      <div class="field"><label>Nome da corrida</label><input type="text" name="evento_nome" value="<?= $v('evento_nome') ?>"></div>
      <div class="field"><label>Frase de apresentação</label><input type="text" name="evento_subtitulo" value="<?= $v('evento_subtitulo') ?>"></div>
      <div class="field"><label>Período da festa <span class="muted small">(topo do site)</span></label><input type="text" name="festa_periodo" value="<?= $v('festa_periodo') ?>" placeholder="2026 · 13 a 23 de dezembro"></div>
      <div class="field"><label>Texto acima das modalidades</label><textarea name="evento_descricao" style="min-height:80px"><?= $v('evento_descricao') ?></textarea></div>
    </section>

    <section class="secao">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('contas', 22) ?></span>
        <div><h2>Contato e termo</h2><p>Atendimento aos atletas e aceite obrigatório</p></div></div>
      <div class="field"><label>WhatsApp da organização</label><input type="tel" name="contato_whatsapp" data-mask="fone" value="<?= $v('contato_whatsapp') ?>"><div class="help">Aparece no rodapé e no "esqueci a senha".</div></div>
      <div class="field"><label>Termo de participação</label><textarea name="termo_texto" style="min-height:150px"><?= $v('termo_texto') ?></textarea></div>
    </section>
      <section class="secao secao-full">
      <div class="secao-cab"><span class="kpi-ico"><?= icone('dinheiro', 22) ?></span>
        <div><h2>Recebimento via Pix</h2><p>Chave que recebe os pagamentos das inscrições (aparece na página de pagamento e no QR Code)</p></div></div>
      <div class="form-row">
        <div class="field"><label>Tipo da chave</label>
          <select name="pix_tipo">
            <?php foreach (['cpf', 'cnpj', 'email', 'telefone', 'aleatoria'] as $k): ?>
              <option value="<?= $k ?>" <?= setting('pix_tipo') === $k ? 'selected' : '' ?>><?= e(chave_tipo_nome($k)) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>Chave Pix</label><input type="text" name="pix_chave" value="<?= $v('pix_chave') ?>" placeholder="88988187915"></div>
      </div>
      <div class="form-row">
        <div class="field"><label>Destinatário</label><div class="valor-fixo"><?= icone('check', 16) ?> <?= e(pix_destinatario()) ?></div><div class="help">O Pix é sempre identificado em nome da paróquia.</div></div>
        <div class="field"><label>Cidade dentro do QR Code <span class="muted small">(até 15 letras)</span></label><input type="text" name="pix_cidade" maxlength="15" value="<?= $v('pix_cidade') ?>" placeholder="BOA VIAGEM"></div>
      </div>
      <?php if (pix_configurado()): ?>
        <details><summary class="small">Testar a chave: Pix de R$ 0,01 (cole no app do banco para conferir o destinatário — não precisa concluir)</summary>
          <div class="copia mt" id="pixteste"><?= e(pix_brcode(pix_chave_normalizada(setting('pix_tipo'), setting('pix_chave')), PIX_NOME_QR, setting('pix_cidade'), 0.01, 'TESTE')) ?></div>
          <button class="btn btn-light btn-sm mt" type="button" data-copy="pixteste">Copiar código de teste</button></details>
      <?php endif; ?>
    </section>
  </div>

  <div class="barra-salvar">
    <span>As alterações aparecem no site assim que você salvar.</span>
    <button class="btn btn-gold" type="submit"><?= icone('check', 18) ?> Salvar dados da corrida</button>
  </div>
</form>

<div class="secoes mt">
  <section class="secao">
    <div class="secao-cab"><span class="kpi-ico"><?= icone('documento', 22) ?></span>
      <div><h2>Regulamento</h2><p>PDF disponível na página inicial e na área do atleta</p></div></div>
    <?php if ($reg): ?>
      <div class="reg-atual">
        <?= icone('pdf', 34) ?>
        <div><strong>Regulamento publicado</strong><br><span class="small muted">Atualizado em <?= e(datahora_br(setting('regulamento_atualizado'))) ?></span></div>
        <a class="btn btn-light btn-sm" target="_blank" href="<?= e(url('regulamento.php')) ?>">Abrir</a>
      </div>
    <?php else: ?>
      <div class="alert alert-warn">Nenhum regulamento publicado ainda.</div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="mt">
      <?= csrf_field() ?><input type="hidden" name="acao" value="regulamento">
      <div class="field"><label><?= $reg ? 'Substituir por nova versão' : 'Arquivo PDF' ?> <span class="muted small">(até 15 MB)</span></label>
        <input type="file" name="regulamento" accept="application/pdf" required></div>
      <div class="actions">
        <button class="btn" type="submit"><?= $reg ? 'Publicar nova versão' : 'Publicar regulamento' ?></button>
      </div>
    </form>
    <?php if ($reg): ?>
      <form method="post" class="mt" data-confirm-submit="Remover o regulamento do site?">
        <?= csrf_field() ?><input type="hidden" name="acao" value="remover_regulamento">
        <button class="btn btn-light btn-sm" type="submit">Remover regulamento</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="secao">
    <div class="secao-cab"><span class="kpi-ico"><?= icone('modalidades', 22) ?></span>
      <div><h2>Cards de inscrição</h2><p><?= $nMods ?> modalidade(s) ativa(s) no site</p></div></div>
    <p class="muted">Nome, distância, valor, cor, destaques e imagem de cada card de inscrição são editados em Modalidades.</p>
    <div class="actions">
      <a class="btn btn-outline" href="<?= e(url('admin/modalidades.php')) ?>">Editar modalidades</a>
      <a class="btn btn-light" target="_blank" href="<?= e(url('index.php#modalidades')) ?>"><?= icone('site', 16) ?> Ver no site</a>
    </div>
  </section>
</div>
<?php admin_footer(); ?>
