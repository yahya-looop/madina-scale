<script setup lang="ts">
import Icon from '@/components/dashboard/Icon.vue';

withDefaults(defineProps<{
    open: boolean;
    title: string;
    message: string;
    confirmLabel?: string;
    busy?: boolean;
}>(), {
    confirmLabel: 'Confirm',
    busy: false,
});
const emit = defineEmits<{ confirm: []; cancel: [] }>();
</script>

<template>
    <Teleport to="body">
        <Transition name="product-confirm">
            <div
                v-if="open"
                class="product-confirm-backdrop"
                role="presentation"
                @click.self="!busy && emit('cancel')"
                @keydown.esc="!busy && emit('cancel')"
            >
                <section
                    class="product-confirm-dialog"
                    role="alertdialog"
                    aria-modal="true"
                    aria-labelledby="product-confirm-title"
                    aria-describedby="product-confirm-message"
                >
                    <div class="product-confirm-icon"><Icon name="alert-triangle" :size="22" /></div>
                    <div class="product-confirm-copy">
                        <p class="product-confirm-eyebrow">Please confirm</p>
                        <h2 id="product-confirm-title">{{ title }}</h2>
                        <p id="product-confirm-message">{{ message }}</p>
                    </div>
                    <footer class="product-confirm-actions">
                        <button type="button" class="product-confirm-cancel" :disabled="busy" @click="emit('cancel')">Keep it</button>
                        <button type="button" class="product-confirm-submit" :disabled="busy" @click="emit('confirm')">
                            <Icon v-if="busy" name="loader-circle" :size="15" />
                            <Icon v-else name="trash-2" :size="15" />
                            {{ busy ? 'Working…' : confirmLabel }}
                        </button>
                    </footer>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.product-confirm-backdrop {
    position: fixed !important;
    z-index: 2000 !important;
    inset: 0 !important;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(14px, 3vw, 28px);
    background: #07101f9c;
    -webkit-backdrop-filter: blur(9px) saturate(120%);
    backdrop-filter: blur(9px) saturate(120%);
}
.product-confirm-dialog {
    display: grid;
    grid-template-columns: 48px minmax(0, 1fr);
    gap: 14px;
    width: min(480px, 100%);
    padding: 24px;
    border: 1px solid #e4eaf0;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 30px 100px rgb(2 8 23 / 35%);
}
.product-confirm-icon {
    display: grid;
    place-items: center;
    width: 46px;
    height: 46px;
    border-radius: 14px;
    background: #fff4e8;
    color: #c17b20;
}
.product-confirm-eyebrow { margin: 0 0 5px; color: #0f9670; font-size: 9px; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
.product-confirm-copy h2 { margin: 0; color: #172033; font-size: 19px; font-weight: 800; letter-spacing: -.03em; }
.product-confirm-copy > p:last-child { margin: 8px 0 0; color: #697586; font-size: 12px; line-height: 1.6; }
.product-confirm-actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 9px; padding-top: 12px; border-top: 1px solid #edf0f4; }
.product-confirm-actions button { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 40px; padding: 0 15px; border-radius: 11px; font-size: 11px; font-weight: 750; cursor: pointer; }
.product-confirm-cancel { border: 1px solid #dce3eb; background: #fff; color: #354052; }
.product-confirm-submit { border: 1px solid #c92f35; background: #d9363e; color: #fff; }
.product-confirm-actions button:disabled { opacity: .55; cursor: not-allowed; }
.product-confirm-enter-active, .product-confirm-leave-active { transition: opacity .16s ease; }
.product-confirm-enter-from, .product-confirm-leave-to { opacity: 0; }
@media(max-width: 520px) { .product-confirm-dialog { padding: 18px; } .product-confirm-actions { flex-direction: column-reverse; } .product-confirm-actions button { width: 100%; } }
</style>
