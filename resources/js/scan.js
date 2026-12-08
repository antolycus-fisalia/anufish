// # [FRONTEND] Komponen Alpine.js fitur Scan Ikan: kamera, upload file, kirim ke backend 9Router, & referensi iNaturalist

// # Daftar format gambar yang diizinkan dan batas ukuran maksimal file (5 MB)
const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_IMAGE_SIZE = 5 * 1024 * 1024;

// # Factory state & method komponen Alpine.js `scanUpload`
export function scanUpload() {
    // # Referensi internal tab detail yang dibuka sementara dan stream kamera aktif
    let pendingDetailTab = null;
    let cameraStream = null;

    return {
        // # Grup state pemilihan file, preview gambar, dan metadata riwayat scan
        previewUrl: null,
        selectedFileName: '',
        selectedFile: null,
        hasFile: false,
        operationId: null,
        historyId: null,
        historyUrl: null,
        errorMessage: '',
        processing: false,

        // # Grup state kamera langsung (status, pesan bantuan, error, dan counter generasi anti-race-condition)
        cameraStatus: 'idle',
        cameraNotice: '',
        cameraError: '',
        cameraGeneration: 0,

        // # Counter generasi untuk membatalkan hasil proses async lama bila ada aksi baru
        selectionGeneration: 0,
        uploadGeneration: 0,

        // # Grup state hasil identifikasi kandidat spesies dari AI
        resultStatus: 'idle',
        candidates: [],
        selectedCandidateIndex: null,

        // # Grup state pencocokan referensi spesies ke iNaturalist
        reference: null,
        referenceStatus: 'idle',
        referenceImageFailed: false,
        referenceOptions: [],
        referenceError: '',
        referenceGeneration: 0,

        // # Status pembukaan tab detail ikan dan pesan error hasil scan
        detailTabStatus: 'idle',
        resultError: '',

        // # Minta izin dan buka stream kamera belakang (atau fallback ke kamera native di perangkat sentuh)
        async openCamera() {
            // # Abaikan klik jika sedang memproses scan atau kamera tidak dalam status idle
            if (this.processing || this.cameraStatus !== 'idle') {
                return;
            }

            // # Ambil kamus pesan UI dari atribut data-* dan bersihkan error sebelumnya
            const messages = this.$refs.fileInput.closest('[data-scan]').dataset;
            this.cameraError = '';
            this.errorMessage = '';

            // # Jika browser tidak mendukung getUserMedia, gunakan fallback input capture native pada HP/tablet
            if (!navigator.mediaDevices?.getUserMedia) {
                const input = this.$refs.cameraInput;
                if (navigator.maxTouchPoints > 0 && input && 'capture' in input) {
                    this.cameraNotice = messages.cameraNative;
                    input.value = '';
                    input.click();
                } else {
                    this.cameraError = window.isSecureContext
                        ? messages.cameraUnsupported
                        : messages.cameraInsecure;
                }
                return;
            }

            // # Naikkan generasi kamera dan tampilkan status permintaan izin kamera
            const generation = ++this.cameraGeneration;
            this.cameraStatus = 'requesting';
            this.cameraNotice = messages.cameraPermission;

            // # Buka stream video kamera belakang dan tampilkan ke elemen <video>
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false,
                });
                // # Hentikan stream jika user sudah menutup kamera sebelum izin selesai
                if (generation !== this.cameraGeneration) {
                    stream.getTracks().forEach((track) => track.stop());
                    return;
                }

                cameraStream = stream;
                const video = this.$refs.cameraVideo;
                video.srcObject = stream;
                await video.play();
                if (generation !== this.cameraGeneration) {
                    return;
                }
                this.cameraStatus = 'ready';
                this.cameraNotice = messages.cameraReady;
            } catch (error) {
                // # Petakan nama error WebRTC kamera ke pesan yang mudah dipahami pengguna
                if (generation !== this.cameraGeneration) {
                    return;
                }
                this.stopCamera();
                const errors = {
                    NotAllowedError: messages.cameraDenied,
                    SecurityError: messages.cameraDenied,
                    NotFoundError: messages.cameraMissing,
                    NotReadableError: messages.cameraBusy,
                    AbortError: messages.cameraBusy,
                };
                this.cameraError = errors[error.name] || messages.cameraFailed;
            }
        },

        // # Matikan seluruh track kamera aktif, bersihkan elemen <video>, dan reset status kamera
        stopCamera() {
            this.cameraGeneration += 1;
            cameraStream?.getTracks().forEach((track) => track.stop());
            cameraStream = null;
            const video = this.$refs?.cameraVideo;
            if (video) {
                video.srcObject = null;
            }
            this.cameraStatus = 'idle';
            this.cameraNotice = '';
        },

        // # Tangkap satu frame dari video kamera ke <canvas>, kompres JPEG (maks 1600px), lalu proses sebagai file
        async capturePhoto() {
            if (this.cameraStatus !== 'ready') {
                return;
            }
            const video = this.$refs.cameraVideo;
            const messages = this.$refs.fileInput.closest('[data-scan]').dataset;
            if (!video.videoWidth || !video.videoHeight) {
                this.cameraError = messages.cameraFailed;
                return;
            }

            this.cameraStatus = 'capturing';
            this.cameraError = '';
            const generation = this.cameraGeneration;
            try {
                // # Gambar ulang frame video ke kanvas terukur lalu konversi ke Blob JPEG kualitas 90%
                const canvas = document.createElement('canvas');
                const scale = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
                canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
                canvas.height = Math.max(1, Math.round(video.videoHeight * scale));
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
                if (generation !== this.cameraGeneration) {
                    return;
                }
                if (!blob) {
                    throw new Error('Camera frame could not be encoded');
                }
                // # Bungkus Blob menjadi objek File lalu teruskan ke handler pemilihan file standar
                const photo = new File([blob], `fish-${Date.now()}.jpg`, { type: 'image/jpeg' });
                this.stopCamera();
                this.$refs.fileInput.value = '';
                await this.handleFile({ target: this.$refs.fileInput }, photo);
            } catch {
                if (generation === this.cameraGeneration) {
                    this.cameraStatus = 'ready';
                    this.cameraError = messages.cameraFailed;
                }
            }
        },

        // # Tutup kamera bila aktif lalu buka dialog pemilih file perangkat
        openUpload() {
            this.stopCamera();
            this.cameraError = '';
            const input = this.$refs.fileInput;

            input.value = '';
            input.click();
        },

        // # Validasi format, ukuran, serta keutuhan decode gambar sebelum menampilkan preview
        async handleFile(event, capturedFile = null) {
            const input = event.target;
            const file = capturedFile ?? input.files?.[0];
            if (!file) {
                return;
            }
            this.stopCamera();
            this.cameraError = '';
            // # Naikkan generasi pemilihan agar hasil decode file lama tidak menimpa file terbaru
            const generation = ++this.selectionGeneration;

            this.resetResult();

            // # Cek kecocokan tipe MIME dan batas ukuran 5 MB
            const root = input.closest('[data-scan]');
            const validationError = this.validateFile(file, root);

            if (validationError) {
                this.rejectFile(input, validationError);
                return;
            }

            this.resetSelection();
            this.errorMessage = '';

            // # Uji apakah file benar-benar gambar yang bisa didecode browser sebelum disimpan ke state preview
            const imageUrl = URL.createObjectURL(file);
            const imageIsValid = await this.canDecodeImage(imageUrl);

            if (generation !== this.selectionGeneration) {
                URL.revokeObjectURL(imageUrl);
                return;
            }

            if (!imageIsValid) {
                URL.revokeObjectURL(imageUrl);

                this.rejectFile(
                    input,
                    root?.dataset.errorImage ?? ''
                );

                return;
            }

            // # Simpan URL preview dan metadata file siap kirim
            this.previewUrl = imageUrl;
            this.selectedFileName = file.name;
            this.selectedFile = file;
            this.hasFile = true;
        },

        // # Cek apakah tipe MIME file dan ukurannya memenuhi ketentuan upload
        validateFile(file, root) {
            if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
                return root?.dataset.errorFormat ?? '';
            }

            if (file.size > MAX_IMAGE_SIZE) {
                return root?.dataset.errorSize ?? '';
            }

            return null;
        },

        // # Pastikan URL gambar bisa dimuat oleh elemen Image dengan dimensi > 0 piksel
        canDecodeImage(imageUrl) {
            return new Promise((resolve) => {
                const image = new Image();

                image.onload = () => {
                    resolve(
                        image.naturalWidth > 0 &&
                        image.naturalHeight > 0
                    );
                };

                image.onerror = () => {
                    resolve(false);
                };

                image.src = imageUrl;
            });
        },

        // # Tolak file tidak valid: reset state pilihan, kosongkan input, dan tampilkan pesan error
        rejectFile(input, message) {
            this.resetSelection();

            input.value = '';
            this.errorMessage = message;
        },

        // # Reset pilihan file aktif beserta operation_id dan object URL preview-nya
        resetSelection() {
            this.operationId = null;
            this.clearPreviewUrl();

            this.selectedFileName = '';
            this.selectedFile = null;
            this.hasFile = false;
        },

        // # Bersihkan seluruh state hasil identifikasi, kandidat, referensi, dan batalkan request async lama
        resetResult() {
            this.historyId = null;
            this.historyUrl = null;
            // # Batalkan response upload lama yang mungkin masih berjalan
            this.uploadGeneration += 1;
            this.processing = false;

            this.closePendingDetailTab();

            this.detailTabStatus = 'idle';

            this.referenceGeneration += 1;

            this.resultStatus = 'idle';
            this.candidates = [];
            this.selectedCandidateIndex = null;

            this.reference = null;
            this.referenceStatus = 'idle';
            this.referenceImageFailed = false;
            this.referenceOptions = [];
            this.referenceError = '';

            this.resultError = '';
        },

        // # Ubah skor kepercayaan model AI (0..1) menjadi teks persentase bulat (mis. 87%)
        formatConfidence(confidence) {
            if (
                confidence === null ||
                confidence === undefined ||
                !Number.isFinite(Number(confidence))
            ) {
                return '';
            }

            return `${Math.round(Number(confidence) * 100)}%`;
        },

        // # Pilih satu kandidat hasil AI, minta referensi iNaturalist ke backend, dan buka detail bila cocok
        async selectCandidate(index) {
            // # Validasi indeks kandidat dan cegah request ganda pada kandidat yang sedang dimuat
            if (
                !Number.isInteger(index) ||
                index < 0 ||
                index >= this.candidates.length
            ) {
                return;
            }

            if (
                this.referenceStatus === 'loading' &&
                this.selectedCandidateIndex === index
            ) {
                return;
            }

            // # Buka tab loading lebih awal dalam event klik user agar tidak diblokir popup blocker browser
            this.prepareDetailTab();

            this.selectedCandidateIndex = index;

            const generation = ++this.referenceGeneration;

            this.referenceImageFailed = false;

            const candidate = this.candidates[index];

            // # Atur state UI ke mode loading sambil membersihkan referensi lama
            this.reference = null;
            this.referenceOptions = [];
            this.referenceError = '';
            this.referenceStatus = 'loading';
            this.resultStatus = 'partial';

            const root = this.$refs.fileInput.closest('[data-scan]');

            try {
                // # Panggil POST /scan/history/{id}/reference bila tersimpan di riwayat, atau GET /scan/reference
                const query = new URLSearchParams({
                    scientific_name: candidate.scientific_name,
                });

                const response = await fetch(
                    this.historyId
                        ? `/scan/history/${this.historyId}/reference`
                        : `${root?.dataset.referenceUrl ?? '/scan/reference'}?${query}`,
                    {
                        ...(this.historyId ? {
                            method: 'POST',
                            body: JSON.stringify({candidate_index: index}),
                        } : {}),
                        headers: {
                            Accept: 'application/json',
                            ...(this.historyId ? {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                            } : {}),
                        },
                    }
                );

                const payload = await response.json();

                // # Abaikan respons lama jika pengguna sudah memilih kandidat lain
                if (generation !== this.referenceGeneration) {
                    return;
                }

                // # Tangani status HTTP gagal (429 rate limit, 401 sesi habis, atau error server)
                if (!response.ok) {
                    const message =
                        response.status === 429
                            ? root?.dataset.referenceRateLimit
                            : response.status === 401
                                ? root?.dataset.referenceSession
                                : payload.message;

                    throw new Error(
                        message ||
                        root?.dataset.referenceFailure ||
                        'Referensi iNaturalist gagal diambil.'
                    );
                }

                // # Pastikan status pencocokan dari backend termasuk nilai yang dikenali
                if (
                    ![
                        'matched',
                        'ambiguous',
                        'unavailable',
                    ].includes(payload.data?.match_status)
                ) {
                    throw new Error(
                        root?.dataset.referenceFailure ||
                        'Respons referensi tidak valid.'
                    );
                }

                // # Gabungkan data referensi ke kandidat terpilih lalu arahkan tab ke halaman detail ikan bila matched
                Object.assign(candidate, payload.data);

                this.applyReference(candidate);

                if (this.referenceStatus === 'ready') {
                    this.openFishDetail(
                        this.reference.taxon_id
                    );
                } else {
                    this.closePendingDetailTab();
                }
            } catch (error) {
                // # Tangani error jaringan, parsing JSON, atau error backend dan tutup tab loading sementara
                if (generation !== this.referenceGeneration) {
                    return;
                }

                this.closePendingDetailTab();

                this.referenceStatus = 'unavailable';
                this.resultStatus = 'partial';

                this.referenceError =
                    error instanceof TypeError
                        ? (
                            root?.dataset.referenceNetwork ||
                            'Koneksi ke server gagal. Periksa koneksi lalu coba lagi.'
                        )
                        : error instanceof SyntaxError
                            ? (
                                root?.dataset.referenceFailure ||
                                'Respons referensi tidak valid. Silakan coba lagi.'
                            )
                            : (
                                error instanceof Error
                                    ? error.message
                                    : root?.dataset.referenceFailure
                            );
            }
        },

        // # Terapkan status hasil pencocokan referensi (matched / ambiguous / unavailable) ke state UI
        applyReference(candidate) {
            this.referenceOptions =
                candidate.reference_options ?? [];

            this.reference =
                candidate.match_status === 'matched'
                    ? candidate.reference
                    : null;

            this.referenceError =
                candidate.reference_error ?? '';

            this.referenceStatus =
                this.reference
                    ? 'ready'
                    : candidate.match_status === 'ambiguous'
                        ? 'ambiguous'
                        : 'unavailable';

            this.resultStatus =
                this.reference
                    ? 'success'
                    : this.referenceStatus === 'ambiguous'
                        ? 'ambiguous'
                        : 'partial';
        },

        // # Pilih satu opsi referensi spesifik saat hasil pencocokan iNaturalist bersifat ambigu
        selectReference(taxonId) {
            const option = this.referenceOptions.find(
                (reference) =>
                    reference.taxon_id === taxonId
            );

            if (
                !option ||
                this.selectedCandidateIndex === null
            ) {
                return;
            }

            this.prepareDetailTab();

            this.reference = option;
            this.referenceStatus = 'ready';
            this.referenceImageFailed = false;
            this.resultStatus = 'success';

            this.openFishDetail(taxonId);
        },

        // # Arahkan tab detail sementara ke halaman ensiklopedia /fish/taxa/{taxonId}
        openFishDetail(taxonId) {
            if (
                !Number.isSafeInteger(taxonId) ||
                taxonId < 1
            ) {
                return;
            }

            const root =
                this.$refs.fileInput.closest('[data-scan]');

            const template =
                root?.dataset.fishDetailUrl ??
                '/fish/taxa/__TAXON_ID__';

            if (
                pendingDetailTab &&
                !pendingDetailTab.closed
            ) {
                pendingDetailTab.location.replace(
                    template.replace(
                        '__TAXON_ID__',
                        String(taxonId)
                    )
                );

                pendingDetailTab = null;
                this.detailTabStatus = 'opened';
            } else {
                pendingDetailTab = null;
                this.detailTabStatus = 'blocked';
            }
        },

        // # Buka tab baru ke halaman transisi /scan/detail-loading agar tidak terblokir popup blocker
        prepareDetailTab() {
            this.closePendingDetailTab();

            const root =
                this.$refs.fileInput.closest('[data-scan]');

            pendingDetailTab = window.open(
                root?.dataset.detailLoadingUrl ??
                    '/scan/detail-loading',
                '_blank'
            );

            if (pendingDetailTab) {
                pendingDetailTab.opener = null;
                this.detailTabStatus = 'opening';
            } else {
                this.detailTabStatus = 'blocked';
            }
        },

        // # Tutup tab loading sementara jika pencocokan gagal atau dibatalkan
        closePendingDetailTab() {
            if (
                pendingDetailTab &&
                !pendingDetailTab.closed
            ) {
                pendingDetailTab.close();
            }

            pendingDetailTab = null;
        },

        // # Reset seluruh sesi scan saat ini dan buka ulang dialog pemilihan foto baru
        chooseAnotherImage() {
            this.stopCamera();
            this.resetSelection();
            this.resetResult();

            const input = this.$refs.fileInput;

            if (!input) {
                return;
            }

            input.value = '';
            input.removeAttribute('capture');
            input.click();
        },

        // # Kirim foto ikan terpilih + operation_id ke endpoint POST /scan/upload lalu tampilkan daftar kandidat AI
        async processImage() {
            // # Cegah double click saat belum ada file, sedang memproses, atau kamera masih terbuka
            if (!this.hasFile || this.processing || this.cameraStatus !== 'idle') {
                return;
            }

            const input = this.$refs.fileInput;
            const file = this.selectedFile ?? input?.files?.[0];

            if (!file) {
                return;
            }

            const root = input.closest('[data-scan]');

            // # Ambil token CSRF Laravel dari tag <meta> untuk request POST web
            const csrfToken = document.querySelector(
                'meta[name="csrf-token"]'
            )?.content;

            this.resetResult();

            // # Buat ID generasi unik agar response request lama tidak menimpa state terbaru
            const generation = ++this.uploadGeneration;

            this.processing = true;
            this.resultStatus = 'loading';

            try {
                // # Siapkan FormData berisi file gambar dan operation_id (UUID idempotency)
                const formData = new FormData();

                formData.append(
                    'fish_image',
                    file
                );
                this.operationId ??= this.createOperationId();
                formData.append('operation_id', this.operationId);

                // # Kirim foto ke backend Laravel (/scan/upload) untuk dianalisis oleh 9Router Vision AI
                const response = await fetch(
                    '/scan/upload',
                    {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            ...(csrfToken
                                ? {
                                    'X-CSRF-TOKEN':
                                        csrfToken,
                                }
                                : {}),
                        },
                        body: formData,
                    }
                );

                const payload =
                    await response.json();

                // # Abaikan respons jika ada proses upload baru yang sudah dijalankan
                if (
                    generation !==
                    this.uploadGeneration
                ) {
                    return;
                }

                // # Lempar error jika HTTP gagal atau backend menandai success=false
                if (
                    !response.ok ||
                    payload.success === false
                ) {
                    throw new Error(
                        payload.message ||
                        root?.dataset.errorRequest ||
                        ''
                    );
                }

                // # Pastikan data kandidat berupa array; jika kosong tandai ikan tidak dikenali (unknown)
                const candidates =
                    payload.data?.candidates;

                if (!Array.isArray(candidates)) {
                    this.resultStatus = 'failure';

                    this.resultError =
                        root?.dataset.errorResult ?? '';

                    return;
                }

                this.candidates = candidates;
                this.historyId = payload.data?.history_id ?? null;
                this.historyUrl = payload.data?.history_url ?? null;

                if (candidates.length === 0) {
                    this.resultStatus = 'unknown';
                    return;
                }

                // # Tampilkan daftar kandidat spesies agar pengguna dapat memilih dan membuka detailnya
                this.resultStatus = 'ambiguous';
            } catch (error) {
                // # Abaikan error dari request lama; tampilkan pesan kegagalan hanya untuk request aktif
                if (
                    generation !==
                    this.uploadGeneration
                ) {
                    return;
                }

                this.resultStatus = 'failure';

                this.resultError =
                    error instanceof Error &&
                    error.message
                        ? error.message
                        : root?.dataset.errorRequest ?? '';
            } finally {
                // # Matikan indikator loading hanya untuk generasi request yang masih aktif
                if (
                    generation ===
                    this.uploadGeneration
                ) {
                    this.processing = false;
                }
            }
        },

        // # Bebaskan memori object URL preview gambar saat tidak lagi dipakai
        clearPreviewUrl() {
            if (!this.previewUrl) {
                return;
            }

            URL.revokeObjectURL(
                this.previewUrl
            );

            this.previewUrl = null;
        },

        // # Buat UUID v4 untuk parameter operation_id (mendukung fallback jika crypto.randomUUID tidak tersedia)
        createOperationId() {
            if (typeof crypto.randomUUID === 'function') {
                return crypto.randomUUID();
            }

            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 0x0f) | 0x40;
            bytes[8] = (bytes[8] & 0x3f) | 0x80;
            const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
            return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
        },

        // # Lifecycle cleanup Alpine.js: matikan kamera, tutup tab pending, dan batalkan seluruh proses async
        destroy() {
            this.stopCamera();
            this.closePendingDetailTab();

            // # Naikkan semua generasi agar proses async yang tersisa dianggap kedaluwarsa (stale)
            this.uploadGeneration += 1;
            this.referenceGeneration += 1;
            this.selectionGeneration += 1;

            this.processing = false;

            this.clearPreviewUrl();
        },
    };
}
