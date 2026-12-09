<?php

require_once __DIR__ . '/report-libraries/pdf/font/unifont/ttfonts.php';
require_once __DIR__ . '/report-libraries/pdf/tfpdf.php';

final class MyParkReceiptPdf extends tFPDF {
    private bool $asianFont = false;
    private string $title;

    public function __construct(string $title) {
        parent::__construct('P', 'mm', 'A4');
        $this->title = $title;
        $this->SetMargins(16, 16, 16);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        if (!defined('_SYSTEM_TTFONTS')) define('_SYSTEM_TTFONTS', __DIR__ . '/report-libraries/pdf/font/unifont/');
        $this->fontpath = __DIR__ . '/report-libraries/pdf/';
        $this->AddFont('Receipt', '', 'DejaVuSansCondensed.ttf', true);
        $this->AddFont('Receipt', 'B', 'DejaVuSansCondensed-Bold.ttf', true);
        $this->SetTitle($title, true);
        $this->SetAuthor('MyPark');
    }

    private function textFont(string $text, bool $bold, float $size): void {
        if (preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text)) {
            if (!$this->asianFont) {
                $this->AddFont('Receipt Asian', '', 'NotoSansSC-VF.ttf', true);
                $this->asianFont = true;
            }
            $this->SetFont('Receipt Asian', '', $size);
            // The bundled variable CJK face is thin; strengthen its printed strokes.
            $this->SetDrawColor(17, 17, 17);
            $this->SetLineWidth($bold ? 0.21 : 0.12);
            $this->_out('BT 2 Tr ET');
        } else {
            $this->SetFont('Receipt', $bold ? 'B' : '', $size);
            $this->_out('BT 0 Tr ET');
        }
    }

    public function Header() {
        $this->SetTextColor(17, 17, 17);
        $this->textFont('MyPark', true, 14);
        $this->Cell(0, 8, 'MyPark', 0, 1);
        $this->Ln(2);
        $this->textFont($this->title, true, 26);
        $this->MultiCell(0, 12, $this->title);
        $this->Ln(7);
    }

    public function Footer() {
        $this->SetY(-12);
        $this->textFont('1 / 1', false, 9);
        $this->SetTextColor(80, 80, 80);
        $this->Cell(0, 5, $this->PageNo() . ' / {nb}', 0, 0, 'R');
    }

    private function lines(string $text, float $width): array {
        $result = [];
        foreach (preg_split('/\r\n|\r|\n/u', $text) as $paragraph) {
            $line = '';
            foreach (preg_split('//u', $paragraph, -1, PREG_SPLIT_NO_EMPTY) as $character) {
                if ($line !== '' && $this->GetStringWidth($line . $character) > $width - 2) {
                    $space = mb_strrpos($line, ' ');
                    if ($space !== false && $space > 0) {
                        $result[] = mb_substr($line, 0, $space);
                        $line = mb_substr($line, $space + 1);
                    } else {
                        $result[] = $line;
                        $line = '';
                    }
                }
                $line .= $character;
            }
            $result[] = $line;
        }
        return $result ?: [''];
    }

    public function detail(string $label, string $value, bool $total = false): void {
        $size = $total ? 17 : 14;
        $lineHeight = $total ? 8.5 : 7.4;
        $this->textFont($label, true, $size);
        $labels = $this->lines($label, 58);
        $this->textFont($value, $total, $size);
        $values = $this->lines($value, 116);
        $count = max(count($labels), count($values));
        $offset = 0;
        if ($this->GetY() + $count * $lineHeight + 6 > 281 && $count * $lineHeight + 6 < 220) $this->AddPage();
        while ($offset < $count) {
            $available = (int)floor((281 - $this->GetY() - 6) / $lineHeight);
            if ($available < 1) { $this->AddPage(); continue; }
            $chunk = min($available, $count - $offset);
            $top = $this->GetY() + 3;
            $this->textFont($label, true, $size);
            $this->SetXY(16, $top);
            $this->MultiCell(58, $lineHeight, implode("\n", array_slice($labels, $offset, $chunk)));
            $this->textFont($value, $total, $size);
            $this->SetXY(78, $top);
            $this->MultiCell(116, $lineHeight, implode("\n", array_slice($values, $offset, $chunk)));
            $bottom = $top + $chunk * $lineHeight + 3;
            $this->SetDrawColor(208, 214, 221);
            $this->SetLineWidth(0.2);
            $this->Line(16, $bottom, 194, $bottom);
            $this->SetXY(16, $bottom);
            $offset += $chunk;
            if ($offset < $count) $this->AddPage();
        }
    }

    public function note(string $text): void {
        $this->textFont($text, false, 14);
        foreach ($this->lines($text, 178) as $index => $line) {
            if ($this->GetY() + ($index === 0 ? 13 : 7.4) > 281) $this->AddPage();
            if ($index === 0) $this->Ln(5);
            $this->textFont($text, false, 14);
            $this->Cell(0, 7.4, $line, 0, 1);
        }
    }
}

function receipt_pdf_bytes(array $receipt, ?string $driver = null): string {
    $pdf = new MyParkReceiptPdf(t(receipt_title($receipt)));
    $pdf->AddPage();
    if ($driver !== null) $pdf->detail(t('Driver'), $driver);
    $pdf->detail(t('Receipt number'), $receipt['number']);
    $pdf->detail(t('Date (Malaysia time)'), receipt_time($receipt['at']));
    foreach ($receipt['details'] as $label => $value) {
        $pdf->detail(t($label), receipt_detail_value($label, $value));
    }
    $pdf->detail(t(receipt_amount_label($receipt)), receipt_money($receipt['amount_cents']), true);
    $pdf->note(t(receipt_payment_note($receipt)));
    return $pdf->Output('S');
}
