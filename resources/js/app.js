// # [FRONTEND] Entry point JavaScript utama aplikasi Anufish (bundle oleh Vite)

// # Import Alpine.js dan seluruh modul interaksi UI per fitur
import Alpine from 'alpinejs';
import {
    initNavigation,
    initPasswordFields,
    initForms,
    initProfile,
    initImageFallbacks,
    initInvalidFieldFocus,
} from './ui.js';
import { initFishDetails } from './fish-detail.js';
import { initAuthLayout } from './auth-layout.js';
import { scanUpload } from './scan.js';
import { initHistoryImages } from './scan-history.js';
import { initArticleList } from './article-list.js';
import { initArticleForm } from './article-form.js';
import { initModerationNotifications } from './article-notifications.js';
import './admin-article-moderation.js';

// # Ekspos Alpine secara global dan daftarkan komponen Alpine `scanUpload`
window.Alpine = Alpine;
Alpine.data('scanUpload', scanUpload);

// # Jalankan inisialisasi seluruh modul interaksi DOM aplikasi
initNavigation();
initPasswordFields();
initForms();
initProfile();
initFishDetails();
initAuthLayout();
initImageFallbacks();
initInvalidFieldFocus();
initHistoryImages();
initArticleList();
initArticleForm();
initModerationNotifications();

// # Mulai runtime reaktif Alpine.js setelah seluruh komponen terdaftar
Alpine.start();
