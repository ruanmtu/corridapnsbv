<?php
declare(strict_types=1);

/** <head> comum (fontes da identidade visual da festa, favicon e CSS). */
function head_comum(string $titulo): void
{
    ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0a4787">
<title><?= e($titulo) ?></title>
<link rel="icon" type="image/png" href="<?= e(url('assets/img/favicon.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=Great+Vibes&family=Anton&family=Lato:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
<?php
}

/** Linha dourada com losango (ornamento do cartaz). */
function ornamento(string $classe = ''): string
{
    return '<div class="ornament ' . e($classe) . '" aria-hidden="true"><span></span></div>';
}

/* ================================================================
 * Layout do site público
 * ================================================================ */
function public_header(string $titulo = ''): void
{
    $evento = setting('evento_nome', 'Corrida da Padroeira');
    $p = participante();
    $t = $titulo ? $titulo . ' · ' . $evento : $evento;
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php head_comum($t); ?>
</head>
<body class="site">
<header class="topbar">
  <div class="wrap topbar-in">
    <a class="brand" href="<?= e(url('index.php')) ?>">
      <img src="<?= e(url('assets/img/logo-paroquia.png')) ?>" alt="Paróquia Nossa Senhora da Boa Viagem">
      <span class="brand-txt">
        <small>Festa de N. Sra. da Boa Viagem</small>
        <strong><?= e($evento) ?></strong>
      </span>
    </a>
    <nav class="nav">
      <?php if ($p): ?>
        <?php $qc = carrinho_qtd(); ?>
        <a href="<?= e(url('carrinho.php')) ?>" class="nav-carrinho" aria-label="Carrinho"><?= icone('carrinho', 20) ?><span class="rot">Carrinho</span><?= $qc ? '<b>' . $qc . '</b>' : '' ?></a>
        <a href="<?= e(url('painel.php')) ?>" class="nav-link nav-icone" aria-label="Minhas inscrições"><span class="ico-m"><?= icone('contas', 20) ?></span><span class="rot">Minhas inscrições</span></a>
        <a href="<?= e(url('logout.php')) ?>" class="btn btn-ghost btn-sm">Sair</a>
      <?php else: ?>
        <a href="<?= e(url('login.php')) ?>" class="btn btn-ghost btn-sm nav-entrar">Entrar</a>
        <a href="<?= e(url('cadastro.php')) ?>" class="btn btn-sm nav-criar">Criar conta</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main>
<?php
}

