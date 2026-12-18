<script setup lang="ts">
import type { UiIconName } from '../types/icons'
type Banner = { id: number; title: string; image_url: string; alt_text: string | null; link_url: string | null; placement: string }
type Product = { id: number; name: string; slug: string; category: string | null; image_url: string | null; price: number | string | null; regular_price: number | string | null; has_flash_sale: boolean; default_variant_id: number | null; in_stock?: boolean | null; stock_status?: 'in_stock' | 'out_of_stock' | 'untracked' }
type FlashSaleItem = { id: number; product_variant_id: number; product_name: string; product_slug: string; image_url?: string | null; regular_price: number | string; sale_price: number | string; quantity_remaining?: number | null }
type FlashSale = { id: number; title: string; slug: string; tagline: string | null; description: string | null; banner_image: string | null; starts_at: string; ends_at: string; items: FlashSaleItem[] }
type HomepageSettings = {
  hero_image_url: string; hero_title: string; hero_description: string
  primary_cta_label: string; primary_cta_url: string; secondary_cta_label: string; secondary_cta_url: string
  show_trust_highlights: boolean; show_flash_sales: boolean; show_featured_products: boolean
  flash_sales_title: string; featured_products_title: string; featured_products_description: string; featured_products_limit: number
  trust_highlights: { title: string; subtitle: string; icon: UiIconName }[]
  commitment_title: string; commitment_description: string; commitment_link_label: string; commitment_link_url: string
  why_title: string; why_points: string[]
  support_title: string; support_description: string; support_cta_label: string; support_cta_url: string
}
type ListResponse<T> = { data: T[]; current_page?: number; last_page?: number; total?: number }
const config = useRuntimeConfig()
const { locale, t } = useStorefrontLocale()
const marketing = useMarketingTracking()
const now = ref(Date.now())
const activeBannerIndex = ref(0)
let countdownTimer: ReturnType<typeof setInterval> | undefined
let bannerTimer: ReturnType<typeof setInterval> | undefined

const defaultHomepage: HomepageSettings = {
  hero_image_url: '', hero_title: 'Smart Weighing Solutions for a Better Tomorrow',
  hero_description: 'Discover our wide range of digital and industrial weighing scales with advanced features.',
  primary_cta_label: 'Shop Now', primary_cta_url: '/products',
  secondary_cta_label: 'Watch Video', secondary_cta_url: '',
  show_trust_highlights: true, show_flash_sales: true, show_featured_products: true,
  flash_sales_title: 'Flash Sale', featured_products_title: 'Our Featured Products',
  featured_products_description: 'Top selling products from Madina Scale', featured_products_limit: 5,
  trust_highlights: [
    { title: 'Free Delivery', subtitle: 'On Advance Payment', icon: 'truck' },
    { title: 'Secure Payment', subtitle: 'SSL Encrypted', icon: 'credit-card' },
    { title: '7 Days Return', subtitle: 'Easy Return Policy', icon: 'refresh-ccw' },
    { title: '24/7 Support', subtitle: 'Always Here', icon: 'headset' },
  ],
  commitment_title: 'Our Commitment', commitment_description: 'Quality products, reliable service and customer satisfaction.',
  commitment_link_label: 'Learn More', commitment_link_url: '/pages/about',
  why_title: 'Why Choose Madina Scale?', why_points: ['Premium Quality Products', 'Competitive Pricing', 'Professional Support'],
  support_title: 'Need Help?', support_description: 'Our support team is ready to assist you 24/7.',
  support_cta_label: 'Contact Us', support_cta_url: '/contact',
}
const { data: settingsResponse } = await useFetch<{ data: { homepage?: Partial<HomepageSettings> } }>(
  `${config.public.apiBase}/cms/site-settings`, { key: 'storefront-homepage-settings', default: () => ({ data: {} }) },
)
const homepage = computed<HomepageSettings>(() => ({ ...defaultHomepage, ...(settingsResponse.value?.data?.homepage ?? {}) }))
const { data: bannerResponse, pending: bannersPending, error: bannersError, refresh: refreshBanners } =
  await useFetch<{ data: Banner[] }>(`${config.public.apiBase}/cms/banners`, {
    key: 'storefront-homepage-banners', query: { placement: 'homepage' }, default: () => ({ data: [] }),
  })
