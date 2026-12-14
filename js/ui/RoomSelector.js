/**
 * RoomSelector - Oda seçimi ve yönetimi
 */
export class RoomSelector {
    constructor(apiClient) {
        this.api = apiClient;
        const urlRoom = new URLSearchParams(window.location.search).get('room') || '';
        this.currentRoom = urlRoom;

        this.modal = document.getElementById('room-select-modal');
        this.roomList = document.getElementById('room-list');
        this.newRoomInput = document.getElementById('new-room-input');
        this.btnAddRoom = document.getElementById('btn-add-room');
        this.btnToggleMgmt = document.getElementById('btn-toggle-room-mgmt');
        this.backdrop = this.modal?.querySelector('.room-select-backdrop');

        this._init().catch(e => console.error('[RoomSelector] init error:', e));
    }

    async _init() {
        if (!this.roomList) return;

        // URL'de room yoksa modal göster
        if (!this.currentRoom) {
            await this._renderList();
            this.modal?.classList.add('show');
        } else {
            this._saveToHistory(this.currentRoom);
        }

        this.btnAddRoom?.addEventListener('click', () => this._selectRoom(this.newRoomInput.value));
        this.newRoomInput?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') this._selectRoom(this.newRoomInput.value);
        });

        this.backdrop?.addEventListener('click', () => {
            if (this.currentRoom) this.modal.classList.remove('show');
        });

        if (this.btnToggleMgmt) {
            this.btnToggleMgmt.addEventListener('click', () => {
                this.modal.classList.toggle('management-mode');
                this.btnToggleMgmt.classList.toggle('active');
                this._renderList();
            });
        }

        // Room name display
        if (!this.currentRoom) this.currentRoom = 'default';
        this.api.room = this.currentRoom;
        const roomNameText = document.getElementById('room-name-text');
        if (roomNameText) {
            roomNameText.textContent = this.currentRoom.toLowerCase() === 'default' ? 'Varsayılan' : this.currentRoom;
        }

        const galleryLink = document.getElementById('gallery-link');
        if (galleryLink) galleryLink.href = 'gallery.php?room=' + this.currentRoom;
    }

    async _getHistory() {
        try {
            const data = await this.api.fetchRooms();
            if (data.success && Array.isArray(data.rooms) && data.rooms.length > 0) {
                return data.rooms;
            }
        } catch (e) {
            console.warn('[RoomSelector] fetch rooms failed:', e);
        }
        return ['default'];
    }

    async _saveToHistory(room) {
        if (!room || room.toLowerCase() === 'varsayılan' || room.toLowerCase() === 'default') return;
        try { await this.api.createRoom(room); } catch (e) { /* silent */ }
    }

    async _renderList() {
        if (!this.roomList) return;
        const history = await this._getHistory();
        this.roomList.innerHTML = '';
        const isMgmt = this.modal.classList.contains('management-mode');

        for (const room of history) {
            const item = document.createElement('div');
            item.className = 'room-item registered';
            const displayName = room.toLowerCase() === 'default' ? 'Varsayılan' : room;

            if (isMgmt && room.toLowerCase() !== 'default' && room.toLowerCase() !== 'varsayılan') {
                item.innerHTML = `
                    <i class="fas fa-school"></i>
                    <span class="room-name">${displayName}</span>
                    <div class="room-item-actions">
                        <button class="room-action-btn edit" title="Düzenle"><i class="fas fa-edit"></i></button>
                        <button class="room-action-btn delete" title="Sil"><i class="fas fa-trash-alt"></i></button>
                    </div>
                `;
                item.querySelector('.edit').addEventListener('click', (e) => {
                    e.stopPropagation();
                    this._renameRoom(room);
                });
                item.querySelector('.delete').addEventListener('click', (e) => {
                    e.stopPropagation();
                    this._deleteRoom(room);
                });
            } else {
                item.innerHTML = `
                    <i class="fas fa-school"></i>
                    <span class="room-name">${displayName}</span>
                    <i class="fas fa-chevron-right"></i>
                `;
                item.addEventListener('click', () => this._selectRoom(room));
            }
            this.roomList.appendChild(item);
        }
    }

    async _selectRoom(roomName) {
        const sanitized = roomName.replace(/[^a-zA-Z0-9_\- ]/g, '').trim();
        if (!sanitized) return;
        await this._saveToHistory(sanitized);
        const newUrl = new URL(window.location.href);
        newUrl.searchParams.set('room', sanitized);
        window.location.href = newUrl.toString();
    }

    async _renameRoom(oldName) {
        const newName = prompt('Oda ismi için yeni bir ad girin:', oldName);
        if (!newName || !newName.trim() || newName.trim() === oldName) return;
        try {
            const data = await this.api.renameRoom(oldName, newName.trim());
            if (data.success) {
                this._renderList();
                if (this.currentRoom === oldName) this._selectRoom(data.newRoom || newName.trim());
            } else {
                window.showWarning?.(data.error || 'Yeniden adlandırma başarısız.');
            }
        } catch (e) { console.error('Rename error:', e); }
    }

    async _deleteRoom(roomName) {
        const approved = await window.showConfirm?.(`'${roomName}' odasını silmek istediğinize emin misiniz?`);
        if (!approved) return;
        try {
            const data = await this.api.deleteRoom(roomName);
            if (data.success) {
                this._renderList();
                if (this.currentRoom === roomName) window.location.href = window.location.pathname;
            } else {
                window.showWarning?.(data.error || 'Silme başarısız.');
            }
        } catch (e) { console.error('Delete error:', e); }
    }

    getRoom() {
        return this.currentRoom || 'default';
    }
}
