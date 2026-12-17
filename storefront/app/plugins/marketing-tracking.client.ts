type ConsentState = {
  analytics: boolean
  marketing: boolean
  updated_at: string
  policy_version: string
}
type Touch = Record<string, string | null>
type Attribution = { first_touch: Touch; last_touch: Touch }

declare global { interface Window { dataLayer: any[]; gtag: (...args: any[]) => void } }

const CONSENT_KEY = 'madina-marketing-consent-v1'
const ATTRIBUTION_KEY = 'madina-marketing-attribution-v1'
const POLICY_VERSION = '2026-12-16'

export default defineNuxtPlugin((nuxtApp) => {
  const config = useRuntimeConfig()
  const consent = useState<ConsentState | null>('madina-marketing-consent', () => null)
  const router = useRouter()
  let gtmLoaded = false
  let allowInitialReferrerCapture = true
  const measurement = {
    gtm_id: String((config.public as any).gtmId || ''),
    ga4_measurement_id: String((config.public as any).ga4MeasurementId || ''),
    google_ads_conversion_id: String((config.public as any).googleAdsConversionId || ''),
    google_ads_purchase_label: String((config.public as any).googleAdsPurchaseLabel || ''),
    meta_pixel_id: String((config.public as any).metaPixelId || ''),
  }

  const readCookie = (name: string) => {
    const prefix = `${name}=`
    const entry = document.cookie.split('; ').find(value => value.startsWith(prefix))
    return entry ? decodeURIComponent(entry.slice(prefix.length)) : ''
  }

  const loadGtm = () => {
    const id = measurement.gtm_id
    if (!id || gtmLoaded) return
    gtmLoaded = true
    window.dataLayer = window.dataLayer || []
    window.dataLayer.push({
      'gtm.start': Date.now(),
      event: 'gtm.js',
    })
    const script = document.createElement('script')
    script.async = true
    script.src = `https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(id)}`
    document.head.appendChild(script)
  }

  const applyConsentMode = () => {
    window.dataLayer = window.dataLayer || []
    const denied = {
      analytics_storage: 'denied',
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      functionality_storage: 'granted',
      security_storage: 'granted',
    }
    const granted = {
      ...denied,
      analytics_storage: consent.value?.analytics ? 'granted' : 'denied',
      ad_storage: consent.value?.marketing ? 'granted' : 'denied',
      ad_user_data: consent.value?.marketing ? 'granted' : 'denied',
      ad_personalization: consent.value?.marketing ? 'granted' : 'denied',
    }
    window.gtag = window.gtag || function (...args: any[]) { window.dataLayer.push(args) }
    window.gtag('consent', 'default', denied)
    window.gtag('consent', 'update', granted)
    window.dataLayer.push({ event: 'consent_update', consent: granted })
    window.dataLayer.push({
      event: 'madina_measurement_config',
      measurement: {
        ga4_measurement_id: measurement.ga4_measurement_id,
        google_ads_conversion_id: measurement.google_ads_conversion_id,
        google_ads_purchase_label: measurement.google_ads_purchase_label,
        meta_pixel_id: measurement.meta_pixel_id,
      },
    })
    if (consent.value?.analytics || consent.value?.marketing) loadGtm()
  }

  const refreshPublicMeasurementConfig = async () => {
    try {
      const response = await $fetch<{ data?: Record<string, string> }>(
        `${config.public.apiBase}/marketing/config`,
        { credentials: 'include', timeout: 8000 },
      )
      const data = response?.data || {}
      for (const key of Object.keys(measurement) as Array<keyof typeof measurement>) {
        if (typeof data[key] === 'string') measurement[key] = data[key] as string
      }
    } catch {
      // The build-time public runtime values remain a safe fallback.
    }
    applyConsentMode()
  }

  const currentTouch = (): Touch => {
    const url = new URL(window.location.href)
    const hasCampaign = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'fbclid']
      .some(key => url.searchParams.has(key))
    const referrer = document.referrer || ''
    const externalReferrer = Boolean(referrer && new URL(referrer).hostname !== url.hostname && allowInitialReferrerCapture)
    if (externalReferrer) allowInitialReferrerCapture = false
    if (!hasCampaign && !externalReferrer) return {}
    const marketingAllowed = consent.value?.marketing === true
    const analyticsAllowed = consent.value?.analytics === true
    return {
      utm_source: url.searchParams.get('utm_source'),
      utm_medium: url.searchParams.get('utm_medium'),
      utm_campaign: url.searchParams.get('utm_campaign'),
      utm_content: url.searchParams.get('utm_content'),
      utm_term: url.searchParams.get('utm_term'),
      gclid: marketingAllowed ? url.searchParams.get('gclid') : null,
      fbclid: marketingAllowed ? url.searchParams.get('fbclid') : null,
      fbc: marketingAllowed ? (readCookie('_fbc') || null) : null,
      fbp: marketingAllowed ? (readCookie('_fbp') || null) : null,
      ga_client_id: analyticsAllowed ? (readCookie('_ga').replace(/^GA\d+\.\d+\./, '') || null) : null,
      landing_page_url: `${url.origin}${url.pathname}`,
      referrer: referrer || null,
      captured_at: new Date().toISOString(),
    }
  }

  const syncContext = async () => {
    const selected = consent.value
    const stored = localStorage.getItem(ATTRIBUTION_KEY)
    const attribution = stored ? JSON.parse(stored) as Attribution : { first_touch: {}, last_touch: {} }
    const lastTouch = attribution.last_touch || {}
    if (selected?.marketing) {
      if (!lastTouch.fbp) lastTouch.fbp = readCookie('_fbp') || null
      if (!lastTouch.fbc) lastTouch.fbc = readCookie('_fbc') || null
    }
    if (selected?.analytics && !lastTouch.ga_client_id) {
      lastTouch.ga_client_id = readCookie('_ga').replace(/^GA\d+\.\d+\./, '') || null
    }
    if ((lastTouch.fbp || lastTouch.fbc || lastTouch.ga_client_id) && !lastTouch.landing_page_url) {
      lastTouch.landing_page_url = `${window.location.origin}${window.location.pathname}`
      lastTouch.referrer = document.referrer || null
      lastTouch.captured_at = new Date().toISOString()
    }
    attribution.last_touch = lastTouch
    if (!Object.keys(attribution.first_touch || {}).length && (lastTouch.fbp || lastTouch.fbc || lastTouch.ga_client_id)) {
      attribution.first_touch = { ...lastTouch }
    }
    localStorage.setItem(ATTRIBUTION_KEY, JSON.stringify(attribution))
    const token = await $fetch<{ token: string }>(`${config.public.apiBase}/csrf-token`, { credentials: 'include' })
    await $fetch(`${config.public.apiBase}/marketing/context`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'X-CSRF-TOKEN': token.token },
      body: {
        consent: selected || {
          analytics: false,
          marketing: false,
          updated_at: new Date().toISOString(),
          policy_version: POLICY_VERSION,
        },
        attribution,
      },
    })
  }

  const saveConsent = async (value: { analytics: boolean; marketing: boolean }) => {
    consent.value = {
      ...value,
      updated_at: new Date().toISOString(),
      policy_version: POLICY_VERSION,
    }
    localStorage.setItem(CONSENT_KEY, JSON.stringify(consent.value))
    if (!value.analytics && !value.marketing) {
      localStorage.removeItem(ATTRIBUTION_KEY)
    } else {
      const storedAttribution = localStorage.getItem(ATTRIBUTION_KEY)
      if (storedAttribution) {
        const state = JSON.parse(storedAttribution) as Attribution
        for (const touch of [state.first_touch, state.last_touch]) {
          if (!value.marketing) {
            delete touch.gclid
            delete touch.fbclid
            delete touch.fbc
            delete touch.fbp
          }
          if (!value.analytics) delete touch.ga_client_id
        }
        localStorage.setItem(ATTRIBUTION_KEY, JSON.stringify(state))
      }
    }
    if (value.analytics || value.marketing) {
      const touch = currentTouch()
      if (Object.keys(touch).length) {
        const stored = localStorage.getItem(ATTRIBUTION_KEY)
        const state: Attribution = stored ? JSON.parse(stored) : { first_touch: {}, last_touch: {} }
        if (!Object.keys(state.first_touch || {}).length) state.first_touch = touch
        state.last_touch = touch
        localStorage.setItem(ATTRIBUTION_KEY, JSON.stringify(state))
      }
    }
    applyConsentMode()
    try { await syncContext() } catch { /* Consent preference remains saved locally if the session endpoint is temporarily unavailable. */ }
    if (value.analytics || value.marketing) track('page_view', { page_location: window.location.href, page_title: document.title })
  }

  const track = (eventName: string, payload: Record<string, any> = {}) => {
    if (!consent.value) return
    const isAdsEvent = ['purchase', 'refund', 'add_to_cart', 'remove_from_cart', 'begin_checkout', 'add_shipping_info', 'add_payment_info', 'view_item', 'view_item_list', 'select_item'].includes(eventName)
    if (isAdsEvent && !consent.value.marketing && !consent.value.analytics) return
    if (!consent.value.analytics && !consent.value.marketing) return
    window.dataLayer = window.dataLayer || []
    window.dataLayer.push({ ecommerce: null })
    window.dataLayer.push({ event: eventName, ...payload })
  }

  const trackPurchase = (payload: Record<string, any>) => {
    const eventId = String(payload.event_id || '')
    if (!eventId) return
    const key = `madina-purchase-fired:${eventId}`
    if (sessionStorage.getItem(key)) return
    track('purchase', payload)
    sessionStorage.setItem(key, '1')
  }

  void refreshPublicMeasurementConfig()

  try {
    const saved = localStorage.getItem(CONSENT_KEY)
    if (saved) consent.value = JSON.parse(saved) as ConsentState
    if (consent.value) {
      const attribution = (consent.value.analytics || consent.value.marketing) ? currentTouch() : {}
      const existing = localStorage.getItem(ATTRIBUTION_KEY)
      const state: Attribution = existing ? JSON.parse(existing) : { first_touch: {}, last_touch: {} }
      if (Object.keys(attribution).length) {
        if (!Object.keys(state.first_touch || {}).length) state.first_touch = attribution
        state.last_touch = attribution
        localStorage.setItem(ATTRIBUTION_KEY, JSON.stringify(state))
      }
      applyConsentMode()
      void syncContext().catch(() => undefined)
    }
  } catch { /* Invalid browser storage must not break storefront rendering. */ }

  router.afterEach((to) => {
    if (consent.value?.analytics || consent.value?.marketing) {
      const attribution = currentTouch()
      if (Object.keys(attribution).length) {
        try {
          const existing = localStorage.getItem(ATTRIBUTION_KEY)
          const state: Attribution = existing ? JSON.parse(existing) : { first_touch: {}, last_touch: {} }
          if (!Object.keys(state.first_touch || {}).length) state.first_touch = attribution
          state.last_touch = attribution
          localStorage.setItem(ATTRIBUTION_KEY, JSON.stringify(state))
        } catch { /* Ignore malformed local attribution state. */ }
      }
      void syncContext().catch(() => undefined)
      track('page_view', { page_location: window.location.href, page_title: document.title, page_path: to.fullPath })
    } else if (consent.value) {
      void syncContext().catch(() => undefined)
    }
  })

  nuxtApp.provide('marketing', { consent, saveConsent, syncContext, track, trackPurchase })
})