function public_footer(array $scriptsExtras = []): void
{
    $zap = digitos(setting('contato_whatsapp'));
    $zapLink = $zap ? 'https://wa.me/' . (strlen($zap) <= 11 ? '55' . $zap : $zap) : '';
    $p = participante();
    $data = setting('evento_data');
    ?>
</main>
<footer class="rodape">
  <div class="rodape-faixa" aria-hidden="true"></div>
  <div class="wrap rodape-grid">
    <div class="rodape-marca">
      <img src="<?= e(url('assets/img/logo-paroquia-branco.png')) ?>" alt="Paróquia Nossa Senhora da Boa Viagem">
      <div>
        <strong><?= e(setting('evento_nome')) ?></strong>
        <p>Corrida em louvor a Nossa Senhora da Boa Viagem, parte da programação da festa da nossa Padroeira.</p>
      </div>
    </div>
    <div class="rodape-col">
      <h4>Navegação</h4>
      <a href="<?= e(url('index.php')) ?>">Início</a>
      <a href="<?= e(url('index.php#modalidades')) ?>">Modalidades</a>
      <?php if ($p): ?>
        <?php $qc = carrinho_qtd(); ?>
        <a href="<?= e(url('carrinho.php')) ?>" class="nav-carrinho" aria-label="Carrinho"><?= icone('carrinho', 20) ?><span class="rot">Carrinho</span><?= $qc ? '<b>' . $qc . '</b>' : '' ?></a>
        <a href="<?= e(url('painel.php')) ?>">Minhas inscrições</a>
        <a href="<?= e(url('logout.php')) ?>">Sair</a>
      <?php else: ?>
        <a href="<?= e(url('cadastro.php')) ?>">Criar conta</a>
        <a href="<?= e(url('login.php')) ?>">Entrar</a>
      <?php endif; ?>
    </div>
    <div class="rodape-col">
      <h4>A corrida</h4>
      <?php if ($data): ?><span><b>Data:</b> <?= e(data_br($data)) ?><?= setting('evento_hora') ? ' · ' . e(setting('evento_hora')) : '' ?></span><?php endif; ?>
      <?php if (setting('evento_local')): ?><span><b>Local:</b> <?= e(setting('evento_local')) ?></span><?php endif; ?>
      <?php if (setting('inscricoes_ate')): ?><span><b>Inscrições até:</b> <?= e(data_br(setting('inscricoes_ate'))) ?></span><?php endif; ?>
      <?php if (setting('festa_periodo')): ?><span><b>Festa:</b> <?= e(setting('festa_periodo')) ?></span><?php endif; ?>
    </div>
    <div class="rodape-col">
      <h4>Fale conosco</h4>
      <?php if ($zapLink): ?>
        <a class="rodape-zap" href="<?= e($zapLink) ?>" target="_blank" rel="noopener">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.1 5.1 0 0 0 1.1 2.7 11.6 11.6 0 0 0 4.4 3.9c1.6.7 2.3.8 3.1.6a2.7 2.7 0 0 0 1.8-1.2 2.2 2.2 0 0 0 .1-1.2c0-.1-.2-.2-.4-.3z"/></svg>
          <?= e(fone_fmt($zap)) ?>
        </a>
      <?php endif; ?>
      <span>Paróquia Nossa Senhora da Boa Viagem<br>Boa Viagem · Ceará</span>
    </div>
  </div>
  <div class="rodape-base">
    <div class="wrap rodape-base-in">
      <span>© <?= date('Y') ?> Paróquia Nossa Senhora da Boa Viagem · Todos os direitos reservados</span>
      <span class="rodape-fe">✦ Que Nossa Senhora da Boa Viagem nos acompanhe ✦</span>
      <a href="<?= e(url('admin/')) ?>">Área da organização</a>
    </div>
    <div class="wrap credito-dev"><?= credito_dev() ?></div>
  </div>
</footer>
<?php foreach ($scriptsExtras as $src): ?><script src="<?= e($src) ?>"></script><?php endforeach; ?>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
<?php
}

/* ================================================================
 * Card animado de modalidade (página inicial e área do participante)
 * $acao: ['href' => url] para botão ativo, ou ['texto' => '...'] para bloqueado
 * ================================================================ */
function card_modalidade(array $m, int $i, array $acao): string
{
    $dist = trim((string)$m['distancia']);
    $num = $dist; $uni = '';
    if (preg_match('/^([\d.,]+)\s*(.*)$/u', $dist, $mm)) { $num = $mm[1]; $uni = $mm[2]; }
    $kids = ($m['idade_max'] !== null && (int)$m['idade_max'] <= 14) || preg_match('/kid|infantil/i', $m['nome']);
    $caminhada = (bool)preg_match('/caminh/i', $m['nome']);
    $temaCfg = $m['tema'] ?? 'auto';
    $tema = match ($temaCfg) {
        'azul' => 'mod-navy', 'ceu' => 'mod-sky', 'dourado' => 'mod-gold',
        default => $kids ? 'mod-gold' : ($i % 2 ? 'mod-sky' : 'mod-navy'),
    };
    $destaques = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)($m['destaques'] ?? '')))));
    if (!$destaques && !array_key_exists('destaques', $m)) {
        $destaques = ['Camiseta oficial da corrida', $caminhada ? 'Ritmo livre, para toda a família' : 'Percurso pelas ruas da cidade'];
    }
    $img = !empty($m['imagem']) ? url('midia/' . basename($m['imagem'])) : '';
    $vagasTxt = '';
    $encerrada = modalidade_encerrada($m);
    if ($m['vagas'] !== null && !$encerrada) {
        $rest = max(0, (int)$m['vagas'] - vagas_ocupadas((int)$m['id']));
        $vagasTxt = $rest . ' vaga' . ($rest === 1 ? '' : 's') . ' restante' . ($rest === 1 ? '' : 's');
    }
    $runner = url('assets/img/' . ($kids ? 'corredor.png' : 'corredor-branco.png'));
    ob_start(); ?>
