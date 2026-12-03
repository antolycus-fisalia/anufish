<?php

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\RiwayatScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityReportRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_cover_pages_redirects_and_errors(): void
    {
        foreach (['/login' => 200, '/profile' => 302, '/does-not-exist' => 404] as $url => $status) {
            $response = $this->get($url)
                ->assertStatus($status)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeaderMissing('X-Powered-By');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("script-src-attr 'none'", $response->headers->get('Content-Security-Policy'));
        }
    }

    public function test_hsts_is_only_sent_over_https_and_vite_nonce_changes(): void
    {
        $first = $this->get('https://localhost/login')
            ->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $nonce = Vite::cspNonce();
        $this->assertStringContainsString("'nonce-{$nonce}'", $first->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('nonce="'.$nonce.'"', $first->getContent());
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->assertNotSame($nonce, Vite::cspNonce());
    }

    public function test_session_cookie_is_httponly_but_csrf_cookie_remains_readable(): void
    {
        config(['session.secure' => true]);
        $response = $this->get('https://localhost/login');
        $session = $response->getCookie(config('session.cookie'));
        $this->assertTrue($session->isHttpOnly());
        $this->assertTrue($session->isSecure());
        $this->assertSame('lax', $session->getSameSite());
        $this->assertFalse($response->getCookie('XSRF-TOKEN')->isHttpOnly());
    }

    public function test_profile_upload_is_displayed_in_sidebar_and_replaced_after_update(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['first.png', 'second.webp'] as $name) {
            $old = $user->fresh()->profile_photo_path;
            $this->put('/profile', [
                'name' => $user->name, 'email' => $user->email,
                'profile_photo' => UploadedFile::fake()->image($name, 80, 80),
            ])->assertSessionHasNoErrors();
            $path = $user->fresh()->profile_photo_path;
            $this->get('/')->assertOk()->assertSee('data-sidebar-photo', false)
                ->assertSee(Storage::disk('public')->url($path), false);
            if ($old) {
                Storage::disk('public')->assertMissing($old);
            }
        }
    }

    public function test_admin_can_preview_uploaded_article_image_but_regular_user_cannot(): void
    {
        Storage::fake('public');
        $author = User::factory()->create();
        $this->actingAs($author)->post('/artikel', [
            'judul' => 'Gambar moderasi', 'kategori' => 'Ikan', 'isi' => '<p>Konten ikan</p>',
            'gambar' => UploadedFile::fake()->image('fish.png', 80, 80),
        ])->assertCreated();
        $article = Artikel::firstOrFail();
        $url = '/admin/artikel/'.$article->id;
        $this->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get($url)
            ->assertOk()->assertSee('data-moderation-image', false)
            ->assertSee(Storage::disk('public')->url($article->gambar), false);
    }

    public function test_sql_syntax_is_stored_as_data_and_cannot_bypass_login(): void
    {
        $name = "ZAP' OR 1=1 --";
        $this->post('/register', [
            'name' => $name, 'email' => 'safe@example.test',
            'password' => 'safe-password-123', 'password_confirmation' => 'safe-password-123',
        ])->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['name' => $name, 'email' => 'safe@example.test']);
        $this->post('/login', ['email' => 'safe@example.test', 'password' => "' OR 1=1 --"])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_stored_image_paths_cannot_escape_upload_directories(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $user = User::factory()->create(['profile_photo_path' => 'profile-photos/../private.png']);
        $this->assertNull($user->profilePhotoUrl());
        Storage::disk('local')->put('secret.png', 'private file');
        $history = RiwayatScan::create([
            'user_id' => $user->id, 'operation_id' => (string) Str::uuid(),
            'image_hash' => hash('sha256', 'private file'), 'image_path' => 'scans/../secret.png',
            'candidates' => [],
        ]);
        $this->actingAs($user)->get('/scan/history/'.$history->id.'/image')
            ->assertNotFound()->assertDontSee('private file');
    }

    public function test_real_csrf_middleware_rejects_invalid_token(): void
    {
        // Laravel bypasses CSRF in the testing environment; exercise the actual check.
        $this->app->instance('env', 'security-check');
        $this->post('/register', [
            '_token' => 'invalid-token', 'name' => 'Rejected', 'email' => 'rejected@example.test',
            'password' => 'safe-password-123', 'password_confirmation' => 'safe-password-123',
        ])->assertStatus(419);
        $this->assertDatabaseCount('users', 0);
    }
}
