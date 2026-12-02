<?php
declare(strict_types=1);

/**
 * Gerador de PDF minimalista (sem bibliotecas externas).
 * Usa as fontes padrão Helvetica / Helvetica-Bold com codificação
 * WinAnsi, suficiente para português (acentos e ç).
 * Coordenadas em pontos, origem no canto SUPERIOR esquerdo.
 */
class SimplePDF
{
    private array $pages = [];
    private int $cur = -1;
    private float $w;
    private float $h;
    private bool $bold = false;
    private float $size = 10;
    private array $textColor = [0, 0, 0];
    private array $images = [];

    private const CW = [
        ' '=>278,'!'=>278,'"'=>355,'#'=>556,'$'=>556,'%'=>889,'&'=>667,"'"=>191,'('=>333,')'=>333,'*'=>389,'+'=>584,
        ','=>278,'-'=>333,'.'=>278,'/'=>278,'0'=>556,'1'=>556,'2'=>556,'3'=>556,'4'=>556,'5'=>556,'6'=>556,'7'=>556,
        '8'=>556,'9'=>556,':'=>278,';'=>278,'<'=>584,'='=>584,'>'=>584,'?'=>556,'@'=>1015,'A'=>667,'B'=>667,'C'=>722,
        'D'=>722,'E'=>667,'F'=>611,'G'=>778,'H'=>722,'I'=>278,'J'=>500,'K'=>667,'L'=>556,'M'=>833,'N'=>722,'O'=>778,
        'P'=>667,'Q'=>778,'R'=>722,'S'=>667,'T'=>611,'U'=>722,'V'=>667,'W'=>944,'X'=>667,'Y'=>667,'Z'=>611,'['=>278,
        '\\'=>278,']'=>278,'^'=>469,'_'=>556,'`'=>333,'a'=>556,'b'=>556,'c'=>500,'d'=>556,'e'=>556,'f'=>278,'g'=>556,
        'h'=>556,'i'=>222,'j'=>222,'k'=>500,'l'=>222,'m'=>833,'n'=>556,'o'=>556,'p'=>556,'q'=>556,'r'=>333,'s'=>500,
        't'=>278,'u'=>556,'v'=>500,'w'=>722,'x'=>500,'y'=>500,'z'=>500,'{'=>334,'|'=>260,'}'=>334,'~'=>584,
    ];

    public function __construct(string $orientacao = 'L')
    {
        [$this->w, $this->h] = $orientacao === 'L' ? [841.89, 595.28] : [595.28, 841.89];
    }

