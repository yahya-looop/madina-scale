<script setup lang="ts">
type Category = {
  id: number
  name: string
  slug: string
  image_url: string | null
  children?: Category[]
}
type Product = {
  id: number
  name: string
  slug: string
  category: string | null
  image_url: string | null
  price: number | string | null
  regular_price: number | string | null
  has_flash_sale: boolean
  default_variant_id: number | null
  in_stock?: boolean | null
  stock_status?: 'in_stock' | 'out_of_stock' | 'untracked'
}
type Banner = {
  id: number
  title: string
  image_url: string
  alt_text: string | null
  link_url: string | null
  placement: string
}
type FlashSaleItem = {
  id: number
  product_name: string
  product_slug: string
  image_url?: string | null
  regular_price: number | string
  sale_price: number | string
}
type FlashSale = {
  id: number
  title: string
  slug: string
  tagline: string | null
  description: string | null
  banner_image: string | null
  ends_at: string
  items: FlashSaleItem[]
}
type ListResponse<T> = { data: T[]; current_page?: number; last_page?: number; total?: number }

const config = useRuntimeConfig()
const { locale, t } = useStorefrontLocale()
const marketing = useMarketingTracking()

const { data: bannerResponse } =
  await useFetch<{ data: Banner[] }>(`${config.public.apiBase}/cms/banners`, {
    key: 'storefront-homepage-banners',
    query: { placement: 'homepage' },
    default: () => ({ data: [] }),
  })
const { data: categoryResponse, pending: categoriesPending, error: categoriesError, refresh: refreshCategories } =
  await useFetch<{ data: Category[] }>(`${config.public.apiBase}/categories`, {
    key: 'storefront-homepage-categories',
    default: () => ({ data: [] }),
  })
const { data: productResponse, pending: productsPending, error: productsError, refresh: refreshProducts } =
  await useFetch<ListResponse<Product>>(`${config.public.apiBase}/products`, {
    key: 'storefront-homepage-new-arrivals',
    query: { page: 1, per_page: 8, sort: 'newest' },
    default: () => ({ data: [], current_page: 1, last_page: 1, total: 0 }),
  })
const { data: flashResponse, pending: flashPending, error: flashError, refresh: refreshFlashSales } =
  await useFetch<{ data: FlashSale[] }>(`${config.public.apiBase}/flash-sales`, {
    key: 'storefront-homepage-flash-sales',
    default: () => ({ data: [] }),
  })

