{{-- # [FRONTEND] Komponen sidebar navigasi utama: logo, menu eksplorasi, artikel, menu admin, profil, & logout --}}
@php($user = auth()->user())
<div class="flex h-full min-h-0 flex-col bg-white p-4">
    <div class="flex h-24 shrink-0 items-center justify-between">
        <a href="{{ route('homepage') }}" aria-label="{{ __('Anufish - Beranda') }}"
            class="brand-logo rounded-lg focus-visible:outline-2 focus-visible:outline-anufish-teal"><img
                src="{{ asset('images/anufish-logo.png') }}" alt="Anufish" width="475" height="488"></a>
        {{ $slot }}
    </div>
    <nav aria-label="{{ __('Navigasi utama') }}" class="min-h-0 flex-1 overflow-y-auto py-4">
        <h2 class="mb-2 px-3 text-xs font-medium text-anufish-muted">{{ __('Eksplorasi') }}</h2>
        <ul class="space-y-1">
            <x-navigation.item icon="home" :href="route('homepage')"
                :active="request()->routeIs('homepage')">{{ __('Beranda') }}</x-navigation.item>
            <x-navigation.item icon="fish" :href="route('fish.index')"
                :active="request()->routeIs('fish.*')">{{ __('Jelajahi Ikan') }}</x-navigation.item>
            <x-navigation.item
            icon="article"
            :href="route('artikel-publik.index')"
            :active="request()->routeIs('artikel-publik.*')"
            >
    {{ __('Artikel') }}
</x-navigation.item>
        </ul>
        <h2 class="mb-2 mt-6 px-3 text-xs font-medium text-anufish-muted">{{ __('Ruang saya') }}</h2>
        <ul class="space-y-1">
            <x-navigation.item
            icon="scan"
            :href="route('scan.index')"
            :active="request()->routeIs('scan.index')"
            >
            {{ __('Scan Ikan') }}
            </x-navigation.item>
            <x-navigation.item
            icon="history"
            :href="route('scan.history.index')"
            :active="request()->routeIs('scan.history.*')">
            {{ __('Riwayat Scan') }}
            </x-navigation.item>
           <x-navigation.item
            icon="edit"
            :href="route('artikel-saya.index')"
            :active="request()->routeIs('artikel-saya.*')"
            >
            {{ __('Artikel Saya') }}
            </x-navigation.item>
        </ul>
        @if ($user->isAdmin())
            <h2 class="mb-2 mt-6 px-3 text-xs font-semibold text-anufish-muted">Admin</h2>
            <ul>
                <x-navigation.item icon="grid" :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')">{{ __('Dashboard Admin') }}</x-navigation.item>
                <x-navigation.item icon="users" :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">{{ __('admin_users.list_title') }}</x-navigation.item>
                <x-navigation.item
                    icon="article"
                    :href="route('admin.artikel.index')"
                    :active="request()->routeIs('admin.artikel.*')">
                    {{ __('article.admin_moderation.list_title') }}
                </x-navigation.item>

            </ul>
        @endif
    </nav>
    <div class="shrink-0 space-y-2 pt-3">
        <a href="{{ route('profile.show') }}" @if (request()->routeIs('profile.*')) aria-current="page" @endif
            class="flex min-h-11 items-center gap-3 rounded-lg border border-anufish-border p-3 hover:bg-anufish-pale focus-visible:outline-2 focus-visible:outline-anufish-teal">
            <span data-image-fallback
                class="relative flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-anufish-teal text-sm font-semibold text-white"
                aria-hidden="true">
                <span data-fallback-placeholder>{{ mb_strtoupper(mb_substr($user->name, 0, 2)) }}</span>
                @if ($sidebarPhotoUrl = $user->profilePhotoUrl())
                    <img data-fallback-image data-sidebar-photo src="{{ $sidebarPhotoUrl }}" alt=""
                        width="40" height="40" class="absolute inset-0 size-full object-cover">
                @endif
            </span>
            <span class="min-w-0"><span
                    class="block truncate text-sm font-semibold text-anufish-navy">{{ $user->name }}</span><span
                    class="block text-xs text-anufish-muted">{{ $user->role === 'admin' ? 'Administrator' : __('Pengguna aktif') }}</span></span>
        </a>
        <form method="POST" action="{{ route('logout') }}">@csrf
            <button type="submit"
                class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold text-anufish-muted hover:bg-anufish-pale hover:text-anufish-navy focus-visible:outline-2 focus-visible:outline-anufish-teal"><x-navigation.icon
                    name="logout" /> {{ __('Keluar') }}</button>
        </form>
    </div>
</div>