    public function width(): float { return $this->w; }
    public function height(): float { return $this->h; }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->cur = count($this->pages) - 1;
    }

    private function out(string $s): void
    {
        $this->pages[$this->cur] .= $s . "\n";
    }

    public function setFont(bool $bold, float $size): void
    {
        $this->bold = $bold;
        $this->size = $size;
    }

    public function setTextColor(int $r, int $g, int $b): void
    {
        $this->textColor = [$r, $g, $b];
    }

    public function setFillColor(int $r, int $g, int $b): void
    {
        $this->out(sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255));
    }

    public function setDrawColor(int $r, int $g, int $b): void
    {
        $this->out(sprintf('%.3F %.3F %.3F RG', $r / 255, $g / 255, $b / 255));
    }

    public function setLineWidth(float $lw): void
    {
        $this->out(sprintf('%.2F w', $lw));
    }

    /** style: F = preenchido, S = contorno, B = ambos */
    public function rect(float $x, float $y, float $w, float $h, string $style = 'S'): void
    {
        $op = ['F' => 'f', 'S' => 'S', 'B' => 'B'][$style] ?? 'S';
        $this->out(sprintf('%.2F %.2F %.2F %.2F re %s', $x, $this->h - $y - $h, $w, $h, $op));
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->out(sprintf('%.2F %.2F m %.2F %.2F l S', $x1, $this->h - $y1, $x2, $this->h - $y2));
    }

    /** Desenha uma imagem JPEG (RGB). */
    public function image(string $arquivo, float $x, float $y, float $w, float $h): void
    {
        if (!isset($this->images[$arquivo])) {
            $info = @getimagesize($arquivo);
            if (!$info || $info[2] !== IMAGETYPE_JPEG) return;
            $this->images[$arquivo] = [
                'nome' => 'I' . (count($this->images) + 1),
                'w' => $info[0], 'h' => $info[1],
                'cs' => ($info['channels'] ?? 3) === 1 ? '/DeviceGray' : '/DeviceRGB',
                'data' => file_get_contents($arquivo),
            ];
        }
        $img = $this->images[$arquivo];
        $this->out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q', $w, $h, $x, $this->h - $y - $h, $img['nome']));
    }

    private function enc(string $s): string
    {
        $c = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        if ($c === false) $c = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return $c;
    }

    /** Largura do texto (UTF-8) na fonte atual, em pontos. */
    public function textWidth(string $s): float
    {
        $s = $this->enc($s);
        $t = 0;
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $ch = $s[$i];
            $t += self::CW[$ch] ?? (ord($ch) > 127 ? 556 : 500);
        }
        return $t * $this->size / 1000 * ($this->bold ? 1.07 : 1.0);
    }

    /** Escreve texto; $y é a linha de base medida a partir do topo. */
    public function text(float $x, float $y, string $s): void
    {
        $raw = $this->enc($s);
        $raw = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $raw);
        [$r, $g, $b] = $this->textColor;
        $this->out(sprintf(
            'BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET',
            $this->bold ? 'F2' : 'F1', $this->size, $r / 255, $g / 255, $b / 255,
            $x, $this->h - $y, $raw
        ));
    }

    /** Corta o texto com "..." para caber na largura. */
    public function fit(string $s, float $w): string
    {
        if ($this->textWidth($s) <= $w) return $s;
        while ($s !== '' && $this->textWidth($s . '...') > $w) {
            $s = mb_substr($s, 0, -1);
        }
        return $s . '...';
    }

    /** Quebra o texto em até $max linhas que caibam na largura. */
    public function lines(string $s, float $w, int $max = 2): array
    {
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
        if ($s === '' || $this->textWidth($s) <= $w) return [$s];
        $out = [];
        $words = explode(' ', $s);
        $cur = '';
        while ($words) {
            $wd = array_shift($words);
            $try = $cur === '' ? $wd : $cur . ' ' . $wd;
            if ($this->textWidth($try) <= $w) { $cur = $try; continue; }
            if ($cur === '') { // palavra maior que a coluna: corta
                $out[] = $this->fit($wd, $w);
                if (!$words) break;
            } else {
                $out[] = $cur; $cur = $wd;
            }
            if (count($out) === $max - 1) {
                $resto = trim($cur . ' ' . implode(' ', $words));
                if ($resto !== '') $out[] = $this->fit($resto, $w);
                return $out;
            }
        }
        if ($cur !== '') $out[] = $cur;
        return array_slice($out, 0, $max);
    }

    /** Célula de várias linhas (texto já quebrado), centralizada na vertical. */
    public function multiCell(float $x, float $y, float $w, float $h, array $linhas, string $align = 'L', float $pad = 2.5, float $lh = 8.5): void
    {
        $n = count($linhas);
        $topo = $y + ($h - $n * $lh) / 2;
        foreach ($linhas as $k => $l) {
            $this->cell($x, $topo + $k * $lh, $w, $lh, $l, $align, $pad);
        }
    }

    /** Célula com texto alinhado (L, C, R), cortado para caber. */
    public function cell(float $x, float $y, float $w, float $h, string $s, string $align = 'L', float $pad = 2.5): void
    {
        $s = $this->fit($s, $w - 2 * $pad);
        $tw = $this->textWidth($s);
        $tx = match ($align) {
            'R' => $x + $w - $pad - $tw,
            'C' => $x + ($w - $tw) / 2,
            default => $x + $pad,
        };
        $ty = $y + $h / 2 + $this->size * 0.35;
        $this->text($tx, $ty, $s);
    }

    public function output(): string
    {
        $objs = [];
        $n = count($this->pages);
        $ni = count($this->images);
        // 1 catálogo, 2 páginas, 3 fonte normal, 4 fonte negrito, imagens, depois páginas
        $primeiraPagina = 5 + $ni;
        $kids = [];
        for ($i = 0; $i < $n; $i++) $kids[] = ($primeiraPagina + $i * 2) . ' 0 R';
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d /MediaBox [0 0 %.2F %.2F] >>', implode(' ', $kids), $n, $this->w, $this->h);
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $xobj = '';
        $k = 5;
        foreach ($this->images as $img) {
            $objs[$k] = sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace %s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n",
                    $img['w'], $img['h'], $img['cs'], strlen($img['data'])) . $img['data'] . "\nendstream";
            $xobj .= '/' . $img['nome'] . ' ' . $k . ' 0 R ';
            $k++;
        }
        $res = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ($xobj ? ' /XObject << ' . $xobj . '>>' : '') . ' >>';
        $zip = function_exists('gzcompress');
        for ($i = 0; $i < $n; $i++) {
            $pid = $primeiraPagina + $i * 2;
            $cid = $pid + 1;
            $objs[$pid] = sprintf('<< /Type /Page /Parent 2 0 R /Resources %s /Contents %d 0 R >>', $res, $cid);
            $stream = $zip ? gzcompress($this->pages[$i]) : $this->pages[$i];
            $objs[$cid] = '<< /Length ' . strlen($stream) . ($zip ? ' /Filter /FlateDecode' : '') . " >>\nstream\n" . $stream . "\nendstream";
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $total = count($objs) + 1;
        $pdf .= "xref\n0 " . $total . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . $total . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }
}
