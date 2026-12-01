<?php

namespace App\Support;

use App\Models\Meeting;
use App\Models\MeetingNote;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\Storage;

/**
 * Generator dokumen Word (.docx) murni PHP tanpa ketergantungan ekstensi ext-zip.
 */
class DocxExporter
{
    public function generate(Meeting $meeting, MeetingNote $meetingNote): string
    {
        $signatureMedia = $this->resolveSignatureMedia($meetingNote);
        $documentXml = $this->buildDocumentXml($meeting, $meetingNote, $signatureMedia);
        $documentRelsXml = $this->buildDocumentRelsXml($signatureMedia);
        $contentTypesXml = $this->buildContentTypesXml($signatureMedia);
        $rootRelsXml = $this->buildRootRelsXml();

        $entries = [
            '[Content_Types].xml' => $contentTypesXml,
            '_rels/.rels' => $rootRelsXml,
            'word/_rels/document.xml.rels' => $documentRelsXml,
            'word/document.xml' => $documentXml,
        ];

        if ($signatureMedia !== null) {
            $entries['word/'.$signatureMedia['target']] = $signatureMedia['bytes'];
        }

        return $this->buildZipArchive($entries);
    }

    /**
     * @return array{target: string, ext: string, content_type: string, bytes: string, width_emu: int, height_emu: int}|null
     */
    private function resolveSignatureMedia(MeetingNote $meetingNote): ?array
    {
        if (! $meetingNote->signature_path || ! Storage::disk('local')->exists($meetingNote->signature_path)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($meetingNote->signature_path);
        if ($bytes === null || $bytes === '') {
            return null;
        }

        $ext = strtolower(pathinfo($meetingNote->signature_path, PATHINFO_EXTENSION));
        if (! in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
            $ext = 'png';
        }

        $contentType = $ext === 'png' ? 'image/png' : 'image/jpeg';

        $maxWidthEmu = 1620000;  // ~4.5 cm
        $maxHeightEmu = 792000;  // ~2.2 cm
        $widthEmu = 1440000;
        $heightEmu = 540000;

        $info = @getimagesizefromstring($bytes);
        if (is_array($info) && ($info[0] ?? 0) > 0 && ($info[1] ?? 0) > 0) {
            $pxWidth = (float) $info[0];
            $pxHeight = (float) $info[1];
            $ratio = min($maxWidthEmu / $pxWidth, $maxHeightEmu / $pxHeight);
            $widthEmu = max(91440, (int) round($pxWidth * $ratio));
            $heightEmu = max(91440, (int) round($pxHeight * $ratio));
        }

        return [
            'target' => 'media/signature.'.$ext,
            'ext' => $ext,
            'content_type' => $contentType,
            'bytes' => $bytes,
            'width_emu' => $widthEmu,
            'height_emu' => $heightEmu,
        ];
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  array{target: string, ext: string, content_type: string, bytes: string, width_emu: int, height_emu: int}|null  $signatureMedia
     */
    private function buildContentTypesXml(?array $signatureMedia): string
    {
        $mediaDefault = '';
        if ($signatureMedia !== null) {
            $mediaDefault = '<Default Extension="'.$this->xml($signatureMedia['ext']).'" ContentType="'.$this->xml($signatureMedia['content_type']).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .$mediaDefault
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'</Types>';
    }

    /**
     * @param  array{target: string, ext: string, content_type: string, bytes: string, width_emu: int, height_emu: int}|null  $signatureMedia
     */
    private function buildDocumentRelsXml(?array $signatureMedia): string
    {
        $imageRel = '';
        if ($signatureMedia !== null) {
            $imageRel = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="'.$this->xml($signatureMedia['target']).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$imageRel
            .'</Relationships>';
    }

    /**
     * @param  array{target: string, ext: string, content_type: string, bytes: string, width_emu: int, height_emu: int}|null  $signatureMedia
     */
    private function buildDocumentXml(Meeting $meeting, MeetingNote $meetingNote, ?array $signatureMedia): string
    {
        $body = '';

        // Header resmi dokumen
        $body .= $this->paragraph(
            $this->run('NOTULENSI RAPAT', ['bold' => true, 'size' => 28, 'color' => '701A1E']),
            ['space_after' => 80]
        );
        $body .= $this->paragraph(
            $this->run((string) $meeting->title, ['bold' => true, 'size' => 32, 'color' => '111827']),
            ['space_after' => 200]
        );

        // Informasi rapat
        $tanggal = $meeting->meeting_date
            ? $meeting->meeting_date->copy()->locale('id')->translatedFormat('l, d F Y')
            : '-';
        $mulai = $meeting->time_start ? str_replace(':', '.', substr((string) $meeting->time_start, 0, 5)) : null;
        $selesai = $meeting->time_end ? str_replace(':', '.', substr((string) $meeting->time_end, 0, 5)) : null;
        $waktu = $mulai ? ($selesai ? $mulai.' - '.$selesai : $mulai) : '-';

        $metaRows = [
            ['Hari / Tanggal', $tanggal],
            ['Waktu', $waktu],
            ['Lokasi', (string) ($meeting->location ?: '-')],
            ['Pemimpin Rapat', (string) ($meeting->meeting_leader ?: '-')],
            ['Notulis', $meeting->notulis_display_name],
        ];

        $body .= $this->buildMetadataTable($metaRows);
        $body .= $this->paragraph('', ['space_after' => 120]);

        // Poin Inti Pembahasan
        $topics = is_array($meeting->topics) ? $meeting->topics : [];
        if (count($topics) > 0) {
            $body .= $this->paragraph(
                $this->run('Poin Pembahasan', ['bold' => true, 'size' => 24, 'color' => '701A1E']),
                ['space_before' => 80, 'space_after' => 80]
            );

            foreach ($topics as $index => $topic) {
                $body .= $this->paragraph(
                    $this->run(($index + 1).'. '.(string) $topic, ['size' => 22]),
                    ['indent_left' => 360, 'space_after' => 60]
                );
            }

            $body .= $this->paragraph('', ['space_after' => 120]);
        }

        // Isi Notulensi
        $body .= $this->paragraph(
            $this->run('Isi Notulensi', ['bold' => true, 'size' => 24, 'color' => '701A1E']),
            ['space_before' => 80, 'space_after' => 100]
        );
        $body .= $this->htmlToWordXml((string) $meetingNote->summary);

        // Blok Tanda Tangan
        $signedDate = $meetingNote->signed_at
            ? $meetingNote->signed_at->copy()->locale('id')->translatedFormat('l, d F Y')
            : ($meeting->meeting_date
                ? $meeting->meeting_date->copy()->locale('id')->translatedFormat('l, d F Y')
                : now()->locale('id')->translatedFormat('l, d F Y'));

        $body .= $this->paragraph('', ['space_before' => 240, 'space_after' => 120]);
        $body .= $this->paragraph(
            $this->run($signedDate, ['bold' => true, 'size' => 22, 'color' => '701A1E']),
            ['align' => 'right', 'space_after' => 80]
        );

        if ($signatureMedia !== null) {
            $body .= $this->paragraph(
                $this->drawingRun('rId1', $signatureMedia['width_emu'], $signatureMedia['height_emu']),
                ['align' => 'right', 'space_after' => 80]
            );
        } else {
            $body .= $this->paragraph('', ['align' => 'right', 'space_after' => 480]);
        }

        $body .= $this->paragraph(
            $this->run('Notulis', ['bold' => true, 'size' => 22, 'color' => '701A1E']),
            ['align' => 'right', 'space_after' => 40]
        );
        $body .= $this->paragraph(
            $this->run($meeting->notulis_display_name, ['size' => 22, 'color' => '701A1E']),
            ['align' => 'right', 'space_after' => 80]
        );

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document'
            .' xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            .' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            .' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            .' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<w:body>'
            .$body
            .'<w:sectPr>'
            .'<w:pgSz w:w="11906" w:h="16838"/>'
            .'<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/>'
            .'</w:sectPr>'
            .'</w:body>'
            .'</w:document>';
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $rows
     */
    private function buildMetadataTable(array $rows): string
    {
        $rowsXml = '';
        foreach ($rows as [$label, $value]) {
            $rowsXml .= '<w:tr>'
                .'<w:tc><w:tcPr><w:tcW w:w="2400" w:type="dxa"/></w:tcPr>'
                .$this->paragraph($this->run($label, ['bold' => true, 'size' => 20, 'color' => '4B5563']), ['space_after' => 40])
                .'</w:tc>'
                .'<w:tc><w:tcPr><w:tcW w:w="300" w:type="dxa"/></w:tcPr>'
                .$this->paragraph($this->run(':', ['size' => 20, 'color' => '4B5563']), ['space_after' => 40])
                .'</w:tc>'
                .'<w:tc><w:tcPr><w:tcW w:w="6938" w:type="dxa"/></w:tcPr>'
                .$this->paragraph($this->run($value, ['size' => 20, 'color' => '111827']), ['space_after' => 40])
                .'</w:tc>'
                .'</w:tr>';
        }

        return '<w:tbl>'
            .'<w:tblPr>'
            .'<w:tblW w:w="9638" w:type="dxa"/>'
            .'<w:tblBorders>'
            .'<w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="single" w:sz="4" w:space="0" w:color="E5E7EB"/>'
            .'<w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/>'
            .'</w:tblBorders>'
            .'</w:tblPr>'
            .$rowsXml
            .'</w:tbl>';
    }

    private function htmlToWordXml(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return $this->paragraph($this->run('-', ['size' => 22]));
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="docx-root">'.$trimmed.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('docx-root');
        if (! $root) {
            return $this->paragraph($this->run(strip_tags($trimmed), ['size' => 22]));
        }

        $paragraphs = [];
        $inlineBuffer = '';

        $flushInline = function (array $options = []) use (&$inlineBuffer, &$paragraphs): void {
            if ($inlineBuffer !== '') {
                $paragraphs[] = $this->paragraph($inlineBuffer, $options);
                $inlineBuffer = '';
            }
        };

        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['p', 'div'], true)) {
                    $flushInline();
                    $runs = $this->renderInlineNodes($child);
                    $align = $this->extractAlignment($child);
                    $paragraphs[] = $this->paragraph($runs, ['align' => $align, 'space_after' => 120]);

                    continue;
                }

                if ($tag === 'ul' || $tag === 'ol') {
                    $flushInline();
                    $index = 1;
                    foreach ($child->childNodes as $li) {
                        if (! ($li instanceof DOMElement) || strtolower($li->tagName) !== 'li') {
                            continue;
                        }
                        $prefix = $tag === 'ol' ? ($index.'. ') : '• ';
                        $index++;
                        $runs = $this->run($prefix, ['size' => 22]).$this->renderInlineNodes($li);
                        $paragraphs[] = $this->paragraph($runs, ['indent_left' => 360, 'space_after' => 80]);
                    }

                    continue;
                }
            }

            $inlineBuffer .= $this->renderSingleInlineNode($child);
        }

        $flushInline(['space_after' => 120]);

        if (count($paragraphs) === 0) {
            return $this->paragraph($this->run(strip_tags($trimmed), ['size' => 22]));
        }

        return implode('', $paragraphs);
    }

    /**
     * @param  array{bold?: bool, italic?: bool, underline?: bool}  $style
     */
    private function renderInlineNodes(DOMNode $parent, array $style = []): string
    {
        $runs = '';
        foreach ($parent->childNodes as $child) {
            $runs .= $this->renderSingleInlineNode($child, $style);
        }

        return $runs;
    }

    /**
     * @param  array{bold?: bool, italic?: bool, underline?: bool}  $style
     */
    private function renderSingleInlineNode(DOMNode $node, array $style = []): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = $node->nodeValue ?? '';
            if ($text === '') {
                return '';
            }

            return $this->run($text, array_merge($style, ['size' => 22]));
        }

