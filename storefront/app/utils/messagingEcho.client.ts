import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

let echo: Echo<'reverb'> | null = null

export function getStorefrontMessagingEcho(csrfToken: string): Echo<'reverb'> | null {
  if (typeof window === 'undefined') return null
  const config = useRuntimeConfig()
  const key = config.public.reverbAppKey as string
  const host = config.public.reverbHost as string
  if (!key || !host) return null
  if (echo) return echo

  Object.assign(window, { Pusher })
  echo = new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: host,
    wsPort: Number(config.public.reverbPort || 8080),
    wssPort: Number(config.public.reverbPort || 8080),
    forceTLS: config.public.reverbScheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/broadcasting/auth',
    auth: {
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken,
      },
    },
  })
  return echo
}

export function disconnectStorefrontMessagingEcho(): void {
  echo?.disconnect()
  echo = null
}
