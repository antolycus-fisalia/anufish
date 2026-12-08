// # [FRONTEND] Kumpulan utilitas interaksi UI umum: navigasi, password toggle, form loading, profil, dan fallback gambar

// # Ubah visibilitas indikator state form (idle/loading) dan nonaktifkan tombol submit saat memproses
function setFormState(scope, state) {
    scope.querySelectorAll('[data-form-state]').forEach((element) => {
        element.hidden = element.dataset.formState !== state;
    });

    scope.querySelectorAll('[data-submit-button]').forEach((button) => {
        button.disabled = state !== 'idle';
    });
}

// # Sembunyikan gambar kartu yang gagal dimuat dan tampilkan elemen placeholder sebagai pengganti
export function initImageFallbacks() {
    document.querySelectorAll('[data-fish-card-image], [data-fallback-image]').forEach((image) => {
        const showPlaceholder = () => {
            image.hidden = true;

            image
                .closest('[data-fish-card-media], [data-image-fallback]')
                .querySelector('[data-fish-card-placeholder], [data-fallback-placeholder]')
                .hidden = false;
        };

        image.addEventListener('error', showPlaceholder);

        if (image.complete && !image.naturalWidth) {
            showPlaceholder();
        }
    });
}

// # Inisialisasi skip-to-content aksesibilitas dan drawer dialog navigasi responsif (mobile/desktop)
export function initNavigation() {
    document.querySelectorAll('[data-navigation-shell]').forEach((shell) => {
        // # Fokuskan langsung ke #main-content saat tautan aksesibilitas "Lewati ke konten" diklik
        shell
            .querySelector('a[href="#main-content"]')
            .addEventListener('click', (event) => {
                event.preventDefault();

                shell
                    .querySelector('#main-content')
                    .focus({ preventScroll: true });
            });

        // # Kontrol buka/tutup modal sidebar pada layar kecil
        const dialog = shell.querySelector('[data-navigation-dialog]');
        const opener = shell.querySelector('[data-navigation-open]');

        opener.addEventListener('click', () => {
            dialog.showModal();
        });

        shell
            .querySelector('[data-navigation-close]')
            .addEventListener('click', () => {
                dialog.close();
            });

        // # Tutup drawer saat backdrop diklik atau link navigasi dipilih, lalu kembalikan fokus ke tombol buka
        dialog.addEventListener('click', (event) => {
            if (
                event.target === dialog ||
                event.target.closest('a')
            ) {
                dialog.close();
            }
        });

        dialog.addEventListener('close', () => {
            opener.focus();
        });

        // # Otomatis tutup drawer mobile jika jendela diperlebar ke ukuran desktop (>= 1024px)
        window.addEventListener('resize', () => {
            if (
                window.innerWidth >= 1024 &&
                dialog.open
            ) {
                dialog.close();
            }
        });
    });
}

// # Aktifkan tombol lihat/sembunyikan kata sandi beserta atribut ARIA dan ikon mata
export function initPasswordFields() {
    document.querySelectorAll('[data-password-field]').forEach((field) => {
        const input = field.querySelector('input');
        const button = field.querySelector('[data-password-toggle]');

        button.addEventListener('click', () => {
            const visible = input.type === 'password';

            input.type = visible ? 'text' : 'password';

            button.setAttribute(
                'aria-pressed',
                String(visible)
            );

            button.setAttribute(
                'aria-label',
                visible
                    ? button.dataset.hideLabel
                    : button.dataset.showLabel
            );

            button.querySelector('[data-password-eye]').hidden = visible;
            button.querySelector('[data-password-eye-off]').hidden = !visible;
        });
    });
}

// # Tampilkan status loading saat form/tautan pencarian dikirim dan pulihkan state saat tombol Back ditekan (bfcache)
export function initForms() {
    document.querySelectorAll('[data-submit-form]').forEach((form) => {
        const scope = form.closest('[data-search-scope]') ?? form;

        form.addEventListener('submit', () => {
            setFormState(
                scope,
                form.dataset.submitForm
            );
        });

        scope.querySelectorAll('[data-search-link]').forEach((link) => {
            link.addEventListener('click', (event) => {
                if (
                    event.button === 0 &&
                    !event.ctrlKey &&
                    !event.metaKey &&
                    !event.shiftKey &&
                    !event.altKey
                ) {
                    setFormState(
                        scope,
                        'loading'
                    );
                }
            });
        });

        window.addEventListener('pageshow', () => {
            setFormState(
                scope,
                'idle'
            );
        });
    });
}

// # Arahkan fokus keyboard otomatis ke input pertama yang gagal validasi server (aria-invalid="true")
export function initInvalidFieldFocus() {
    const invalidField = document.querySelector(
        '[aria-invalid="true"]:not([disabled])'
    );

    if (!invalidField) {
        return;
    }

    invalidField.focus();
}

// # Kelola preview foto profil instan sebelum diunggah dan fallback inisial bila foto rusak
export function initProfile() {
    document.querySelectorAll('[data-profile-form]').forEach((form) => {
        let previewUrl;

        const input = form.querySelector('[name="profile_photo"]');
        const preview = form.querySelector('[data-profile-preview]');
        const original = form.querySelector('[data-profile-original]');
        const photo = form.querySelector('[data-profile-photo]');

        // # Sembunyikan foto profil lama bila gagal dimuat agar fallback inisial nama tampil
        if (photo) {
            const showInitials = () => {
                photo.hidden = true;
            };

            photo.addEventListener(
                'error',
                showInitials
            );

            if (
                photo.complete &&
                !photo.naturalWidth
            ) {
                showInitials();
            }
        }

        // # Kembalikan foto lama bila file gambar preview gagal dirender
        preview.addEventListener('error', () => {
            preview.hidden = true;
            original.hidden = false;
        });

        // # Bebaskan object URL preview sebelumnya agar tidak bocor memori
        const clearPreview = () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }

            previewUrl = null;
        };

        // # Tampilkan preview foto profil baru dari input file
        const updatePreview = () => {
            clearPreview();

            const file = input.files?.[0];

            preview.hidden = !file;
            original.hidden = Boolean(file);

            if (file) {
                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
            } else {
                preview.removeAttribute('src');
            }
        };

        // # Pasang event perubahan file serta sinkronisasi lifecycle pageshow/pagehide
        input.addEventListener(
            'change',
            updatePreview
        );

        window.addEventListener(
            'pageshow',
            updatePreview
        );

        window.addEventListener(
            'pagehide',
            clearPreview
        );
    });
}
