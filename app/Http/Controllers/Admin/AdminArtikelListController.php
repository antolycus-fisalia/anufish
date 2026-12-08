<?php

# [BACKEND] Controller admin untuk melihat antrean daftar dan detail artikel guna proses moderasi

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminArtikelListController extends Controller
{
    # Jumlah artikel yang ditampilkan per halaman pada panel moderasi admin
    private const PER_PAGE = 10;

    # Tampilkan daftar artikel yang difilter berdasarkan status (bawaan: menunggu) dengan paginasi
    public function index(Request $request): View|RedirectResponse|JsonResponse
    {
        # Validasi query filter status & halaman; default ke status `menunggu`
        $listQuery = $this->listQuery($request);
        $status = $listQuery['status'] ?? 'menunggu';

        # Ambil daftar artikel beserta nama penulis, urutkan dari yang terbaru
        $articles = Artikel::query()
            ->with('user:id,name')
            ->when(
                $status !== '',
                fn ($query) => $query->where('status', $status)
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->appends($listQuery);

        # Kembalikan JSON untuk klien API
        if ($request->expectsJson()) {
            return response()->json($articles);
        }

        # Jika nomor halaman di URL melebihi halaman terakhir yang ada, arahkan ke halaman terakhir
        if ($articles->currentPage() > $articles->lastPage()) {
            return to_route('admin.artikel.index', [...$listQuery, 'page' => $articles->lastPage()]);
        }

        # Render halaman Blade daftar moderasi artikel
        return view('pages.admin.article.index', [
            'articles' => $articles,
            'listQuery' => $listQuery,
            'status' => $status,
        ]);
    }

    # Tampilkan detail satu artikel beserta moderation_revision untuk tombol aksi moderasi admin
    public function show(Request $request, Artikel $artikel): View|JsonResponse
    {
        $artikel->load('user:id,name');

        # Sertakan moderation_revision pada respons JSON agar client API bisa mengirimnya saat approve/reject
        if ($request->expectsJson()) {
            return response()->json(['data' => $artikel->makeVisible('moderation_revision')]);
        }

        return view('pages.admin.article.show', [
            'article' => $artikel,
            'listUrl' => route('admin.artikel.index', $this->listQuery($request)),
            'moderationRevision' => $artikel->moderation_revision,
        ]);
    }

    # Validasi parameter query filter status (menunggu/disetujui/ditolak/kosong) dan nomor halaman
    private function listQuery(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'status' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in([
                    'menunggu',
                    'disetujui',
                    'ditolak',
                ]),
            ],
            'page' => [
                'sometimes',
                'integer',
                'min:1',
            ],
        ]);

        # Jika query tidak valid, lempar ValidationException yang mengarahkan balik ke daftar default
        if ($validator->fails()) {
            throw (new ValidationException($validator))
                ->redirectTo(route('admin.artikel.index'));
        }

        $query = $validator->validated();

        # Pertahankan nilai status kosong (`status=`) sebagai penanda filter "Semua Status" di URL
        if (array_key_exists('status', $query)) {
            $query['status'] ??= '';
        }

        return $query;
    }
}
