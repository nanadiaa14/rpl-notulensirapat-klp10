<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\Transcript;
use App\Services\TranscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TranscriptController extends Controller
{
    // Menampilkan transcript berdasarkan meeting_id
    public function show(Meeting $meeting)
    {
        $transcript = $meeting->transcript;

        if (! $transcript) {
            return response()->json(['message' => 'Transcript belum tersedia.'], 404);
        }

        return response()->json([
            'message' => 'Transcript berhasil diambil.',
            'data' => $transcript,
        ]);
    }

    // Membuat transcript baru
    public function store(Request $request, Meeting $meeting)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        if ($meeting->transcript) {
            return response()->json(['message' => 'Meeting ini sudah memiliki transcript.'], 409);
        }

        $validated = $request->validate([
            'raw_text' => 'required|string',
            'normalized_text' => 'nullable|string',
            'segments' => 'nullable|array',
            'segments.*.start' => 'nullable|numeric|min:0',
            'segments.*.end' => 'nullable|numeric|min:0',
            'segments.*.text' => 'nullable|string',
            'processing_status' => 'nullable|in:pending,processing,completed,failed',
        ]);

        $validated['meeting_id'] = $meeting->id;

        $validated['processing_status'] = $validated['processing_status'] ?? 'pending';

        $transcript = Transcript::create($validated);

        return response()->json([
            'message' => 'Transcript berhasil disimpan.',
            'data' => $transcript,
        ], 201);
    }

    // Memperbarui transcript
    public function update(Request $request, Meeting $meeting, Transcript $transcript)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        if ($transcript->meeting_id != $meeting->id) {
            return response()->json(['message' => 'Transcript tidak sesuai dengan meeting.'], 404);
        }

        $validated = $request->validate([
            'raw_text' => 'sometimes|required|string',
            'normalized_text' => 'nullable|string',
            'segments' => 'nullable|array',
            'segments.*.start' => 'nullable|numeric|min:0',
            'segments.*.end' => 'nullable|numeric|min:0',
            'segments.*.text' => 'nullable|string',
            'processing_status' => 'sometimes|required|in:pending,processing,completed,failed',
        ]);

        $transcript->update($validated);

        return response()->json([
            'message' => 'Transcript berhasil diperbarui.',
            'data' => $transcript->fresh(),
        ]);
    }

    // Menghapus transcript
    public function destroy(Meeting $meeting, Transcript $transcript)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        if ($transcript->meeting_id != $meeting->id) {
            return response()->json(['message' => 'Transcript tidak sesuai dengan meeting.'], 404);
        }

        $transcript->delete();

        return response()->json([
            'message' => 'Transcript berhasil dihapus.',
        ]);
    }

    public function generate(Request $request, Meeting $meeting, TranscriptionService $service): JsonResponse
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        if (! $meeting->audio_path || ! Storage::disk('local')->exists($meeting->audio_path)) {
            return response()->json(['message' => 'Audio rapat belum diunggah.'], 422);
        }

        if (! $service->isConfigured()) {
            return response()->json([
                'message' => 'Layanan transkripsi AI belum dikonfigurasi. Isi GEMINI_API_KEY atau OPENAI_API_KEY pada file .env.',
            ], 422);
        }

        $validated = $request->validate([
            'overwrite_summary' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $service->transcribeAndSummarize(
                $meeting,
                (bool) ($validated['overwrite_summary'] ?? false)
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => [
                    'transcript' => $meeting->transcript()->first(),
                ],
            ], 502);
        }

        return response()->json([
            'message' => 'Transkripsi dan draf notulensi berhasil dibuat.',
            'data' => $result,
        ]);
    }
}
