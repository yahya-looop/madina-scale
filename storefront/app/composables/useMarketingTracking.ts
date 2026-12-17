type ConsentState = {
  analytics: boolean
  marketing: boolean
  updated_at: string
  policy_version: string
}

type MarketingTrackingApi = {
  consent: ReturnType<typeof useState<ConsentState | null>>
  saveConsent: (value: { analytics: boolean; marketing: boolean }) => Promise<void>
  syncContext: () => Promise<void>
  track: (eventName: string, payload?: Record<string, any>) => void
  trackPurchase: (payload: Record<string, any>) => void
}

/**
 * The tracking implementation is intentionally client-only because it uses
 * browser APIs. Components can still call this composable during SSR: shared
 * useState keeps the consent ref stable, while methods resolve the injected
 * client implementation at call time.
 */
export function useMarketingTracking(): MarketingTrackingApi {
  const nuxt = useNuxtApp() as any
  const consent = useState<ConsentState | null>('madina-marketing-consent', () => null)

  const clientApi = (): Partial<MarketingTrackingApi> | undefined => nuxt.$marketing

  return {
    consent,
    async saveConsent(value) {
      const api = clientApi()
      if (api?.saveConsent) await api.saveConsent(value)
    },
    async syncContext() {
      const api = clientApi()
      if (api?.syncContext) await api.syncContext()
    },
    track(eventName, payload = {}) {
      clientApi()?.track?.(eventName, payload)
    },
    trackPurchase(payload) {
      clientApi()?.trackPurchase?.(payload)
    },
  }
}
