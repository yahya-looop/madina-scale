import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
    interface Window { Pusher: typeof Pusher }
}

let echo: Echo<'reverb'> | null = null;

function csrfToken(): string | undefined {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
        || decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '') || undefined;
}

export function getMessagingEcho(): Echo<'reverb'> | null {
    if (typeof window === 'undefined') return null;

    const key = import.meta.env.VITE_REVERB_APP_KEY;
    const host = import.meta.env.VITE_REVERB_HOST;
    if (!key || !host) return null;
    if (echo) return echo;

    window.Pusher = Pusher;
    echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: host,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME || 'http') === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrfToken() ? { 'X-CSRF-TOKEN': csrfToken()! } : {}),
            },
        },
    });
    return echo;
}

export function isMessagingEchoConnected(): boolean {
    return echo?.connector.pusher.connection.state === 'connected';
}

export function disconnectMessagingEcho(): void {
    echo?.disconnect();
    echo = null;
}
