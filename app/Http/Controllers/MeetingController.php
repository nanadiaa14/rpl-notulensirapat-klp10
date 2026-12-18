<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\GeminiNotulensiService;
use App\Services\TranscriptionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MeetingController extends Controller
{
    public function create(GeminiNotulensiService $geminiService, TranscriptionService $transcriptionService)
    {
        $userId = auth()->id();

        $total = Meeting::milik($userId)->count();
        $selesai = Meeting::milik($userId)
            ->whereHas('meetingNote', fn ($q) => $q->where('status', 'finalized'))
            ->count();

        $drafts = Meeting::with(['meetingNote', 'transcript', 'notulis'])
            ->milik($userId)
            ->whereDoesntHave('meetingNote', fn ($q) => $q->where('status', 'finalized'))
            ->latest()
            ->limit(10)
            ->get();

        return view('notulensi.dashboard', [
            'stats' => [
                'total' => $total,
                'selesai' => $selesai,
                'draft' => $total - $selesai,
            ],
            'drafts' => $drafts,
            'aiConfigured' => $geminiService->isConfigured() || $transcriptionService->isConfigured(),
        ]);
    }

    // Menampilkan seluruh meeting
    public function index()
    {
        $meetings = Meeting::with(['creator', 'notulis'])
            ->milik(auth()->id())
            ->latest()
            ->get();

        return response()->json([
            'message' => 'Daftar meeting berhasil diambil.',
            'data' => $meetings,
        ]);
    }

    // Membuat meeting baru
    public function store(Request $request)
    {
        $request->merge(['topics' => $this->cleanTopics($request->input('topics'))]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'meeting_leader' => ['required', 'string', 'max:255'],
            'notulis_name' => ['required', 'string', 'max:255'],
            'notulis_id' => ['nullable', 'integer', 'exists:users,id'],

            'topics' => ['required', 'array', 'min:1', 'max:20'],
            'topics.*' => ['required', 'string', 'max:500'],
        ], [
            'title.required' => 'Judul rapat wajib diisi.',
            'location.required' => 'Lokasi rapat wajib diisi.',
            'meeting_leader.required' => 'Pemimpin rapat wajib diisi.',
            'notulis_name.required' => 'Nama notulis wajib diisi.',
            'topics.required' => 'Daftar poin inti pembahasan wajib diisi.',
            'topics.min' => 'Tambahkan minimal satu poin inti pembahasan.',
            'topics.*.required' => 'Setiap poin pembahasan wajib diisi.',
        ]);

        $validated['created_by'] = auth()->id();
        $validated['notulis_id'] = $validated['notulis_id'] ?? auth()->id();

        $meeting = Meeting::create($validated);

        return response()->json([
            'message' => 'Meeting berhasil dibuat.',
            'data' => $meeting->load('notulis'),
        ], 201);
    }

    // Menampilkan detail sebuah meeting
    public function show(Meeting $meeting)
    {
        $meeting->load([
            'creator:id,name',
            'notulis:id,name',
            'transcript',
            'meetingNote',
        ]);

        return response()->json([
            'message' => 'Detail meeting berhasil diambil.',
            'data' => $meeting,
        ]);
    }

    // Memperbarui data meeting
    public function update(Request $request, Meeting $meeting)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        if ($request->has('topics')) {
            $request->merge(['topics' => $this->cleanTopics($request->input('topics'))]);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
            'meeting_leader' => ['sometimes', 'required', 'string', 'max:255'],
            'notulis_name' => ['sometimes', 'required', 'string', 'max:255'],
            'notulis_id' => ['sometimes', 'required', 'integer', 'exists:users,id'],

            'topics' => ['sometimes', 'required', 'array', 'min:1', 'max:20'],
            'topics.*' => ['required', 'string', 'max:500'],

            'meeting_date' => ['sometimes', 'nullable', 'date'],
            'time_start' => ['sometimes', 'required_with:time_end', 'date_format:H:i,H:i:s'],
            'time_end' => ['sometimes', 'required_with:time_start', 'date_format:H:i,H:i:s', 'different:time_start'],
        ], [
            'title.required' => 'Judul rapat wajib diisi.',
            'location.required' => 'Lokasi rapat wajib diisi.',
            'meeting_leader.required' => 'Pemimpin rapat wajib diisi.',
            'notulis_name.required' => 'Nama notulis wajib diisi.',
            'topics.required' => 'Daftar poin inti pembahasan wajib diisi.',
            'topics.min' => 'Tambahkan minimal satu poin inti pembahasan.',
            'topics.*.required' => 'Setiap poin pembahasan wajib diisi.',
        ]);

        if (array_key_exists('meeting_date', $validated) || array_key_exists('time_start', $validated)) {
            $base = $validated['meeting_date'] ?? $meeting->meeting_date;
            $time = $validated['time_start'] ?? $meeting->time_start;

            if ($base && $time) {
                $validated['meeting_date'] = Carbon::parse($base)->setTimeFromTimeString($time);
            }
        }

        $meeting->update($validated);

        return response()->json([
            'message' => 'Meeting berhasil diperbarui.',
            'data' => $meeting->fresh(),
        ]);
    }

    // Upload audio meeting
    public function uploadAudio(Request $request, Meeting $meeting, GeminiNotulensiService $geminiService)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        $validated = $request->validate([
            'audio' => ['required', 'file', 'mimes:mp3,wav,m4a,mp4,aac,ogg,webm', 'max:102400'],
            'source' => ['required', 'in:record,upload'],

            // jalur rekam: waktu dari jam perangkat saat rekaman mulai dan berhenti
            'recorded_start_at' => ['required_if:source,record', 'date'],
            'recorded_end_at' => ['required_if:source,record', 'date', 'after:recorded_start_at'],

            // jalur upload: diisi manual oleh user
            'meeting_date' => ['required_if:source,upload', 'date'],
            'time_start' => ['required_if:source,upload', 'date_format:H:i'],
            'time_end' => ['required_if:source,upload', 'date_format:H:i', 'different:time_start'],

            'audio_duration' => ['nullable', 'integer', 'min:1'],
            'auto_transcribe' => ['nullable', 'boolean'],
        ]);

        $tz = config('app.timezone');

        if ($validated['source'] === 'record') {
            $start = Carbon::parse($validated['recorded_start_at'])->timezone($tz);
            $end = Carbon::parse($validated['recorded_end_at'])->timezone($tz);
        } else {
            $date = Carbon::parse($validated['meeting_date'], $tz)->format('Y-m-d');
            $start = Carbon::parse($date.' '.$validated['time_start'], $tz);
            $end = Carbon::parse($date.' '.$validated['time_end'], $tz);
            if ($end->lessThanOrEqualTo($start)) {
                $end->addDay();
            }
        }

        // durasi audio dari frontend (timer rekaman); kalau kosong, pakai selisih jam
        $duration = $validated['audio_duration'] ?? max(1, $end->getTimestamp() - $start->getTimestamp());

        if ($meeting->audio_path && Storage::disk('local')->exists($meeting->audio_path)) {
            Storage::disk('local')->delete($meeting->audio_path);
        }

        $audioPath = $request->file('audio')->store('meetings/'.$meeting->id.'/audio', 'local');

        $meeting->update([
            'audio_path' => $audioPath,
            'audio_duration' => $duration,
            'meeting_date' => $start,
            'time_start' => $start->format('H:i'),
            'time_end' => $end->format('H:i'),
        ]);

        $responsePayload = [
            'message' => 'Audio meeting berhasil diunggah.',
            'data' => $meeting->fresh(),
        ];

        if ($request->boolean('auto_transcribe') && $geminiService->isConfigured()) {
            try {
                $aiResult = $geminiService->processMeetingAudio($meeting->fresh(), true);
                $responsePayload['message'] = 'Audio berhasil diunggah dan notulensi AI berhasil dibuat.';
                $responsePayload['ai_processed'] = true;
                $responsePayload['transcript'] = $aiResult['transcript'];
                $responsePayload['meeting_note'] = $aiResult['meeting_note'];
                $responsePayload['data'] = $meeting->fresh();
            } catch (RuntimeException $e) {
                $responsePayload['ai_processed'] = false;
                $responsePayload['ai_error'] = $e->getMessage();
            }
        }

        return response()->json($responsePayload);
    }

    public function audio(Meeting $meeting)
    {
        abort_unless(
            $meeting->audio_path && Storage::disk('local')->exists($meeting->audio_path),
            404,
            'File audio tidak ditemukan.'
        );

        return Storage::disk('local')->response($meeting->audio_path);
    }

    // Menghapus audio meeting.
    public function deleteAudio(Meeting $meeting)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat diubah.'], 422);
        }

        if (! $meeting->audio_path) {
            return response()->json([
                'message' => 'Meeting belum memiliki file audio.',
            ], 404);
        }

        if (Storage::disk('local')->exists($meeting->audio_path)) {
            Storage::disk('local')->delete($meeting->audio_path);
        }

        $meeting->update([
            'audio_path' => null,
            'audio_duration' => null,
        ]);

        return response()->json([
            'message' => 'Audio meeting berhasil dihapus.',
        ]);
    }

    // Menghapus meeting.
    public function destroy(Meeting $meeting)
    {
        if ($meeting->isFinalized()) {
            return response()->json(['message' => 'Meeting yang notulennya sudah difinalisasi tidak dapat dihapus.'], 422);
        }

        $meeting->delete();
        Storage::disk('local')->deleteDirectory('meetings/'.$meeting->id);

        return response()->json(['message' => 'Meeting berhasil dihapus.']);
    }

    public function archive(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'in:finalized,draft'],
            'tanggal' => ['nullable', 'date'],
            'pimpinan' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
        ]);

        $status = $request->input('status', 'finalized');

        $query = Meeting::with($status === 'draft' ? ['notulis', 'meetingNote', 'transcript'] : ['notulis', 'meetingNote'])
            ->milik(auth()->id());

        if ($status === 'draft') {
            $query->whereDoesntHave('meetingNote', fn ($q) => $q->where('status', 'finalized'));
        } else {
            $query->whereHas('meetingNote', fn ($q) => $q->where('status', 'finalized'));
        }

        $meetings = $query
            ->when($request->filled('tanggal'), fn ($q) => $q->whereDate('meeting_date', $request->input('tanggal')))
            ->when($request->filled('pimpinan'), fn ($q) => $q->whereRaw("meeting_leader LIKE ? ESCAPE '!'", ['%'.$this->escapeLike((string) $request->input('pimpinan')).'%']))
            ->when($request->filled('q'), function ($q) use ($request) {
                $keyword = '%'.$this->escapeLike((string) $request->input('q')).'%';
                $q->where(fn ($w) => $w->whereRaw("title LIKE ? ESCAPE '!'", [$keyword])->orWhereRaw("topics LIKE ? ESCAPE '!'", [$keyword]));
            })
            ->when(
                $status === 'draft',
                fn ($q) => $q->latest('created_at'),
                fn ($q) => $q->latest('meeting_date')
            )
            ->paginate(10)
            ->withQueryString();

        return view('notulensi.riwayat', [
            'meetings' => $meetings,
            'status' => $status,
        ]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    private function cleanTopics(mixed $topics): array
    {
        return collect(is_array($topics) ? $topics : [])
            ->map(fn ($topic) => trim((string) $topic))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