        if (! ($node instanceof DOMElement)) {
            return '';
        }

        $tag = strtolower($node->tagName);
        if ($tag === 'br') {
            return '<w:r><w:br/></w:r>';
        }

        $nextStyle = $style;
        if (in_array($tag, ['b', 'strong'], true)) {
            $nextStyle['bold'] = true;
        } elseif (in_array($tag, ['i', 'em'], true)) {
            $nextStyle['italic'] = true;
        } elseif ($tag === 'u') {
            $nextStyle['underline'] = true;
        }

        return $this->renderInlineNodes($node, $nextStyle);
    }

    private function extractAlignment(DOMElement $el): ?string
    {
        if (! $el->hasAttribute('style')) {
            return null;
        }

        if (preg_match('/text-align\s*:\s*(left|right|center|justify)\b/i', $el->getAttribute('style'), $matches)) {
            $align = strtolower($matches[1]);

            return $align === 'justify' ? 'both' : $align;
        }

        return null;
    }

    /**
     * @param  array{align?: string|null, space_before?: int, space_after?: int, indent_left?: int}  $options
     */
    private function paragraph(string $runsXml, array $options = []): string
    {
        $pPr = '';
        $align = $options['align'] ?? null;
        if ($align && in_array($align, ['left', 'right', 'center', 'both'], true)) {
            $pPr .= '<w:jc w:val="'.$align.'"/>';
        }

        $spaceBefore = $options['space_before'] ?? null;
        $spaceAfter = $options['space_after'] ?? null;
        if ($spaceBefore !== null || $spaceAfter !== null) {
            $pPr .= '<w:spacing'
                .($spaceBefore !== null ? ' w:before="'.(int) $spaceBefore.'"' : '')
                .($spaceAfter !== null ? ' w:after="'.(int) $spaceAfter.'"' : '')
                .'/>';
        }

        if (! empty($options['indent_left'])) {
            $pPr .= '<w:ind w:left="'.(int) $options['indent_left'].'"/>';
        }

        $pPrXml = $pPr !== '' ? '<w:pPr>'.$pPr.'</w:pPr>' : '';

        return '<w:p>'.$pPrXml.$runsXml.'</w:p>';
    }

    /**
     * @param  array{bold?: bool, italic?: bool, underline?: bool, size?: int, color?: string}  $style
     */
    private function run(string $text, array $style = []): string
    {
        $rPr = '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/>';

        if (! empty($style['bold'])) {
            $rPr .= '<w:b/>';
        }
        if (! empty($style['italic'])) {
            $rPr .= '<w:i/>';
        }
        if (! empty($style['underline'])) {
            $rPr .= '<w:u w:val="single"/>';
        }
        if (! empty($style['color'])) {
            $rPr .= '<w:color w:val="'.$this->xml($style['color']).'"/>';
        }
        if (! empty($style['size'])) {
            $rPr .= '<w:sz w:val="'.(int) $style['size'].'"/><w:szCs w:val="'.(int) $style['size'].'"/>';
        }

        return '<w:r><w:rPr>'.$rPr.'</w:rPr><w:t xml:space="preserve">'.$this->xml($text).'</w:t></w:r>';
    }

    private function drawingRun(string $relId, int $widthEmu, int $heightEmu): string
    {
        return '<w:r><w:drawing>'
            .'<wp:inline distT="0" distB="0" distL="0" distR="0">'
            .'<wp:extent cx="'.$widthEmu.'" cy="'.$heightEmu.'"/>'
            .'<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            .'<wp:docPr id="1" name="Tanda Tangan Notulis"/>'
            .'<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            .'<a:graphic>'
            .'<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic>'
            .'<pic:nvPicPr><pic:cNvPr id="0" name="signature"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill>'
            .'<a:blip r:embed="'.$this->xml($relId).'"/>'
            .'<a:stretch><a:fillRect/></a:stretch>'
            .'</pic:blipFill>'
            .'<pic:spPr>'
            .'<a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$widthEmu.'" cy="'.$heightEmu.'"/></a:xfrm>'
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            .'</pic:spPr>'
            .'</pic:pic>'
            .'</a:graphicData>'
            .'</a:graphic>'
            .'</wp:inline>'
            .'</w:drawing></w:r>';
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Membuat berkas ZIP standar (PKZIP) secara langsung di memori.
     *
     * @param  array<string, string>  $entries
     */
    private function buildZipArchive(array $entries): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;
        $canDeflate = function_exists('gzdeflate');

        foreach ($entries as $name => $content) {
            $nameBytes = str_replace('\\', '/', $name);
            $nameLen = strlen($nameBytes);
            $uncompressedLen = strlen($content);
            $crc = crc32($content);

            $method = 0;
            $payload = $content;
            if ($canDeflate && $uncompressedLen > 0) {
                $deflated = gzdeflate($content, 6);
                if (is_string($deflated) && strlen($deflated) < $uncompressedLen) {
                    $method = 8;
                    $payload = $deflated;
                }
            }

            $compressedLen = strlen($payload);

            // Local file header (30 bytes + filename)
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0x0800,
                $method,
                0,
                0,
                $crc,
                $compressedLen,
                $uncompressedLen,
                $nameLen,
                0
            );

            $localData .= $localHeader.$nameBytes.$payload;

            // Central directory header (46 bytes + filename)
            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0x0800,
                $method,
                0,
                0,
                $crc,
                $compressedLen,
                $uncompressedLen,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            );

            $centralDir .= $centralHeader.$nameBytes;
            $offset += strlen($localHeader) + $nameLen + $compressedLen;
            $count++;
        }

        $centralSize = strlen($centralDir);
        $eocd = pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            $centralSize,
            $offset,
            0
        );

        return $localData.$centralDir.$eocd;
    }
}
