/**
 * MediaViewer - Resim, PDF ve Link görüntüleme
 * Zoom/pan, PDF sayfa navigasyonu, YouTube embed
 */
import { bus } from '../core/EventBus.js';

export class MediaViewer {
    constructor(elements) {
        this.stage = elements.stage;
        this.projectorImg = elements.projectorImg;
        this.pdfCanvas = elements.pdfCanvas;
        this.pctx = this.pdfCanvas ? this.pdfCanvas.getContext('2d') : null;
        this.pdfControls = elements.pdfControls;
        this.pdfPageInfo = elements.pdfPageInfo;
        this.linkContainer = elements.linkContainer;
        this.videoFrame = elements.videoFrame;
        this.textLinkDisplay = elements.textLinkDisplay;
        this.clickableLink = elements.clickableLink;
        this.linkUrlText = elements.linkUrlText;
        this.emptyState = elements.emptyState;

        // PDF state
        this.pdfDoc = null;
        this.pageNum = 1;
        this.pageRendering = false;
        this.pageNumPending = null;

        // Zoom state
        this.currentZoom = 1;
        this.currentPanX = 0;
        this.currentPanY = 0;
        this.isZoomLocked = false;
        this.initialDistance = 0;
        this.initialZoom = 1;
        this.initialPanX = 0;
        this.initialPanY = 0;
        this.lastTouchCenter = { x: 0, y: 0 };
        this.isPinching = false;

        this.lockZoomBtn = elements.lockZoomBtn;
        this.zoomHint = elements.zoomHint;

        this._lastImageTime = 0;

        // PDF render cache: { url, pageImageData[] }
        this._pdfCache = { url: null, pages: new Map() };

        // Loading overlay element (optional)
        this.loadingOverlay = document.getElementById('loading-overlay');
        this.loadingText = document.getElementById('loading-text');

        this._setupZoom();
        this._setupPdfNav(elements.prevPageBtn, elements.nextPageBtn);
        this._setupListeners();
    }

    _setupListeners() {
        bus.on('projection:changed', (data) => this.handleProjection(data));
    }

    // ─── Projection Handler ────────────────────────
    handleProjection(data) {
        if (!data) return;

        // Timestamp check (dedup)
        if (data.timestamp && data.timestamp <= this._lastImageTime) return;
        if (data.timestamp) this._lastImageTime = data.timestamp;

        if (data.type === 'link') {
            this._showLink(data.content || data.url);
        } else if (data.url) {
            this._showImage(data.url);
        }
    }

    // ─── Loading State Helpers ──────────────────────
    _showLoading(text = 'Yükleniyor...') {
        if (!this.loadingOverlay) return;
        if (this.loadingText) this.loadingText.textContent = text;
        this.loadingOverlay.classList.remove('is-hidden');
    }

    _hideLoading() {
        if (!this.loadingOverlay) return;
        this.loadingOverlay.classList.add('is-hidden');
    }

    _show(el) { el?.classList.remove('is-hidden'); }
    _hide(el) { el?.classList.add('is-hidden'); }

    // ─── Image Loading ────────────────────────────────
    _showImage(url) {
        this._hide(this.linkContainer);
        if (this.videoFrame) this.videoFrame.src = '';

        const isPdf = url.toLowerCase().endsWith('.pdf');
        const newUrl = url + (url.includes('?') ? '&' : '?') + 't=' + Date.now();

        if (isPdf) {
            // PDF'e orijinal url'yi ver (cache-buster proxy tarafında eklenir)
            this._loadPdf(url);
            return;
        }

        this._hide(this.pdfCanvas);
        this._hide(this.pdfControls);
        this._hide(this.projectorImg);
        this.projectorImg.crossOrigin = 'anonymous';
        this._showLoading('Resim yükleniyor...');

        this.projectorImg.onload = () => {
            this._hideLoading();
            this._show(this.projectorImg);
            if (this.emptyState) this.emptyState.style.opacity = '0';
            this._show(this.stage);
            this.resetZoom();
            bus.emit('media:loaded', { type: 'image', url });
        };
        this.projectorImg.onerror = () => {
            console.error('Image load failed:', newUrl);
            this._hideLoading();
            this._hide(this.projectorImg);
            this._hide(this.stage);
            if (this.emptyState) this.emptyState.style.opacity = '1';
        };
        this.projectorImg.src = newUrl;
    }