<article class="mod <?= $tema ?> <?= $caminhada ? 'mod-walk' : '' ?> <?= $kids ? 'mod-kids' : '' ?> <?= $encerrada ? 'mod-encerrada' : '' ?> reveal" style="--i:<?= $i ?>">
  <div class="mod-top<?= $img ? ' mod-com-img' : '' ?>"<?= $img ? ' style="--img:url(\'' . e($img) . '\')"' : '' ?>>
    <?php if ($encerrada): ?><span class="mod-faixa-encerrada">Inscrições encerradas</span><?php endif; ?>
    <span class="mod-chip"><?= e(faixa_etaria($m)) ?></span>
    <?php if ($dist !== ''): ?>
      <div class="mod-km"><?= e($num) ?><small><?= e($uni) ?></small></div>
    <?php endif; ?>
    <?php if (!$img): ?>
    <div class="mod-pista" aria-hidden="true">
      <img class="mod-runner" src="<?= e($runner) ?>" alt="">
    </div>
    <?php endif; ?>
  </div>
  <div class="mod-body">
    <h3><?= e($m['nome']) ?></h3>
    <?php if ($m['descricao']): ?><p class="mod-desc"><?= nl2br(e($m['descricao'])) ?></p><?php endif; ?>
    <ul class="mod-feats">
      <?php foreach ($destaques as $d): ?><li><?= e($d) ?></li><?php endforeach; ?>
      <?php if ($vagasTxt): ?><li class="mod-vagas"><?= e($vagasTxt) ?></li><?php endif; ?>
    </ul>
    <div class="mod-foot">
      <div class="mod-preco"><small>Inscrição</small><?= (float)$m['valor'] > 0 ? money($m['valor']) : 'Gratuita' ?></div>
      <?php if (!empty($acao['href'])): ?>
        <a class="btn mod-btn" href="<?= e($acao['href']) ?>">Inscrever-se <span class="seta">→</span></a>
      <?php elseif (!empty($acao['texto'])): ?>
        <span class="btn btn-light"><?= e($acao['texto']) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($encerrada): ?><div class="mod-encerrada-msg">As vagas desta modalidade foram preenchidas. Obrigado a todos que se inscreveram!</div><?php endif; ?>
    <?php if (!empty($acao['carrinho'])): $noCarrinho = (int)(carrinho()[(int)$m['id']] ?? 0); ?>
      <form method="post" action="<?= e(url('carrinho.php')) ?>" class="mod-add">
        <?= csrf_field() ?><input type="hidden" name="acao" value="adicionar"><input type="hidden" name="m" value="<?= (int)$m['id'] ?>">
        <div class="stepper" data-stepper>
          <button type="button" data-step="-1" aria-label="Menos">−</button>
          <input type="number" name="qtd" value="1" min="1" max="<?= CARRINHO_MAX ?>" inputmode="numeric" aria-label="Quantidade de inscrições">
          <button type="button" data-step="1" aria-label="Mais">+</button>
        </div>
        <button class="btn mod-btn" type="submit"><?= icone('carrinho-mais', 18) ?> Adicionar</button>
      </form>
      <?php if ($noCarrinho): ?><div class="mod-no-carrinho">✓ <?= $noCarrinho ?> no carrinho</div><?php endif; ?>
    <?php endif; ?>
  </div>
</article>
<?php
    return (string)ob_get_clean();
}

/* ================================================================
 * Faixa de informações da corrida (data, largada, local, inscrições,
 * regulamento) — tudo editável em Painel › Dados da corrida
 * ================================================================ */
