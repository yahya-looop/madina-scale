<script setup lang="ts">
import Icon from '@/components/dashboard/Icon.vue';
import { dismissInventoryToast, inventoryToasts } from '@/composables/inventoryToast';
</script>
<template>
<Teleport to="body">
<section class="inventory-global-toast-stack" aria-label="Inventory notifications" aria-live="polite" aria-relevant="additions">
<TransitionGroup name="inventory-toast">
<article v-for="toast in inventoryToasts" :key="toast.id" class="inventory-global-toast" :class="`is-${toast.kind}`" :role="toast.kind === 'error' ? 'alert' : 'status'">
<span class="inventory-global-toast-icon"><Icon :name="toast.kind === 'success' ? 'check-circle-2' : toast.kind === 'error' ? 'alert-circle' : toast.kind === 'warning' ? 'alert-triangle' : 'info'" :size="19" /></span>
<div class="inventory-global-toast-copy"><strong>{{ toast.title }}</strong><p>{{ toast.message }}</p></div>
<button type="button" aria-label="Dismiss notification" @click="dismissInventoryToast(toast.id)"><Icon name="x" :size="16" /></button>
</article>
</TransitionGroup>
</section>
</Teleport>
</template>
<style>
.inventory-global-toast-stack{position:fixed!important;z-index:99999999999999999999!important;top:max(18px,env(safe-area-inset-top))!important;right:max(18px,env(safe-area-inset-right))!important;display:flex!important;flex-direction:column!important;align-items:flex-end!important;gap:10px!important;width:min(410px,calc(100vw - 28px))!important;pointer-events:none!important;isolation:isolate!important}
.inventory-global-toast{display:grid!important;grid-template-columns:38px minmax(0,1fr) 28px!important;align-items:start!important;gap:11px!important;width:100%!important;padding:14px 13px!important;border:1px solid #dce9e2!important;border-radius:15px!important;background:#fff!important;color:#20352b!important;box-shadow:0 16px 44px rgb(15 35 25 / 18%),0 3px 10px rgb(15 35 25 / 7%)!important;pointer-events:auto!important}
.inventory-global-toast.is-success{border-left:4px solid #0f9f6e!important}.inventory-global-toast.is-error{border-left:4px solid #dc3939!important}.inventory-global-toast.is-warning{border-left:4px solid #d69a27!important}.inventory-global-toast.is-info{border-left:4px solid #3976d7!important}
.inventory-global-toast-icon{display:grid;place-items:center;width:36px;height:36px;border-radius:11px;background:#eaf8f1;color:#0b9465}.inventory-global-toast.is-error .inventory-global-toast-icon{background:#fff0f0;color:#d92d20}.inventory-global-toast.is-warning .inventory-global-toast-icon{background:#fff8e7;color:#b7791f}.inventory-global-toast.is-info .inventory-global-toast-icon{background:#eef5ff;color:#2563c7}
.inventory-global-toast-copy{min-width:0}.inventory-global-toast-copy strong{display:block;margin:1px 0 4px;color:#20352b;font-size:12px;font-weight:800}.inventory-global-toast-copy p{margin:0;color:#66756d;font-size:12px;line-height:1.5;overflow-wrap:anywhere}
.inventory-global-toast>button{display:grid;place-items:center;width:28px;height:28px;border:0;border-radius:8px;background:transparent;color:#718078;cursor:pointer}.inventory-global-toast>button:hover{background:#f0f4f1;color:#263b30}
.inventory-toast-enter-active,.inventory-toast-leave-active{transition:opacity .18s ease,transform .18s ease}.inventory-toast-enter-from,.inventory-toast-leave-to{opacity:0;transform:translateY(-8px) scale(.98)}
@media(max-width:640px){.inventory-global-toast-stack{top:max(10px,env(safe-area-inset-top))!important;right:10px!important;width:calc(100vw - 20px)!important}}
</style>