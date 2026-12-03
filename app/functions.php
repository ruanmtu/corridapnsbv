<?php
declare(strict_types=1);

/* ================================================================
 * Banco de dados
 * ================================================================ */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

/* ================================================================
 * Configurações (tabela configuracoes)
 * ================================================================ */
function setting(string $chave, string $padrao = ''): string
{
    static $cache = null;
    if ($cache === null || $chave === '__reload__') {
        $cache = [];
        foreach (q('SELECT chave, valor FROM configuracoes')->fetchAll() as $r) {
            $cache[$r['chave']] = (string)$r['valor'];
        }
        if ($chave === '__reload__') return '';
    }
    return array_key_exists($chave, $cache) ? $cache[$chave] : $padrao;
}

function setting_set(string $chave, string $valor): void
{
    q('INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$chave, $valor]);
}

/* ================================================================
 * Utilidades gerais
 * ================================================================ */
function e($s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

function url(string $caminho = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($caminho, '/');
}

/** URL de CSS/JS com a data do arquivo: cada versão nova força o navegador a baixar de novo. */
function asset(string $caminho): string
{
    $arq = dirname(__DIR__) . '/' . ltrim($caminho, '/');
    return url($caminho) . '?v=' . (is_file($arq) ? filemtime($arq) : '1');
}

function redirect(string $caminho): never
{
    $destino = preg_match('#^https?://#i', $caminho) ? $caminho : url($caminho);
    header('Location: ' . $destino);
    exit;
}

function post(string $k, string $padrao = ''): string
{
    $v = $_POST[$k] ?? $padrao;
    return is_string($v) ? trim($v) : $padrao;
}

function get(string $k, string $padrao = ''): string
{
    $v = $_GET[$k] ?? $padrao;
    return is_string($v) ? trim($v) : $padrao;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/* ---------------- Mensagens flash ---------------- */
function flash(string $tipo, string $msg): void
{
    $_SESSION['flash'][] = [$tipo, $msg];
}

function flashes(): string
{
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as [$tipo, $msg]) {
        $html .= '<div class="alert alert-' . e($tipo) . '">' . e($msg) . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/* ---------------- CSRF ---------------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!is_post()) return;
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Sessão expirada. Volte, atualize a página e tente novamente.');
    }
}

/* ---------------- Formatação ---------------- */
function money($v): string
{
    return 'R$ ' . number_format((float)$v, 2, ',', '.');
}

function data_br(?string $d): string
{
    if (!$d) return '';
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : '';
}

function datahora_br(?string $d): string
{
    if (!$d) return '';
    $t = strtotime($d);
    return $t ? date('d/m/Y H:i', $t) : '';
}

function digitos(string $s): string
{
    return preg_replace('/\D+/', '', $s) ?? '';
}

function cpf_valido(string $cpf): bool
{
    $cpf = digitos($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int)$cpf[$i] * (($t + 1) - $i);
        }
        $d = ((10 * $soma) % 11) % 10;
        if ((int)$cpf[$t] !== $d) return false;
    }
    return true;
}

function cpf_fmt(?string $cpf): string
{
    $c = digitos((string)$cpf);
    if (strlen($c) !== 11) return (string)$cpf;
    return substr($c, 0, 3) . '.' . substr($c, 3, 3) . '.' . substr($c, 6, 3) . '-' . substr($c, 9, 2);
}

function fone_fmt(?string $f): string
{
    $d = digitos((string)$f);
    if (strlen($d) === 11) return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7);
    if (strlen($d) === 10) return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 4) . '-' . substr($d, 6);
    return (string)$f;
}

function numero_fmt($n): string
{
    return $n ? str_pad((string)$n, 4, '0', STR_PAD_LEFT) : '—';
}

/** Remove acentos e caracteres especiais (usado no Pix). */
function ascii(string $s): string
{
    $map = [
        'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n',
        'Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E',
        'Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I','Ó'=>'O','Ò'=>'O','Ô'=>'O','Õ'=>'O','Ö'=>'O',
        'Ú'=>'U','Ù'=>'U','Û'=>'U','Ü'=>'U','Ç'=>'C','Ñ'=>'N',
    ];
    $s = strtr($s, $map);
    return preg_replace('/[^A-Za-z0-9 \-\.@]/', '', $s) ?? '';
}

