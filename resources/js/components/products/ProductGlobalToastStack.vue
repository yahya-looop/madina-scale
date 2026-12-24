<script setup lang="ts">
import Icon from '@/components/dashboard/Icon.vue';
import type { ProductToast } from '@/composables/useProductToasts';

defineProps<{ items: ProductToast[] }>();
const emit = defineEmits<{ dismiss: [id: number] }>();
</script>

<template>
    <Teleport to="body">
        <section
            class="product-global-toast-stack"
            aria-label="Product management notifications"
            aria-live="polite"
            aria-relevant="additions"
        >
            <TransitionGroup name="product-toast">
                <article
                    v-for="toast in items"
                    :key="toast.id"
                    class="product-global-toast"
                    :class="`is-${toast.kind}`"
                    :role="toast.kind === 'error' ? 'alert' : 'status'"
                >
                    <span class="product-global-toast-icon">
                        <Icon
                            :name="toast.kind === 'success' ? 'check-circle-2' : toast.kind === 'error' ? 'alert-circle' : toast.kind === 'warning' ? 'alert-triangle' : 'info'"
                            :size="19"
                        />
                    </span>
                    <div class="product-global-toast-copy">
                        <strong>{{ toast.title }}</strong>
                        <p>{{ toast.message }}</p>
                    </div>
                    <button
                        type="button"
                        aria-label="Dismiss notification"
                        @click="emit('dismiss', toast.id)"
                    >
                        <Icon name="x" :size="16" />
                    </button>
                </article>
            </TransitionGroup>
        </section>
    </Teleport>
</template>

<style scoped>
.product-global-toast-stack {
    position: fixed !important;
    z-index: 99999999999999999999 !important;
    top: max(18px, env(safe-area-inset-top)) !important;
    right: max(18px, env(safe-area-inset-right)) !important;
    isolation: isolate;
    pointer-events: none !important;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
    width: min(410px, calc(100vw - 28px));
    pointer-events: none;
}
.product-global-toast-stack > * { width: 100%; pointer-events: auto !important; }
.product-global-toast {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) 28px;
    align-items: start;
    gap: 11px;
    width: 100%;
    padding: 14px 13px;
    border: 1px solid #dce9e2;
    border-radius: 15px;
    background: #fff;
    color: #20352b;
    box-shadow: 0 16px 44px rgb(15 35 25 / 18%), 0 3px 10px rgb(15 35 25 / 7%);
    pointer-events: auto;
}
.product-global-toast.is-success { border-left: 4px solid #0f9f6e; }
.product-global-toast.is-error { border-left: 4px solid #dc3939; }
.product-global-toast.is-warning { border-left: 4px solid #d69a27; }
.product-global-toast.is-info { border-left: 4px solid #3976d7; }
.product-global-toast-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: #eaf8f1;
    color: #0b9465;
}
.product-global-toast.is-error .product-global-toast-icon { background: #fff0f0; color: #d92d20; }
.product-global-toast.is-warning .product-global-toast-icon { background: #fff8e8; color: #b7791f; }
.product-global-toast.is-info .product-global-toast-icon { background: #eef5ff; color: #2563c7; }
.product-global-toast-copy { min-width: 0; }
.product-global-toast-copy strong { display: block; margin: 1px 0 4px; font-size: 12px; font-weight: 800; }
.product-global-toast-copy p { margin: 0; color: #66756d; font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }
.product-global-toast > button {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #7c8982;
    cursor: pointer;
}
.product-global-toast > button:hover { background: #f1f5f3; color: #263b31; }
.product-toast-enter-active, .product-toast-leave-active, .product-toast-move { transition: all .2s ease; }
.product-toast-enter-from, .product-toast-leave-to { opacity: 0; transform: translateY(-8px) scale(.98); }
.product-toast-leave-active { position: absolute; }
@media (max-width: 560px) {
    .product-global-toast-stack { top: max(10px, env(safe-area-inset-top)) !important; right: 10px !important; width: calc(100vw - 20px); }
}
</style>
