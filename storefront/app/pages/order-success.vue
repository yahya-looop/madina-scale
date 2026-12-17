<script setup lang="ts">
const route = useRoute()
const marketing = useMarketingTracking()
const paymentStatus = computed(() => String(route.query.payment || 'unpaid'))
const awaitingBankVerification = computed(() => paymentStatus.value === 'awaiting_verification')
const paymentPending = computed(() => ['pending', 'unpaid'].includes(paymentStatus.value))
const paymentFailed = computed(() => ['failed', 'cancelled'].includes(paymentStatus.value))
const paymentManualReview = computed(() => paymentStatus.value === 'manual_review')
const paymentPartial = computed(() => paymentStatus.value === 'partially_paid')
const retryingPayment = ref(false)
const retryPaymentError = ref('')

async function retryOnlinePayment() {
  if (retryingPayment.value || !route.query.order) return
  retryingPayment.value = true
  retryPaymentError.value = ''
  try {
    const config = useRuntimeConfig()
    const csrf = await $fetch<{ token: string }>(`${config.public.apiBase}/csrf-token`, { credentials: 'include' })
    const result = await $fetch<{ data: { redirect_url?: string; order_number?: string; payment_status?: string } }>(
      `${config.public.apiBase}/payments/sslcommerz/retry`,
      {
        method: 'POST',
        credentials: 'include',
        headers: { 'X-CSRF-TOKEN': csrf.token },
        body: { order_number: String(route.query.order) },
      },
    )
    if (result.data.redirect_url) {
      window.location.assign(result.data.redirect_url)
      return
    }
    await navigateTo(`/order-success?order=${encodeURIComponent(result.data.order_number || String(route.query.order))}&payment=${encodeURIComponent(result.data.payment_status || 'pending')}&method=sslcommerz`)
  } catch (error: any) {
    retryPaymentError.value = error?.data?.errors?.payment?.[0]
      || error?.data?.message
      || 'We could not restart the payment. Please contact MADINA support.'
  } finally {
    retryingPayment.value = false
  }
}

onMounted(() => {
  const eventId = String(route.query.event_id || '')
  const method = String(route.query.method || '')
  const payment = String(route.query.payment || '')
  const isCodOrder = method === 'cash_on_delivery'
  const verifiedPrepaid = method === 'sslcommerz' && payment === 'paid'
  if (!eventId || (!isCodOrder && !verifiedPrepaid)) return

  let userData: Record<string, string> = {}
  let items: Array<Record<string, any>> = []
  const orderNumber = String(route.query.order || '')
  try {
    const stored = sessionStorage.getItem(`madina-enhanced-userdata:${orderNumber}`)
    if (stored) {
      userData = JSON.parse(stored)
      sessionStorage.removeItem(`madina-enhanced-userdata:${orderNumber}`)
    }
    const storedItems = sessionStorage.getItem(`madina-purchase-items:${orderNumber}`)
    if (storedItems) {
      items = JSON.parse(storedItems)
      sessionStorage.removeItem(`madina-purchase-items:${orderNumber}`)
    }
  } catch { /* Optional browser-side match/item data is not required for server conversion delivery. */ }

  marketing.trackPurchase({
    event_id: eventId,
    transaction_id: orderNumber,
    value: Number(route.query.value || 0),
    currency: String(route.query.currency || 'BDT'),
    user_data: userData,
    items,
    ecommerce: {
      transaction_id: orderNumber,
      value: Number(route.query.value || 0),
      currency: String(route.query.currency || 'BDT'),
      items,
    },
  })
})

useSeoMeta({
  title: 'Order received | MADINA Scale',
  robots: 'noindex, nofollow',
})
</script>

