<script setup lang="ts">
type StorefrontSiteSettings = { data?: { design?: any } }

const { data: siteSettings } = await useAsyncData<StorefrontSiteSettings>('storefront-site-design', () =>
  $fetch<StorefrontSiteSettings>('/api/v1/storefront/cms/site-settings').catch((): StorefrontSiteSettings => ({ data: {} })),
  { server: false, default: (): StorefrontSiteSettings => ({ data: {} }) },
)
const applyDesign = () => {
  if (!import.meta.client) return
  const design = siteSettings.value?.data?.design
  if (!design) return
  const root = document.documentElement
  const typography = design.typography || {}
  const colors = design.colors || {}
  const layout = design.layout || {}
  const shape = design.shape || {}
  const fontStack = (name: string, fallback: string) => `"${String(name || fallback).replace(/["\\]/g, '')}", ${fallback}, sans-serif`
  root.style.setProperty('--font-sans', fontStack(typography.body_font, 'Arial'))
  root.style.setProperty('--font-heading', fontStack(typography.heading_font, 'Arial'))
  root.style.setProperty('--font-size-base', `${Number(typography.base_size) || 16}px`)
  root.style.setProperty('--line-height-base', String(Number(typography.line_height) || 1.6))
  root.style.setProperty('--body-weight', String(Number(typography.body_weight) || 400))
  root.style.setProperty('--heading-weight', String(Number(typography.heading_weight) || 800))
  root.style.setProperty('--heading-scale', String(Number(typography.heading_scale) || 1))
  root.style.setProperty('--letter-spacing-base', `${Number(typography.letter_spacing) || 0}px`)
  root.style.setProperty('--brand-700', colors.primary || '#087a32')
  root.style.setProperty('--brand-800', colors.primary_hover || '#056329')
  root.style.setProperty('--brand-900', colors.primary_hover || '#056329')
  root.style.setProperty('--brand-950', colors.primary_hover || '#056329')
  root.style.setProperty('--ink-700', colors.text || '#344054')
  root.style.setProperty('--ink-900', colors.text || '#101828')
  root.style.setProperty('--ink-500', colors.muted || '#667085')
  root.style.setProperty('--page-background', colors.background || '#ffffff')
  root.style.setProperty('--surface', colors.surface || '#f8faf9')
  root.style.setProperty('--line', colors.border || '#e4e7ec')
  root.style.setProperty('--container-width', `${Number(layout.container_width) || 1440}px`)
  root.style.setProperty('--page-gutter', `${Number(layout.page_gutter) || 32}px`)
  root.style.setProperty('--section-spacing', `${Number(layout.section_spacing) || 44}px`)
  root.style.setProperty('--grid-gap', `${Number(layout.grid_gap) || 18}px`)
  root.style.setProperty('--card-radius', `${Number(shape.card_radius ?? 16)}px`)
  root.style.setProperty('--button-radius', shape.button_radius === 999 ? '999px' : `${Number(shape.button_radius ?? 999)}px`)
  root.style.setProperty('--control-radius', `${Number(shape.control_radius ?? 10)}px`)
}
watch(siteSettings, applyDesign, { deep: true, immediate: true })
onMounted(applyDesign)
</script>

<template>
  <NuxtLayout>
    <NuxtPage />
    <MarketingConsentBanner />
  </NuxtLayout>
</template>