/* ================================================================
 * Regras do evento
 * ================================================================ */
function ano_evento(): int
{
    $d = setting('evento_data');
    return $d ? (int)substr($d, 0, 4) : (int)date('Y');
}

/** Idade que a pessoa terá (ou completará) até 31 de dezembro do ano do evento. */
function idade_ate_31dez(string $nascimento, ?int $ano = null): int
{
    $ano = $ano ?? ano_evento();
    return $ano - (int)substr($nascimento, 0, 4);
}

function inscricoes_abertas(): bool
{
    if (setting('inscricoes_abertas', '1') !== '1') return false;
    $ini = setting('inscricoes_inicio');
    if ($ini && date('Y-m-d') < $ini) return false;
    $ate = setting('inscricoes_ate');
    if ($ate && date('Y-m-d') > $ate) return false;
    return true;
}

/** Texto curto do período de inscrições (para avisos). */
function inscricoes_situacao(): string
{
    if (setting('inscricoes_abertas', '1') !== '1') return 'Inscrições encerradas';
    $ini = setting('inscricoes_inicio');
    if ($ini && date('Y-m-d') < $ini) return 'Inscrições abrem em ' . data_br($ini);
    $ate = setting('inscricoes_ate');
    if ($ate && date('Y-m-d') > $ate) return 'Inscrições encerradas';
    return 'Inscrições abertas';
}

function status_label(string $s): string
{
    $map = [
        'pendente'   => ['Aguardando pagamento', 'warn'],
        'em_analise' => ['Comprovante em análise', 'info'],
        'confirmada' => ['Confirmada', 'ok'],
        'cancelada'  => ['Cancelada', 'danger'],
    ];
    [$txt, $cls] = $map[$s] ?? [$s, 'info'];
    return '<span class="badge badge-' . $cls . '">' . e($txt) . '</span>';
}

function status_texto(string $s): string
{
    return [
        'pendente' => 'Aguardando pagamento', 'em_analise' => 'Em análise',
        'confirmada' => 'Confirmada', 'cancelada' => 'Cancelada',
    ][$s] ?? $s;
}

function campos_extras(?string $json): array
{
    $arr = json_decode((string)$json, true);
    return is_array($arr) ? $arr : [];
}

function tamanhos_lista(string $csv): array
{
    return array_values(array_filter(array_map('trim', explode(',', $csv)), fn($t) => $t !== ''));
}

/** Quantidade de inscrições ativas (não canceladas) numa modalidade. */
function vagas_ocupadas(int $modalidadeId): int
{
    return (int)q("SELECT COUNT(*) FROM inscricoes WHERE modalidade_id = ? AND status <> 'cancelada'", [$modalidadeId])->fetchColumn();
}

/** Texto legível dos dados extras de uma inscrição. */
function extras_texto(array $inscricao, string $sep = '; '): string
{
    $dados = json_decode((string)($inscricao['dados_extras'] ?? ''), true);
    if (!is_array($dados)) return '';
    $partes = [];
    foreach ($dados as $item) {
        if (!is_array($item) || ($item['valor'] ?? '') === '') continue;
        $partes[] = ($item['label'] ?? '') . ': ' . $item['valor'];
    }
    return implode($sep, $partes);
}

/* ================================================================
 * Cupons
 * ================================================================ */
/** Retorna [cupom|null, mensagem de erro|null]. */
function cupom_validar(string $codigo, int $modalidadeId): array
{
    $codigo = strtoupper(trim($codigo));
    if ($codigo === '') return [null, 'Informe o código do cupom.'];
    $c = q('SELECT * FROM cupons WHERE codigo = ?', [$codigo])->fetch();
    if (!$c || !$c['ativo']) return [null, 'Cupom inválido ou inativo.'];
    if ($c['validade'] && date('Y-m-d') > $c['validade']) return [null, 'Este cupom expirou.'];
    if ($c['modalidade_id'] && (int)$c['modalidade_id'] !== $modalidadeId) return [null, 'Este cupom não vale para esta modalidade.'];
    if ($c['limite_usos'] !== null) {
        $usos = (int)q("SELECT COUNT(*) FROM inscricoes WHERE cupom_id = ? AND status <> 'cancelada'", [$c['id']])->fetchColumn();
        if ($usos >= (int)$c['limite_usos']) return [null, 'Este cupom atingiu o limite de usos.'];
    }
    return [$c, null];
}

