<?php
/**
 * XlsxHelper — No-dependency Excel helper.
 *
 * DOWNLOAD: SpreadsheetML format (.xls XML) — Excel, LibreOffice, Google Sheets açar.
 * UPLOAD:   CSV veya SpreadsheetML (.xls XML) okunur.
 *           Gerçek .xlsx yüklemek için ZipArchive gerekir; mevcut değilse CSV önerilir.
 */
class XlsxHelper
{
    // ----------------------------------------------------------------
    // WRITER — SpreadsheetML (Excel 2003 XML, ZIP gerektirmez)
    // ----------------------------------------------------------------

    /**
     * $rows[0] = başlık satırı, $rows[1..n] = veri satırları
     * Ham XML string döndürür.
     */
    public static function write(array $rows): string
    {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $xml .= '  xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $xml .= '  xmlns:x="urn:schemas-microsoft-com:office:excel">' . "\n";

        // Styles: bold header
        $xml .= '<Styles>';
        $xml .= '<Style ss:ID="H"><Font ss:Bold="1"/></Style>';
        $xml .= '</Styles>';

        $xml .= '<Worksheet ss:Name="Öğrenciler"><Table>' . "\n";

        foreach ($rows as $ri => $row) {
            $xml .= '<Row>';
            foreach ($row as $cell) {
                $val  = htmlspecialchars((string)($cell ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $attr = ($ri === 0) ? ' ss:StyleID="H"' : '';
                $xml .= '<Cell' . $attr . '><Data ss:Type="String">' . $val . '</Data></Cell>';
            }
            $xml .= '</Row>' . "\n";
        }

        $xml .= '</Table></Worksheet></Workbook>';
        return $xml;
    }

    /**
     * SpreadsheetML dosyasını tarayıcıya indirt.
     * Excel bunu .xls olarak açar (gerçekte XML).
     */
    public static function download(array $rows, string $filename = 'export.xls'): void
    {
        // Uzantıyı .xls yap
        $filename = preg_replace('/\.xlsx?$/i', '', $filename) . '.xls';
        $data = self::write($rows);
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: no-cache, no-store');
        echo $data;
        exit;
    }

    // ----------------------------------------------------------------
    // READER — CSV veya SpreadsheetML XML (.xls)
    // ----------------------------------------------------------------

    /**
     * Yüklenen dosyayı oku.
     * Desteklenen: .csv, .xls (SpreadsheetML XML)
     * Gerçek .xlsx için ZipArchive gerekir (desteklenir varsa, yoksa hata verir).
     * $maxRows = 0 → limit yok
     */
    public static function read(string $filePath, int $maxRows = 5000): array
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException('Dosya bulunamadı.');
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        // Yüklenen dosyanın geçici adının uzantısı yoktur (/tmp/phpXXXX): içerikten anla (v67).
        // Önceden uzantısız yol hep SpreadsheetML'e düşüyor, gerçek .xlsx / .csv «desteklenmeyen» deniyordu.
        $head = (string) file_get_contents($filePath, false, null, 0, 512);
        if ($ext === '' || $ext === 'tmp') {
            if (str_starts_with($head, "PK\x03\x04")) {
                $ext = 'xlsx';
            } elseif (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
                throw new \RuntimeException(
                    'Bu dosya eski Excel 97-2003 (.xls) biçiminde. Excel\'de «Farklı Kaydet» ile ' .
                    '«Excel Çalışma Kitabı (.xlsx)» seçip yeniden yükleyin.'
                );
            } elseif (!str_contains($head, 'Workbook') && !str_contains($head, '<?xml')) {
                $ext = 'csv';
            }
        }

        if ($ext === 'csv') {
            return self::readCsv($filePath, $maxRows);
        }

        if ($ext === 'xlsx') {
            if (!class_exists('ZipArchive')) {
                throw new \RuntimeException(
                    '.xlsx yüklemek için PHP ZipArchive eklentisi gereklidir. ' .
                    'Lütfen dosyayı CSV olarak kaydedin veya .xls formatında yükleyin.'
                );
            }
            return self::readXlsx($filePath, $maxRows);
        }

        // .xls — SpreadsheetML XML mi yoksa gerçek binary xls mi?
        if (str_contains($head, 'Workbook') || str_contains($head, '<?xml')) {
            return self::readSpreadsheetML($filePath, $maxRows);
        }

        throw new \RuntimeException(
            'Desteklenmeyen dosya formatı. Lütfen .xlsx, .csv veya .xls (örnek şablon) kullanın.'
        );
    }

    // ----------------------------------------------------------------
    // CSV okuyucu
    // ----------------------------------------------------------------
    private static function readCsv(string $path, int $maxRows): array
    {
        $rows = [];
        $fh   = fopen($path, 'r');
        if (!$fh) throw new \RuntimeException('CSV dosyası açılamadı.');

        $count = 0;
        while (($line = fgetcsv($fh, 4096, ';')) !== false) {
            if ($maxRows > 0 && $count >= $maxRows) break;
            // Virgül ile de dene (auto-detect)
            if (count($line) === 1) {
                $line = str_getcsv($line[0], ',');
            }
            $rows[] = array_map('trim', $line);
            $count++;
        }
        fclose($fh);
        return $rows;
    }

    // ----------------------------------------------------------------
    // SpreadsheetML XML okuyucu (.xls XML formatı)
    // ----------------------------------------------------------------
    private static function readSpreadsheetML(string $path, int $maxRows): array
    {
        $content = file_get_contents($path);
        if ($content === false) throw new \RuntimeException('Dosya okunamadı.');

        // BOM temizle
        $content = ltrim($content, "\xEF\xBB\xBF");

        libxml_use_internal_errors(true);
        // XXE koruması: harici entity yüklemeyi engelle
        $prevEntityLoader = libxml_disable_entity_loader(true);
        $xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
        if (!$xml) {
            throw new \RuntimeException('XML ayrıştırılamadı: geçersiz SpreadsheetML formatı.');
        }

        $ns      = 'urn:schemas-microsoft-com:office:spreadsheet';
        $rows    = [];
        $count   = 0;

        // İlk Worksheet'i bul
        $worksheets = $xml->children($ns)->Worksheet;
        if (!$worksheets) return [];

        $table = $worksheets[0]->children($ns)->Table;
        if (!$table) return [];

        // Excel bu biçimde kaydederken BOŞ hücreleri yazmaz, sonraki hücreye ss:Index (1'den başlar) koyar;
        // birleşik hücre ss:MergeAcross kadar sütun kaplar. Önceden bunlar yok sayıldığı için boş bir
        // hücreden sonraki tüm değerler sola kayıyor, alanlar yanlış sütundan okunuyordu (v67).
        foreach ($table->children($ns)->Row as $rowEl) {
            if ($maxRows > 0 && $count >= $maxRows) break;
            $rowAttr = $rowEl->attributes($ns);
            if (isset($rowAttr['Index'])) {
                $target = (int) $rowAttr['Index'] - 1;
                while (count($rows) < $target && ($maxRows <= 0 || $count < $maxRows)) {
                    $rows[] = [];
                    $count++;
                }
            }
            $cells = [];
            $pos   = 0;
            foreach ($rowEl->children($ns)->Cell as $cell) {
                $attr = $cell->attributes($ns);
                if (isset($attr['Index']) && (int) $attr['Index'] > 0) {
                    $pos = (int) $attr['Index'] - 1;
                }
                while (count($cells) < $pos) $cells[] = '';
                $data = $cell->children($ns)->Data;
                $text = '';
                if ($data !== null && $data->count() > 0) {
                    $node = dom_import_simplexml($data[0]);
                    $text = $node ? $node->textContent : (string) $data;
                }
                $cells[$pos] = trim($text);
                $pos += 1 + max(0, (int) ($attr['MergeAcross'] ?? 0));
            }
            ksort($cells);
            $rows[] = array_values($cells);
            $count++;
        }

        return $rows;
    }

    // ----------------------------------------------------------------
    // XLSX okuyucu (ZipArchive gerektirir)
    // ----------------------------------------------------------------
    private static function readXlsx(string $filePath, int $maxRows): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Geçersiz .xlsx dosyası.');
        }

