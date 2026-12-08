{{-- # [FRONTEND] Halaman Beranda (homepage) setelah login: hero scan, pintasan fitur, & sorotan artikel --}}
@extends('layouts.authenticated')
@section('title', __('Beranda - Anufish'))

@section('page-content')
    <div class="home-content">
        {{-- # Header judul dan deskripsi singkat beranda --}}
        <header>
            <h1 class="page-title">{{ __('Beranda') }}</h1>
            <p class="home-introduction">{{ __('Temukan ikan, kenali cirinya, dan pahami habitatnya.') }}</p>
        </header>

        {{-- # Seksi hero utama: ajakan mulai scan ikan AI, link jelajah ikan, dan ilustrasi ikan badut --}}
        <section class="home-hero" aria-labelledby="hero-title">
            <div class="home-hero-copy">
                <p class="home-eyebrow">{{ __('Eksplorasi bersama ANUFISH') }}</p>
                <h2 id="hero-title" class="hero-title">{{ __('Kenali ikan.') }}<br>{{ __('Pahami habitatnya.') }}</h2>
                <p class="home-hero-description">
                    {{ __('Dari foto pertama hingga informasi spesies. Temukan nama ikan dan pelajari lebih jauh dengan bantuan AI serta data iNaturalist.') }}
                </p>
                <div class="home-scan-action">
                    <a href="{{ route('scan.index') }}" class="btn btn-primary primary-action">
                        {{ __('Mulai scan ikan') }}
                    </a>
                </div>
                <a href="{{ route('fish.index') }}" class="home-text-link">{{ __('Jelajahi semua ikan') }} <span
                        aria-hidden="true">→</span></a>
            </div>
            <figure class="home-hero-media">
                <img src="{{ asset('images/clownfish.jpg') }}"
                    alt="{{ __('Ikan badut Amphiprion ocellaris di antara anemon') }}" width="416" height="264"
                    fetchpriority="high">
                <figcaption>{{ __('Ikan badut') }} · <span class="italic">Amphiprion ocellaris</span>
                    <span class="home-photo-credit"><a
                            href="https://commons.wikimedia.org/wiki/File:Amphiprion_ocellaris_(Clown_anemonefish)_Nemo.jpg">{{ __('Foto: Nick Hobgood') }}</a>
                        · <a href="https://creativecommons.org/licenses/by-sa/3.0/">CC BY-SA 3.0</a></span>
                </figcaption>
            </figure>
        </section>

        {{-- # Grid 3 kartu pintasan cepat: Jelajahi Ikan, Riwayat Scan, dan Artikel Komunitas --}}
        <section class="home-shortcuts" aria-label="{{ __('Pintasan eksplorasi') }}">
            <x-home.shortcut icon="fish" :title="__('Cari informasi ikan')" :description="__('Nama, taksonomi, dan sumber spesies.')" :href="route('fish.index')" />
            <x-home.shortcut icon="history" :title="__('Lanjutkan pengamatan')" :description="__('Buka kembali hasil scan milikmu.')" :href="route('scan.history.index')" />
            <x-home.shortcut icon="article" :title="__('Baca dan bagikan')" :description="__('Belajar dari tulisan komunitas.')" :href="route('artikel-publik.index')" />
        </section>

        {{-- # Seksi sorotan artikel komunitas terbaru yang sudah disetujui (atau fallback bila kosong) --}}
        <section aria-labelledby="home-reading-title" class="home-reading">
            <header class="home-section-heading">
                <h2 id="home-reading-title">{{ __('Bacaan untukmu') }}</h2>
            </header>
            <div class="home-reading-empty">
                <span class="home-reading-icon" aria-hidden="true"><x-navigation.icon name="article" /></span>
                <div class="min-w-0 break-words">
                    @if ($latestArticle)
                        <h3>{{ $latestArticle->judul }}</h3>
                        <p>{{ $latestArticle->kategori }}</p>
                        <a href="{{ route('artikel-publik.index') }}" class="home-text-link">{{ __('Lihat semua artikel') }} <span
                                aria-hidden="true">→</span></a>
                    @else
                        <h3>{{ __('Belum ada artikel untuk ditampilkan') }}</h3>
                        <p>{{ __('Artikel komunitas akan hadir di sini. Sementara itu, jelajahi informasi spesies dari iNaturalist.') }}</p>
                        <a href="{{ route('fish.index') }}" class="home-text-link">{{ __('Jelajahi Ikan') }} <span
                                aria-hidden="true">→</span></a>
                    @endif
                </div>
            </div>
        </section>
    </div>
@endsection