/* ================================================================
 * Confirmação de inscrição (gera o número em ordem de confirmação)
 * ================================================================ */
function confirmar_inscricao(int $id, string $por, ?string $metodo = null): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $i = q('SELECT id, status FROM inscricoes WHERE id = ? FOR UPDATE', [$id])->fetch();
        if (!$i || $i['status'] === 'confirmada') {
            $pdo->commit();
            return false;
        }
        $num = (int)q('SELECT COALESCE(MAX(numero), 0) + 1 FROM inscricoes FOR UPDATE')->fetchColumn();
        $sql = "UPDATE inscricoes SET status = 'confirmada', numero = ?, confirmado_em = ?, confirmado_por = ?"
             . ($metodo ? ', metodo_pagamento = ?' : '') . ' WHERE id = ?';
        $params = [$num, agora(), $por];
        if ($metodo) $params[] = $metodo;
        $params[] = $id;
        q($sql, $params);
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/* ================================================================
 * Upload do comprovante (JPG, PNG, WEBP ou PDF até 5 MB)
 * Arquivos ficam em /uploads, bloqueados para acesso direto.
 * ================================================================ */
function upload_comprovante(array $file, int $inscricaoId): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Selecione o arquivo do comprovante.');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('O arquivo deve ter no máximo 5 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
    ][$mime] ?? null;
    if (!$ext) {
        throw new RuntimeException('Formato não aceito. Envie foto (JPG/PNG) ou PDF.');
    }
    $dir = dirname(__DIR__) . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nome = 'comp_' . $inscricaoId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $nome)) {
        throw new RuntimeException('Não foi possível salvar o arquivo. Tente novamente.');
    }
    return $nome;
}

function log_acao(string $acao, string $detalhe = ''): void
{
    $s = $_SESSION['staff_id'] ?? null;
    q('INSERT INTO logs (staff_id, acao, detalhe, criado_em) VALUES (?, ?, ?, ?)', [$s, $acao, $detalhe, agora()]);
}

/* ================================================================
 * Consulta de inscrições com filtros (painel, PDF e planilha)
 * ================================================================ */
function filtros_inscricoes(): array
{
    return [
        'status'     => get('status'),
        'modalidade' => (int)get('modalidade'),
        'busca'      => get('busca'),
        'ordem'      => get('ordem', 'numero'),
    ];
}

function inscricoes_filtradas(array $f): array
{
    $where = ['1=1'];
    $par = [];
    if ($f['status'] !== '' && $f['status'] !== 'todas') {
        $where[] = 'i.status = ?';
        $par[] = $f['status'];
    }
    if ($f['modalidade'] > 0) {
        $where[] = 'i.modalidade_id = ?';
        $par[] = $f['modalidade'];
    }
    if ($f['busca'] !== '') {
        $b = '%' . $f['busca'] . '%';
        $dig = digitos($f['busca']);
        $where[] = '(i.nome LIKE ? OR i.email LIKE ?' . ($dig !== '' ? ' OR i.cpf LIKE ? OR i.telefone LIKE ? OR i.numero = ?' : '') . ')';
        array_push($par, $b, $b);
        if ($dig !== '') array_push($par, '%' . $dig . '%', '%' . $dig . '%', (int)$dig);
    }
    $ordem = match ($f['ordem']) {
        'nome'       => 'i.nome ASC',
        'recentes'   => 'i.id DESC',
        'modalidade' => 'm.ordem, m.nome, i.nome',
        default      => 'i.numero IS NULL, i.numero ASC, i.id ASC',
    };
    $sql = 'SELECT i.*, m.nome AS modalidade, m.distancia FROM inscricoes i
            JOIN modalidades m ON m.id = i.modalidade_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $ordem;
    return q($sql, $par)->fetchAll();
}

/* ================================================================
 * Apresentação das modalidades
 * ================================================================ */