    // ─── PDF ───────────────────────────────────
    _loadPdf(url) {
        this._hide(this.projectorImg);
        this._show(this.pdfCanvas);
        this._show(this.pdfControls);
        if (this.emptyState) this.emptyState.style.opacity = '0';
        this._show(this.stage);
        this._showLoading('PDF yükleniyor...');

        if (typeof pdfjsLib === 'undefined') {
            console.error('PDF.js not loaded');
            this._hideLoading();
            return;
        }

        // Reset cache if PDF URL changed
        if (this._pdfCache.url !== url) {
            this._pdfCache = { url, pages: new Map() };
        }

        // PDF'yi PHP proxy üzerinden ArrayBuffer olarak indir
        // Bu, sunucu tarafındaki gzip/range-request sorunlarını tamamen bypass eder
        const proxyUrl = `api/pdf-proxy.php?file=${encodeURIComponent(url)}&t=${Date.now()}`;

        fetch(proxyUrl)
            .then(response => {
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                return response.arrayBuffer();
            })
            .then(arrayBuffer => {
                const data = new Uint8Array(arrayBuffer);
                return pdfjsLib.getDocument({ data }).promise;
            })
            .then(doc => {
                this.pdfDoc = doc;
                this.pageNum = 1;
                this._renderPage(this.pageNum);
            })
            .catch(err => {
                console.error('PDF Load Error:', err);
                this._hideLoading();
            });
    }

    _renderPage(num) {
        this.pageRendering = true;

        // Try cached bitmap first
        const cached = this._pdfCache.pages.get(num);
        if (cached) {
            this.pdfCanvas.width = cached.width;
            this.pdfCanvas.height = cached.height;
            this.pctx.putImageData(cached.imageData, 0, 0);
            this._afterRender(num);
            return;
        }

        this.pdfDoc.getPage(num).then((page) => {
            const viewport = page.getViewport({ scale: 2 });
            this.pdfCanvas.height = viewport.height;
            this.pdfCanvas.width = viewport.width;

            page.render({
                canvasContext: this.pctx,
                viewport: viewport
            }).promise.then(() => {
                // Cache rendered page (limit to 10 pages)
                if (this._pdfCache.pages.size < 10) {
                    try {
                        const imageData = this.pctx.getImageData(0, 0, viewport.width, viewport.height);
                        this._pdfCache.pages.set(num, {
                            imageData,
                            width: viewport.width,
                            height: viewport.height
                        });
                    } catch (_) { /* cross-origin or memory issue — silent */ }
                }
                this._afterRender(num);
            });
        });

        if (this.pdfPageInfo) {
            this.pdfPageInfo.textContent = `${num} / ${this.pdfDoc.numPages}`;
        }
    }

    _afterRender(num) {
        this.pageRendering = false;
        this._hideLoading();
        if (this.pageNumPending !== null) {
            this._renderPage(this.pageNumPending);
            this.pageNumPending = null;
        }
        bus.emit('media:loaded', { type: 'pdf', page: num });
    }

    _queueRenderPage(num) {
        if (this.pageRendering) {
            this.pageNumPending = num;
        } else {
            this._renderPage(num);
        }
    }

