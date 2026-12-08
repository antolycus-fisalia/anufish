{{-- # [FRONTEND] Komponen perender konten HTML artikel yang melewati ArticleHtmlSanitizer (aman dari XSS) --}}
@props(['html'])
{!! app(\App\Services\ArticleHtmlSanitizer::class)->sanitize((string) $html) !!}