        $strings = [];
        $ssData  = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssData !== false) {
            $ssXml = @simplexml_load_string($ssData, 'SimpleXMLElement', LIBXML_NONET);
            if ($ssXml) {
                foreach ($ssXml->si as $si) {
                    $text = '';
                    // Varsayılan ad alanı yüzünden './/t' hiç eşleşmiyordu; zengin metin (<r><t>) dahil (v67)
                    foreach ($si->xpath('.//*[local-name()="t"]') as $t) $text .= (string)$t;
                    $strings[] = $text;
                }
            }
        }

        $sheetData = $zip->getFromName(self::firstSheetPath($zip));
        $zip->close();

        if ($sheetData === false) throw new \RuntimeException('sheet1.xml bulunamadı.');

        $sheetXml = @simplexml_load_string($sheetData, 'SimpleXMLElement', LIBXML_NONET);
        if (!$sheetXml) throw new \RuntimeException('Sayfa XML ayrıştırılamadı.');

        $rows = [];
        $rowCount = 0;
        foreach ($sheetXml->sheetData->row ?? [] as $row) {
            if ($maxRows > 0 && $rowCount >= $maxRows) break;
            $cellMap = [];
            $maxCol  = 0;
            $next    = 0;
            foreach ($row->c as $c) {
                $ref    = (string)($c['r'] ?? '');
                // r yoksa (bazı programlar yazmaz) sıradaki sütun; önceden hepsi A sütununa düşüyordu (v67)
                $colIdx = $ref !== '' ? self::colIndex($ref) : $next;
                $next   = $colIdx + 1;
                $type   = (string)($c['t'] ?? '');
                if ($type === 'inlineStr') {
                    // Satır içi metin <is><t>…</t></is>: önceden boş okunuyordu (v67)
                    $val = '';
                    if (isset($c->is)) foreach ($c->is->xpath('.//*[local-name()="t"]') as $t) $val .= (string)$t;
                } else {
                    $rawVal = (string)($c->v ?? '');
                    $val    = $type === 's' ? ($strings[(int)$rawVal] ?? '') : $rawVal;
                }
                $cellMap[$colIdx] = trim($val);
                if ($colIdx > $maxCol) $maxCol = $colIdx;
            }
            $rowArr = [];
            for ($i = 0; $i <= $maxCol; $i++) $rowArr[] = $cellMap[$i] ?? '';
            $rows[] = $rowArr;
            $rowCount++;
        }
        return $rows;
    }

    // ----------------------------------------------------------------
    // PRIVATE HELPERS
    // ----------------------------------------------------------------
    /**
     * Çalışma kitabının İLK sayfasının zip içindeki yolu (workbook.xml sırası + ilişkiler).
     * Sayfalar silinip/yeniden sıralanınca ilk sayfa sheet1.xml olmayabilir (v67).
     */
    private static function firstSheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $wb   = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb === false || $rels === false) return $fallback;
        $wbX   = @simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
        $relsX = @simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
        if (!$wbX || !$relsX) return $fallback;
        $sheets = $wbX->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]');
        if (!$sheets) return $fallback;
        $rid = '';
        foreach ($sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships') as $k => $v) {
            if ($k === 'id') $rid = (string) $v;
        }
        if ($rid === '') return $fallback;
        foreach ($relsX->xpath('//*[local-name()="Relationship"]') as $rel) {
            if ((string) $rel['Id'] !== $rid) continue;
            $target = ltrim((string) $rel['Target'], '/');
            if (!str_starts_with($target, 'xl/')) $target = 'xl/' . $target;
            $target = str_replace('/./', '/', $target);
            return $zip->locateName($target) !== false ? $target : $fallback;
        }
        return $fallback;
    }

    private static function colIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/i', $ref, $m);
        $col = strtoupper($m[1] ?? 'A');
        $idx = 0;
        foreach (str_split($col) as $ch) $idx = $idx * 26 + (ord($ch) - 64);
        return $idx - 1;
    }
}
