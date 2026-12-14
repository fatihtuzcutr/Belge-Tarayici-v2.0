/**
 * App - Ana giriş noktası (ES Module)
 * Tüm modülleri orchestrate eder
 */
import { bus } from './core/EventBus.js';
import { ApiClient } from './core/ApiClient.js';
import { MediaViewer } from './media/MediaViewer.js';
import { RoomSelector } from './ui/RoomSelector.js';
import { initModals, initToasts, initQrModal, initFullscreen, initConnectionIndicator, initMoreOptions } from './ui/Modals.js';

class App {
    constructor() {
        this.room = null;
        this.api = null;
        this.media = null;
        this.roomSelector = null;
    }

    init() {
        // 1. UI altyapısı (modal, toast vs.)
        initModals();
        initToasts();
        initQrModal();
        initFullscreen();
        initConnectionIndicator();
        initMoreOptions();

        // 2. Room seçimi + API client
        const urlRoom = new URLSearchParams(window.location.search).get('room') || '';
        this.api = new ApiClient(urlRoom || 'default');
        this.roomSelector = new RoomSelector(this.api);
        this.room = this.roomSelector.getRoom();
        this.api.room = this.room;

        // 3. Media viewer
        this.media = new MediaViewer({
            stage: document.getElementById('stage'),
            projectorImg: document.getElementById('projector-image'),
            pdfCanvas: document.getElementById('pdf-canvas'),
            pdfControls: document.getElementById('pdf-controls'),
            pdfPageInfo: document.getElementById('pdf-page-info'),
            linkContainer: document.getElementById('link-container'),
            videoFrame: document.getElementById('video-frame'),
            textLinkDisplay: document.getElementById('text-link-display'),
            clickableLink: document.getElementById('clickable-link'),
            linkUrlText: document.getElementById('link-url-text'),
            emptyState: document.getElementById('empty-state'),
            lockZoomBtn: document.getElementById('btn-lock-zoom'),
            zoomHint: document.getElementById('zoom-lock-hint'),
            prevPageBtn: document.getElementById('btn-prev-page'),
            nextPageBtn: document.getElementById('btn-next-page')
        });

        // 4. Event bağlantıları
        this._setupEvents();

        // 5. SSE bağlantısı başlat
        this._startConnection();

        // 6. İlk yükleme
        this._initialLoad();

        // 7. PWA Service Worker
        this._registerSW();

        console.log(`[App] Initialized — room: ${this.room}`);
    }

    _setupEvents() {
        // Zoom reset
        bus.on('zoom:reset', () => {
            this.media.resetZoom();
        });

        // Visibility API — arka plandayken SSE bağlantısını kes
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                this.api.disconnectSSE();
            } else {
                this._startConnection();
            }
        });
    }

    _startConnection() {
        this.api.connectSSE();
    }

    async _initialLoad() {
        // Ekranı hemen boş göster (önceki içerik kalmasın)
        const stage = document.getElementById('stage');
        const emptyState = document.getElementById('empty-state');
        stage?.classList.add('is-hidden');
        if (emptyState) emptyState.style.opacity = '1';

        // Odaya girilir girilmez önceki yüklü dosyaları temizle
        try {
            await this.api.postForm(`api/clear-uploads.php?room=${encodeURIComponent(this.room)}`, new FormData());
            console.log(`[App] Room uploads cleared — room: ${this.room}`);
        } catch (_) {
            // Temizlik başarısız olsa da devam et
        }
    }

    _registerSW() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('sw.js?v=6.1')
                .then(reg => {
                    console.log('[SW] registered', reg.scope);
                    // Check if there is an update pending, and check for updates
                    reg.update();
                })
                .catch(err => console.error('[SW] failed', err));
        }
    }
}

// ─── Bootstrap ─────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    const app = new App();
    app.init();
    window.__app = app; // Debug erişimi
});
