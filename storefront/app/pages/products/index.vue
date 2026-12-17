<script setup lang="ts">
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

const route = useRoute()
const config = useRuntimeConfig()
const marketing = useMarketingTracking()
const category = computed(() => String(route.query.category ?? ''))
const query = computed(() => String(route.query.q ?? ''))
const page = computed(() => Math.max(1, Number(route.query.page ?? 1) || 1))
const sort = computed(() => String(route.query.sort ?? 'relevance'))
const inStockOnly = computed(() => ['1', 'true'].includes(String(route.query.in_stock ?? '')))
const searchInput = ref(query.value)
watch(query, value => { searchInput.value = value })
const { data: categoriesData } = useFetch<{ data: { id: number; name: string; slug: string }[] }>(`${config.public.apiBase}/categories`, { key: 'storefront-shared-categories', default: () => ({ data: [] }) })
const { data, error, refresh } = await useFetch<{ data: Product[]; current_page: number; last_page: number; total: number }>(
  `${config.public.apiBase}/products`,
  {
    key: 'storefront-product-list',
    query: computed(() => ({
      category: category.value || undefined,
      q: query.value || undefined,
      sort: sort.value !== 'relevance' ? sort.value : undefined,
      in_stock: inStockOnly.value ? 1 : undefined,
      page: page.value,
    })),
    watch: [category, query, sort, inStockOnly, page],
    default: () => ({ data: [], current_page: 1, last_page: 1, total: 0 }),
  },
)

const categoryName = computed(() => categoriesData.value?.data.find(item => item.slug === category.value)?.name || '')
const title = computed(() => category.value ? categoryName.value || 'Category products' : query.value ? `Search results for “${query.value}”` : 'All Products')
const paginationQuery = (nextPage: number) => ({ ...route.query, page: nextPage })

watch(data, (result) => {
  const items = result?.data || []
  if (!items.length) return
  marketing.track('view_item_list', {
    item_list_name: title.value,
    items: items.slice(0, 20).map(item => ({
      item_id: String(item.default_variant_id || item.id),
      item_name: item.name,
      item_category: item.category || undefined,
      price: Number(item.price || 0),
    })),
  })
}, { immediate: true })

watch(query, (value) => {
  if (value.trim()) marketing.track('search', { search_term: value.trim() })
})

async function submitSearch() {
  await navigateTo({ query: { ...route.query, q: searchInput.value.trim() || undefined, page: 1 } })
}
async function updateSort(value: string) {
  await navigateTo({ query: { ...route.query, sort: value === 'relevance' ? undefined : value, page: 1 } })
}
async function updateStockFilter(value: boolean) {
  await navigateTo({ query: { ...route.query, in_stock: value ? '1' : undefined, page: 1 } })
}

useSeoMeta({
  title: () => `${title.value} | MADINA Scale`,
  description: 'Browse digital weighing scales, commercial scales and professional weighing solutions from MADINA Scale, Bangladesh.',
  ogTitle: () => `${title.value} | MADINA Scale`,
  ogType: 'website',
})
</script>

<template>
  <main class="container catalogue-page">
    <nav class="breadcrumbs" aria-label="Breadcrumb"><NuxtLink to="/">Home</NuxtLink><span aria-hidden="true">/</span><span>{{ title }}</span></nav>
    <div class="catalogue-heading">
      <div><p class="section-kicker">MADINA SCALE CATALOGUE</p><h1>{{ title }}</h1></div>
      <span class="catalogue-count">{{ data?.total ?? 0 }} products</span>
    </div>
    <form class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-[minmax(0,1fr)_200px_auto_auto]" role="search" @submit.prevent="submitSearch">
      <label class="flex min-w-0 flex-col gap-1 text-sm font-semibold text-slate-700">
        Search products
        <input
          v-model="searchInput"
          type="search"
          maxlength="120"
          placeholder="Name, SKU, model, barcode or brand"
          class="min-h-11 rounded-xl border border-slate-300 px-3 font-normal outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/15"
        >
      </label>
      <label class="flex flex-col gap-1 text-sm font-semibold text-slate-700">
        Sort by
        <select
          :value="sort"
          class="min-h-11 rounded-xl border border-slate-300 bg-white px-3 font-normal outline-none focus:border-emerald-700"
          @change="updateSort(($event.target as HTMLSelectElement).value)"
        >
          <option value="relevance">Recommended</option>
          <option value="newest">Newest</option>
          <option value="price_asc">Price: low to high</option>
          <option value="price_desc">Price: high to low</option>
          <option value="name_asc">Name: A to Z</option>
          <option value="name_desc">Name: Z to A</option>
        </select>
      </label>
      <label class="flex items-center gap-2 self-end pb-3 text-sm font-medium text-slate-700">
        <input type="checkbox" :checked="inStockOnly" class="size-4 accent-emerald-700" @change="updateStockFilter(($event.target as HTMLInputElement).checked)">
        In stock only
      </label>
      <button type="submit" class="min-h-11 self-end rounded-xl bg-emerald-800 px-5 font-semibold text-white transition hover:bg-emerald-900">
        Search
      </button>
    </form>

    <div v-if="error" class="notice-error" role="alert">
      <p>Unable to load products. Please check your connection and try again.</p>
      <button type="button" class="retry-button" @click="refresh()">Try again</button>
    </div>
    <div v-else-if="data?.data?.length" class="product-grid catalogue-grid">
      <ProductCard v-for="product in data.data" :key="product.id" :product="product" />
    </div>
    <div v-else class="empty-state catalogue-empty">
      <h2>No products found</h2>
      <p>Try another search or browse the full catalogue.</p>
      <NuxtLink to="/products" class="btn-primary">Clear filters</NuxtLink>
    </div>

    <nav v-if="data && data.last_page > 1" class="catalogue-pagination" aria-label="Product pages">
      <NuxtLink v-if="data.current_page > 1" :to="{ query: paginationQuery(data.current_page - 1) }">Previous</NuxtLink>
      <span>Page {{ data.current_page }} of {{ data.last_page }}</span>
      <NuxtLink v-if="data.current_page < data.last_page" :to="{ query: paginationQuery(data.current_page + 1) }">Next</NuxtLink>
    </nav>
  </main>
</template>