const { data: productResponse, pending: productsPending, error: productsError, refresh: refreshProducts } =
  await useFetch<ListResponse<Product>>(`${config.public.apiBase}/products`, {
    key: 'storefront-homepage-featured-products',
    query: computed(() => ({ page: 1, per_page: Math.min(12, Math.max(1, Number(homepage.value.featured_products_limit) || 5)), sort: 'relevance' })),
    default: () => ({ data: [], current_page: 1, last_page: 1, total: 0 }),
  })
const { data: flashResponse, pending: flashPending, error: flashError, refresh: refreshFlashSales } =
  await useFetch<{ data: FlashSale[] }>(`${config.public.apiBase}/flash-sales`, {
    key: 'storefront-homepage-flash-sales', default: () => ({ data: [] }),
  })
const banners = computed(() => bannerResponse.value?.data ?? [])
const heroBanner = computed(() => banners.value[activeBannerIndex.value] ?? null)
const heroImage = computed(() => heroBanner.value?.image_url || homepage.value.hero_image_url || '')
const heroImageStyle = computed(() => heroImage.value ? { backgroundImage: `url(${JSON.stringify(heroImage.value)})` } : undefined)
const heroTitle = computed(() => heroBanner.value?.title || homepage.value.hero_title)
const heroTarget = computed(() => heroBanner.value?.link_url || homepage.value.primary_cta_url || '/products')
const products = computed(() => productResponse.value?.data ?? [])
const flashSales = computed(() => (flashResponse.value?.data ?? []).filter(sale => sale.items?.length && new Date(sale.ends_at).getTime() > now.value))
const featuredSale = computed(() => flashSales.value[0] ?? null)
const saleProducts = computed(() => featuredSale.value?.items.slice(0, 3) ?? [])
const saleCountdown = computed(() => {
  if (!featuredSale.value) return { days: '00', hours: '00', minutes: '00', seconds: '00' }
  const seconds = Math.max(0, Math.floor((new Date(featuredSale.value.ends_at).getTime() - now.value) / 1000))
  return {
    days: String(Math.floor(seconds / 86400)).padStart(2, '0'),
    hours: String(Math.floor((seconds % 86400) / 3600)).padStart(2, '0'),
    minutes: String(Math.floor((seconds % 3600) / 60)).padStart(2, '0'),
    seconds: String(seconds % 60).padStart(2, '0'),
  }
})
const heroExternal = computed(() => /^https?:\/\//i.test(heroTarget.value))
const heroInternalTarget = computed(() => heroExternal.value ? '/products' : (heroTarget.value.startsWith('/') && !heroTarget.value.startsWith('//') ? heroTarget.value : '/products'))
const secondCtaExternal = computed(() => /^https?:\/\//i.test(homepage.value.secondary_cta_url || ''))
const secondCtaInternal = computed(() => (homepage.value.secondary_cta_url || '').startsWith('/') ? homepage.value.secondary_cta_url : '/products')
const bottomSupportExternal = computed(() => /^https?:\/\//i.test(homepage.value.support_cta_url || ''))
const bottomSupportInternal = computed(() => (homepage.value.support_cta_url || '').startsWith('/') ? homepage.value.support_cta_url : '/contact')
const commitmentTarget = computed(() => homepage.value.commitment_link_url?.startsWith('/') ? homepage.value.commitment_link_url : '/pages/about')

function money(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return t('Contact for price', 'দাম জানতে যোগাযোগ করুন')
  const amount = Number(value)
  return Number.isFinite(amount) ? `৳${amount.toLocaleString(locale.value === 'bn' ? 'bn-BD' : 'en-BD', { maximumFractionDigits: 2 })}` : t('Contact for price', 'দাম জানতে যোগাযোগ করুন')
}
function discountPercent(regular: number | string, sale: number | string): number {
  const r = Number(regular), s = Number(sale)
  return Number.isFinite(r) && r > s && r > 0 ? Math.round(((r - s) / r) * 100) : 0
}
function trackList(items: Product[], listName: string) {
  if (!items.length) return
  marketing.track('view_item_list', { item_list_name: listName, items: items.slice(0, 20).map(item => ({
    item_id: String(item.default_variant_id || item.id), item_name: item.name,
    item_category: item.category || undefined, price: Number(item.price || 0),
  })) })
}
watch(products, items => trackList(items, homepage.value.featured_products_title), { immediate: true })
function selectSaleItem(item: FlashSaleItem) {
  marketing.track('select_item', { item_list_name: 'Homepage Flash Sale', items: [{ item_id: String(item.product_variant_id), item_name: item.product_name, price: Number(item.sale_price || 0) }] })
}
function selectBanner(index: number) { activeBannerIndex.value = index }
function nextBanner() { if (banners.value.length > 1) activeBannerIndex.value = (activeBannerIndex.value + 1) % banners.value.length }
function previousBanner() { if (banners.value.length > 1) activeBannerIndex.value = (activeBannerIndex.value - 1 + banners.value.length) % banners.value.length }
onMounted(() => {
  countdownTimer = setInterval(() => { now.value = Date.now() }, 1000)
  bannerTimer = setInterval(nextBanner, 6500)
})
onBeforeUnmount(() => {
  if (countdownTimer) clearInterval(countdownTimer)
  if (bannerTimer) clearInterval(bannerTimer)
})
useSeoMeta({
  title: 'MADINA Scale | Professional Weighing Solutions in Bangladesh',
  description: 'Shop digital, retail, commercial and industrial weighing scales from MADINA Scale.',
  ogTitle: 'MADINA Scale | Professional Weighing Solutions',
  ogDescription: 'Explore trusted weighing solutions for business and industry.',
  ogType: 'website',
})
</script>

<template>
  <main class="ms-home">
    <section class="ms-hero" aria-label="MADINA Scale homepage hero">
      <div class="ms-hero__image" :style="heroImageStyle" />
      <div class="ms-container ms-hero__content">
        <span class="ms-eyebrow">{{ t('Premium Quality', 'প্রিমিয়াম কোয়ালিটি') }}</span>
        <h1>{{ heroTitle }}</h1>
        <p>{{ homepage.hero_description }}</p>
        <div class="ms-hero__actions">
          <a v-if="heroExternal" :href="heroTarget" target="_blank" rel="noopener noreferrer" class="ms-btn ms-btn--primary">{{ homepage.primary_cta_label }} <UiIcon name="arrow-right" :size="17" /></a>
          <NuxtLink v-else :to="heroInternalTarget" class="ms-btn ms-btn--primary">{{ homepage.primary_cta_label }} <UiIcon name="arrow-right" :size="17" /></NuxtLink>
          <a v-if="homepage.secondary_cta_label && secondCtaExternal" :href="homepage.secondary_cta_url" target="_blank" rel="noopener noreferrer" class="ms-btn ms-btn--play"><UiIcon name="arrow-right" :size="17" />{{ homepage.secondary_cta_label }}</a>
          <NuxtLink v-else-if="homepage.secondary_cta_label && homepage.secondary_cta_url" :to="secondCtaInternal" class="ms-btn ms-btn--play"><UiIcon name="arrow-right" :size="17" />{{ homepage.secondary_cta_label }}</NuxtLink>
        </div>
      </div>
      <template v-if="banners.length > 1">
        <button class="ms-hero__arrow ms-hero__arrow--prev" type="button" aria-label="Previous banner" @click="previousBanner"><UiIcon name="arrow-right" :size="21" /></button>
        <button class="ms-hero__arrow ms-hero__arrow--next" type="button" aria-label="Next banner" @click="nextBanner"><UiIcon name="arrow-right" :size="21" /></button>
        <div class="ms-hero__dots"><button v-for="(banner,index) in banners" :key="banner.id" type="button" :aria-label="`Show banner ${index + 1}`" :class="{ active: index === activeBannerIndex }" @click="selectBanner(index)" /></div>
      </template>
    </section>

    <section v-if="homepage.show_trust_highlights" class="ms-benefits ms-container" aria-label="Store benefits">
      <div v-for="(benefit,index) in homepage.trust_highlights.slice(0,4)" :key="`${benefit.title}-${index}`" class="ms-benefit">
        <span class="ms-benefit__icon"><UiIcon :name="benefit.icon || 'check'" :size="24" /></span>
        <span><strong>{{ benefit.title }}</strong><small>{{ benefit.subtitle }}</small></span>
      </div>
    </section>

    <section v-if="homepage.show_flash_sales && featuredSale" class="ms-flash ms-container" aria-labelledby="ms-flash-title">
      <div class="ms-flash__intro">
        <span class="ms-flash__bolt"><UiIcon name="zap" :size="42" /></span>
        <h2 id="ms-flash-title">{{ homepage.flash_sales_title }}</h2>
        <p>{{ featuredSale.tagline || featuredSale.description || t('Grab the best deals with limited time offers!', 'সীমিত সময়ের বিশেষ অফারগুলো দেখে নিন!') }}</p>
        <div class="ms-countdown-label"><UiIcon name="history" :size="17" /> {{ t('Ends In:', 'শেষ হবে:') }}</div>
        <div class="ms-countdown">
          <div><strong>{{ saleCountdown.days }}</strong><small>{{ t('Days', 'দিন') }}</small></div>
          <div><strong>{{ saleCountdown.hours }}</strong><small>{{ t('Hours', 'ঘণ্টা') }}</small></div>
          <div><strong>{{ saleCountdown.minutes }}</strong><small>{{ t('Min', 'মিনিট') }}</small></div>
          <div><strong>{{ saleCountdown.seconds }}</strong><small>{{ t('Sec', 'সেকেন্ড') }}</small></div>
        </div>
        <NuxtLink to="/flash-sales" class="ms-flash__all">{{ t('View All Flash Sales', 'সব ফ্ল্যাশ সেল দেখুন') }} <UiIcon name="arrow-right" :size="16" /></NuxtLink>
      </div>
      <div class="ms-flash__products">
        <article v-for="item in saleProducts" :key="item.id" class="ms-sale-card">
          <span class="ms-sale-card__discount" v-if="discountPercent(item.regular_price,item.sale_price)">-{{ discountPercent(item.regular_price,item.sale_price) }}%</span>
          <NuxtLink :to="`/products/${item.product_slug}`" class="ms-sale-card__image" @click="selectSaleItem(item)">
            <StorefrontImage :src="item.image_url || null" :alt="item.image_url ? item.product_name : ''" kind="product" label="Flash sale product" dimensions="600 × 600 px" ratio="1 / 1" :width="600" :height="600" />
          </NuxtLink>
          <NuxtLink :to="`/products/${item.product_slug}`" class="ms-sale-card__name">{{ item.product_name }}</NuxtLink>
          <div class="ms-sale-card__price"><strong>{{ money(item.sale_price) }}</strong><del>{{ money(item.regular_price) }}</del></div>
          <div class="ms-sale-card__actions">
            <FlashSaleBuyActions :variant-id="item.product_variant_id" :product-name="item.product_name" :price="Number(item.sale_price)" />
          </div>
        </article>
      </div>
      <div v-if="saleProducts.length === 0 && flashPending" class="ms-inline-state">{{ t('Loading flash sale offers…', 'ফ্ল্যাশ সেল লোড হচ্ছে…') }}</div>
    </section>
    <section v-else-if="homepage.show_flash_sales && flashPending" class="ms-flash-placeholder ms-container"><span class="ms-flash__bolt"><UiIcon name="zap" :size="30" /></span><span>{{ t('Loading current flash sales…', 'চলমান ফ্ল্যাশ সেল খোঁজা হচ্ছে…') }}</span></section>
    <section v-else-if="homepage.show_flash_sales && flashError" class="ms-inline-state ms-container"><span>{{ t('Flash sales could not be loaded.', 'ফ্ল্যাশ সেল লোড করা যায়নি।') }}</span><button type="button" @click="refreshFlashSales()">{{ t('Retry', 'আবার চেষ্টা করুন') }}</button></section>

    <section v-if="homepage.show_featured_products" class="ms-featured ms-container" aria-labelledby="ms-featured-title">
      <div class="ms-section-head">
        <div><span class="ms-section-kicker">{{ t('MADE FOR YOUR BUSINESS', 'আপনার ব্যবসার জন্য') }}</span><h2 id="ms-featured-title">{{ homepage.featured_products_title }}</h2><p>{{ homepage.featured_products_description }}</p></div>
        <NuxtLink to="/products" class="ms-view-all">{{ t('View All Products', 'সব পণ্য দেখুন') }} <UiIcon name="arrow-right" :size="16" /></NuxtLink>
      </div>
      <div v-if="products.length" class="ms-featured__grid">
        <ProductCard v-for="product in products" :key="product.id" :product="product" />
      </div>
      <div v-else-if="productsPending" class="ms-inline-state">{{ t('Loading featured products…', 'পছন্দের পণ্য লোড হচ্ছে…') }}</div>
      <div v-else-if="productsError" class="ms-inline-state"><span>{{ t('Products could not be loaded.', 'পণ্য লোড করা যায়নি।') }}</span><button type="button" @click="refreshProducts()">{{ t('Retry', 'আবার চেষ্টা করুন') }}</button></div>
      <div v-else class="ms-inline-state">{{ t('Products will appear here when published.', 'পণ্য প্রকাশিত হলে এখানে দেখা যাবে।') }}</div>
    </section>

    <section class="ms-bottom-panels ms-container">
      <article class="ms-info-panel ms-info-panel--commit">
        <span class="ms-info-panel__icon"><UiIcon name="handshake" :size="38" /></span>
        <div><h3>{{ homepage.commitment_title }}</h3><p>{{ homepage.commitment_description }}</p><NuxtLink :to="commitmentTarget">{{ homepage.commitment_link_label }} <UiIcon name="arrow-right" :size="14" /></NuxtLink></div>
      </article>
      <article class="ms-info-panel ms-info-panel--why">
        <span class="ms-info-panel__icon"><UiIcon name="shield-check" :size="40" /></span>
        <div><h3>{{ homepage.why_title }}</h3><ul><li v-for="(point,index) in homepage.why_points" :key="index"><UiIcon name="check" :size="15" />{{ point }}</li></ul></div>
      </article>
      <article class="ms-info-panel ms-info-panel--support">
        <span class="ms-info-panel__icon"><UiIcon name="headset" :size="40" /></span>
        <div><h3>{{ homepage.support_title }}</h3><p>{{ homepage.support_description }}</p>
          <a v-if="bottomSupportExternal" :href="homepage.support_cta_url" target="_blank" rel="noopener noreferrer" class="ms-support-btn">{{ homepage.support_cta_label }} <UiIcon name="arrow-right" :size="14" /></a>
          <NuxtLink v-else :to="bottomSupportInternal" class="ms-support-btn">{{ homepage.support_cta_label }} <UiIcon name="arrow-right" :size="14" /></NuxtLink>
        </div>
      </article>
    </section>
  </main>
</template>

<style scoped>
.ms-home{--ms-green:#078744;--ms-dark:#063d2d;--ms-muted:#667085;color:#102a24;background:#fff;padding:0 0 34px}
.ms-container{width:min(1440px,calc(100% - 40px));margin-inline:auto}
.ms-hero{position:relative;isolation:isolate;min-height:440px;overflow:hidden;background:linear-gradient(110deg,#eaf9ef 0%,#f8fcf9 54%,#d9f5e3 100%);border-bottom:1px solid #e4f2e9}
.ms-hero::before{position:absolute;z-index:-1;inset:0;background:radial-gradient(ellipse at 4% 15%,rgba(122,231,157,.24),transparent 34%),linear-gradient(135deg,rgba(255,255,255,.45),transparent 55%);content:"";pointer-events:none}
.ms-hero__image{position:absolute;z-index:-2;inset:0;background-position:right center;background-size:68% 100%;background-repeat:no-repeat;transition:background-image .25s ease}
.ms-hero::after{position:absolute;z-index:-1;inset:0;background:linear-gradient(90deg,#effaf3 0%,rgba(239,250,243,.98) 34%,rgba(239,250,243,.72) 47%,rgba(239,250,243,0) 67%);content:"";pointer-events:none}
.ms-hero__content{position:relative;z-index:1;width:min(1440px,calc(100% - 40px));min-height:440px;display:flex;flex-direction:column;align-items:flex-start;justify-content:center;padding:48px 5.5% 66px}
.ms-eyebrow{display:inline-flex;align-items:center;gap:7px;padding:8px 16px;border:1px solid rgba(255,255,255,.72);border-radius:999px;background:linear-gradient(135deg,#079b50,#0a8745);color:#fff;font-size:12px;font-weight:850;letter-spacing:.02em;box-shadow:0 8px 22px rgba(7,135,68,.16)}
.ms-hero h1{max-width:590px;margin:16px 0 14px;color:#082f26;font-size:clamp(36px,4.35vw,62px);line-height:1.02;letter-spacing:-2.1px;font-weight:950;text-wrap:balance;text-shadow:0 1px 0 rgba(255,255,255,.25)}
.ms-hero p{max-width:490px;margin:0;color:#233f37;font-size:clamp(14px,1.25vw,17px);line-height:1.7;font-weight:520}
.ms-hero__content>*{max-width:49%}
.ms-hero__actions{display:flex;align-items:center;gap:14px;margin-top:20px}
.ms-btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:48px;padding:0 22px;border-radius:999px;font-size:13px;font-weight:850;transition:transform .18s ease,box-shadow .18s ease,background .18s ease}
.ms-btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px #052c1c24}
.ms-btn:focus-visible,.ms-hero__arrow:focus-visible,.ms-hero__dots button:focus-visible{outline:3px solid #ffcf4a;outline-offset:3px}
.ms-btn--primary{background:#078744;color:#fff}
.ms-btn--play{background:#ffffffd9;border:1px solid #c8e6d2;color:#064b32}
.ms-hero__arrow{position:absolute;z-index:2;top:50%;display:grid;place-items:center;width:44px;height:44px;border:1px solid #e1eee6;border-radius:50%;background:#ffffffed;color:#08783e;box-shadow:0 8px 24px #123b2520;transform:translateY(-50%);cursor:pointer;transition:transform .18s ease,box-shadow .18s ease}
.ms-hero__arrow:hover{transform:translateY(-50%) scale(1.07);box-shadow:0 12px 28px #123b2528}
.ms-hero__arrow--prev{left:14px}.ms-hero__arrow--prev :deep(svg){transform:rotate(180deg)}.ms-hero__arrow--next{right:14px}
.ms-hero__dots{position:absolute;z-index:2;bottom:18px;left:50%;display:flex;gap:9px;transform:translateX(-50%);padding:8px 12px;border:1px solid #ffffffa8;border-radius:999px;background:#ffffffa8;backdrop-filter:blur(10px)}
.ms-hero__dots button{width:8px;height:8px;border:0;border-radius:50%;background:#aebdb6;cursor:pointer}
.ms-hero__dots button.active{width:22px;border-radius:9px;background:#08783e}
.ms-benefits{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;margin-top:14px;padding:10px 8px;border:1px solid #e6f0ea;border-radius:18px;background:#f8fbf9;box-shadow:0 4px 16px #173d2510}
.ms-benefit{display:flex;align-items:center;gap:11px;padding:8px 18px;border-right:1px solid #e0eae4}
.ms-benefit:last-child{border:0}
.ms-benefit__icon{display:grid;place-items:center;flex:none;width:42px;height:42px;border-radius:50%;background:#e5f5eb;color:#078744}
.ms-benefit strong,.ms-benefit small{display:block}
.ms-benefit strong{font-size:13px;font-weight:850;color:#12392d}
.ms-benefit small{margin-top:3px;color:#667085;font-size:11px}
.ms-flash{display:grid;grid-template-columns:minmax(240px,.92fr) minmax(0,2.08fr);gap:16px;margin-top:18px;padding:18px;border-radius:20px;background:radial-gradient(circle at 12% 0%,#1baa57,#08743a 50%,#baf0c6 145%);box-shadow:0 12px 28px #07874420}
.ms-flash__intro{display:flex;flex-direction:column;align-items:flex-start;justify-content:center;padding:12px 8px;color:#fff}
.ms-flash__bolt{display:grid;place-items:center;width:48px;height:48px;border-radius:14px;background:#ffffff24;color:#ffdf36}
.ms-flash__intro h2{margin:9px 0 5px;color:#fff;font-size:clamp(25px,2.7vw,36px);font-weight:950;letter-spacing:-.8px}
.ms-flash__intro p{max-width:260px;margin:0;color:#e8fff0;font-size:13px;line-height:1.5}
.ms-countdown-label{display:flex;align-items:center;gap:6px;margin-top:14px;padding:6px 10px;border-radius:8px;background:#ffdc37;color:#173b20;font-size:11px;font-weight:900}
.ms-countdown{display:flex;gap:7px;margin-top:8px}
.ms-countdown>div{display:flex;min-width:49px;flex-direction:column;align-items:center;padding:7px 6px;border-radius:10px;background:#fff;color:#0b5734}
.ms-countdown strong{font-size:20px;line-height:1.1;font-weight:950}.ms-countdown small{margin-top:2px;font-size:9px;font-weight:750}
.ms-flash__all{display:inline-flex;align-items:center;gap:7px;margin-top:14px;padding:10px 14px;border-radius:999px;background:#fff;color:#08743a;font-size:11px;font-weight:900}
.ms-flash__products{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;align-items:stretch}
.ms-sale-card{position:relative;display:flex;min-width:0;flex-direction:column;padding:10px;border:1px solid #e5eee8;border-radius:15px;background:#fff;box-shadow:0 6px 16px #002c1518}
.ms-sale-card__discount{position:absolute;z-index:1;top:9px;left:9px;padding:5px 8px;border-radius:999px;background:#079b50;color:#fff;font-size:10px;font-weight:900}
.ms-sale-card__image{display:block;width:100%;aspect-ratio:1.12;overflow:hidden;border-radius:10px;background:#f8faf9}
.ms-sale-card__image :deep(.storefront-image),.ms-sale-card__image :deep(.image-placeholder){width:100%;height:100%}
.ms-sale-card__name{display:-webkit-box;min-height:36px;overflow:hidden;margin-top:7px;color:#17392e;font-size:12px;font-weight:850;line-height:1.35;-webkit-box-orient:vertical;-webkit-line-clamp:2}
.ms-sale-card__price{display:flex;align-items:baseline;gap:7px;margin:5px 0 8px}
.ms-sale-card__price strong{color:#078744;font-size:16px;font-weight:950}
.ms-sale-card__price del{color:#8a9690;font-size:10px}
.ms-sale-card__actions{margin-top:auto}
.ms-sale-card__actions :deep(.sale-actions){display:grid;gap:5px}
.ms-sale-card__actions :deep(button){width:100%;min-height:31px;border-radius:8px;font-size:10px;font-weight:850}
.ms-flash-placeholder{display:flex;align-items:center;gap:15px;margin-top:18px;padding:25px;border-radius:18px;background:#eaf8ef;color:#075b35;font-weight:800}
.ms-section-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:16px}
.ms-featured{padding-top:30px}
.ms-section-kicker{color:#078744;font-size:10px;font-weight:900;letter-spacing:.13em}
.ms-section-head h2{margin:5px 0 3px;color:#092f26;font-size:clamp(23px,2.5vw,31px);font-weight:950;letter-spacing:-.8px}
.ms-section-head p{margin:0;color:#667085;font-size:12px}
.ms-view-all{display:inline-flex;align-items:center;gap:7px;flex:none;color:#078744;font-size:12px;font-weight:900}
.ms-featured__grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:13px}
.ms-featured__grid :deep(.product-card){height:100%;border:1px solid #e5eee8;border-radius:15px;background:#fff;box-shadow:0 5px 16px #183c2610;overflow:hidden}
.ms-featured__grid :deep(.product-card__media){display:block;aspect-ratio:1.1;background:#f8faf9}
.ms-featured__grid :deep(.product-card__media .storefront-image){width:100%;height:100%}
.ms-featured__grid :deep(.product-card__body){padding:11px}
.ms-featured__grid :deep(.product-card__name){min-height:34px;font-size:12px;line-height:1.35}
.ms-featured__grid :deep(.product-card__action){min-height:34px}
.ms-bottom-panels{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin-top:24px}
.ms-info-panel{display:flex;align-items:center;gap:14px;min-width:0;padding:18px;border:1px solid #e2f0e7;border-radius:17px;background:linear-gradient(135deg,#effaf3,#e2f6e9)}
.ms-info-panel--why{background:linear-gradient(135deg,#edf9ef,#dff5e5)}
.ms-info-panel--support{background:linear-gradient(135deg,#e9f7f7,#e0f5ec)}
.ms-info-panel__icon{display:grid;place-items:center;flex:none;width:64px;height:64px;border-radius:50%;background:#ffffffa8;color:#078744}
.ms-info-panel h3{margin:0 0 6px;color:#103a2e;font-size:14px;font-weight:900}
.ms-info-panel p{margin:0;color:#52665d;font-size:11px;line-height:1.5}
.ms-info-panel a{display:inline-flex;align-items:center;gap:5px;margin-top:9px;color:#078744;font-size:11px;font-weight:900}
.ms-info-panel ul{display:grid;gap:5px;margin:0;padding:0;list-style:none}
.ms-info-panel li{display:flex;align-items:center;gap:6px;color:#496358;font-size:10px;font-weight:700}
.ms-info-panel li :deep(svg){color:#07964b}
.ms-support-btn{padding:7px 11px;border-radius:999px;background:#078744;color:#fff!important}
.ms-inline-state{display:flex;align-items:center;justify-content:center;gap:10px;min-height:85px;padding:18px;border:1px dashed #cbded1;border-radius:13px;color:#667085;font-size:12px;text-align:center}
.ms-inline-state button{color:#078744;font-weight:850;text-decoration:underline}
@media(max-width:1050px){.ms-hero,.ms-hero__content{min-height:390px}.ms-hero__content{padding-left:5%;padding-right:5%}.ms-hero__image{background-size:64% 100%}.ms-hero h1{max-width:52%}.ms-hero p{max-width:46%}.ms-featured__grid{grid-template-columns:repeat(3,minmax(0,1fr))}.ms-benefit{padding-inline:10px}.ms-flash{grid-template-columns:1fr}.ms-flash__intro{display:grid;grid-template-columns:auto 1fr;column-gap:12px}.ms-flash__intro h2{align-self:end}.ms-flash__intro p,.ms-countdown-label,.ms-countdown,.ms-flash__all{grid-column:1/-1}}
@media(max-width:720px){.ms-container{width:calc(100% - 24px)}.ms-hero{min-height:490px}.ms-hero__image{background-position:center bottom;background-size:100% 52%}.ms-hero::after{background:linear-gradient(180deg,#effaf3 0%,rgba(239,250,243,.98) 43%,rgba(239,250,243,.84) 55%,rgba(239,250,243,.02) 78%,rgba(239,250,243,0) 100%)}.ms-hero__content{width:100%;min-height:490px;justify-content:flex-start;padding:34px 30px 235px}.ms-hero__content>*{max-width:100%}.ms-hero h1{max-width:100%;margin:12px 0 10px;font-size:clamp(30px,8vw,40px);letter-spacing:-1.1px}.ms-hero p{max-width:100%;font-size:13px;line-height:1.55}.ms-hero__actions{flex-wrap:wrap;gap:9px;margin-top:16px}.ms-btn{min-height:42px;padding-inline:16px;font-size:12px}.ms-hero__arrow{top:61%;width:34px;height:34px}.ms-hero__arrow--prev{left:9px}.ms-hero__arrow--next{right:9px}.ms-hero__dots{bottom:12px}.ms-benefits{grid-template-columns:repeat(2,minmax(0,1fr));padding:7px}.ms-benefit{padding:8px;border-right:0}.ms-benefit__icon{width:35px;height:35px}.ms-benefit strong{font-size:11px}.ms-benefit small{font-size:9px}.ms-flash{padding:12px;gap:10px}.ms-flash__intro{padding:8px 5px}.ms-flash__products{grid-template-columns:repeat(2,minmax(0,1fr))}.ms-sale-card:last-child:nth-child(odd){display:none}.ms-sale-card{padding:7px}.ms-sale-card__name{font-size:10px}.ms-sale-card__price strong{font-size:13px}.ms-countdown>div{min-width:42px}.ms-countdown strong{font-size:17px}.ms-section-head{align-items:flex-start}.ms-section-head h2{font-size:22px}.ms-section-head p{font-size:10px}.ms-view-all{font-size:10px}.ms-featured__grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.ms-featured__grid :deep(.product-card__body){padding:8px}.ms-bottom-panels{grid-template-columns:1fr;gap:9px}.ms-info-panel{padding:14px}.ms-info-panel__icon{width:52px;height:52px}}
@media(max-width:380px){.ms-hero{min-height:470px}.ms-hero__content{min-height:470px;padding-inline:22px;padding-bottom:220px}.ms-hero h1{font-size:29px}.ms-hero__image{background-size:100% 48%}.ms-featured__grid{gap:7px}.ms-benefit{gap:6px}.ms-benefit__icon{width:31px;height:31px}}
</style>
