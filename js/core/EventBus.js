/**
 * EventBus - Modüller arası merkezi event sistemi
 * Pub/Sub pattern ile loosely-coupled iletişim
 */
export class EventBus {
    constructor() {
        this._listeners = new Map();
    }

    on(event, callback, context = null) {
        if (!this._listeners.has(event)) {
            this._listeners.set(event, []);
        }
        this._listeners.get(event).push({ callback, context });
        return () => this.off(event, callback);
    }

    once(event, callback, context = null) {
        const wrapper = (...args) => {
            this.off(event, wrapper);
            callback.apply(context, args);
        };
        return this.on(event, wrapper, context);
    }

    off(event, callback) {
        if (!this._listeners.has(event)) return;
        if (!callback) {
            this._listeners.delete(event);
            return;
        }
        const list = this._listeners.get(event).filter(l => l.callback !== callback);
        if (list.length === 0) {
            this._listeners.delete(event);
        } else {
            this._listeners.set(event, list);
        }
    }

    emit(event, ...args) {
        if (!this._listeners.has(event)) return;
        const listeners = [...this._listeners.get(event)];
        for (const { callback, context } of listeners) {
            try {
                callback.apply(context, args);
            } catch (err) {
                console.error(`[EventBus] Error in "${event}" handler:`, err);
            }
        }
    }
}

// Singleton
export const bus = new EventBus();
