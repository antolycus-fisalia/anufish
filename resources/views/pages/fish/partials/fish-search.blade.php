{{-- # [FRONTEND] Partial hasil pencarian spesies ikan: form cari, skeleton loading, state error/empty/idle, & grid kartu --}}
@php
    $fishes = $fishes ?? [];
    $error = $error ?? null;
    $pagination = $pagination ?? null;
    $query = request('q');
    $hasQuery = request()->filled('q');
@endphp

<div data-search-scope>
    {{-- # Komponen form input pencarian dan skeleton animasi saat request sedang memuat --}}
    <x-fish.search-form :query="$query" />

    <x-fish.loading-skeleton />

    {{-- # Konten utama hasil pencarian (error, daftar kartu spesies, hasil kosong, atau prompt awal) --}}
    <div data-form-state="idle">
       @if ($error)
        <x-ui.state
            state="failure"
            :title="__('Gagal mengambil data ikan')"
            :message="$error"
        >
            <a href="{{ request()->fullUrl() }}" class="primary-action">
                {{ __('Coba lagi') }}
            </a>
        </x-ui.state>
        @elseif (count($fishes) > 0)
            <div class="mb-4">
                <h2 class="text-lg font-bold text-anufish-navy">
                    {{ __('Hasil Pencarian') }}
                </h2>
                <p class="mt-2 text-sm text-anufish-muted">{{ count($fishes) }}
                    {{ __('spesies ditampilkan · Sumber: iNaturalist') }}</p>

                @if ($hasQuery)
                    <p class="mt-1 text-sm text-anufish-muted">
                        {{ __('Hasil untuk') }}

                        <span class="font-semibold text-anufish-navy">
                            “<bdi>{{ $query }}</bdi>”
                        </span>
                    </p>
                @endif
            </div>

            {{-- # Grid responsif kartu spesies ikan hasil pencarian iNaturalist --}}
            <div class="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($fishes as $fish)
                    <x-fish.fish-card :fish="$fish" />
                @endforeach
            </div>

            <aside
                class="mt-6 rounded-2xl border border-anufish-border bg-anufish-pale p-4 text-sm leading-[22px] text-anufish-teal">
                <h3 class="font-semibold">{{ __('Data tidak selalu lengkap') }}</h3>
                <p class="mt-2">
                    {{ __('Nama dan bahasa mengikuti data iNaturalist. Sebagian spesies belum memiliki nama umum atau taksonomi yang lengkap.') }}
                </p>
            </aside>
        @elseif ($hasQuery)
            <x-ui.state
                state="empty"
                :title="__('Ikan tidak ditemukan')"
                :message="__('Tidak ada hasil di halaman ini untuk') . ' “' . $query . '”. ' . __('Coba nama ilmiah, nama dalam bahasa lain, atau halaman berikutnya jika tersedia.')"
            />
        @else
            <x-ui.state
        state="idle"
        :title="__('Cari ikan favorit Anda')"
        :message="__('Masukkan nama ikan pada kolom pencarian untuk melihat informasi yang tersedia.')"
         />
        @endif

        {{-- # Navigasi paginasi hasil pencarian bila tersedia halaman tambahan --}}
        @if ($pagination)
            <x-fish.pagination :pagination="$pagination" :query="$query" />
        @endif
    </div>
</div>
