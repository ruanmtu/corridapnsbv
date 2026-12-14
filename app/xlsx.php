<?php
declare(strict_types=1);

/**
 * Planilha Excel (.xlsx) simples e editável, gerada sem biblioteca externa (usa ZipArchive).
 *
 * $planilha = [
 *   'aba'      => 'Retirada de kits',
 *   'titulo'   => 'Linha 1 (mesclada sobre todas as colunas)',
 *   'subtitulo'=> 'Linha 2',
 *   'colunas'  => [['Nome', 40], ['CPF', 16], ...],   // rótulo, largura
 *   'linhas'   => [[...], [...]],                      // valores (string|int|float)
 *   'altura_linha' => 30,                              // altura das linhas de dados (assinatura)
 * ]
 */
function xlsx_gerar(array $planilha): string
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('O servidor não tem a extensão ZIP do PHP para gerar a planilha.');
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = function (int $i): string {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    };
    $cols = $planilha['colunas'];
    $nCols = count($cols);
    $ultima = $col($nCols - 1);
    $alt = (float)($planilha['altura_linha'] ?? 22);

    $cel = function (string $ref, $v, int $estilo) use ($esc): string {
        if (is_int($v) || is_float($v)) return '<c r="' . $ref . '" s="' . $estilo . '"><v>' . $v . '</v></c>';
        return '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
    };

    $rows = '';
    $rows .= '<row r="1" ht="26" customHeight="1">' . $cel('A1', $planilha['titulo'] ?? '', 1) . '</row>';
    $rows .= '<row r="2" ht="18" customHeight="1">' . $cel('A2', $planilha['subtitulo'] ?? '', 2) . '</row>';
    $rows .= '<row r="4" ht="24" customHeight="1">';
    foreach ($cols as $i => [$rot]) $rows .= $cel($col($i) . '4', $rot, 3);
    $rows .= '</row>';
    $r = 5;
    foreach ($planilha['linhas'] as $linha) {
        $rows .= '<row r="' . $r . '" ht="' . $alt . '" customHeight="1">';
        foreach (array_values($linha) as $i => $v) $rows .= $cel($col($i) . $r, $v, $r % 2 ? 4 : 5);
        $rows .= '</row>';
        $r++;
    }
    $fim = max(5, $r - 1);

    $larguras = '';
    foreach ($cols as $i => [, $w]) $larguras .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float)$w . '" customWidth="1"/>';

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:' . $ultima . $fim . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $larguras . '</cols>'
        . '<sheetData>' . $rows . '</sheetData>'
        . '<autoFilter ref="A4:' . $ultima . $fim . '"/>'
        . '<mergeCells count="2"><mergeCell ref="A1:' . $ultima . '1"/><mergeCell ref="A2:' . $ultima . '2"/></mergeCells>'
        . '<printOptions horizontalCentered="1"/>'
        . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . '<headerFooter><oddFooter>&amp;LParóquia Nossa Senhora da Boa Viagem&amp;RPágina &amp;P de &amp;N</oddFooter></headerFooter>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="5">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="16"/><color rgb="FF0A4787"/><name val="Calibri"/></font>'
        . '<font><sz val="11"/><color rgb="FF5F6E84"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><sz val="12"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0A4787"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF3F9"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFB8C7DC"/></left><right style="thin"><color rgb="FFB8C7DC"/></right>'
        . '<top style="thin"><color rgb="FFB8C7DC"/></top><bottom style="thin"><color rgb="FFB8C7DC"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="6">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="4" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $aba = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $planilha['aba'] ?? 'Planilha'), 0, 31);
    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . $esc($aba) . '" sheetId="1" r:id="rId1"/></sheets>'
        . '<definedNames>'
        . '<definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . $esc($aba) . '\'!$A$4:$' . $ultima . '$' . $fim . '</definedName>'
        . '<definedName name="_xlnm.Print_Titles" localSheetId="0">\'' . $esc($aba) . '\'!$4:$4</definedName>'
        . '</definedNames></workbook>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Não foi possível montar a planilha.');
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '</Relationships>');
    $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . $esc($planilha['titulo'] ?? '') . '</dc:title><dc:creator>Paróquia Nossa Senhora da Boa Viagem</dc:creator>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created></cp:coreProperties>');
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->close();
    $bytes = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $bytes;
}
