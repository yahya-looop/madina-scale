<script setup lang="ts">
const { consent, saveConsent } = useMarketingTracking()
const hydrated = ref(false)
onMounted(() => { hydrated.value = true })
const showPreferences = ref(false)
const visible = computed(() => hydrated.value && (consent.value === null || showPreferences.value))
const analytics = ref(false)
const marketing = ref(false)
const saving = ref(false)

function openPreferences() {
  analytics.value = consent.value?.analytics ?? false
  marketing.value = consent.value?.marketing ?? false
  showPreferences.value = true
}

async function save(allowAll = false) {
  if (saving.value) return
  saving.value = true
  try {
    await saveConsent({
      analytics: allowAll || analytics.value,
      marketing: allowAll || marketing.value,
    })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <button
    v-if="hydrated && !visible"
    type="button"
    class="fixed bottom-3 right-3 z-[90] rounded-full border border-slate-300 bg-white px-3 py-2 text-[11px] font-bold text-slate-700 shadow-lg"
    @click="openPreferences"
  >Privacy choices</button>
  <aside
    v-if="visible"
    class="fixed inset-x-3 bottom-3 z-[100] mx-auto max-w-4xl rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl sm:inset-x-6 sm:p-6"
    role="dialog"
    aria-label="Privacy and cookie preferences"
    aria-live="polite"
  >
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div class="max-w-2xl">
        <p class="text-sm font-black text-slate-900">Your privacy choices</p>
        <p class="mt-1 text-xs leading-5 text-slate-600">
          Essential storage keeps the storefront and checkout working. Analytics and advertising technologies are optional.
          You can change your choices at any time. See our
          <NuxtLink to="/pages/privacy-policy" class="font-bold text-emerald-800 underline">Privacy Policy</NuxtLink>.
        </p>
        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-700">
          <label class="inline-flex items-center gap-2"><input type="checkbox" checked disabled> Essential</label>
          <label class="inline-flex items-center gap-2"><input v-model="analytics" type="checkbox"> Analytics</label>
          <label class="inline-flex items-center gap-2"><input v-model="marketing" type="checkbox"> Advertising</label>
        </div>
      </div>
      <div class="flex shrink-0 flex-wrap gap-2">
        <button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700" :disabled="saving" @click="save(false)">Save choices</button>
        <button type="button" class="rounded-lg bg-emerald-800 px-3 py-2 text-xs font-bold text-white" :disabled="saving" @click="save(true)">Accept all</button>
      </div>
    </div>
  </aside>
</template>
