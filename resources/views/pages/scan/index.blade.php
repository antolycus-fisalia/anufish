{{-- # [FRONTEND] Halaman utama fitur Scan Ikan untuk upload foto atau pemotretan kamera --}}
{{-- # Menggunakan layout utama pengguna yang sudah login --}}
@extends('layouts.authenticated')

{{-- # Judul tab browser untuk halaman Scan Ikan --}}
@section('title', __('Scan Ikan - Anufish'))

{{-- # Konten utama halaman scan yang dirender ke dalam layout --}}
@section('page-content')
    <div class="scan-page">
        {{-- # Bagian header judul dan petunjuk singkat cara scan ikan --}}
        <header class="scan-header">
            <h1 class="page-title">
                {{ __('Scan Ikan') }}
            </h1>

            <p>
                {{ __('Ambil atau unggah foto ikan untuk memulai proses identifikasi.') }}
            </p>
        </header>

        {{-- # Komponen Blade panel upload, kamera langsung, preview foto, dan hasil identifikasi --}}
        <x-scan.upload-panel />
    </div>
@endsection