function infobar_corrida(bool $compacta = false): string
{
    $data = setting('evento_data');
    $hora = setting('evento_hora');
    $ini  = setting('inscricoes_inicio');
    $ate  = setting('inscricoes_ate');
    $reg  = setting('regulamento_arquivo');
    $sit  = inscricoes_situacao();
    $aberta = inscricoes_abertas();
    $semana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $meses = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $t = $data ? strtotime($data . ' ' . ($hora ?: '06:00')) : 0;
    $horaFmt = $hora ? str_replace(':', 'h', substr($hora, 0, 5)) : '';
    $dm = fn($d) => date('d/m', strtotime($d));
    if ($ini && $ate) $periodo = $dm($ini) . ' a ' . $dm($ate);
    elseif ($ate) $periodo = 'até ' . data_br($ate);
    elseif ($ini) $periodo = 'a partir de ' . data_br($ini);
    else $periodo = '';
    ob_start(); ?>
<section class="infobar-wrap<?= $compacta ? ' compacta' : '' ?>">
  <div class="wrap">
    <div class="infobar reveal">
      <?php if ($t): ?>
      <div class="ib-data">
        <span class="ib-dia"><?= date('d', $t) ?></span>
        <span class="ib-mes"><?= e($meses[(int)date('n', $t) - 1]) ?> <?= date('Y', $t) ?></span>
        <span class="ib-semana"><?= e($semana[(int)date('w', $t)]) ?></span>
        <span class="ib-contagem" data-countdown="<?= e(date('c', $t)) ?>"></span>
      </div>
      <?php endif; ?>
      <div class="ib-itens">
        <?php if ($horaFmt): ?>
        <div class="ib-item">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
          <div><small>Largada</small><strong><?= e($horaFmt) ?></strong></div>
        </div>
        <?php endif; ?>
        <?php if (setting('evento_local')): ?>
        <div class="ib-item ib-largo">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
          <div><small>Local de saída</small><strong><?= e(setting('evento_local')) ?></strong>
            <?php if (setting('evento_largada_obs')): ?><span><?= e(setting('evento_largada_obs')) ?></span><?php endif; ?></div>
        </div>
        <?php endif; ?>
        <div class="ib-item">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M9 15l2 2 4-4"/></svg>
          <div><small>Inscrições</small><strong><?= e($periodo ?: $sit) ?></strong>
            <span class="ib-sit <?= $aberta ? 'on' : 'off' ?>"><?= $aberta ? 'Abertas' : (str_contains($sit, 'abrem') ? 'Em breve' : 'Encerradas') ?></span></div>
        </div>
        <?php if ($reg): ?>
        <a class="ib-item ib-reg" href="<?= e(url('regulamento.php')) ?>" target="_blank" rel="noopener">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5M9 13h6M9 17h4"/></svg>
          <div><small>Regulamento</small><strong>Regulamento oficial</strong><span class="ib-baixar">Abrir PDF ↗</span></div>
        </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php
    return (string)ob_get_clean();
}

/* ================================================================
 * Painel lateral das telas de entrar / criar conta
 * ================================================================ */
function auth_lateral(string $frase): void
{
    $data = setting('evento_data');
    ?>
  <aside class="auth-side">
    <span class="auth-flor" aria-hidden="true"></span>
    <img class="auth-side-logo" src="<?= e(url('assets/img/logo-paroquia-branco.png')) ?>" alt="Paróquia Nossa Senhora da Boa Viagem">
    <div class="auth-side-kicker">Festa de Nossa Senhora da <span class="script">Boa Viagem</span></div>
    <div class="auth-side-title"><span class="vem script">Vem aí</span>1ª Corrida</div>
    <div class="auth-side-sub">da Paróquia Nossa Senhora da Boa Viagem</div>
    <?php if ($data): ?><div class="auth-side-data"><?= e(dia_mes_extenso($data)) ?></div><?php endif; ?>
    <p class="auth-side-frase"><?= e($frase) ?></p>
    <ul class="auth-side-lista">
      <li>Inscreva você e toda a família com uma só conta</li>
      <li>Pagamento rápido via Pix, com cupom de desconto</li>
      <li>Acompanhe a confirmação e o número da inscrição</li>
    </ul>
    <div class="auth-side-pista" aria-hidden="true"><img src="<?= e(url('assets/img/corredor-dourado.png')) ?>" alt=""></div>
  </aside>
<?php
}

/* ================================================================
 * Ícones em traço (painel)
 * ================================================================ */
