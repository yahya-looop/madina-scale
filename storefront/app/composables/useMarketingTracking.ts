type ConsentState = {
  analytics: boolean
  marketing: boolean
  updated_at: string
  policy_version: string
}
export function useMarketingTracking() {
  const nuxt = useNuxtApp() as any
  return nuxt.$marketing as {
    consent: ReturnType<typeof useState<ConsentState | null>>
    saveConsent: (value: { analytics: boolean; marketing: boolean }) => Promise<void>
    syncContext: () => Promise<void>
    track: (eventName: string, payload?: Record<string, any>) => void
    trackPurchase: (payload: Record<string, any>) => void
  }
}
