<?php

# [BACKEND] Controller admin untuk menampilkan form edit dan memperbarui nama/email pengguna beserta audit log

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminUpdateUserRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminUserEditController extends Controller
{
    # Tampilkan halaman form edit pengguna (Web) atau data nama & email user (JSON)
    public function edit(Request $request, User $user): JsonResponse|View
    {
        if (! $request->expectsJson()) {
            return view('pages.admin.users.edit', compact('user'));
        }

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    # Simpan perubahan nama/email pengguna dalam transaksi DB dan catat audit log tanpa data sensitif
    public function update(
        AdminUpdateUserRequest $request,
        User $user
    ): JsonResponse|RedirectResponse {
        # Ambil hanya kolom name & email yang lolos validasi dan catat field mana saja yang berubah
        $data = $request->safe()->only([
            'name',
            'email',
        ]);

        $changedFields = [];

        if ($user->name !== $data['name']) {
            $changedFields[] = 'name';
        }

        if ($user->email !== $data['email']) {
            $changedFields[] = 'email';
        }

        # Jalankan pembaruan dalam transaksi database
        try {
            DB::transaction(function () use ($user, $data) {
                $user->fill($data);
                if (! $user->save()) {
                    throw new \RuntimeException('User update was not persisted.');
                }
            });
        } catch (Throwable $e) {
            # Catat kegagalan hanya dengan ID aktor, ID target, dan kelas exception (cegah kebocoran PII/email di log)
            Log::error('admin.user.update_failed', [
                'actor_id' => $request->user()->id,
                'target_id' => $user->id,
                'exception_type' => get_class($e),
            ]);

            if (! $request->expectsJson()) {
                return back()->withInput($data)->withErrors(['update' => __('admin_users.update_failed')]);
            }

            return response()->json([
                'message' => __('admin_users.update_failed'),
            ], 500);
        }

        # Catat jejak audit perubahan field yang dilakukan admin
        Log::info('admin.user.updated', [
            'actor_id' => $request->user()->id,
            'target_id' => $user->id,
            'changed_fields' => $changedFields,
        ]);

        # Redirect kembali ke halaman edit (Web) atau balas JSON sukses (API)
        if (! $request->expectsJson()) {
            return to_route('admin.users.edit', $user)->with('success', __('admin_users.updated'));
        }

        return response()->json([
            'message' => __('admin_users.updated'),
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }
}