function icone(string $nome, int $tam = 22): string
{
    $p = [
        'painel'     => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'inscricoes' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
        'carteira'   => '<path d="M20 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-4a2 2 0 0 0 0 4h4v3a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V5"/><circle cx="17" cy="14" r=".6"/>',
        'corrida'    => '<path d="M4 22V4"/><path d="M4 4h12l-2 4 2 4H4"/>',
        'modalidades'=> '<circle cx="14" cy="4" r="2"/><path d="M12 8l-3 6 4 3 1 5"/><path d="M9 14l-4 1-2 3"/><path d="M11.5 9L7 10l-2 3"/><path d="M12.5 9.5l3 3.5 4 .5"/>',
        'cupons'     => '<path d="M3 9a3 3 0 0 0 0 6v3a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-3a3 3 0 0 1 0-6V6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1z"/><path d="M14 5v2M14 11v2M14 17v2"/>',
        'contas'     => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M6.2 18.4a7 7 0 0 1 11.6 0"/>',
        'saques'     => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'pagamentos' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'usuarios'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
        'config'     => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'cadeado'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'email'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'lixo'       => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6"/>',
        'sair'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'chave'      => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="M21 2l-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
        'site'       => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14L21 3"/>',
        'menu'       => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'carrinho'   => '<circle cx="9" cy="20" r="1.6"/><circle cx="18" cy="20" r="1.6"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 7H6"/>',
        'carrinho-mais' => '<circle cx="9" cy="20" r="1.6"/><circle cx="18" cy="20" r="1.6"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 7H6"/><path d="M13.5 8.5v5M11 11h5"/>',
        'relogio'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'local'      => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'calendario' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'texto'      => '<path d="M4 7V4h16v3M9 20h6M12 4v16"/>',
        'documento'  => '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5M9 13h6M9 17h4"/>',
        'check'      => '<path d="M20 6L9 17l-5-5"/>',
        'alerta'     => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'dinheiro'   => '<path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'camiseta'   => '<path d="M20.4 3.5L16 2a4 4 0 0 1-8 0L3.6 3.5a2 2 0 0 0-1.3 2.2l.6 3.5a1 1 0 0 0 1 .8H6v10a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V10h2.2a1 1 0 0 0 1-.8l.6-3.5a2 2 0 0 0-1-2.2z"/>',
        'grafico'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
        'pdf'        => '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/><path d="M9 15h1.5a1.5 1.5 0 0 0 0-3H9v6"/>',
        'olho'       => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    ][$nome] ?? '<circle cx="12" cy="12" r="9"/>';
    return '<svg class="ico" width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/* ================================================================
 * Layout do painel (Gestão da Corrida / Administração)
 *   No notebook o menu é um "trilho" de ícones que abre ao passar o mouse.
 *   No celular ele abre pelo botão ☰.
 * ================================================================ */
function admin_menu(): array
{
    // arquivo => [rótulo, ícone, quem vê, grupo, descrição da página]
    return [
        'index.php'         => ['Visão geral', 'painel', 'todos', 'Acompanhamento', 'Resumo das inscrições, pagamentos e camisetas'],
        'nova-inscricao.php' => ['Nova inscrição', 'carrinho-mais', 'todos', 'Acompanhamento', 'Inscrever atletas pela gestão, mesmo com as inscrições encerradas'],
        'conferencia.php'   => ['Conferência', 'olho', 'todos', 'Acompanhamento', 'Confira se cada comprovante bate com o valor e o destinatário'],
        'pedidos.php'       => ['Pedidos', 'documento', 'todos', 'Acompanhamento', 'Todos os pedidos do site, pagos ou não'],
        'inscricoes.php'    => ['Inscrições', 'inscricoes', 'todos', 'Acompanhamento', 'Todos os atletas inscritos e relatórios'],
        'carteira.php'      => ['Recebimentos', 'carteira', 'todos', 'Acompanhamento', 'Pagamentos feitos direto na conta Pix da paróquia'],
        'corrida.php'       => ['Dados da corrida', 'corrida', 'todos', 'Gestão da corrida', 'Data, largada, inscrições, chave Pix, textos do site e regulamento'],
        'modalidades.php'   => ['Modalidades', 'modalidades', 'todos', 'Gestão da corrida', 'Cards de inscrição, valores, faixas etárias e formulários'],
        'cupons.php'        => ['Cupons', 'cupons', 'todos', 'Gestão da corrida', 'Cupons de desconto para as inscrições'],
        'participantes.php' => ['Usuários', 'contas', 'todos', 'Gestão da corrida', 'Usuários cadastrados no site: alterar senha ou excluir'],
        'usuarios.php'      => ['Usuários do painel', 'usuarios', 'admin', 'Administração', 'Controle de quem acessa a Gestão da Corrida'],
        'email.php'         => ['E-mail de envio', 'email', 'admin', 'Administração', 'Conta que envia a confirmação de inscrição e o "esqueci minha senha"'],
    ];
}

function iniciais(string $nome): string
{
    $p = preg_split('/\s+/', trim($nome)) ?: [''];
    $i = mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : '');
    return mb_strtoupper($i);
}

