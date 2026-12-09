<?php

namespace App\ClubUnio\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class ClubhouseMenuImportDocument
{
    public function inspect(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = ['pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? null;
        $this->check($file->isValid() && $mime && $file->getSize() > 0 && $file->getSize() <= 10485760);
        $bytes = $file->get();
        $this->check(strlen($bytes) <= 10485760);
        app(DocumentSafety::class)->assertClean($bytes);
        if ($ext === 'docx') {
            $this->word($file->getRealPath());
        } elseif ($ext === 'pdf') {
            $this->check(str_starts_with($bytes, '%PDF-') && str_contains(substr($bytes, -2048), '%%EOF') && $file->getMimeType() === $mime);
        } else {
            $info = @getimagesizefromstring($bytes);
            $this->check($info && $info['mime'] === $mime && $info[0] <= 10000 && $info[1] <= 10000 && $info[0] * $info[1] <= 20000000);
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => $ext === 'jpeg' ? 'jpg' : $ext];
    }

    public function word(string $path): array
    {
        $this->check(class_exists(\ZipArchive::class));
        $zip = new \ZipArchive;
        $this->check($zip->open($path) === true);
        try {
            $this->check($zip->numFiles <= 300);
            $total = 0;
            $images = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $s = $zip->statIndex($i);
                $total += $s['size'];
                $this->check($total <= 20971520 && $s['size'] <= 4194304 && $s['size'] <= max(1, $s['comp_size']) * 100
                    && ! str_contains($s['name'], '..') && ! str_starts_with($s['name'], '/')
                    && ! str_contains(strtolower($s['name']), 'vbaproject') && ($s['encryption_method'] ?? 0) === 0);
                $images = $images || str_starts_with($s['name'], 'word/media/');
            }
            $xml = $zip->getFromName('word/document.xml');
            $this->check(is_string($xml) && $zip->locateName('[Content_Types].xml') !== false && ! preg_match('/<!DOCTYPE|<!ENTITY/i', $xml));
            $doc = new \DOMDocument;
            $this->check(@$doc->loadXML($xml, LIBXML_NONET));
            $xp = new \DOMXPath($doc);
            $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $lines = [];
            $paragraph = function ($node) use ($xp): string {
                $parts = [];
                foreach ($xp->query('.//w:p', $node) as $p) {
                    $text = '';
                    foreach ($xp->query('.//w:t', $p) as $t) {
                        $text .= $t->textContent;
                    }
                    $parts[] = $text;
                }

                return implode(' ', $parts);
            };
            foreach ($xp->query('//w:body/*') as $node) {
                if ($node->localName === 'tbl') {
                    foreach ($xp->query('w:tr', $node) as $row) {
                        $cells = [];
                        foreach ($xp->query('w:tc', $row) as $cell) {
                            $cells[] = $paragraph($cell);
                        }
                        $lines[] = implode("\t", $cells);
                    }
                } elseif ($node->localName === 'p') {
                    $line = '';
                    foreach ($xp->query('.//w:t', $node) as $t) {
                        $line .= $t->textContent;
                    }
                    $lines[] = $line;
                }
            }
            $text = implode("\n", $lines);
            $this->check(strlen($text) <= 60000);

            return ['text' => $text, 'warnings' => $images ? ['word_images_not_extracted'] : []];
        } finally {
            $zip->close();
        }
    }

    private function check(bool $valid): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['file' => trans('clubhouse_import.invalid_file')]);
        }
    }
}
