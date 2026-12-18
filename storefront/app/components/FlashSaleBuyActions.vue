<script setup lang="ts">
const props = defineProps<{ variantId: number; productName: string; price: number }>()
const { add } = useStorefrontCart()
const marketing = useMarketingTracking()
const adding = ref(false)
const buying = ref(false)
const added = ref(false)
const message = ref('')
async function addToCart() {
  if (!props.variantId || adding.value || buying.value) return
  adding.value = true; message.value = ''; added.value = false
  try {
    await add(props.variantId, 1)
    marketing.track('add_to_cart', { currency: 'BDT', value: props.price, items: [{ item_id: String(props.variantId), item_name: props.productName, price: props.price, quantity: 1 }] })
    added.value = true
  } catch (error: any) { message.value = error?.data?.message || 'Unable to add this product.' }
  finally { adding.value = false }
}
async function buyNow() {
  if (!props.variantId || adding.value || buying.value) return
  buying.value = true; message.value = ''
  try {
    await add(props.variantId, 1)
    marketing.track('add_to_cart', { currency: 'BDT', value: props.price, items: [{ item_id: String(props.variantId), item_name: props.productName, price: props.price, quantity: 1 }] })
    await navigateTo('/checkout')
  } catch (error: any) { message.value = error?.data?.message || 'Unable to start checkout.' }
  finally { buying.value = false }
}
</script>
<template>
  <div class="sale-actions">
    <button type="button" class="sale-actions__buy" :disabled="!variantId || buying || adding" @click="buyNow">{{ buying ? 'Opening…' : 'Buy Now' }}</button>
    <button type="button" class="sale-actions__cart" :disabled="!variantId || adding || buying" @click="addToCart">{{ adding ? 'Adding…' : added ? 'Added' : 'Add to Cart' }}</button>
    <p v-if="message" role="status">{{ message }}</p>
  </div>
</template>
<style scoped>
.sale-actions__buy,.sale-actions__cart{width:100%;min-height:32px;border-radius:8px;font-size:10px;font-weight:850}
.sale-actions__buy{border:1px solid #086b3d;background:#086b3d;color:#fff}
.sale-actions__cart{border:1px solid #078744;background:#fff;color:#078744}
.sale-actions button:disabled{opacity:.55;cursor:not-allowed}
.sale-actions p{margin:4px 0 0;color:#b42318;font-size:10px}
</style>
