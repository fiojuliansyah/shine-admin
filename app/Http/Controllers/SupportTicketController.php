<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Services\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Support Ticket: admin melaporkan masalah/permintaan dengan screenshot.
 * - Semua admin (view-desktop): buat tiket, lihat tiket sendiri, beri komentar.
 * - App Administrator (gate manage-support-tickets): lihat semua tiket & ubah status progress / status bug.
 */
class SupportTicketController extends Controller
{
    public function index(Request $request)
    {
        $canManage = Gate::allows('manage-support-tickets');

        $tickets = SupportTicket::with('user:id,name')
            ->withCount('attachments')
            ->when(! $canManage, fn ($q) => $q->where('user_id', Auth::id()))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('bug_status'), fn ($q) => $q->where('bug_status', $request->bug_status))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->category))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('code', 'like', '%' . $request->q . '%')
                ->orWhere('title', 'like', '%' . $request->q . '%')))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $summary = SupportTicket::query()
            ->when(! $canManage, fn ($q) => $q->where('user_id', Auth::id()))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.support-tickets.index', compact('tickets', 'summary', 'canManage'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'description' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:' . SupportTicket::MAX_ATTACHMENTS],
            'attachments.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'title.required' => 'Judul tiket wajib diisi.',
            'description.required' => 'Deskripsi / keterangan wajib diisi.',
            'attachments.max' => 'Maksimal ' . SupportTicket::MAX_ATTACHMENTS . ' foto per tiket.',
            'attachments.*.image' => 'Lampiran harus berupa gambar.',
            'attachments.*.mimes' => 'Foto harus JPG, PNG, atau WebP.',
            'attachments.*.max' => 'Ukuran setiap foto maksimal 5 MB.',
        ]);

        $uploaded = [];
        try {
            // Upload dulu; bila ada yang gagal, file yang sudah terunggah dihapus lagi.
            foreach ($request->file('attachments', []) as $file) {
                $result = FileStorage::upload($file, 'support-tickets');
                $uploaded[] = $result + ['original_name' => $file->getClientOriginalName()];
            }

            $ticket = DB::transaction(function () use ($data, $uploaded) {
                $ticket = SupportTicket::create([
                    'code' => SupportTicket::nextCode(),
                    'user_id' => Auth::id(),
                    'title' => $data['title'],
                    'category' => $data['category'],
                    'description' => $data['description'],
                    'status' => 'new',
                    'bug_status' => 'unverified',
                ]);

                foreach ($uploaded as $file) {
                    $ticket->attachments()->create([
                        'file_path' => $file['path'],
                        'file_url' => $file['url'],
                        'original_name' => $file['original_name'],
                    ]);
                }

                $ticket->updates()->create([
                    'user_id' => Auth::id(),
                    'note' => 'Tiket dibuat.',
                    'status_to' => 'new',
                    'bug_status_to' => 'unverified',
                ]);

                return $ticket;
            });
        } catch (\Throwable $e) {
            foreach ($uploaded as $file) {
                FileStorage::delete($file['path']);
            }
            Log::error('Gagal membuat support ticket: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Tiket gagal dibuat: ' . ($e instanceof \InvalidArgumentException ? $e->getMessage() : 'silakan coba lagi.'));
        }

        return redirect()->route('support-tickets.show', $ticket)
            ->with('success', "Tiket {$ticket->code} berhasil dibuat. Tim akan segera menindaklanjuti.");
    }

    public function show(SupportTicket $supportTicket)
    {
        $this->authorizeView($supportTicket);

        $supportTicket->load(['user:id,name,email', 'attachments', 'updates.user:id,name']);

        return view('admin.support-tickets.show', [
            'ticket' => $supportTicket,
            'canManage' => Gate::allows('manage-support-tickets'),
        ]);
    }

    /** Komentar (pelapor & pengelola) + ubah status (khusus pengelola). */
    public function update(Request $request, SupportTicket $supportTicket)
    {
        $this->authorizeView($supportTicket);
        $canManage = Gate::allows('manage-support-tickets');

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:3000'],
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
            'bug_status' => ['nullable', Rule::in(array_keys(SupportTicket::BUG_STATUSES))],
        ]);

        $newStatus = $canManage ? ($data['status'] ?? $supportTicket->status) : $supportTicket->status;
        $newBug = $canManage ? ($data['bug_status'] ?? $supportTicket->bug_status) : $supportTicket->bug_status;
        $statusChanged = $newStatus !== $supportTicket->status;
        $bugChanged = $newBug !== $supportTicket->bug_status;

        if (! $statusChanged && ! $bugChanged && blank($data['note'] ?? null)) {
            return back()->with('warning', 'Tidak ada perubahan. Isi komentar atau ubah status.');
        }

        // Pelapor menambah info saat tiket "Menunggu Info" -> kembali ke Diproses
        if (! $canManage && $supportTicket->status === 'waiting' && filled($data['note'] ?? null)) {
            $newStatus = 'in_progress';
            $statusChanged = true;
        }

        DB::transaction(function () use ($supportTicket, $data, $newStatus, $newBug, $statusChanged, $bugChanged) {
            $supportTicket->updates()->create([
                'user_id' => Auth::id(),
                'note' => $data['note'] ?? null,
                'status_from' => $statusChanged ? $supportTicket->status : null,
                'status_to' => $statusChanged ? $newStatus : null,
                'bug_status_from' => $bugChanged ? $supportTicket->bug_status : null,
                'bug_status_to' => $bugChanged ? $newBug : null,
            ]);

            $supportTicket->update([
                'status' => $newStatus,
                'bug_status' => $newBug,
                'resolved_at' => in_array($newStatus, ['resolved', 'closed'], true)
                    ? ($supportTicket->resolved_at ?? now())
                    : null,
            ]);
        });

        return back()->with('success', 'Tiket ' . $supportTicket->code . ' diperbarui.');
    }

    /** Foto lampiran (privat) lewat aplikasi; dipakai modal pratinjau. */
    public function attachment(Request $request, SupportTicketAttachment $attachment)
    {
        $this->authorizeView($attachment->ticket);

        abort_unless(FileStorage::disk()->exists($attachment->file_path), 404);

        return FileStorage::disk()->response(
            $attachment->file_path,
            $attachment->original_name ?: basename($attachment->file_path),
            ['Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff'],
            $request->boolean('download') ? 'attachment' : 'inline'
        );
    }

    private function authorizeView(?SupportTicket $ticket): void
    {
        abort_unless($ticket && (Gate::allows('manage-support-tickets') || (int) $ticket->user_id === (int) Auth::id()), 404);
    }
}