function admin_header(string $titulo = '', string $subtitulo = ''): void
{
    $s = staff();
    $atual = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($atual === 'inscricao.php') $atual = 'inscricoes.php';
    if ($atual === 'pedido.php') $atual = 'pedidos.php';
    $menu = admin_menu();
    $info = $menu[$atual] ?? null;
    $pendComp = $s ? conferencia_pendentes() : 0;
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php head_comum(($titulo ?: 'Acesso') . ' · Gestão da Corrida'); ?>
<meta name="robots" content="noindex">
</head>
<body class="admin<?= $s ? '' : ' admin-sem-login' ?>">
<?php if ($s): ?>
<aside class="rail" id="rail">
  <div class="rail-brand">
    <img src="<?= e(url('assets/img/logo-paroquia-branco.png')) ?>" alt="Paróquia Nossa Senhora da Boa Viagem">
    <div class="rail-txt">
      <strong>Gestão da Corrida</strong>
      <small><?= e(setting('evento_nome')) ?></small>
    </div>
  </div>
  <nav class="rail-nav">
    <?php $grupo = null;
    foreach ($menu as $arq => [$rotulo, $ic, $quem, $g]):
        if ($quem === 'admin' && $s['papel'] !== 'admin') continue;
        if ($g !== $grupo) { $grupo = $g; echo '<div class="rail-grupo"><span>' . e($g) . '</span></div>'; }
        $badge = $arq === 'conferencia.php' ? $pendComp : 0; ?>
      <a href="<?= e(url('admin/' . $arq)) ?>" class="rail-link<?= $atual === $arq ? ' on' : '' ?>" title="<?= e($rotulo) ?>">
        <span class="rail-ico"><?= icone($ic) ?><?php if ($badge): ?><i class="rail-dot"><?= $badge ?></i><?php endif; ?></span>
        <span class="rail-txt"><?= e($rotulo) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="rail-user">
    <span class="avatar"><?= e(iniciais($s['nome'])) ?></span>
    <div class="rail-txt">
      <strong><?= e($s['nome']) ?></strong>
      <small><?= e(papel_nome($s['papel'])) ?></small>
      <span class="rail-user-links"><a class="ru-senha" href="<?= e(url('admin/perfil.php')) ?>"><?= icone('cadeado', 14) ?> Alterar senha</a><a class="ru-sair" href="<?= e(url('admin/logout.php')) ?>"><?= icone('sair', 14) ?> Sair</a></span>
    </div>
  </div>
</aside>
<div class="rail-sombra" data-rail-fechar></div>
<div class="shell">
  <header class="topo">
    <button class="topo-menu" type="button" data-rail-abrir aria-label="Abrir menu"><?= icone('menu') ?></button>
    <div class="topo-tit">
      <div class="topo-kicker"><?= e($info[3] ?? 'Gestão da Corrida') ?></div>
      <h1><?= e($titulo) ?></h1>
      <?php $sub = $subtitulo ?: ($info[4] ?? ''); if ($sub): ?><p><?= e($sub) ?></p><?php endif; ?>
    </div>
    <div class="topo-acoes">
      <span class="topo-data"><?= e(dia_mes_extenso(date('Y-m-d'))) ?></span>
      <a class="btn btn-light btn-sm" href="<?= e(url('index.php')) ?>" target="_blank"><?= icone('site', 16) ?> Ver site</a>
    </div>
  </header>
  <main class="admin-main">
<?= flashes() ?>
<?php else: ?>
<main class="admin-login">
<?= flashes() ?>
<?php endif;
}

