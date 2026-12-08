// # [FRONTEND] Penyesuaian skala & tinggi otomatis kartu form login/registrasi agar pas di layar tanpa scroll

export function initAuthLayout() {
    const area = document.querySelector('.guest-form-area');
    if (!area) return;
    const frame = area.querySelector('.guest-form-fit');
    const card = frame.querySelector('article');
    const shell = document.querySelector('.guest-shell');

    // # Hitung faktor skala (<= 1) agar kartu form tetap muat di area viewport yang tersedia
    function fitAuthForm() {
        const styles = getComputedStyle(area);
        const availableHeight = area.clientHeight - parseFloat(styles.paddingTop) - parseFloat(styles.paddingBottom);
        const scale = Math.min(1, frame.clientWidth / card.offsetWidth, Math.max(0, availableHeight) / card.offsetHeight);
        frame.style.setProperty('--auth-scale', scale);
        frame.style.height = `${card.offsetHeight * scale}px`;
    }

    // # Sinkronkan tinggi container utama dengan visualViewport (termasuk saat keyboard mobile muncul)
    function syncViewport() {
        shell.style.height = `${window.visualViewport?.height ?? window.innerHeight}px`;
        fitAuthForm();
    }

    // # Pantau perubahan ukuran elemen, resize jendela, dan kesiapan web font
    const observer = new ResizeObserver(fitAuthForm);
    observer.observe(area);
    observer.observe(card);
    window.addEventListener('resize', syncViewport);
    window.visualViewport?.addEventListener('resize', syncViewport);
    document.fonts.ready.then(fitAuthForm);
    syncViewport();
}