    _setupPdfNav(prevBtn, nextBtn) {
        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                if (this.pageNum <= 1) return;
                this.pageNum--;
                this._queueRenderPage(this.pageNum);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                if (!this.pdfDoc || this.pageNum >= this.pdfDoc.numPages) return;
                this.pageNum++;
                this._queueRenderPage(this.pageNum);
            });
        }
    }

    // ─── Link / Video ──────────────────────────
    _showLink(url) {
        this._show(this.linkContainer);
        this._hide(this.projectorImg);
        this._hide(this.pdfCanvas);
        this._hide(this.pdfControls);
        if (this.emptyState) this.emptyState.style.opacity = '0';
        this._show(this.stage);

        const youtubeRegex = /(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/;
        const match = url.match(youtubeRegex);

        if (match && match[1]) {
            this.videoFrame.src = `https://www.youtube.com/embed/${match[1]}?autoplay=1`;
            this._show(this.videoFrame);
            this._hide(this.textLinkDisplay);
        } else {
            this._hide(this.videoFrame);
            this.videoFrame.src = '';
            this._show(this.textLinkDisplay);
            this.clickableLink.href = url;
            this.linkUrlText.textContent = url;
        }

        bus.emit('media:loaded', { type: 'link', url });
    }

    // ─── Zoom / Pan ────────────────────────────────
    _setupZoom() {
        if (!this.stage) return;

        if (this.lockZoomBtn) {
            this.lockZoomBtn.addEventListener('click', () => {
                this.isZoomLocked = !this.isZoomLocked;
                const icon = this.lockZoomBtn.querySelector('i');
                if (icon) {
                    icon.className = this.isZoomLocked ? 'fas fa-lock' : 'fas fa-unlock';
                    this.lockZoomBtn.title = this.isZoomLocked ? 'Zoom Kilidini Aç' : 'Zoom Kilitle';
                }
                if (this.isZoomLocked && this.zoomHint) this.zoomHint.classList.add('hidden');
            });
        }

        this.stage.addEventListener('touchstart', (e) => {
            if (this.isZoomLocked) return;
            if (e.touches.length === 2) {
                e.preventDefault();
                this.isPinching = true;
                this.initialDistance = this._getDistance(e.touches[0], e.touches[1]);
                this.initialZoom = this.currentZoom;
                this.lastTouchCenter = this._getCenter(e.touches[0], e.touches[1]);
                this.initialPanX = this.currentPanX;
                this.initialPanY = this.currentPanY;
            }
        }, { passive: false });

        this.stage.addEventListener('touchmove', (e) => {
            if (this.isZoomLocked) return;

            if (e.touches.length === 2 && this.isPinching) {
                e.preventDefault();
                const currentDistance = this._getDistance(e.touches[0], e.touches[1]);
                const scale = currentDistance / this.initialDistance;
                const newZoom = Math.max(0.5, Math.min(5, this.initialZoom * scale));
                const currentCenter = this._getCenter(e.touches[0], e.touches[1]);

                const stageCenterX = window.innerWidth / 2;
                const stageCenterY = window.innerHeight / 2;
                const centerOffsetX = currentCenter.x - stageCenterX;
                const centerOffsetY = currentCenter.y - stageCenterY;
                const zoomRatio = newZoom / this.initialZoom;

                this.currentZoom = newZoom;
                this.currentPanX = this.initialPanX - centerOffsetX * (zoomRatio - 1);
                this.currentPanY = this.initialPanY - centerOffsetY * (zoomRatio - 1);
                this._applyTransform();

                if (this.lockZoomBtn && this.currentZoom > 1) {
                    this.lockZoomBtn.style.display = 'flex';
                    if (this.zoomHint && !this.isZoomLocked) this.zoomHint.classList.remove('hidden');
                }
                this.lastTouchCenter = currentCenter;
            } else if (e.touches.length === 1 && this.currentZoom > 1 && !this.isPinching) {
                e.preventDefault();
                const touch = e.touches[0];
                if (!this.lastTouchCenter.x && !this.lastTouchCenter.y) {
                    this.lastTouchCenter = { x: touch.clientX, y: touch.clientY };
                    return;
                }
                this.currentPanX += touch.clientX - this.lastTouchCenter.x;
                this.currentPanY += touch.clientY - this.lastTouchCenter.y;

                const stageRect = this.stage.getBoundingClientRect();
                const maxPanX = (stageRect.width * (this.currentZoom - 1)) / 2;
                const maxPanY = (stageRect.height * (this.currentZoom - 1)) / 2;
                this.currentPanX = Math.max(-maxPanX, Math.min(maxPanX, this.currentPanX));
                this.currentPanY = Math.max(-maxPanY, Math.min(maxPanY, this.currentPanY));

                this._applyTransform();
                this.lastTouchCenter = { x: touch.clientX, y: touch.clientY };
            }
        }, { passive: false });

        this.stage.addEventListener('touchend', (e) => {
            if (e.touches.length < 2) {
                this.isPinching = false;
                if (e.touches.length === 0) {
                    this.lastTouchCenter = { x: 0, y: 0 };
                }
            }
        });
    }

    resetZoom() {
        this.currentZoom = 1;
        this.currentPanX = 0;
        this.currentPanY = 0;
        this._applyTransform();
        if (this.lockZoomBtn) {
            this.lockZoomBtn.style.display = 'none';
            if (this.zoomHint) this.zoomHint.classList.add('hidden');
        }
        this.isZoomLocked = false;
        const icon = this.lockZoomBtn?.querySelector('i');
        if (icon) icon.className = 'fas fa-unlock';
    }

    _applyTransform() {
        if (!this.stage) return;
        this.stage.style.transform = `translate(${this.currentPanX}px, ${this.currentPanY}px) scale(${this.currentZoom})`;
        this.stage.style.transformOrigin = 'center center';
    }

    _getDistance(t1, t2) {
        return Math.sqrt(Math.pow(t2.clientX - t1.clientX, 2) + Math.pow(t2.clientY - t1.clientY, 2));
    }

    _getCenter(t1, t2) {
        return { x: (t1.clientX + t2.clientX) / 2, y: (t1.clientY + t2.clientY) / 2 };
    }

    hasImage() {
        const src = this.projectorImg.getAttribute('src');
        return !!(src && src.trim() && src !== window.location.href);
    }
}
