<?php
declare(strict_types=1);

/* ================================================================
 * Participantes (contas do site público)
 * ================================================================ */
function participante(): ?array
{
    static $p = false;
    if ($p === false) {
        $p = null;
        if (!empty($_SESSION['participante_id'])) {
            $p = q('SELECT * FROM participantes WHERE id = ?', [$_SESSION['participante_id']])->fetch() ?: null;
        }
    }
    return $p;
}

function require_participante(): array
{
    $p = participante();
    if (!$p) {
        $next = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php?next=' . urlencode($next));
    }
    return $p;
}

function login_participante(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['participante_id'] = $id;
}

/* ================================================================
 * Equipe (painel administrativo)
 * ================================================================ */
function staff(): ?array
{
    static $s = false;
    if ($s === false) {
        $s = null;
        if (!empty($_SESSION['staff_id'])) {
            $s = q('SELECT * FROM staff WHERE id = ? AND ativo = 1', [$_SESSION['staff_id']])->fetch() ?: null;
            if (!$s) unset($_SESSION['staff_id']);
        }
    }
    return $s;
}

function is_admin(): bool
{
    $s = staff();
    return $s && $s['papel'] === 'admin';
}

/** Exige login da equipe. Com $soAdmin = true, exige papel de administrador. */
function require_staff(bool $soAdmin = false): array
{
    $s = staff();
    if (!$s) redirect('admin/login.php');
    if ($soAdmin && $s['papel'] !== 'admin') {
        http_response_code(403);
        admin_header('Acesso negado');
        echo '<div class="card"><h2>Acesso restrito</h2><p>Esta área é exclusiva do administrador.</p></div>';
        admin_footer();
        exit;
    }
    return $s;
}

/* ================================================================
 * Limite simples de tentativas de login (por sessão)
 * ================================================================ */
function login_bloqueado(string $tipo): bool
{
    $t = $_SESSION['tent_' . $tipo] ?? ['n' => 0, 'ate' => 0];
    return $t['ate'] > time();
}

function login_falhou(string $tipo): void
{
    $t = $_SESSION['tent_' . $tipo] ?? ['n' => 0, 'ate' => 0];
    $t['n']++;
    if ($t['n'] >= 5) {
        $t = ['n' => 0, 'ate' => time() + 300];
    }
    $_SESSION['tent_' . $tipo] = $t;
}

function login_ok(string $tipo): void
{
    unset($_SESSION['tent_' . $tipo]);
}

function papel_nome(string $papel): string
{
    return $papel === 'admin' ? 'Administrador da plataforma' : 'Gestão da corrida';
}
