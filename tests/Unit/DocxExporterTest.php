<?php

namespace Tests\Unit;

use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Support\DocxExporter;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocxExporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_generates_a_valid_ooxml_docx_archive_with_metadata_summary_and_signature(): void
    {
        Storage::fake('local');

        $sig = UploadedFile::fake()->image('ttd.png', 180, 60);
        $sigPath = Storage::disk('local')->putFile('meetings/1/signatures', $sig);

        $meeting = new Meeting([
            'title' => 'Rapat Evaluasi Tahunan & Anggaran',
            'location' => 'Aula BRIDA',
            'meeting_leader' => 'Kepala Badan',
            'notulis_name' => 'Andi Notulis',
            'meeting_date' => '2026-12-01 09:00:00',
            'time_start' => '09:00',
            'time_end' => '11:00',
            'topics' => ['Evaluasi Kinerja', 'Rencana Kerja'],
        ]);

        $note = new MeetingNote([
            'summary' => '<p style="text-align: justify">Semua <strong>target</strong> tercapai.</p><ul><li>Lanjutkan program</li></ul>',
            'signature_path' => $sigPath,
            'signed_at' => '2026-12-01 11:15:00',
            'status' => 'finalized',
        ]);

        $bytes = (new DocxExporter)->generate($meeting, $note);
        $entries = $this->parseZipEntries($bytes);

        $this->assertArrayHasKey('[Content_Types].xml', $entries);
        $this->assertArrayHasKey('_rels/.rels', $entries);
        $this->assertArrayHasKey('word/_rels/document.xml.rels', $entries);
        $this->assertArrayHasKey('word/document.xml', $entries);
        $this->assertArrayHasKey('word/media/signature.png', $entries);

        foreach (['[Content_Types].xml', '_rels/.rels', 'word/_rels/document.xml.rels', 'word/document.xml'] as $xmlEntry) {
            $dom = new DOMDocument;
            $this->assertTrue($dom->loadXML($entries[$xmlEntry]), "XML tidak valid pada {$xmlEntry}");
        }

        $docXml = $entries['word/document.xml'];
        $this->assertStringContainsString('Rapat Evaluasi Tahunan &amp; Anggaran', $docXml);
        $this->assertStringContainsString('Andi Notulis', $docXml);
        $this->assertStringContainsString('Evaluasi Kinerja', $docXml);
        $this->assertStringContainsString('Lanjutkan program', $docXml);
        $this->assertStringContainsString('<w:drawing>', $docXml);
    }

    /**
     * @return array<string, string>
     */
    private function parseZipEntries(string $zip): array
    {
        $entries = [];
        $offset = 0;
        $length = strlen($zip);

        while ($offset + 30 <= $length && substr($zip, $offset, 4) === "PK\x03\x04") {
            $header = unpack('Vsig/vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vexlen', substr($zip, $offset, 30));
            $nameStart = $offset + 30;
            $name = substr($zip, $nameStart, $header['namelen']);
            $dataStart = $nameStart + $header['namelen'] + $header['exlen'];
            $rawData = substr($zip, $dataStart, $header['csize']);

            $entries[$name] = $header['method'] === 8
                ? (string) gzinflate($rawData)
                : $rawData;

            $offset = $dataStart + $header['csize'];
        }

        return $entries;
    }
}