/** Selo da conferência de um pedido (para listas). */
function conferencia_selo(array $pd): string
{
    if ($pd['conferencia'] === 'ok') return '<span class="badge badge-ok">' . icone('check', 14) . ' Conferido</span>';
    if ($pd['conferencia'] === 'divergente') return '<span class="badge badge-danger">' . icone('alerta', 14) . ' Divergência</span>';
    return '<span class="badge badge-warn">A conferir</span>';
}

/** Checklist + botões de conferência (página do pedido e aba Conferência). */
function conferencia_bloco(array $pd, string $acao): string
{
    $id = (int)$pd['id'];
    $campos = csrf_field() . '<input type="hidden" name="id" value="' . $id . '">';
    ob_start(); ?>
    <div class="conf-bloco conf-<?= e($pd['conferencia'] ?: 'pendente') ?>">
      <div class="checklist">
        <strong>Confira no comprovante:</strong>
        <span><?= icone('check', 16) ?> Valor de <b><?= money($pd['valor_final']) ?></b></span>
        <span><?= icone('check', 16) ?> Para <b><?= e(pix_destinatario()) ?></b> · chave <?= e(pix_chave_exibir()) ?></span>
        <span><?= icone('check', 16) ?> Data e hora do Pix depois do pedido (<?= e(datahora_br($pd['criado_em'])) ?>)</span>
      </div>
      <?php if ($pd['conferencia']): ?>
        <div class="conf-feito">
          <?= conferencia_selo($pd) ?>
          <span class="small muted">por <?= e($pd['conferido_por']) ?> em <?= e(datahora_br($pd['conferido_em'])) ?></span>
          <?php if ($pd['conferencia_obs']): ?><div class="small conf-obs"><?= e($pd['conferencia_obs']) ?></div><?php endif; ?>
          <form method="post" action="<?= e($acao) ?>"><?= $campos ?><input type="hidden" name="acao" value="desmarcar">
            <button class="btn btn-light btn-sm" type="submit">Desmarcar</button></form>
        </div>
      <?php else: ?>
        <form method="post" action="<?= e($acao) ?>"><?= $campos ?><input type="hidden" name="acao" value="conferido">
          <button class="btn btn-ok btn-block" type="submit"><?= icone('check', 20) ?> Marcar como conferido</button></form>
        <details class="conf-div">
          <summary class="small">Não confere? Registrar divergência</summary>
          <form method="post" action="<?= e($acao) ?>" class="mt"><?= $campos ?><input type="hidden" name="acao" value="divergente">
            <input type="text" name="obs" maxlength="255" placeholder="Ex.: valor de R$ 25,00, faltam R$ 15,00" required>
            <button class="btn btn-light btn-sm mt" type="submit" style="color:var(--danger)">Registrar divergência</button>
            <div class="help">O atleta verá esse aviso no pedido e poderá enviar outro comprovante.</div></form>
        </details>
      <?php endif; ?>
    </div>
    <?php return (string)ob_get_clean();
}

function credito_dev(): string
{
    return 'Desenvolvido por <a href="https://instagram.com/ruanmtu_" target="_blank" rel="noopener">Ruan Uchoa</a>';
}

function admin_footer(): void
{
    $logado = (bool)staff();
    ?>
  </main>
<?php if ($logado): ?>
  <footer class="admin-rodape"><span>Gestão da Corrida · Paróquia Nossa Senhora da Boa Viagem · <?= date('Y') ?></span><span class="credito-dev"><?= credito_dev() ?></span></footer>
</div>
<?php else: ?>
  <div class="credito-dev credito-login"><?= credito_dev() ?></div>
<?php endif; ?>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
<?php
}