const banners = computed(() => bannerResponse.value?.data ?? [])
const categories = computed(() => categoryResponse.value?.data ?? [])
const products = computed(() => productResponse.value?.data ?? [])
const flashSales = computed(() => (flashResponse.value?.data ?? []).filter(sale => sale.items?.length))
const heroBanner = computed(() => banners.value[0] ?? null)
const featuredSale = computed(() => flashSales.value[0] ?? null)
const saleProducts = computed(() => featuredSale.value?.items.slice(0, 4) ?? [])
function money(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return t('Contact for price', 'দাম জানতে যোগাযোগ করুন')
  const amount = Number(value)
  return Number.isFinite(amount) ? `৳${amount.toLocaleString(locale.value === 'bn' ? 'bn-BD' : 'en-BD', { maximumFractionDigits: 2 })}` : t('Contact for price', 'দাম জানতে যোগাযোগ করুন')
}
function safeBannerTarget(value: string | null): string {
  if (!value) return '/products'
  if (/^https?:\/\//i.test(value)) return value
  if (value.startsWith('/') && !value.startsWith('//')) return value
  return '/products'
}
function bannerIsExternal(value: string | null): boolean {
  return Boolean(value && /^https?:\/\//i.test(value))
}
function trackProductList(items: Product[], listName: string) {
  if (!items.length) return
  marketing.track('view_item_list', {
    item_list_name: listName,
    items: items.slice(0, 20).map(item => ({
      item_id: String(item.default_variant_id || item.id),
      item_name: item.name,
      item_category: item.category || undefined,
      price: Number(item.price || 0),
    })),
  })
}
watch(products, items => trackProductList(items, 'Homepage new arrivals'), { immediate: true })

useSeoMeta({
  title: 'MADINA Scale | Professional Weighing Solutions in Bangladesh',
  description: 'Explore digital weighing scales, commercial scales and professional weighing solutions from MADINA Scale. Shop trusted weighing products in Bangladesh.',
  ogTitle: 'MADINA Scale | Professional Weighing Solutions',
  ogDescription: 'Explore digital weighing scales and professional weighing solutions from MADINA Scale.',
  ogType: 'website',
})
</script>

<template>
  <main class="home-page">
    <section class="home-hero" aria-label="Welcome to MADINA Scale">
      <div class="home-container home-hero__inner">
        <div v-if="heroBanner" class="home-hero__banner">
          <img :src="heroBanner.image_url" :alt="heroBanner.alt_text || heroBanner.title" fetchpriority="high">
          <div class="home-hero__shade" />
          <div class="home-hero__copy">
            <span class="home-eyebrow">{{ t('WEIGHING A BETTER TOMORROW', 'আগামীর নির্ভুল ওজন') }}</span>
            <h1>{{ heroBanner.title }}</h1>
            <p>{{ t('Explore dependable weighing solutions for retail, business and industry.', 'খুচরা ব্যবসা, বাণিজ্য ও শিল্পের জন্য নির্ভরযোগ্য ওজন পরিমাপের সমাধান দেখুন।') }}</p>
            <NuxtLink v-if="!bannerIsExternal(heroBanner.link_url)" :to="safeBannerTarget(heroBanner.link_url)" class="home-primary-cta">
              {{ t('Explore products', 'পণ্য দেখুন') }} <UiIcon name="arrow-right" :size="17" />
            </NuxtLink>
            <a v-else :href="safeBannerTarget(heroBanner.link_url)" target="_blank" rel="noopener noreferrer" class="home-primary-cta">
              {{ t('Explore products', 'পণ্য দেখুন') }} <UiIcon name="arrow-up-right" :size="17" />
            </a>
          </div>
        </div>
        <div v-else class="home-hero__fallback">
          <div class="home-hero__fallback-copy">
            <span class="home-eyebrow">{{ t('MADINA SCALE · WEIGHING A BETTER TOMORROW', 'মদিনা স্কেল · নির্ভুল ওজন, নির্ভরতার প্রতিশ্রুতি') }}</span>
            <h1>{{ t('Precision you can trust. Solutions built for your business.', 'নির্ভুলতায় আস্থা। আপনার ব্যবসার জন্য সঠিক সমাধান।') }}</h1>
            <p>{{ t('Discover digital, retail and commercial weighing solutions from MADINA Scale.', 'মদিনা স্কেলের ডিজিটাল, রিটেইল ও কমার্শিয়াল ওজন মাপার পণ্য আবিষ্কার করুন।') }}</p>
            <NuxtLink to="/products" class="home-primary-cta">{{ t('Shop all products', 'সব পণ্য দেখুন') }} <UiIcon name="arrow-right" :size="17" /></NuxtLink>
          </div>
          <div class="home-hero__visual" aria-hidden="true">
            <span class="home-hero__orbit home-hero__orbit--one" />
            <span class="home-hero__orbit home-hero__orbit--two" />
            <span class="home-hero__scale"><UiIcon name="scale" :size="88" /></span>
          </div>
        </div>
      </div>
    </section>

    <section class="home-benefits" aria-label="Shopping benefits">
      <div class="home-container home-benefits__grid">
        <div><span class="home-benefit-icon"><UiIcon name="badge-check" :size="21" /></span><span><strong>{{ t('Trusted solutions', 'বিশ্বস্ত সমাধান') }}</strong><small>{{ t('For business and industry', 'ব্যবসা ও শিল্পের জন্য') }}</small></span></div>
        <div><span class="home-benefit-icon"><UiIcon name="headset" :size="21" /></span><span><strong>{{ t('Expert assistance', 'বিশেষজ্ঞ সহায়তা') }}</strong><small>{{ t('Support when you need it', 'প্রয়োজনে সহায়তা') }}</small></span></div>
        <div><span class="home-benefit-icon"><UiIcon name="truck" :size="21" /></span><span><strong>{{ t('Order tracking', 'অর্ডার ট্র্যাকিং') }}</strong><small>{{ t('Stay updated on delivery', 'ডেলিভারির খবর জানুন') }}</small></span></div>
        <div><span class="home-benefit-icon"><UiIcon name="shield-check" :size="21" /></span><span><strong>{{ t('Warranty support', 'ওয়ারেন্টি সাপোর্ট') }}</strong><small>{{ t('After-sales care', 'বিক্রয়-পরবর্তী সেবা') }}</small></span></div>
      </div>
    </section>

    <section class="home-section home-container" aria-labelledby="home-categories-title">
      <div class="home-section-heading">
        <div><span class="home-section-kicker">{{ t('FIND WHAT YOU NEED', 'আপনার প্রয়োজনীয় পণ্য খুঁজুন') }}</span><h2 id="home-categories-title">{{ t('Shop by category', 'ক্যাটাগরি অনুযায়ী কিনুন') }}</h2><p>{{ t('Explore our range of weighing solutions.', 'আমাদের বিভিন্ন ধরনের ওজন পরিমাপের সমাধান দেখুন।') }}</p></div>
        <NuxtLink to="/products" class="home-text-link">{{ t('All categories & products', 'সব ক্যাটাগরি ও পণ্য') }} <UiIcon name="arrow-right" :size="16" /></NuxtLink>
      </div>
      <div v-if="categories.length" class="home-category-grid">
        <NuxtLink v-for="category in categories.slice(0, 8)" :key="category.id" :to="{ path: '/products', query: { category: category.slug } }" class="home-category-card">
          <span class="home-category-card__image">
            <img v-if="category.image_url" :src="category.image_url" :alt="category.name" loading="lazy">
            <UiIcon v-else name="scale" :size="34" />
          </span>
          <strong>{{ category.name }}</strong>
          <span>{{ t('Explore products', 'পণ্য দেখুন') }} <UiIcon name="arrow-right" :size="14" /></span>
        </NuxtLink>
      </div>
      <div v-else-if="categoriesPending" class="home-inline-state">{{ t('Loading categories…', 'ক্যাটাগরি লোড হচ্ছে…') }}</div>
      <div v-else-if="categoriesError" class="home-inline-state home-inline-state--error"><span>{{ t('Categories are temporarily unavailable.', 'ক্যাটাগরি আপাতত পাওয়া যাচ্ছে না।') }}</span><button type="button" @click="refreshCategories()">{{ t('Retry', 'আবার চেষ্টা করুন') }}</button></div>
      <div v-else class="home-inline-state">{{ t('Categories will appear here when published.', 'ক্যাটাগরি প্রকাশিত হলে এখানে দেখা যাবে।') }}</div>
    </section>

    <section v-if="featuredSale" class="home-sale-section">
      <div class="home-container">
        <div class="home-sale-banner" :style="{ backgroundImage: featuredSale.banner_image ? `linear-gradient(90deg, rgba(5,52,32,.94), rgba(5,52,32,.58)), url('${featuredSale.banner_image.replace(/['\\]/g, '')}')` : undefined }">
          <div><span class="home-section-kicker home-section-kicker--light"><UiIcon name="zap" :size="14" /> {{ t('LIMITED-TIME OFFERS', 'সীমিত সময়ের অফার') }}</span><h2>{{ featuredSale.title }}</h2><p>{{ featuredSale.tagline || featuredSale.description || t('Explore selected products at special prices.', 'বিশেষ দামে নির্বাচিত পণ্যগুলো দেখুন।') }}</p></div>
          <NuxtLink to="/flash-sales" class="home-sale-cta">{{ t('View flash deals', 'ফ্ল্যাশ ডিল দেখুন') }} <UiIcon name="arrow-right" :size="16" /></NuxtLink>
        </div>
        <div v-if="saleProducts.length" class="home-sale-products">
          <article v-for="item in saleProducts" :key="item.id" class="home-sale-product">
            <NuxtLink :to="`/products/${item.product_slug}`" class="home-sale-product__image"><StorefrontImage :src="item.image_url || null" :alt="item.image_url ? item.product_name : ''" kind="product" label="Flash sale product" dimensions="600 × 600 px" ratio="1 / 1" :width="600" :height="600" /></NuxtLink>
            <div><NuxtLink :to="`/products/${item.product_slug}`" class="home-sale-product__name">{{ item.product_name }}</NuxtLink><strong>{{ money(item.sale_price) }}</strong><del>{{ money(item.regular_price) }}</del></div>
          </article>
        </div>
      </div>
    </section>
    <section v-else-if="flashPending" class="home-section home-container"><div class="home-inline-state">{{ t('Checking current offers…', 'চলমান অফার খোঁজা হচ্ছে…') }}</div></section>
    <section v-else-if="flashError" class="home-section home-container"><div class="home-inline-state home-inline-state--error"><span>{{ t('Offers could not be loaded.', 'অফার লোড করা যায়নি।') }}</span><button type="button" @click="refreshFlashSales()">{{ t('Retry', 'আবার চেষ্টা করুন') }}</button></div></section>

    <section class="home-section home-container" aria-labelledby="home-products-title">
      <div class="home-section-heading">
        <div><span class="home-section-kicker">{{ t('JUST ARRIVED', 'নতুন সংযোজন') }}</span><h2 id="home-products-title">{{ t('New arrivals', 'নতুন পণ্য') }}</h2><p>{{ t('Take a look at the latest products in our catalogue.', 'আমাদের ক্যাটালগের সর্বশেষ পণ্যগুলো দেখুন।') }}</p></div>
        <NuxtLink to="/products?sort=newest" class="home-text-link">{{ t('View all products', 'সব পণ্য দেখুন') }} <UiIcon name="arrow-right" :size="16" /></NuxtLink>
      </div>
      <div v-if="products.length" class="product-grid home-product-grid">
        <ProductCard v-for="product in products" :key="product.id" :product="product" />
      </div>
      <div v-else-if="productsPending" class="home-inline-state">{{ t('Loading latest products…', 'সর্বশেষ পণ্য লোড হচ্ছে…') }}</div>
      <div v-else-if="productsError" class="home-inline-state home-inline-state--error"><span>{{ t('Products could not be loaded.', 'পণ্য লোড করা যায়নি।') }}</span><button type="button" @click="refreshProducts()">{{ t('Retry', 'আবার চেষ্টা করুন') }}</button></div>
      <div v-else class="home-inline-state">{{ t('Products will appear here when published.', 'পণ্য প্রকাশিত হলে এখানে দেখা যাবে।') }} <NuxtLink to="/products">{{ t('Browse catalogue', 'ক্যাটালগ দেখুন') }}</NuxtLink></div>
    </section>

    <section v-if="banners.length > 1" class="home-promo-section home-container" aria-label="More promotions">
      <a v-for="banner in banners.slice(1, 3)" :key="banner.id" :href="safeBannerTarget(banner.link_url)" :target="bannerIsExternal(banner.link_url) ? '_blank' : undefined" :rel="bannerIsExternal(banner.link_url) ? 'noopener noreferrer' : undefined" class="home-promo-banner">
        <img :src="banner.image_url" :alt="banner.alt_text || banner.title" loading="lazy">
        <span>{{ banner.title }}</span>
      </a>
    </section>

    <section class="home-cta-section">
      <div class="home-container home-cta-section__inner">
        <div><span class="home-section-kicker home-section-kicker--light">{{ t('NEED HELP CHOOSING?', 'সঠিক পণ্য বাছাইয়ে সহায়তা প্রয়োজন?') }}</span><h2>{{ t('Let’s find the right weighing solution for you.', 'আপনার প্রয়োজনের সঠিক ওজন মাপার সমাধান খুঁজে নিই।') }}</h2><p>{{ t('Talk to our team or track an existing order anytime.', 'আমাদের টিমের সঙ্গে কথা বলুন অথবা আপনার অর্ডার ট্র্যাক করুন।') }}</p></div>
        <div class="home-cta-actions"><NuxtLink to="/contact" class="home-primary-cta">{{ t('Contact our team', 'যোগাযোগ করুন') }} <UiIcon name="arrow-right" :size="16" /></NuxtLink><NuxtLink to="/track-order" class="home-secondary-cta">{{ t('Track an order', 'অর্ডার ট্র্যাক করুন') }}</NuxtLink></div>
      </div>
    </section>
  </main>
</template>

<style scoped>
.home-page{background:#fff;color:var(--ink-900);padding-bottom:0}
.home-container{width:min(var(--container-width,1440px),calc(100% - 64px));margin-inline:auto}
.home-hero{padding:24px 0 0}
.home-hero__banner,.home-hero__fallback{position:relative;isolation:isolate;display:flex;align-items:center;min-height:390px;overflow:hidden;border-radius:22px;background:linear-gradient(115deg,#064b2d,#087a48 62%,#16865a);color:#fff;box-shadow:0 18px 48px rgba(4,75,45,.14)}
.home-hero__banner>img{position:absolute;z-index:-2;inset:0;width:100%;height:100%;object-fit:cover}
.home-hero__shade{position:absolute;z-index:-1;inset:0;background:linear-gradient(90deg,rgba(3,42,25,.91),rgba(3,42,25,.67) 54%,rgba(3,42,25,.12))}
.home-hero__copy,.home-hero__fallback-copy{position:relative;z-index:1;max-width:760px;padding:clamp(28px,5vw,68px)}
.home-eyebrow,.home-section-kicker{display:inline-flex;align-items:center;gap:7px;color:var(--brand-700);font-size:10px;font-weight:900;letter-spacing:.16em}
.home-eyebrow{color:#c8f2d9}
.home-hero h1{max-width:760px;margin:15px 0 13px;color:#fff;font-size:clamp(32px,4.6vw,58px);font-weight:900;line-height:1.08;letter-spacing:-1.8px}
.home-hero p{max-width:590px;margin:0 0 24px;color:#e7f5ec;font-size:15px;line-height:1.75}
.home-primary-cta,.home-secondary-cta{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:46px;padding:0 19px;border:1px solid transparent;border-radius:999px;background:#fff;color:#075c37;font-size:13px;font-weight:850;transition:transform .18s ease,box-shadow .18s ease}
.home-primary-cta:hover,.home-secondary-cta:hover{transform:translateY(-2px);box-shadow:0 8px 22px rgba(0,0,0,.15)}
.home-hero__visual{position:absolute;right:7%;top:50%;display:grid;place-items:center;width:300px;aspect-ratio:1;transform:translateY(-50%)}
.home-hero__orbit{position:absolute;aspect-ratio:1;border:1px solid rgba(255,255,255,.19);border-radius:50%}
.home-hero__orbit--one{width:78%}.home-hero__orbit--two{width:100%}
.home-hero__scale{display:grid;place-items:center;width:116px;height:116px;border:1px solid rgba(255,255,255,.3);border-radius:30px;background:rgba(255,255,255,.13);color:#fff;transform:rotate(-8deg);backdrop-filter:blur(10px)}
.home-benefits{border-bottom:1px solid var(--line);background:#fbfdfb}
.home-benefits__grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px;padding-block:22px}
.home-benefits__grid>div{display:flex;align-items:center;gap:12px;min-width:0}
.home-benefit-icon{display:grid;place-items:center;flex:none;width:42px;height:42px;border-radius:13px;background:#eaf5ee;color:var(--brand-700)}
.home-benefits strong,.home-benefits small{display:block}.home-benefits strong{color:var(--ink-900);font-size:12px;font-weight:850}.home-benefits small{margin-top:3px;color:var(--ink-500);font-size:10px}
.home-section{padding-block:52px}
.home-section-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin-bottom:22px}
.home-section-heading h2{margin:7px 0 5px;color:var(--ink-900);font-size:clamp(23px,2.5vw,30px);font-weight:900;letter-spacing:-.8px}
.home-section-heading p{margin:0;color:var(--ink-500);font-size:13px}
.home-text-link{display:inline-flex;align-items:center;gap:7px;flex:none;color:var(--brand-700);font-size:12px;font-weight:850}
.home-text-link:hover{text-decoration:underline}
.home-category-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px}
.home-category-card{display:flex;min-width:0;flex-direction:column;align-items:flex-start;gap:9px;padding:16px;border:1px solid var(--line);border-radius:15px;background:#fff;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}
.home-category-card:hover{transform:translateY(-3px);border-color:#b9d8c3;box-shadow:0 12px 28px rgba(16,24,40,.07)}
.home-category-card__image{display:grid;place-items:center;width:100%;aspect-ratio:1.8/1;overflow:hidden;border-radius:10px;background:#f2f7f3;color:var(--brand-700)}
.home-category-card__image img{width:100%;height:100%;object-fit:contain;padding:8px}
.home-category-card>strong{color:var(--ink-900);font-size:14px;font-weight:850}
.home-category-card>span:last-child{display:inline-flex;align-items:center;gap:5px;color:var(--brand-700);font-size:11px;font-weight:800}
.home-sale-section{padding-block:14px 46px}
.home-sale-banner{display:flex;align-items:center;justify-content:space-between;gap:24px;min-height:176px;padding:28px 34px;border-radius:18px;background-color:#075b38;background-position:center;background-size:cover;color:#fff}
.home-section-kicker--light{color:#c7efd7}
.home-sale-banner h2{margin:9px 0 6px;color:#fff;font-size:clamp(23px,3vw,34px);font-weight:900}
.home-sale-banner p{max-width:680px;margin:0;color:#e4f4e9;font-size:13px;line-height:1.65}
.home-sale-cta{display:inline-flex;align-items:center;gap:8px;flex:none;min-height:43px;padding:0 17px;border-radius:999px;background:#fff;color:#075b38;font-size:12px;font-weight:850}
.home-sale-products{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:15px}
.home-sale-product{display:flex;align-items:center;gap:12px;min-width:0;padding:11px;border:1px solid var(--line);border-radius:13px;background:#fff}
.home-sale-product__image{display:block;flex:none;width:82px;aspect-ratio:1;overflow:hidden;border-radius:9px;background:#f5f8f6}
.home-sale-product__image :deep(.storefront-image),.home-sale-product__image :deep(.image-placeholder){width:100%;height:100%}
.home-sale-product>div{display:flex;min-width:0;flex-direction:column;align-items:flex-start;gap:4px}
.home-sale-product__name{display:-webkit-box;overflow:hidden;color:var(--ink-900);font-size:11px;font-weight:800;line-height:1.4;-webkit-box-orient:vertical;-webkit-line-clamp:2}
.home-sale-product strong{color:var(--brand-700);font-size:13px;font-weight:900}
.home-sale-product del{color:var(--ink-500);font-size:10px}
.home-product-grid{grid-template-columns:repeat(4,minmax(0,1fr))}
.home-inline-state{display:flex;align-items:center;justify-content:center;gap:12px;min-height:110px;padding:22px;border:1px dashed var(--line);border-radius:14px;background:#fbfdfb;color:var(--ink-500);font-size:13px;text-align:center}
.home-inline-state button,.home-inline-state a{color:var(--brand-700);font-weight:850;text-decoration:underline}
.home-inline-state--error{color:#a43d35}
.home-promo-section{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;padding-bottom:50px}
.home-promo-banner{position:relative;display:block;min-height:150px;overflow:hidden;border-radius:15px;background:#eaf3ed}
.home-promo-banner::after{position:absolute;inset:0;background:linear-gradient(90deg,rgba(4,55,32,.72),rgba(4,55,32,.08));content:""}
.home-promo-banner img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .3s ease}
.home-promo-banner:hover img{transform:scale(1.035)}
.home-promo-banner span{position:absolute;z-index:1;left:20px;bottom:18px;color:#fff;font-size:19px;font-weight:900}
.home-cta-section{padding-block:38px;background:linear-gradient(110deg,#064b2d,#087a48);color:#fff}
.home-cta-section__inner{display:flex;align-items:center;justify-content:space-between;gap:26px}
.home-cta-section h2{max-width:700px;margin:8px 0;color:#fff;font-size:clamp(23px,3vw,34px);font-weight:900;line-height:1.2}
.home-cta-section p{margin:0;color:#e1f3e8;font-size:13px}
.home-cta-actions{display:flex;flex:none;flex-wrap:wrap;gap:10px}
.home-secondary-cta{border-color:rgba(255,255,255,.45);background:transparent;color:#fff}
@media(max-width:1000px){.home-benefits__grid{grid-template-columns:repeat(2,minmax(0,1fr))}.home-category-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.home-product-grid,.home-sale-products{grid-template-columns:repeat(3,minmax(0,1fr))}.home-hero__visual{right:3%;opacity:.55}}
@media(max-width:720px){.home-container{width:min(100% - 32px,var(--container-width,1440px))}.home-hero{padding-top:14px}.home-hero__banner,.home-hero__fallback{min-height:340px;border-radius:16px}.home-hero__copy,.home-hero__fallback-copy{padding:26px}.home-hero h1{font-size:34px;letter-spacing:-1px}.home-hero p{font-size:13px}.home-hero__visual{right:-70px;width:220px;opacity:.25}.home-benefits__grid{gap:15px;padding-block:17px}.home-benefits__grid>div{gap:8px}.home-benefit-icon{width:36px;height:36px}.home-benefits strong{font-size:11px}.home-benefits small{font-size:9px}.home-section{padding-block:36px}.home-section-heading{align-items:flex-start}.home-section-heading h2{font-size:23px}.home-section-heading p{max-width:310px;font-size:11px}.home-text-link{font-size:10px}.home-category-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.home-category-card{padding:11px}.home-category-card>strong{font-size:12px}.home-sale-banner{align-items:flex-start;flex-direction:column;padding:23px;gap:17px}.home-sale-products,.home-product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}.home-sale-product{align-items:flex-start;flex-direction:column}.home-sale-product__image{width:100%}.home-promo-section{grid-template-columns:1fr;padding-bottom:34px}.home-cta-section__inner{align-items:flex-start;flex-direction:column}.home-cta-actions{width:100%}}
@media(max-width:420px){.home-section-heading{flex-direction:column;gap:12px}.home-benefits__grid{grid-template-columns:repeat(2,minmax(0,1fr))}.home-sale-products,.home-product-grid{gap:9px}}
</style>
