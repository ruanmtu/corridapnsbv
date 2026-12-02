<?php
declare(strict_types=1);

/**
 * Gerador de QR Code (modo byte, correção de erro nível M) em PHP puro.
 * Baseado no algoritmo de referência da especificação (ISO/IEC 18004).
 * Uso: echo qr_svg('texto'); — devolve um <svg> pronto para a página.
 */
final class QrCodeM
{
    private const ECC_POR_BLOCO = [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26];
    private const BLOCOS       = [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16];

    public int $versao;
    public int $tam;
    /** @var array<int, array<int, bool>> */
    public array $mod = [];
    private array $func = [];

    public function __construct(string $texto)
    {
        $bytes = array_values(unpack('C*', $texto) ?: []);
        $n = count($bytes);
        for ($v = 1; $v <= 20; $v++) {
            $cc = $v <= 9 ? 8 : 16;
            if (4 + $cc + 8 * $n <= self::dadosCodewords($v) * 8) break;
        }
        if ($v > 20) throw new RuntimeException('Texto grande demais para o QR Code.');
        $this->versao = $v;
        $this->tam = $v * 4 + 17;

        // ---- bits de dados
        $bits = [];
        $add = function (int $val, int $len) use (&$bits) { for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
        $add(4, 4);
        $add($n, $v <= 9 ? 8 : 16);
        foreach ($bytes as $b) $add($b, 8);
        $cap = self::dadosCodewords($v) * 8;
        $add(0, min(4, $cap - count($bits)));
        $add(0, (8 - count($bits) % 8) % 8);
        for ($p = 0xEC; count($bits) < $cap; $p ^= 0xEC ^ 0x11) $add($p, 8);
        $dados = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $x = 0;
            for ($j = 0; $j < 8; $j++) $x = ($x << 1) | $bits[$i + $j];
            $dados[] = $x;
        }

        // ---- matriz
        for ($y = 0; $y < $this->tam; $y++) {
            $this->mod[$y] = array_fill(0, $this->tam, false);
            $this->func[$y] = array_fill(0, $this->tam, false);
        }
        $this->padroes();
        $this->codewords($this->eccIntercalar($dados));

        $melhor = 0; $menor = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->mascara($m);
            $this->formato($m);
            $p = $this->penalidade();
            if ($p < $menor) { $menor = $p; $melhor = $m; }
            $this->mascara($m); // desfaz
        }
        $this->mascara($melhor);
        $this->formato($melhor);
    }

    private static function modulosDados(int $v): int
    {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $na = intdiv($v, 7) + 2;
            $r -= (25 * $na - 10) * $na - 55;
            if ($v >= 7) $r -= 36;
        }
        return $r;
    }

    private static function dadosCodewords(int $v): int
    {
        return intdiv(self::modulosDados($v), 8) - self::ECC_POR_BLOCO[$v] * self::BLOCOS[$v];
    }

    private function set(int $x, int $y, bool $escuro): void
    {
        $this->mod[$y][$x] = $escuro;
        $this->func[$y][$x] = true;
    }

    private function padroes(): void
    {
        $t = $this->tam;
        for ($i = 0; $i < $t; $i++) { $this->set(6, $i, $i % 2 === 0); $this->set($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$t - 4, 3], [3, $t - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy));
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x >= 0 && $x < $t && $y >= 0 && $y < $t) $this->set($x, $y, $d !== 2 && $d !== 4);
            }
        }
        $pos = $this->posAlinhamento();
        $np = count($pos);
        for ($i = 0; $i < $np; $i++) for ($j = 0; $j < $np; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $np - 1) || ($i === $np - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) {
                $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
        $this->formato(0);
        if ($this->versao >= 7) {
            $rem = $this->versao;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $b = ($this->versao << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($b >> $i) & 1) === 1;
                $a = $t - 11 + $i % 3; $c = intdiv($i, 3);
                $this->set($a, $c, $bit);
                $this->set($c, $a, $bit);
            }
        }
    }

    private function posAlinhamento(): array
    {
        $v = $this->versao;
        if ($v === 1) return [];
        $na = intdiv($v, 7) + 2;
        $passo = (int)(ceil(($v * 4 + 4) / ($na * 2 - 2)) * 2);
        $r = [6];
        for ($p = $this->tam - 7; count($r) < $na; $p -= $passo) array_splice($r, 1, 0, [$p]);
        return $r;
    }

    private function formato(int $mascara): void
    {
        $dado = (0 << 3) | $mascara; // nível M = 00
        $rem = $dado;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $b = (($dado << 10) | $rem) ^ 0x5412;
        $bit = fn(int $i) => (($b >> $i) & 1) === 1;
        $t = $this->tam;
        for ($i = 0; $i <= 5; $i++) $this->set(8, $i, $bit($i));
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $this->set(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $this->set($t - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $this->set(8, $t - 15 + $i, $bit($i));
        $this->set(8, $t - 8, true);
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsDivisor(int $grau): array
    {
        $r = array_fill(0, $grau - 1, 0);
        $r[] = 1;
        $raiz = 1;
        for ($i = 0; $i < $grau; $i++) {
            for ($j = 0; $j < $grau; $j++) {
                $r[$j] = self::gfMul($r[$j], $raiz);
                if ($j + 1 < $grau) $r[$j] ^= $r[$j + 1];
            }
            $raiz = self::gfMul($raiz, 0x02);
        }
        return $r;
    }

    private static function rsResto(array $dados, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($dados as $b) {
            $f = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $c) $r[$i] ^= self::gfMul($c, $f);
        }
        return $r;
    }

    private function eccIntercalar(array $dados): array
    {
        $v = $this->versao;
        $nb = self::BLOCOS[$v];
        $ecc = self::ECC_POR_BLOCO[$v];
        $raw = intdiv(self::modulosDados($v), 8);
        $curtos = $nb - $raw % $nb;
        $lenCurto = intdiv($raw, $nb);
        $div = self::rsDivisor($ecc);
        $blocos = [];
        $k = 0;
        for ($i = 0; $i < $nb; $i++) {
            $len = $lenCurto - $ecc + ($i < $curtos ? 0 : 1);
            $d = array_slice($dados, $k, $len);
            $k += $len;
            $e = self::rsResto($d, $div);
            if ($i < $curtos) $d[] = 0;
            $blocos[] = array_merge($d, $e);
        }
        $res = [];
        $lb = count($blocos[0]);
        for ($i = 0; $i < $lb; $i++) {
            foreach ($blocos as $j => $bl) {
                if ($i !== $lenCurto - $ecc || $j >= $curtos) $res[] = $bl[$i];
            }
        }
        return $res;
    }

    private function codewords(array $dados): void
    {
        $t = $this->tam;
        $i = 0;
        $total = count($dados) * 8;
        for ($dir = $t - 1; $dir >= 1; $dir -= 2) {
            if ($dir === 6) $dir = 5;
            for ($vert = 0; $vert < $t; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $dir - $j;
                    $sobe = (($dir + 1) & 2) === 0;
                    $y = $sobe ? $t - 1 - $vert : $vert;
                    if (!$this->func[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($dados[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function mascara(int $m): void
    {
        for ($y = 0; $y < $this->tam; $y++) for ($x = 0; $x < $this->tam; $x++) {
            if ($this->func[$y][$x]) continue;
            $inv = match ($m) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
            };
            if ($inv) $this->mod[$y][$x] = !$this->mod[$y][$x];
        }
    }

    /** Penalidade simplificada (sequências, blocos 2x2 e equilíbrio claro/escuro). */
    private function penalidade(): int
    {
        $t = $this->tam; $p = 0; $escuros = 0;
        for ($y = 0; $y < $t; $y++) {
            $runX = 1; $runY = 1;
            for ($x = 0; $x < $t; $x++) {
                if ($this->mod[$y][$x]) $escuros++;
                if ($x > 0) {
                    if ($this->mod[$y][$x] === $this->mod[$y][$x - 1]) { $runX++; if ($runX === 5) $p += 3; elseif ($runX > 5) $p++; } else $runX = 1;
                    if ($this->mod[$x][$y] === $this->mod[$x - 1][$y]) { $runY++; if ($runY === 5) $p += 3; elseif ($runY > 5) $p++; } else $runY = 1;
                }
                if ($x > 0 && $y > 0) {
                    $c = $this->mod[$y][$x];
                    if ($c === $this->mod[$y][$x - 1] && $c === $this->mod[$y - 1][$x] && $c === $this->mod[$y - 1][$x - 1]) $p += 3;
                }
            }
        }
        $total = $t * $t;
        $p += intdiv(abs($escuros * 20 - $total * 10) + $total - 1, $total) * 10;
        return $p;
    }
}

/** QR Code em SVG (com margem de 4 módulos). */
function qr_svg(string $texto, string $cor = '#0a2a52'): string
{
    $q = new QrCodeM($texto);
    $b = 4;
    $n = $q->tam + 2 * $b;
    $d = '';
    for ($y = 0; $y < $q->tam; $y++) {
        $x = 0;
        while ($x < $q->tam) {
            if (!$q->mod[$y][$x]) { $x++; continue; }
            $ini = $x;
            while ($x < $q->tam && $q->mod[$y][$x]) $x++;
            $d .= 'M' . ($ini + $b) . ' ' . ($y + $b) . 'h' . ($x - $ini) . 'v1h-' . ($x - $ini) . 'z';
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" width="220" height="220" shape-rendering="crispEdges" role="img" aria-label="QR Code Pix">'
         . '<rect width="' . $n . '" height="' . $n . '" fill="#fff"/><path fill="' . $cor . '" d="' . $d . '"/></svg>';
}
