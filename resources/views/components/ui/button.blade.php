{{-- # [FRONTEND] Komponen tombol aksi utama reusable dengan kelas dasar `primary-action` --}}
@props([
    'type' => 'button',
])

<button type="{{ $type }}" {{ $attributes->class('primary-action') }}>
    {{ $slot }}
</button>
