<?php

namespace App\ClubUnio\Services;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Bounded, data-only OOXML transport. Formulas, macros and external links are never evaluated. */
final class PlatformImportWorkbook
{
    public function write(array $rows, array $hints = [], string $version = 'v1'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cu-xlsx-');
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Cannot create workbook');
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Import-'.(in_array($version,['v1','v2'],true) ? $version : 'v1').'" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml','<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1765BD"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFill="1" applyFont="1"/></cellXfs></styleSheet>');
            $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="20" width="24" customWidth="1" style="1"/></cols><sheetData>';
            foreach ($rows as $i => $row) {
                $xml .= '<row r="'.($i + 1).'"'.($i===0 ? ' ht="24" customHeight="1"' : '').'>';
                foreach (array_values($row) as $j => $value) $xml .= '<c r="'.chr(65 + $j).($i + 1).'" s="'.($i===0 ? '2' : '1').'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
                $xml .= '</row>';
            }
            $xml .= '</sheetData>';
            if ($hints) {
                $xml .= '<dataValidations count="'.count($hints).'">';
                foreach ($hints as $j=>$hint) {
                    $maximum = max(1,min(2000,(int)($hint['max'] ?? 255)));
                    $xml .= '<dataValidation type="textLength" operator="lessThanOrEqual" allowBlank="1" showInputMessage="1" showErrorMessage="1" sqref="'.chr(65+$j).'2:'.chr(65+$j).'501" promptTitle="'.htmlspecialchars(mb_substr($hint['title'],0,32),ENT_XML1|ENT_QUOTES,'UTF-8').'" prompt="'.htmlspecialchars(mb_substr($hint['prompt'],0,255),ENT_XML1|ENT_QUOTES,'UTF-8').'" errorTitle="'.htmlspecialchars(trans('platform_onboarding.errors'),ENT_XML1|ENT_QUOTES,'UTF-8').'" error="'.htmlspecialchars(trans('platform_onboarding.cell_limit',['max'=>$maximum]),ENT_XML1|ENT_QUOTES,'UTF-8').'"><formula1>'.$maximum.'</formula1></dataValidation>';
                }
                $xml .= '</dataValidations>';
            }
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml.'</worksheet>');
            $zip->close();
            return file_get_contents($path);
        } finally { @unlink($path); }
    }

    public function read(string $path, string $extension): array
    {
        if (filesize($path) > 2097152) $this->invalid();
        if ($extension === 'csv') {
            $handle = fopen($path, 'rb'); $rows = [];
            try { while (($row = fgetcsv($handle, 65536, ',', '"', '')) !== false) { $rows[] = $row; if (count($rows) > 501) $this->invalid(); } }
            finally { fclose($handle); }
            if (isset($rows[0][0])) $rows[0][0] = preg_replace('/^\x{FEFF}/u','',(string)$rows[0][0]);
            return $this->bounded($rows);
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) $this->invalid();
        try {
            if ($zip->numFiles > 100) $this->invalid();
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i); $total += $stat['size'];
                if ($total > 8388608 || preg_match('~externalLinks|vbaProject~i', $stat['name'])) $this->invalid();
                if (preg_match('~^xl/worksheets/sheet(?!1\.xml$).*\.xml$~',$stat['name'])) $this->invalid();
                if (str_ends_with($stat['name'],'.rels') && preg_match('/TargetMode\s*=\s*["\x27]External/i',(string)$zip->getFromIndex($i))) $this->invalid();
            }
            $strings = [];
            if (($shared = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $doc = $this->xml($shared);
                foreach ($doc->xpath('//*[local-name()="si"]') as $item) $strings[] = implode('', array_map('strval', $item->xpath('.//*[local-name()="t"]')));
            }
            $bytes = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($bytes === false) $this->invalid();
            $doc = $this->xml($bytes); $rows = [];
            foreach ($doc->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row) {
                $values = [];
                foreach ($row->xpath('./*[local-name()="c"]') as $cell) {
                    if ($cell->xpath('./*[local-name()="f"]')) $this->invalid();
                    if (!preg_match('/^([A-Z]{1,2})[0-9]+$/D', (string)$cell['r'], $match)) $this->invalid();
                    $index = 0; foreach (str_split($match[1]) as $letter) $index = $index * 26 + ord($letter) - 64;
                    if ($index > 20) $this->invalid();
                    while (count($values) < $index) $values[] = '';
                    $value = (string)($cell->xpath('./*[local-name()="v"]')[0] ?? '');
                    $values[$index - 1] = (string)$cell['t'] === 's' ? ($strings[(int)$value] ?? '') : ((string)$cell['t'] === 'inlineStr' ? implode('', array_map('strval', $cell->xpath('.//*[local-name()="t"]'))) : $value);
                }
                $rows[] = $values; if (count($rows) > 501) $this->invalid();
            }
            return $this->bounded($rows);
        } finally { $zip->close(); }
    }

    private function xml(string $bytes): \SimpleXMLElement
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $bytes)) $this->invalid();
        $old = libxml_use_internal_errors(true);
        try { $xml = simplexml_load_string($bytes, \SimpleXMLElement::class, LIBXML_NONET); if ($xml === false) $this->invalid(); return $xml; }
        finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
    }
    private function bounded(array $rows): array
    {
        if (!$rows || count($rows[0]) > 20 || count($rows) > 501) $this->invalid();
        foreach ($rows as $row) {
            if (count($row)>20) $this->invalid();
            foreach ($row as $value) if (strlen((string)$value) > 2000 || !mb_check_encoding((string)$value, 'UTF-8')) $this->invalid();
        }
        return $rows;
    }
    private function invalid(): never { throw ValidationException::withMessages(['file' => trans('platform_onboarding.invalid_file')]); }
}
