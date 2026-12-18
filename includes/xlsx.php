
<?php
/**
 * FieldPulse CRM - XLSX Writer
 * No Composer required.
 * Requires PHP ZIP extension.
 */

/* Convert column index to Excel column name */
function xlsx_col(int $i): string
{
    $s = '';

    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + (($i - 1) % 26)) . $s;
    }

    return $s;
}

/* Escape XML values safely */
function xlsx_esc(string $s): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);

    return htmlspecialchars(
        $s,
        ENT_XML1 | ENT_QUOTES,
        'UTF-8'
    );
}

/* Validate worksheet name */
function xlsx_sheet_name(string $name): string
{
    $name = preg_replace('/[\[\]\:\*\?\/\\\\]/u', ' ', $name);
    $name = trim(mb_substr($name, 0, 31));

    return $name !== '' ? $name : 'Sheet';
}

/**
 * Build XLSX file.
 *
 * $sheets = [
 *   [
 *     'name' => 'Activity',
 *     'headers' => ['Name', 'Email'],
 *     'rows' => [
 *       ['Atul', 'atul@gmail.com']
 *     ],
 *     'widths' => [20, 30]
 *   ]
 * ];
 *
 * Returns XLSX binary contents.
 */
function xlsx_build(array $sheets): string
{
    /* Check ZIP extension */
    if (!extension_loaded('zip') || !class_exists('ZipArchive')) {
        throw new RuntimeException(
            'ZIP extension is disabled. Enable extension=zip in php.ini and restart Apache.'
        );
    }

    if (empty($sheets)) {
        throw new InvalidArgumentException(
            'At least one Excel sheet is required.'
        );
    }

    $tmp = tempnam(sys_get_temp_dir(), 'fpx');

    if ($tmp === false) {
        throw new RuntimeException('Cannot create temporary Excel file.');
    }

    $zip = new ZipArchive();

    try {

        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create Excel ZIP archive.');
        }

        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $ct .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
        $ct .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
        $ct .= '<Default Extension="xml" ContentType="application/xml"/>';
        $ct .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        $ct .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

        $wbSheets = '';
        $wbRels = '';

        $usedNames = [];

        foreach ($sheets as $i => $sh) {

            $n = $i + 1;

            $name = xlsx_sheet_name(
                (string)($sh['name'] ?? 'Sheet' . $n)
            );

            /* Prevent duplicate sheet names */
            $baseName = $name;
            $counter = 1;

            while (in_array(mb_strtolower($name), $usedNames, true)) {
                $suffix = '_' . $counter++;
                $name = mb_substr($baseName, 0, 31 - mb_strlen($suffix)) . $suffix;
            }

            $usedNames[] = mb_strtolower($name);

            $headers = $sh['headers'] ?? [];
            $rows = $sh['rows'] ?? [];

            if (!is_array($headers) || !is_array($rows)) {
                throw new InvalidArgumentException('Invalid sheet data.');
            }

            $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';

            $wbSheets .= '<sheet name="' . xlsx_esc($name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';

            $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';

            /* Column widths */
            $cols = '';

            foreach (($sh['widths'] ?? []) as $ci => $w) {
                $w = max(1, min(100, (float)$w));

                $cols .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . $w . '" customWidth="1"/>';
            }

            $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $x .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
            $x .= '<sheetViews><sheetView workbookViewId="0">';
            $x .= '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>';
            $x .= '</sheetView></sheetViews>';

            if ($cols !== '') {
                $x .= '<cols>' . $cols . '</cols>';
            }

            $x .= '<sheetData>';

            /* Header row */
            $x .= '<row r="1">';

            foreach ($headers as $ci => $hd) {

                $ref = xlsx_col($ci) . '1';

                $x .= '<c r="' . $ref . '" s="1" t="inlineStr">';
                $x .= '<is><t>' . xlsx_esc((string)$hd) . '</t></is>';
                $x .= '</c>';
            }

            $x .= '</row>';

            /* Data rows */
            $r = 1;

            foreach ($rows as $row) {

                $r++;

                if (!is_array($row)) {
                    continue;
                }

                $x .= '<row r="' . $r . '">';

                foreach ($row as $ci => $v) {

                    if ($v === null || $v === '') {
                        continue;
                    }

                    $ref = xlsx_col((int)$ci) . $r;

                    /* All values stored as text */
                    $x .= '<c r="' . $ref . '" s="2" t="inlineStr">';
                    $x .= '<is><t xml:space="preserve">';
                    $x .= xlsx_esc((string)$v);
                    $x .= '</t></is></c>';
                }

                $x .= '</row>';
            }

            $x .= '</sheetData>';

            /* Excel filter */
            if (!empty($headers)) {
                $lastCol = xlsx_col(count($headers) - 1);

                $x .= '<autoFilter ref="A1:' . $lastCol . max(1, $r) . '"/>';
            }

            $x .= '</worksheet>';

            if (!$zip->addFromString('xl/worksheets/sheet' . $n . '.xml', $x)) {
                throw new RuntimeException('Cannot write worksheet ' . $n);
            }
        }

        /* Content types */
        $zip->addFromString(
            '[Content_Types].xml',
            $ct . '</Types>'
        );

        /* Root relationships */
        $zip->addFromString(
            '_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>'
        );

        /* Workbook */
        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $wbSheets . '</sheets>'
            . '</workbook>'
        );

        /* Workbook relationships */
        $zip->addFromString(
            'xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $wbRels
            . '<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>'
        );

        /* Excel styles */
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $styles .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        $styles .= '<fonts count="2">';
        $styles .= '<font><sz val="11"/><name val="Calibri"/></font>';
        $styles .= '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>';
        $styles .= '</fonts>';

        $styles .= '<fills count="3">';
        $styles .= '<fill><patternFill patternType="none"/></fill>';
        $styles .= '<fill><patternFill patternType="gray125"/></fill>';
        $styles .= '<fill><patternFill patternType="solid"><fgColor rgb="FF2B2A6B"/><bgColor indexed="64"/></patternFill></fill>';
        $styles .= '</fills>';

        $styles .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';

        $styles .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';

        $styles .= '<cellXfs count="3">';
        $styles .= '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
        $styles .= '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>';
        $styles .= '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>';
        $styles .= '</cellXfs>';

        $styles .= '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>';
        $styles .= '</styleSheet>';

        $zip->addFromString('xl/styles.xml', $styles);

        if (!$zip->close()) {
            throw new RuntimeException('Cannot finalize Excel file.');
        }

        $data = file_get_contents($tmp);

        if ($data === false) {
            throw new RuntimeException('Cannot read generated Excel file.');
        }

        return $data;

    } finally {

        /* Always clean temporary file */
        @unlink($tmp);
    }
}
