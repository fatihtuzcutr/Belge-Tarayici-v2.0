/**
 * Modals - Modal, Toast ve QR sistemleri
 */
import { bus } from '../core/EventBus.js';

// ─── Modal System ──────────────────────────────
export function initModals() {
    const customModal = document.getElementById('custom-modal');
    const modalMessage = document.getElementById('modal-message');
    const modalIcon = document.getElementById('modal-icon');
    const modalConfirmBtn = document.getElementById('modal-confirm');
    const modalCancelBtn = document.getElementById('modal-cancel');
    const modalBackdrop = customModal?.querySelector('.custom-modal-backdrop');
    let modalResolve = null;

    window.showModal = function (message, type = 'alert', icon = 'info-circle') {
        return new Promise((resolve) => {
            if (!customModal) return resolve(false);
            modalResolve = resolve;
            modalMessage.textContent = message;

            const iconClass = {
                'info-circle': 'fa-info-circle',
                'check-circle': 'fa-check-circle',
                'exclamation-triangle': 'fa-exclamation-triangle',
                'question-circle': 'fa-question-circle',
                'trash': 'fa-trash-alt'
            };
            modalIcon.innerHTML = `<i class="fas ${iconClass[icon] || 'fa-info-circle'}"></i>`;
            modalIcon.className = 'custom-modal-icon';
            if (icon === 'check-circle') modalIcon.classList.add('icon-success');
            else if (icon === 'exclamation-triangle' || icon === 'trash') modalIcon.classList.add('icon-warning');
            else if (icon === 'question-circle') modalIcon.classList.add('icon-question');

            modalCancelBtn.style.display = type === 'confirm' ? 'block' : 'none';
            customModal.classList.add('show');
        });
    };

    function closeModal(result) {
        if (!customModal) return;
        customModal.classList.remove('show');
        if (modalResolve) { modalResolve(result); modalResolve = null; }
    }

    if (modalConfirmBtn) modalConfirmBtn.addEventListener('click', () => closeModal(true));
    if (modalCancelBtn) modalCancelBtn.addEventListener('click', () => closeModal(false));
    if (modalBackdrop) modalBackdrop.addEventListener('click', () => closeModal(false));

    // ESC closes modal
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && customModal?.classList.contains('show')) closeModal(false);
    });

    window.showAlert = (msg, icon = 'info-circle') => window.showModal(msg, 'alert', icon);
    window.showConfirm = (msg, icon = 'question-circle') => window.showModal(msg, 'confirm', icon);
    window.showSuccess = (msg) => window.showModal(msg, 'alert', 'check-circle');
    window.showWarning = (msg) => window.showModal(msg, 'alert', 'exclamation-triangle');
}

// ─── Toast System ──────────────────────────────
export function initToasts() {
    window.showToast = function (message, type = 'success', duration = 2000) {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.className = 'toast-container';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        const icon = type === 'success' ? 'fa-check-circle' :
            type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle';
        toast.innerHTML = `<i class="fas ${icon}"></i><span>${message}</span>`;
        container.appendChild(toast);

        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, duration);
    };
}

// ─── QR Modal ──────────────────────────────────
export function initQrModal() {
    const qrModal = document.getElementById('qr-modal');
    const btnShowQr = document.getElementById('btn-show-qr');
    const btnCloseQr = document.getElementById('btn-close-qr');
    const qrBackdrop = qrModal?.querySelector('.qr-modal-backdrop');

    const openQr = () => {
        if (!qrModal) return;
        qrModal.classList.remove('is-hidden');
        qrModal.style.display = 'flex';
        // Focus close button for keyboard users
        btnCloseQr?.focus();
    };
    const closeQr = () => {
        if (!qrModal) return;
        qrModal.classList.add('is-hidden');
        qrModal.style.display = 'none';
        btnShowQr?.focus();
    };

    if (btnShowQr && qrModal) btnShowQr.addEventListener('click', openQr);
    if (btnCloseQr) btnCloseQr.addEventListener('click', closeQr);
    if (qrBackdrop) qrBackdrop.addEventListener('click', closeQr);

    // ESC closes QR modal
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && qrModal && !qrModal.classList.contains('is-hidden')) closeQr();
    });
}

// ─── Fullscreen ────────────────────────────────
export function initFullscreen() {
    const btn = document.getElementById('btn-fullscreen');
    let isFullscreen = false;

    function toggle() {
        if (!isFullscreen) {
            const el = document.documentElement;
            (el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen).call(el);
        } else {
            (document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen).call(document);
        }
    }

    function update() {
        isFullscreen = !!(document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement);
        if (!btn) return;
        const icon = btn.querySelector('i');
        if (isFullscreen) {
            if (icon) icon.className = 'fas fa-compress';
            btn.title = 'Tam Ekrandan Çık';
        } else {
            if (icon) icon.className = 'fas fa-expand';
            btn.title = 'Tam Ekran';
        }
    }

    if (btn) btn.addEventListener('click', toggle);
    document.addEventListener('fullscreenchange', update);
    document.addEventListener('webkitfullscreenchange', update);
    document.addEventListener('keydown', (e) => { if (e.key === 'F11') { e.preventDefault(); toggle(); } });
}

// ─── Connection Status ─────────────────────────
export function initConnectionIndicator() {
    const indicator = document.getElementById('connection-indicator');

    function setStatus(status) {
        if (!indicator) return;
        // status: 'online' | 'offline' | 'reconnecting'
        indicator.className = 'connection-dot';
        if (status === 'online') {
            indicator.classList.add('online');
            indicator.title = 'Bağlantı aktif';
        } else if (status === 'reconnecting') {
            indicator.classList.add('reconnecting');
            indicator.title = 'Yeniden bağlanıyor...';
        } else {
            indicator.title = 'Bağlantı kesildi';
        }
    }

    // Browser online/offline
    window.addEventListener('online', () => setStatus('online'));
    window.addEventListener('offline', () => setStatus('offline'));

    // SSE connection events
    bus.on('connection:online', () => setStatus('online'));
    bus.on('connection:offline', () => setStatus('offline'));
    bus.on('connection:reconnecting', () => setStatus('reconnecting'));

    // Initial state
    setStatus(navigator.onLine ? 'online' : 'offline');
}

// ─── More Options Menu ─────────────────────────
export function initMoreOptions() {
    const btn = document.getElementById('btn-more-options');
    const menu = document.getElementById('more-options-menu');

    if (btn && menu) {
        const setOpen = (open) => {
            menu.classList.toggle('show', open);
            btn.classList.toggle('active', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            setOpen(!menu.classList.contains('show'));
        });

        document.addEventListener('click', (e) => {
            if (!menu.contains(e.target) && !btn.contains(e.target)) {
                setOpen(false);
            }
        });

        // ESC kapat
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && menu.classList.contains('show')) {
                setOpen(false);
                btn.focus();
            }
        });
    }
}