<template>
  <main class="min-h-[75vh] bg-[#f5f8f6] px-4 py-12 text-slate-900 sm:py-16">
    <div class="mx-auto max-w-3xl">
      <div class="mb-7 text-center">
        <p class="text-[11px] font-extrabold uppercase tracking-[0.2em] text-emerald-800">MADINA Storefront</p>
        <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950 sm:text-4xl">
          {{ awaitingBankVerification ? 'Your order is submitted' : paymentPending ? 'Your order is awaiting payment' : paymentFailed ? 'Payment was not completed' : paymentManualReview ? 'Payment is under review' : paymentPartial ? 'Partial payment received' : 'Thank you for your order' }}
        </h1>
        <p class="mt-3 text-sm leading-6 text-slate-600">
          {{ awaitingBankVerification ? 'Your bank transfer details have been received. Here is what happens next.' : paymentPending ? 'Your order reference is ready, but online payment has not yet been confirmed. Please contact support if you need help retrying.' : paymentFailed ? 'The payment was not completed. Your order remains unpaid; contact support with the order reference before placing another order.' : paymentManualReview ? 'The gateway flagged this payment for manual risk review. Our team must review it before confirming payment.' : paymentPartial ? 'A payment has been received, but the order still has an outstanding balance. Contact support to confirm the remaining amount.' : 'Your payment has been verified. Keep your order reference for future communication.' }}
        </p>
      </div>

      <section class="overflow-hidden rounded-[1.75rem] border border-slate-200 bg-white shadow-xl shadow-slate-900/5">
        <div class="bg-[#073f31] px-6 py-9 text-center text-white sm:px-10 sm:py-12">
          <div class="mx-auto grid size-20 place-items-center rounded-[1.75rem] border border-white/15 bg-white/10 text-4xl shadow-inner">
            {{ (awaitingBankVerification || paymentPending || paymentManualReview || paymentPartial) ? '⌛' : paymentFailed ? '!' : '✓' }}
          </div>
          <p class="mt-6 text-[10px] font-extrabold uppercase tracking-[0.2em] text-emerald-200">
            {{ awaitingBankVerification ? 'Payment verification pending' : paymentPending ? 'Online payment pending' : paymentFailed ? 'Payment not completed' : paymentManualReview ? 'Manual payment review' : paymentPartial ? 'Partially paid' : 'Payment verified' }}
          </p>
          <h2 class="mx-auto mt-2 max-w-xl text-2xl font-black tracking-tight sm:text-3xl">
            {{ awaitingBankVerification ? 'Awaiting bank payment verification' : paymentPending ? 'Awaiting your online payment' : paymentFailed ? 'Your order is still unpaid' : paymentManualReview ? 'Our team is reviewing this payment' : paymentPartial ? 'Your order has an outstanding balance' : 'We appreciate your trust in MADINA' }}
          </h2>
          <p class="mx-auto mt-3 max-w-xl text-sm leading-6 text-emerald-50/75">
            {{ awaitingBankVerification ? 'Our team will verify your transaction and record the funds as received. Your order will be confirmed only after both steps are completed.' : paymentPending ? 'Do not submit another order. Keep this reference and contact support if the payment window did not open or the payment is still pending.' : paymentFailed ? 'No successful payment has been recorded for this order. You can contact support for assistance.' : paymentManualReview ? 'The payment was received by the gateway but requires a manual risk review before it can be accepted.' : paymentPartial ? 'The received amount is lower than the current order total. Contact support to arrange the remaining balance.' : 'Your payment has been verified. Our team will coordinate delivery.' }}
          </p>
        </div>

        <div class="p-6 sm:p-9">
          <div v-if="route.query.order" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
            <p class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-slate-500">Your order reference</p>
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
              <p class="break-all text-xl font-black tracking-tight text-slate-950 sm:text-2xl">{{ route.query.order }}</p>
              <span class="rounded-full px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-wider" :class="(awaitingBankVerification || paymentPending || paymentManualReview || paymentPartial) ? 'bg-amber-100 text-amber-900' : paymentFailed ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'">{{ awaitingBankVerification ? 'Awaiting verification' : paymentPending ? 'Payment pending' : paymentFailed ? 'Unpaid' : paymentManualReview ? 'Under review' : paymentPartial ? 'Partially paid' : 'Paid' }}</span>
            </div>
          </div>

          <div class="mt-7">
            <h3 class="text-sm font-extrabold text-slate-950">{{ awaitingBankVerification ? 'What happens next?' : 'What happens next' }}</h3>
            <div v-if="awaitingBankVerification" class="mt-4 space-y-4">
              <div class="flex gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-xl bg-emerald-50 text-xs font-black text-emerald-900">01</span><div><p class="text-sm font-bold text-slate-900">Transaction submitted</p><p class="mt-1 text-xs leading-5 text-slate-500">Your bank transfer reference has been attached to this order.</p></div></div>
              <div class="flex gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-xl bg-emerald-50 text-xs font-black text-emerald-900">02</span><div><p class="text-sm font-bold text-slate-900">Team verification</p><p class="mt-1 text-xs leading-5 text-slate-500">Our team will check the transaction and approve the payment details.</p></div></div>
              <div class="flex gap-3"><span class="grid size-8 shrink-0 place-items-center rounded-xl bg-emerald-50 text-xs font-black text-emerald-900">03</span><div><p class="text-sm font-bold text-slate-900">Funds received and order confirmed</p><p class="mt-1 text-xs leading-5 text-slate-500">After the funds are recorded as received, your order can be confirmed.</p></div></div>
            </div>
            <div v-else class="mt-4 rounded-2xl border border-emerald-100 bg-emerald-50/60 p-4"><p class="text-sm leading-6 text-slate-700">Keep your order reference for future communication. Our team will contact you to confirm delivery details.</p></div>
          </div>

          <p v-if="retryPaymentError" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs leading-5 text-red-800" role="alert">{{ retryPaymentError }}</p>
          <div class="mt-8 flex flex-col gap-3 border-t border-slate-100 pt-6 sm:flex-row">
            <button v-if="route.query.method === 'sslcommerz' && (paymentFailed || paymentPending || paymentPartial)" type="button" class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-xl border border-emerald-700 bg-emerald-50 px-5 py-3 text-sm font-extrabold text-emerald-900 transition hover:bg-emerald-100 disabled:cursor-not-allowed disabled:opacity-60" :disabled="retryingPayment" @click="retryOnlinePayment">{{ retryingPayment ? 'Checking payment status…' : paymentPartial ? 'Pay remaining balance' : 'Retry online payment' }}</button>
            <NuxtLink to="/products" class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-[#073f31] px-5 py-3 text-sm font-extrabold text-white shadow-lg shadow-emerald-950/10 transition hover:bg-emerald-950">Continue shopping <UiIcon name="arrow-right" :size="17" /></NuxtLink>
            <NuxtLink to="/" class="inline-flex min-h-12 flex-1 items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-bold text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800">Back to home</NuxtLink>
          </div>
          <p class="mt-5 text-center text-[11px] leading-5 text-slate-400">Need assistance? <NuxtLink to="/pages/contact" class="font-bold text-emerald-800 hover:underline">Contact MADINA support</NuxtLink>.</p>
        </div>
      </section>
    </div>
  </main>
</template>
