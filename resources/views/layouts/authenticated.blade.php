{{-- # [FRONTEND] Layout utama pengguna terautentikasi: sidebar desktop, drawer mobile, topbar breadcrumb, & konten --}}
@extends('layouts.app')

@section('document-class', 'h-dvh overflow-clip')
@section('body-class', 'h-dvh min-h-0 overflow-clip')

@section('content')
    <div
        data-navigation-shell
        class="flex h-dvh overflow-hidden bg-gray-50"
    >
        {{-- # Tautan aksesibilitas keyboard untuk langsung melompat ke konten utama --}}
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:p-3"
        >
            {{ __('Lewati ke konten') }}
        </a>

        {{-- # Sidebar navigasi tetap pada layar desktop (>= lg) --}}
        <aside class="hidden h-full w-64 shrink-0 border-r border-anufish-border/50 lg:block">
            <x-navigation.sidebar />
        </aside>

        {{-- # Modal drawer navigasi responsif untuk layar mobile/tablet --}}
        <dialog
            data-navigation-dialog
            aria-label="{{ __('Menu navigasi') }}"
            class="m-0 h-dvh max-h-dvh w-72 max-w-full border-0 p-0 backdrop:bg-anufish-navy/40"
        >
            <x-navigation.sidebar>
                <button
                    type="button"
                    data-navigation-close
                    aria-label="{{ __('Tutup navigasi') }}"
                    class="flex size-11 items-center justify-center rounded-lg text-anufish-navy hover:bg-anufish-pale focus-visible:outline-2 focus-visible:outline-anufish-teal"
                >
                    <x-navigation.icon name="close" />
                </button>
            </x-navigation.sidebar>
        </dialog>

        {{-- # Area utama kanan: header topbar (tombol menu, breadcrumb, nama profil, ganti bahasa) & konten --}}
        <div class="flex min-h-0 min-w-0 flex-1 flex-col">
            <header
                class="flex h-16 shrink-0 items-center gap-3 border-b border-anufish-border/50 bg-white px-4 sm:px-6 lg:px-8"
            >
                <button
                    data-navigation-open
                    type="button"
                    aria-label="{{ __('Buka navigasi') }}"
                    aria-haspopup="dialog"
                    class="flex size-11 items-center justify-center rounded-lg text-anufish-navy hover:bg-white focus-visible:outline-2 focus-visible:outline-anufish-teal lg:hidden"
                >
                    <x-navigation.icon name="menu" />
                </button>

                <p class="min-w-0 flex-1 truncate text-sm text-anufish-muted">
                    <span class="hidden sm:inline">
                        {{ __('Ruang eksplorasi / ') }}
                    </span>


                {{-- # Tentukan teks breadcrumb aktif secara dinamis berdasarkan nama rute Laravel saat ini --}}
                @php
                    $breadcrumb = match (true) {
                        request()->routeIs('admin.users.index') => __('admin_users.list_title'),
                        request()->routeIs('admin.users.show') => __('admin_users.detail_title'),
                        request()->routeIs('admin.users.edit', 'admin.users.update') => __('admin_users.edit_title'),
                        request()->routeIs('admin.artikel.index') => __('article.admin_moderation.list_title'),
                        request()->routeIs('admin.artikel.show') => __('article.admin_moderation.detail_title'),
                        request()->routeIs('admin.dashboard') => __('Dashboard Admin'),
                        request()->routeIs('artikel-saya.create') => __('Buat Artikel'),
                        request()->routeIs('artikel-saya.edit') => __('Edit Artikel'),
                        request()->routeIs('artikel-saya.index') => __('Artikel Saya'),
                        request()->routeIs('artikel-publik.*') => __('article.public.title'),
                        request()->routeIs('fish.show') => __('Detail Ikan'),
                        request()->routeIs('profile.*') => __('Profil Saya'),
                        request()->routeIs('scan.history.*') => __('Riwayat Scan'),
                        request()->routeIs('scan.*') => __('Scan Ikan'),
                        request()->routeIs('fish.*') => __('Jelajahi Ikan'),
                        default => __('Beranda'),
                    };
                @endphp


                    {{ $breadcrumb }}
                </p>

                {{-- # Tautan profil pengguna aktif dan tombol pengganti bahasa (ID/EN) --}}
                <a
                    href="{{ route('profile.show') }}"
                    class="inline-flex min-h-11 max-w-40 items-center rounded-lg text-sm font-semibold text-anufish-navy hover:text-anufish-teal focus-visible:outline-2 focus-visible:outline-anufish-teal"
                >
                    <span class="truncate">
                        {{ auth()->user()->name }}
                    </span>
                </a>

                <x-language-switch />
            </header>

            {{-- # Area konten utama yang bisa di-scroll untuk merender section `page-content` --}}
            <main
                id="main-content"
                tabindex="-1"
                class="min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-anufish-teal"
            >
                <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:p-8">
                    @yield('page-content')
                </div>
            </main>
        </div>
    </div>
@endsection