function faixa_etaria(array $m): string
{
    if ($m['idade_min'] !== null && $m['idade_max'] !== null) return 'De ' . (int)$m['idade_min'] . ' a ' . (int)$m['idade_max'] . ' anos';
    if ($m['idade_max'] !== null) return 'Até ' . (int)$m['idade_max'] . ' anos';
    if ($m['idade_min'] !== null) return 'A partir de ' . (int)$m['idade_min'] . ' anos';
    return 'Todas as idades';
}

/** Ícone em traço dourado: caminhada, corrida ou infantil. */
function icone_modalidade(array $m): string
{
    $nome = mb_strtolower($m['nome']);
    $a = '<svg class="mod-icon" width="44" height="44" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
    if (str_contains($nome, 'caminh')) {
        // pessoa caminhando
        return $a . '<circle cx="25" cy="7" r="3.5"/><path d="M24 13l-3 13 6 6 2 11"/><path d="M21 26l-4 17"/><path d="M23 15l-7 5-1 7"/><path d="M24 15l5 6 6 2"/></svg>';
    }
    if (($m['idade_max'] !== null && (int)$m['idade_max'] <= 14) || str_contains($nome, 'kid') || str_contains($nome, 'infantil')) {
        // criança correndo + estrela
        return $a . '<circle cx="22" cy="12" r="4.5"/><path d="M21 18l-2 10 6 5 1 9"/><path d="M19 28l-6 4-4-2"/><path d="M20 20l-7 3"/><path d="M21 20l6 5 6-2"/><path d="M38 6l1.3 2.7 3 .4-2.2 2.1.5 3-2.6-1.4-2.6 1.4.5-3-2.2-2.1 3-.4z"/></svg>';
    }
    // pessoa correndo
    return $a . '<circle cx="29" cy="7" r="3.5"/><path d="M27 13l-5 12 7 6-2 12"/><path d="M22 25l-8 2-4 7"/><path d="M26 15l-8 2-4 6"/><path d="M27 15l5 7 8 1"/></svg>';
}

/** Ex.: "20 de dezembro" */
function dia_mes_extenso(string $data): string
{
    $meses = ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
    $t = strtotime($data);
    return $t ? (int)date('d', $t) . ' de ' . $meses[(int)date('n', $t) - 1] : '';
}

/* ================================================================
 * Uploads genéricos
 *   pasta "midia"   → arquivos públicos (regulamento, imagens dos cards)
 *   pasta "uploads" → arquivos privados (comprovantes)
 * ================================================================ */
function salvar_upload(array $file, string $pasta, array $tiposAceitos, int $maxMB, string $prefixo): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Selecione o arquivo.');
    }
    if ($file['size'] > $maxMB * 1024 * 1024) {
        throw new RuntimeException('O arquivo deve ter no máximo ' . $maxMB . ' MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $mapa = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    $ext = $mapa[$mime] ?? null;
    if (!$ext || !in_array($ext, $tiposAceitos, true)) {
        throw new RuntimeException('Formato não aceito. Envie: ' . strtoupper(implode(', ', $tiposAceitos)) . '.');
    }
    $dir = dirname(__DIR__) . '/' . $pasta;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nome = $prefixo . '_' . date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $nome)) {
        throw new RuntimeException('Não foi possível salvar o arquivo. Tente novamente.');
    }
    return $nome;
}

function apagar_arquivo(string $pasta, ?string $nome): void
{
    if ($nome) @unlink(dirname(__DIR__) . '/' . $pasta . '/' . basename($nome));
}

/* ================================================================
 * Carteira da gestão da corrida
 *   Entram na carteira os pagamentos recebidos pela plataforma (Efí ou
 *   Mercado Pago). Pix manual cai direto na chave da paróquia.
 * ================================================================ */
const METODOS_CARTEIRA = ['pix_efi', 'pix_mp'];

function taxa_inscricao(float $valor): float
{
    $pct = (float)str_replace(',', '.', setting('taxa_percentual', '0'));
    $fixa = (float)str_replace(',', '.', setting('taxa_fixa', '0'));
    if ($valor <= 0) return 0.0;
    return round(min($valor, $valor * $pct / 100 + $fixa), 2);
}

