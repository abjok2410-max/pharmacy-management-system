<?php
// Minimal PDF writer (no libraries needed): A4 pages, Helvetica / Helvetica-Bold, text, lines, filled rectangles.
class SimplePdf {
    public float $w = 595.28; public float $h = 841.89;
    private array $pages = []; private string $cur = '';
    private const CW = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,
        667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,
        278,278,278,469,556,333,
        556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,
        334,260,334,584];

    private function enc(string $s): string {
        $r = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
        return $r === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $r;
    }
    private function esc(string $s): string { return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s); }

    public function width(string $s, float $size, bool $bold = false): float {
        $s = $this->enc($s); $w = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) { $c = ord($s[$i]); $w += ($c >= 32 && $c <= 126) ? self::CW[$c - 32] : 556; }
        return $w * $size / 1000 * ($bold ? 1.06 : 1);
    }
    public function fit(string $s, float $maxW, float $size, bool $bold = false): string {
        if ($this->width($s, $size, $bold) <= $maxW) return $s;
        while ($s !== '' && $this->width($s . '...', $size, $bold) > $maxW) $s = mb_substr($s, 0, -1);
        return $s . '...';
    }
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $align = 'L', array $rgb = [0, 0, 0]): void {
        $wd = $this->width($s, $size, $bold);
        if ($align === 'R') $x -= $wd; elseif ($align === 'C') $x -= $wd / 2;
        $this->cur .= sprintf("%.3F %.3F %.3F rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $rgb[0], $rgb[1], $rgb[2], $bold ? 'F2' : 'F1', $size, $x, $this->h - $y, $this->esc($this->enc($s)));
    }
    public function line(float $x1, float $y1, float $x2, float $y2, float $lw = 0.5, array $rgb = [0.8, 0.8, 0.8]): void {
        $this->cur .= sprintf("%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $rgb[0], $rgb[1], $rgb[2], $lw, $x1, $this->h - $y1, $x2, $this->h - $y2);
    }
    public function rect(float $x, float $y, float $w, float $h, array $rgb): void {
        $this->cur .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0], $rgb[1], $rgb[2], $x, $this->h - $y - $h, $w, $h);
    }
    public function newPage(): void { $this->pages[] = $this->cur; $this->cur = ''; }

    public function output(string $filename): never {
        $this->pages[] = $this->cur; $this->cur = '';
        $objs = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
                 4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $kids = []; $id = 5;
        foreach ($this->pages as $content) {
            $objs[$id] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
            $objs[$id + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->w, $this->h, $id);
            $kids[] = ($id + 1) . ' 0 R'; $id += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n"; $off = [];
        foreach ($objs as $i => $body) { $off[$i] = strlen($out); $out .= $i . " 0 obj\n" . $body . "\nendobj\n"; }
        $x = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($objs as $i => $_) $out .= sprintf("%010d 00000 n \n", $off[$i]);
        $out .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($out));
        echo $out; exit;
    }
}
