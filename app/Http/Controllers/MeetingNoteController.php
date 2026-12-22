<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Support\DocxExporter;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MeetingNoteController extends Controller
{
    // Menampilkan notulen berdasarkan meeting_id
    public function show(Meeting $meeting)
    {
        $meetingNote = $meeting->meetingNote;

        if (! $meetingNote) {
            return response()->json(['message' => 'Notulen belum tersedia.'], 404);
        }

        return response()->json([
            'message' => 'Notulen berhasil diambil.',
            'data' => $meetingNote,
        ]);
    }

    // Membuat draft notulen
    public function store(Request $request, Meeting $meeting)
    {
        if ($meeting->meetingNote) {
            return response()->json(['message' => 'Meeting ini sudah memiliki notulen.'], 409);
        }

        $validated = $request->validate([
            'summary' => 'required|string',
        ]);

        $meetingNote = MeetingNote::create([
            'meeting_id' => $meeting->id,
            'summary' => HtmlSanitizer::clean($validated['summary']),
            'status' => 'draft',
        ]);

        return response()->json([
            'message' => 'Draft notulen berhasil dibuat.',
            'data' => $meetingNote,
        ], 201);
    }

    // Memperbarui isi notulen
    public function update(Request $request, Meeting $meeting, MeetingNote $meetingNote)
    {
        if ($meetingNote->meeting_id != $meeting->id) {
            return response()->json(['message' => 'Notulen tidak sesuai dengan meeting.'], 404);
        }

        if ($meetingNote->status === 'finalized') {
            return response()->json(['message' => 'Notulen yang sudah difinalisasi tidak dapat diubah.'], 422);
        }

        $validated = $request->validate([
            'summary' => 'required|string',
        ]);

        $meetingNote->update([
            'summary' => HtmlSanitizer::clean($validated['summary']),
        ]);

        return response()->json([
            'message' => 'Notulen berhasil diperbarui.',
            'data' => $meetingNote->fresh(),
        ]);
    }

    // Menampilkan gambar tanda tangan (disk private)
    public function signature(Meeting $meeting, MeetingNote $meetingNote)
    {
        abort_unless(
            $meetingNote->meeting_id == $meeting->id
                && $meetingNote->signature_path
                && Storage::disk('local')->exists($meetingNote->signature_path),
            404
        );

        return Storage::disk('local')->response($meetingNote->signature_path);
    }

    // Upload e-signature
    public function uploadSignature(Request $request, Meeting $meeting, MeetingNote $meetingNote)
    {
        if ($meetingNote->meeting_id != $meeting->id) {
            return response()->json(['message' => 'Notulen tidak sesuai dengan meeting.'], 404);
        }

        if ($meetingNote->status === 'finalized') {
            return response()->json(['message' => 'Notulen yang sudah difinalisasi tidak dapat diubah.'], 422);
        }

        $request->validate([
            'signature' => 'required|file|mimes:jpeg,png,jpg|max:5120',
        ]);

        // Hapus signature lama jika ada
        if ($meetingNote->signature_path && Storage::disk('local')->exists($meetingNote->signature_path)) {
            Storage::disk('local')->delete($meetingNote->signature_path);
        }

        $signaturePath = $request->file('signature')->store(
            'meetings/'.$meeting->id.'/signatures',
            'local'
        );

        $meetingNote->update([
            'signature_path' => $signaturePath,
        ]);

        return response()->json([
            'message' => 'Tanda tangan berhasil diunggah.',
            'data' => [
                'signature_path' => $meetingNote->signature_path,
            ]]);
    }

    // Finalisasi notulen
    public function finalize(Meeting $meeting, MeetingNote $meetingNote)
    {
        if ($meetingNote->meeting_id != $meeting->id) {
            return response()->json(['message' => 'Notulen tidak sesuai dengan meeting.'], 404);
        }

        if ($meetingNote->status === 'finalized') {
            return response()->json(['message' => 'Notulen sudah difinalisasi.'], 422);
        }

        if (! $meetingNote->signature_path) {
            return response()->json(['message' => 'Tanda tangan belum diunggah.'], 422);
        }

        $meetingNote->update([
            'status' => 'finalized',
            'signed_at' => now(),
        ]);

        $freshNote = $meetingNote->fresh();

        return response()->json([
            'message' => 'Notulen berhasil difinalisasi.',
            'data' => $freshNote,
            'signed_date_label' => $freshNote->signed_at?->copy()->locale('id')->translatedFormat('l, d F Y'),
        ]);
    }

    public function downloadDocx(Meeting $meeting, MeetingNote $meetingNote, DocxExporter $exporter)
    {
        $this->ensureExportable($meeting, $meetingNote);

        $path = $this->storedExport($meetingNote, 'docx_path', 'docx', function () use ($meeting, $meetingNote, $exporter) {
            return $exporter->generate($meeting->loadMissing('notulis'), $meetingNote);
        });

        return Storage::disk('local')->download($path, $this->exportFilename($meeting, 'docx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public function downloadPdf(Meeting $meeting, MeetingNote $meetingNote)
    {
        $this->ensureExportable($meeting, $meetingNote);

        if (! class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            abort(500, 'Paket barryvdh/laravel-dompdf belum terpasang. Jalankan: composer require barryvdh/laravel-dompdf');
        }

        $path = $this->storedExport($meetingNote, 'pdf_path', 'pdf', function () use ($meeting, $meetingNote) {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('notulensi.pdf', [
                'meeting' => $meeting->loadMissing('notulis'),
                'note' => $meetingNote,
                'signatureDataUri' => $this->signatureDataUri($meetingNote),
            ])->setPaper('a4')->output();
        });

        return Storage::disk('local')->download($path, $this->exportFilename($meeting, 'pdf'), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    private function ensureExportable(Meeting $meeting, MeetingNote $meetingNote): void
    {
        abort_unless((int) $meetingNote->meeting_id === (int) $meeting->id, 404);

        if ($meetingNote->status !== 'finalized' || ! $meetingNote->signature_path) {
            abort(422, 'Notulensi harus difinalisasi dan ditandatangani terlebih dahulu sebelum mengunduh dokumen.');
        }
    }

    private function storedExport(MeetingNote $meetingNote, string $column, string $ext, callable $generate): string
    {
        $disk = Storage::disk('local');
        $path = $meetingNote->{$column};

        if ($path && $disk->exists($path)) {
            return $path;
        }

        $path = 'meetings/'.$meetingNote->meeting_id.'/exports/notulensi-'.$meetingNote->meeting_id.'.'.$ext;
        $disk->put($path, $generate());
        $meetingNote->update([$column => $path]);

        return $path;
    }

    private function exportFilename(Meeting $meeting, string $ext): string
    {
        $slug = Str::slug((string) $meeting->title);

        return ($slug !== '' ? $slug : 'notulensi-'.$meeting->id).'.'.$ext;
    }

    private function signatureDataUri(MeetingNote $meetingNote): ?string
    {
        $disk = Storage::disk('local');
        if (! $meetingNote->signature_path || ! $disk->exists($meetingNote->signature_path)) {
            return null;
        }

        $mime = $disk->mimeType($meetingNote->signature_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($meetingNote->signature_path));
    }

    // Menghapus draft notulen
    public function destroy(Meeting $meeting, MeetingNote $meetingNote)
    {
        if ($meetingNote->meeting_id != $meeting->id) {
            return response()->json(['message' => 'Notulen tidak sesuai dengan meeting.'], 404);
        }

        if ($meetingNote->status === 'finalized') {
            return response()->json(['message' => 'Notulen yang sudah difinalisasi tidak dapat dihapus.'], 422);
        }

        // Hapus signature jika ada
        if ($meetingNote->signature_path && Storage::disk('local')->exists($meetingNote->signature_path)) {
            Storage::disk('local')->delete($meetingNote->signature_path);
        }

        $meetingNote->delete();

        return response()->json([
            'message' => 'Draft notulen berhasil dihapus.',
        ]);
    }
}
