// # [FRONTEND] Penanganan fallback saat foto pada halaman riwayat scan gagal dimuat

// # Inisialisasi listener error pada semua elemen gambar bertanda [data-history-image]
export function initHistoryImages() {
    document.querySelectorAll('[data-history-image]').forEach((image) => {
        // # Sembunyikan tag <img> rusak dan tampilkan pesan fallback error di wadah foto
        const failed = () => {
            image.hidden = true;
            const message = image.closest('[data-history-photo]')?.querySelector('[data-history-image-error]');
            if (message) message.hidden = false;
        };
        // # Pasang event listener sekali pakai bila pemuatan gambar gagal
        image.addEventListener('error', failed, {once: true});
        // # Tangani kasus gambar yang sudah terlanjur gagal dimuat sebelum script dijalankan
        if (image.complete && image.naturalWidth === 0) failed();
    });
}
