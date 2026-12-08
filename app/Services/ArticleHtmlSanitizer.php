<?php

# [BACKEND] Service sanitasi HTML konten artikel berbasis Symfony HtmlSanitizer untuk mencegah XSS

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class ArticleHtmlSanitizer
{
    # Instance sanitizer dengan whitelist tag dan atribut aman
    private HtmlSanitizer $sanitizer;

    # Konfigurasi aturan keamanan HTML: hanya izinkan protokol http/https dan tag pemformatan aman
    public function __construct()
    {
        # Batasi skema tautan/media hanya http/https, tolak URL relatif, dan batasi panjang input 200 KB
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https'])
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeLinks(false)
            ->allowRelativeMedias(false)
            ->withMaxInputLength(200000);
        # Izinkan tag pemformatan teks dasar tanpa atribut berbahaya (onload, onclick, style, dll.)
        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'h2', 'h3', 'pre', 'code'] as $tag) {
            $config = $config->allowElement($tag);
        }
        # Izinkan tag <a> (paksa rel="noopener noreferrer") serta <img> dengan atribut src/alt/title saja
        $config = $config->allowElement('a', ['href', 'title'])->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->allowElement('img', ['src', 'alt', 'title']);
        $this->sanitizer = new HtmlSanitizer($config);
    }

    # Bersihkan string HTML dari elemen/script berbahaya lalu rapikan spasi ujung
    public function sanitize(string $html): string
    {
        return trim($this->sanitizer->sanitize($html));
    }

    # Cek apakah konten HTML masih memiliki teks terbaca (bukan sekadar tag kosong atau karakter spasi tak terlihat)
    public function hasText(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\p{Z}\s\x{200B}\x{FEFF}]+/u', '', $text) !== '';
    }
}
