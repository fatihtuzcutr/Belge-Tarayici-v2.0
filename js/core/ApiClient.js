/**
 * ApiClient - SSE destekli merkezi API istemcisi
 * Polling yerine SSE ile real-time güncelleme
 */
import { bus } from './EventBus.js';

export class ApiClient {
    constructor(room) {
        this.room = room;
        this.baseUrl = '';
        this._sse = null;
        this._sseRetryCount = 0;
        this._sseMaxRetry = 10;
        this._sseRetryDelay = 2000;
        this._connected = false;

        // SSE'den alınan son state
        this._imgMtime = 0;
        this._eventOffset = 0;
    }

    // ─── REST API Helpers ──────────────────────────
    async get(url, params = {}) {
        params.t = Date.now();
        const qs = new URLSearchParams(params).toString();
        const fullUrl = `${this.baseUrl}${url}?${qs}`;
        const res = await fetch(fullUrl, { cache: 'no-store' });
        if (!res.ok) throw new Error(`GET ${url} failed: ${res.status}`);
        return res.json();
    }

    async post(url, body = {}) {
        const res = await fetch(`${this.baseUrl}${url}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body)
        });
        if (!res.ok) throw new Error(`POST ${url} failed: ${res.status}`);
        return res.json();
    }

    async postForm(url, formData) {
        const res = await fetch(`${this.baseUrl}${url}`, {
            method: 'POST',
            body: formData
        });
        if (!res.ok) throw new Error(`POST ${url} failed: ${res.status}`);
        return res.json();
    }

    // ─── SSE (Server-Sent Events) ──────────────────
    connectSSE() {
        if (this._sse) this._sse.close();

        const params = new URLSearchParams({
            room: this.room,
            offset: this._eventOffset,
            imgMtime: this._imgMtime
        });

        const url = `${this.baseUrl}api/stream.php?${params}`;
        this._sse = new EventSource(url);

        this._sse.addEventListener('connected', (e) => {
            this._connected = true;
            this._sseRetryCount = 0;
            bus.emit('connection:online');
        });

        this._sse.addEventListener('projection', (e) => {
            try {
                const data = JSON.parse(e.data);
                this._imgMtime = data.timestamp || Math.floor(Date.now() / 1000);
                bus.emit('projection:changed', data);
            } catch (err) {
                console.error('[SSE] projection parse error', err);
            }
        });

        this._sse.addEventListener('new_image', (e) => {
            try {
                const data = JSON.parse(e.data);
                bus.emit('projection:changed', data);
            } catch (err) {
                console.error('[SSE] new_image parse error', err);
            }
        });

        this._sse.addEventListener('new_link', (e) => {
            try {
                const data = JSON.parse(e.data);
                bus.emit('projection:changed', data);
            } catch (err) {
                console.error('[SSE] new_link parse error', err);
            }
        });

        this._sse.addEventListener('heartbeat', () => {
            if (!this._connected) {
                this._connected = true;
                this._sseRetryCount = 0;
                bus.emit('connection:online');
            }
        });

        this._sse.addEventListener('reconnect', () => {
            bus.emit('connection:reconnecting');
            this._sse.close();
            setTimeout(() => this.connectSSE(), 500);
        });

        this._sse.onerror = () => {
            this._connected = false;
            bus.emit('connection:offline');
            bus.emit('connection:reconnecting');
            this._sse.close();
            this._sse = null;

            this._sseRetryCount++;
            if (this._sseRetryCount <= this._sseMaxRetry) {
                const delay = Math.min(this._sseRetryDelay * this._sseRetryCount, 30000);
                setTimeout(() => this.connectSSE(), delay);
            } else {
                console.warn('[SSE] Max retries reached, falling back to polling');
                bus.emit('connection:fallback');
                this._startPolling();
            }
        };
    }

    disconnectSSE() {
        if (this._sse) {
            this._sse.close();
            this._sse = null;
        }
        this._connected = false;
        this._stopPolling();
    }

    // ─── Polling Fallback ──────────────────────────
    _startPolling() {
        if (this._pollTimer) return;
        this._pollTimer = setInterval(() => this._pollLoop(), 1500);
    }

    _stopPolling() {
        if (this._pollTimer) {
            clearInterval(this._pollTimer);
            this._pollTimer = null;
        }
    }

    async _pollLoop() {
        try {
            const data = await this.get('api/last-image.php', { room: this.room });
            if (data.success && data.timestamp > this._imgMtime) {
                this._imgMtime = data.timestamp;
                bus.emit('projection:changed', data);
            }
        } catch (e) { /* silent */ }

    }

    // ─── Convenience API Methods ───────────────────
    async fetchRooms() {
        return this.get('api/rooms.php');
    }

    async createRoom(name) {
        return this.post('api/rooms.php', { room: name });
    }

    async renameRoom(oldRoom, newRoom) {
        return this.post('api/rooms.php', { action: 'rename', oldRoom, newRoom });
    }

    async deleteRoom(room) {
        return this.post('api/rooms.php', { action: 'delete', room });
    }

    async sendLink(link) {
        return this.post('api/send-link.php', { room: this.room, link });
    }

    async clearCache() {
        return this.postForm(`api/clear-cache.php?room=${this.room}`, new FormData());
    }

    isConnected() {
        return this._connected;
    }
}