function carteira(): array
{
    $in = "'" . implode("','", METODOS_CARTEIRA) . "'";
    $online = q("SELECT valor_final FROM inscricoes WHERE status = 'confirmada' AND metodo_pagamento IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
    $bruto = 0.0; $taxas = 0.0;
    foreach ($online as $v) { $bruto += (float)$v; $taxas += taxa_inscricao((float)$v); }
    $manual = q("SELECT COUNT(*) AS n, COALESCE(SUM(valor_final), 0) AS v FROM inscricoes
                 WHERE status = 'confirmada' AND (metodo_pagamento IS NULL OR metodo_pagamento NOT IN ($in))")->fetch();
    $sacado = (float)q("SELECT COALESCE(SUM(valor), 0) FROM saques WHERE status = 'pago'")->fetchColumn();
    $processo = (float)q("SELECT COALESCE(SUM(valor), 0) FROM saques WHERE status = 'solicitado'")->fetchColumn();
    $liquido = round($bruto - $taxas, 2);
    return [
        'qtd_online' => count($online),
        'bruto'      => round($bruto, 2),
        'taxas'      => round($taxas, 2),
        'liquido'    => $liquido,
        'sacado'     => round($sacado, 2),
        'processo'   => round($processo, 2),
        'disponivel' => max(0, round($liquido - $sacado - $processo, 2)),
        'manual_qtd' => (int)$manual['n'],
        'manual_val' => round((float)$manual['v'], 2),
    ];
}

function saque_status(string $s): string
{
    $map = ['solicitado' => ['Aguardando Pix', 'warn'], 'pago' => ['Pago', 'ok'], 'recusado' => ['Recusado', 'danger']];
    [$t, $c] = $map[$s] ?? [$s, 'info'];
    return '<span class="badge badge-' . $c . '">' . e($t) . '</span>';
}

function chave_tipo_nome(string $t): string
{
    return ['cpf' => 'CPF', 'cnpj' => 'CNPJ', 'email' => 'E-mail', 'telefone' => 'Telefone', 'aleatoria' => 'Chave aleatória'][$t] ?? $t;
}

/** Aviso por e-mail (opcional). Configure o e-mail em Configurações. */
function notificar_admin(string $assunto, string $texto): void
{
    $para = setting('email_avisos');
    if ($para === '' || !function_exists('mail')) return;
    $host = parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost';
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: Plataforma da Corrida <nao-responda@" . $host . ">\r\n";
    @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $texto, $headers);
}

/* ================================================================
 * Carrinho de inscrições (guardado na sessão do participante)
 *   formato: [modalidade_id => quantidade]
 * ================================================================ */
const CARRINHO_MAX = 20;

function carrinho(): array
{
    $c = $_SESSION['carrinho'] ?? [];
    return is_array($c) ? $c : [];
}

function carrinho_set(int $modalidadeId, int $qtd): void
{
    $c = carrinho();
    if ($qtd <= 0) unset($c[$modalidadeId]);
    else $c[$modalidadeId] = min(CARRINHO_MAX, $qtd);
    $_SESSION['carrinho'] = $c;
}

function carrinho_limpar(): void
{
    unset($_SESSION['carrinho']);
}

function carrinho_qtd(): int
{
    return array_sum(carrinho());
}

/** A modalidade está com as inscrições encerradas (continua aparecendo no site). */
function modalidade_encerrada(array $m): bool
{
    return !empty($m['encerrada']);
}

/** Itens do carrinho com os dados da modalidade (remove modalidades inativas ou encerradas). */
function carrinho_itens(): array
{
    $itens = [];
    foreach (carrinho() as $mid => $qtd) {
        $m = q('SELECT * FROM modalidades WHERE id = ? AND ativo = 1', [(int)$mid])->fetch();
        if (!$m) { carrinho_set((int)$mid, 0); continue; }
        if (modalidade_encerrada($m)) {
            carrinho_set((int)$mid, 0);
            flash('erro', 'As inscrições de ' . $m['nome'] . ' foram encerradas e ela saiu do seu carrinho.');
            continue;
        }
        $itens[] = ['m' => $m, 'qtd' => (int)$qtd, 'subtotal' => round((float)$m['valor'] * (int)$qtd, 2)];
    }
    return $itens;
}

/* ================================================================
 * Pedidos (um pagamento e um comprovante para vários atletas)
 * ================================================================ */
function pedido_status_label(string $s): string
{
    $map = [
        'pendente'   => ['Aguardando pagamento', 'warn'],
        'em_analise' => ['Comprovante em análise', 'info'],
        'confirmado' => ['Confirmado', 'ok'],
        'cancelado'  => ['Cancelado', 'danger'],
    ];
    [$t, $c] = $map[$s] ?? [$s, 'info'];
    return '<span class="badge badge-' . $c . '">' . e($t) . '</span>';
}

function pedido_status_texto(string $s): string
{
    return ['pendente' => 'Aguardando pagamento', 'em_analise' => 'Em análise', 'confirmado' => 'Confirmado', 'cancelado' => 'Cancelado'][$s] ?? $s;
}

/** Pedido + lista de atletas. Com $participanteId, só devolve se for do participante. */
function pedido_carregar(int $id, ?int $participanteId = null): ?array
{
    $sql = 'SELECT p.*, c.nome AS conta_nome, c.email AS conta_email, c.telefone AS conta_tel
            FROM pedidos p JOIN participantes c ON c.id = p.participante_id WHERE p.id = ?';
    $par = [$id];
    if ($participanteId !== null) { $sql .= ' AND p.participante_id = ?'; $par[] = $participanteId; }
    $p = q($sql, $par)->fetch();
    if (!$p) return null;
    $p['atletas'] = q('SELECT i.*, m.nome AS modalidade, m.distancia FROM inscricoes i
                       JOIN modalidades m ON m.id = i.modalidade_id WHERE i.pedido_id = ? ORDER BY i.id', [$id])->fetchAll();
    return $p;
}

/** Valida um cupom para o pedido. O limite de usos conta atletas com desconto. */
function cupom_validar_pedido(string $codigo, array $pedido): array
{
    $codigo = strtoupper(trim($codigo));
    if ($codigo === '') return [null, 'Informe o código do cupom.'];
    $c = q('SELECT * FROM cupons WHERE codigo = ?', [$codigo])->fetch();
    if (!$c || !$c['ativo']) return [null, 'Cupom inválido ou inativo.'];
    if ($c['validade'] && date('Y-m-d') > $c['validade']) return [null, 'Este cupom expirou.'];
    $elegiveis = array_filter($pedido['atletas'], fn($a) => $a['status'] !== 'cancelada'
        && (!$c['modalidade_id'] || (int)$c['modalidade_id'] === (int)$a['modalidade_id']));
    if (!$elegiveis) return [null, 'Este cupom não vale para as modalidades deste pedido.'];
    if ($c['limite_usos'] !== null) {
        $usos = (int)q("SELECT COUNT(*) FROM inscricoes WHERE cupom_id = ? AND status <> 'cancelada' AND (pedido_id IS NULL OR pedido_id <> ?)",
                       [$c['id'], $pedido['id']])->fetchColumn();
        $resta = (int)$c['limite_usos'] - $usos;
        if ($resta <= 0) return [null, 'Este cupom atingiu o limite de usos.'];
        if (count($elegiveis) > $resta) return [null, 'Este cupom só tem ' . $resta . ' uso(s) disponível(is) — o pedido tem ' . count($elegiveis) . ' atleta(s) elegíveis.'];
    }
    return [$c, null];
}

/** Aplica (ou remove, com $cupom = null) o desconto em cada atleta e recalcula o total do pedido. */
function pedido_aplicar_cupom(array $pedido, ?array $cupom): void
{
    $tot = 0.0; $desc = 0.0;
    foreach ($pedido['atletas'] as $a) {
        if ($a['status'] === 'cancelada') continue;
        $orig = (float)$a['valor_original'];
        $d = 0.0;
        if ($cupom && (!$cupom['modalidade_id'] || (int)$cupom['modalidade_id'] === (int)$a['modalidade_id'])) {
            $d = round($orig * (float)$cupom['percentual'] / 100, 2);
        }
        $final = max(0, round($orig - $d, 2));
        q('UPDATE inscricoes SET cupom_id = ?, cupom_codigo = ?, desconto = ?, valor_final = ? WHERE id = ?',
          [$d > 0 ? $cupom['id'] : null, $d > 0 ? $cupom['codigo'] : null, $d, $final, $a['id']]);
        $tot += $orig; $desc += $d;
    }
    q('UPDATE pedidos SET valor_original = ?, desconto = ?, valor_final = ?, cupom_id = ?, cupom_codigo = ? WHERE id = ?',
      [round($tot, 2), round($desc, 2), max(0, round($tot - $desc, 2)), $cupom['id'] ?? null, $cupom['codigo'] ?? null, $pedido['id']]);
}

/** Muda a situação do pedido e acompanha nas inscrições (as canceladas individualmente ficam como estão). */
function pedido_status_set(int $id, string $status): void
{
    q('UPDATE pedidos SET status = ? WHERE id = ?', [$status, $id]);
    if ($status === 'cancelado') {
        q("UPDATE inscricoes SET status = 'cancelada' WHERE pedido_id = ?", [$id]);
    } elseif ($status === 'pendente' || $status === 'em_analise') {
        $st = $status === 'pendente' ? 'pendente' : 'em_analise';
        q("UPDATE inscricoes SET status = ?, numero = NULL, confirmado_em = NULL, confirmado_por = NULL WHERE pedido_id = ? AND status <> 'cancelada'", [$st, $id]);
        q('UPDATE pedidos SET confirmado_em = NULL, confirmado_por = NULL WHERE id = ?', [$id]);
    }
}

/** Confirma o pedido: cada atleta recebe seu número de inscrição. */
function confirmar_pedido(int $id, string $por, ?string $metodo = null, bool $enviarEmail = true): void
{
    $p = pedido_carregar($id);
    if (!$p || $p['status'] === 'confirmado') return;
    $metodo = $metodo ?: ((float)$p['valor_final'] > 0 ? 'pix_manual' : ($p['cupom_codigo'] ? 'cupom' : 'gratuita'));
    foreach ($p['atletas'] as $a) {
        if ($a['status'] === 'cancelada' || $a['status'] === 'confirmada') continue;
        confirmar_inscricao((int)$a['id'], $por, $metodo);
    }
    q("UPDATE pedidos SET status = 'confirmado', confirmado_em = ?, confirmado_por = ? WHERE id = ?", [agora(), $por, $id]);
    if ($enviarEmail && function_exists('email_confirmacao_pedido')) email_confirmacao_pedido($id);
}

/* Pedido pago com Pix e comprovante, ainda não conferido pela gestão (SQL, alias "p"). */
const SQL_A_CONFERIR = "p.status = 'confirmado' AND p.comprovante_arquivo IS NOT NULL AND p.conferencia IS NULL";

function conferencia_pendentes(): int
{
    return (int)q('SELECT COUNT(*) FROM pedidos p WHERE ' . SQL_A_CONFERIR)->fetchColumn();
}

/** Marca a conferência do pedido: 'ok', 'divergente' ou null (desmarcar). */
function conferencia_set(int $id, ?string $situacao, string $por, string $obs = ''): void
{
    if ($situacao === null) {
        q('UPDATE pedidos SET conferencia = NULL, conferido_em = NULL, conferido_por = NULL, conferencia_obs = NULL WHERE id = ?', [$id]);
        return;
    }
    q('UPDATE pedidos SET conferencia = ?, conferido_em = ?, conferido_por = ?, conferencia_obs = ? WHERE id = ?',
      [$situacao, agora(), $por, $obs !== '' ? mb_substr($obs, 0, 255) : null, $id]);
    if ($situacao === 'divergente') email_divergencia($id);
}

/** O atleta (ou a gestão) anexa o comprovante: o pedido é confirmado na hora e vai para a conferência. */
function pedido_receber_comprovante(array $pd, array $arquivo, string $por): void
{
    $id = (int)$pd['id'];
    $arq = upload_comprovante($arquivo, $id);
    if ($pd['comprovante_arquivo']) apagar_arquivo('uploads', $pd['comprovante_arquivo']);
    q('UPDATE pedidos SET comprovante_arquivo = ?, comprovante_enviado_em = ? WHERE id = ?', [$arq, agora(), $id]);
    q("UPDATE inscricoes SET comprovante_arquivo = ?, comprovante_enviado_em = ?, metodo_pagamento = 'pix_manual' WHERE pedido_id = ?", [$arq, agora(), $id]);
    conferencia_set($id, null, '');
    if ($pd['status'] !== 'confirmado') confirmar_pedido($id, $por);
}

function pedido_codigo(int $id): string
{
    return 'P' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}
