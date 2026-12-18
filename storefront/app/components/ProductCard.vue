<script setup lang="ts">
type Product = {
  id: number
  name: string
  slug: string
  category: string | null
  image_url: string | null
  price: number | string | null
  regular_price?: number | string | null
  has_flash_sale?: boolean
  default_variant_id: number | null
  in_stock?: boolean | null
  stock_status?: 'in_stock' | 'out_of_stock' | 'untracked'
}

const props = defineProps<{ product: Product }>()
const { add } = useStorefrontCart()
const marketing = useMarketingTracking()
const adding = ref(false)
const added = ref(false)
const buyingNow = ref(false)
const message = ref('')
const hasDiscount = computed(() =>
  Boolean(props.product.has_flash_sale) &&
  Number(props.product.regular_price) > Number(props.product.price),
)
const discountPercent = computed(() => {
  const regular = Number(props.product.regular_price)
  const current = Number(props.product.price)
  if (!hasDiscount.value || !Number.isFinite(regular) || regular <= 0) return null
  return Math.round(((regular - current) / regular) * 100)
})
const money = (value: number | string | null | undefined) => {
  if (value === null || value === undefined) return 'Contact for price'
  const amount = Number(value)
  return Number.isFinite(amount) ? `৳${amount.toLocaleString('en-BD', { maximumFractionDigits: 2 })}` : 'Contact for price'
}

function selectProduct() {
  marketing.track('select_item', {
    item_list_name: 'Product catalogue',
    items: [{
      item_id: String(props.product.default_variant_id || props.product.id),
      item_name: props.product.name,
      item_category: props.product.category || undefined,
      price: Number(props.product.price || 0),
    }],
  })
}

async function addToCart() {
  if (!props.product.default_variant_id || props.product.in_stock === false || adding.value) return
  adding.value = true
  added.value = false
  message.value = ''
  try {
    await add(props.product.default_variant_id, 1)
    marketing.track('add_to_cart', {
      currency: 'BDT',
      value: Number(props.product.price || 0),
      items: [{ item_id: String(props.product.default_variant_id), item_name: props.product.name, price: Number(props.product.price || 0), quantity: 1 }],
    })
    added.value = true
    message.value = `${props.product.name} added to your cart.`
  } catch (cause: any) {
    message.value = cause?.data?.message || 'Unable to add this product. Please try again.'
  } finally {
    adding.value = false
  }
}

async function buyNow() {
  if (!props.product.default_variant_id || props.product.in_stock === false || buyingNow.value) return
  buyingNow.value = true
  message.value = ''
  try {
    await add(props.product.default_variant_id, 1)
    marketing.track('add_to_cart', {
      currency: 'BDT',
      value: Number(props.product.price || 0),
      items: [{ item_id: String(props.product.default_variant_id), item_name: props.product.name, price: Number(props.product.price || 0), quantity: 1 }],
    })
    await navigateTo('/checkout')
  } catch (cause: any) {
    message.value = cause?.data?.message || 'Unable to start checkout. Please try again.'
  } finally {
    buyingNow.value = false
  }
}
</script>

<template>
  <article class="product-card">
    <NuxtLink :to="`/products/${product.slug}`" class="product-card__media" @click="selectProduct">
      <span v-if="discountPercent" class="product-card__badge">-{{ discountPercent }}%</span>
      <StorefrontImage
        :src="product.image_url"
        :alt="product.image_url ? product.name : ''"
        kind="product"
        label="Product Image"
        dimensions="800 × 800 px"
        ratio="1 / 1"
        :width="800"
        :height="800"
      />
    </NuxtLink>
    <div class="product-card__body">
      <p v-if="product.category" class="product-card__category">{{ product.category }}</p>
      <h3 class="product-card__name"><NuxtLink :to="`/products/${product.slug}`" @click="selectProduct">{{ product.name }}</NuxtLink></h3>
      <div class="product-card__price-row">
        <strong class="product-card__price">{{ money(product.price) }}</strong>
        <del v-if="hasDiscount" class="product-card__regular-price">{{ money(product.regular_price) }}</del>
      </div>
      <p v-if="product.stock_status === 'in_stock'" class="mt-2 text-xs font-semibold text-emerald-700">In stock</p>
      <p v-else-if="product.stock_status === 'out_of_stock'" class="mt-2 text-xs font-semibold text-rose-700">Currently out of stock</p>
      <div class="product-card__actions">
        <button
          class="product-card__buy-now"
          type="button"
          :disabled="!product.default_variant_id || product.in_stock === false || buyingNow"
          @click="buyNow"
        >
          {{ buyingNow ? 'Opening checkout…' : 'Buy Now' }}
        </button>
        <button
          class="btn-primary product-card__action"
          type="button"
          :disabled="!product.default_variant_id || product.in_stock === false || adding"
          @click="addToCart"
        >
          {{ adding ? 'Adding…' : added ? 'Added to cart' : product.in_stock === false ? 'Out of stock' : product.default_variant_id ? 'Add to Cart' : 'Unavailable' }}
        </button>
      </div>
      <p v-if="message" class="product-card__feedback" :class="{ 'is-error': !added }" role="status">{{ message }}</p>
    </div>
  </article>
</template>

<style scoped>
.product-card__actions{display:grid;gap:7px;margin-top:10px}
.product-card__actions button{width:100%;min-height:36px;border-radius:9px;font-size:12px;font-weight:800}
.product-card__buy-now{border:1px solid #086b3d;background:#086b3d;color:#fff;transition:transform .16s ease,box-shadow .16s ease}
.product-card__buy-now:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 5px 14px #086b3d25}
.product-card__buy-now:disabled{opacity:.55;cursor:not-allowed}
.product-card__actions .product-card__action{margin-top:0;border:1px solid #078744;background:#fff;color:#078744}
.product-card__actions .product-card__action:hover:not(:disabled){background:#effaf3}
</style>
