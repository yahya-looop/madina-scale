<script setup lang="ts">
import Swal from 'sweetalert2';
import { ref, watch } from 'vue';
import Icon from '@/components/dashboard/Icon.vue';
const props = withDefaults(defineProps<{ modelValue: string; label?: string; hint?: string; accept?: string }>(), {
  label: 'Image', hint: 'Choose an image from your device or paste an existing image URL.', accept: 'image/*',
});
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const uploading = ref(false), error = ref(''), input = ref<HTMLInputElement | null>(null);
const preview = ref(props.modelValue);
const imageToast = Swal.mixin({
  toast: true,
  position: 'top-end',
  showConfirmButton: false,
  timer: 4500,
  timerProgressBar: true,
  customClass: { popup: 'madina-website-toast' },
});
watch(error, (message) => {
  if (message) void imageToast.fire({ icon: 'error', title: message });
});
watch(() => props.modelValue, value => preview.value = value);
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
async function choose(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (!file) return;
  if (!file.type.startsWith('image/')) { error.value = 'Please choose an image file.'; return; }
  if (file.size > 10 * 1024 * 1024) { error.value = 'Image must be 10 MB or smaller.'; return; }
  uploading.value = true; error.value = '';
  const body = new FormData(); body.append('file', file);
  try {
    const response = await fetch('/api/v1/backend/cms/media-library', {
      method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || 'Image upload failed.');
    const url = data.data?.url;
    if (!url) throw new Error('Upload completed but no image URL was returned.');
    emit('update:modelValue', url); preview.value = url;
  } catch (e) { error.value = (e as Error).message; }
  finally { uploading.value = false; if (input.value) input.value.value = ''; }
}
function clear() { emit('update:modelValue', ''); preview.value = ''; }
</script>
<template>
  <div class="cms-image-field">
    <label class="field-label">{{ label }}</label>
    <div class="image-control">
      <div class="image-preview" :class="{empty: !preview}">
        <img v-if="preview" :src="preview" alt="Selected image preview" @error="error='Preview could not be loaded. Check the image URL.'">
        <div v-else class="placeholder"><Icon name="image" :size="25"/><span>No image selected</span></div>
      </div>
      <div class="image-actions">
        <p>{{ hint }}</p>
        <div class="action-row">
          <button type="button" class="upload" :disabled="uploading" @click="input?.click()"><Icon name="upload" :size="15"/>{{ uploading ? 'Uploading…' : 'Upload image' }}</button>
          <button v-if="preview" type="button" class="remove" @click="clear">Remove</button>
        </div>
        <input ref="input" type="file" :accept="accept" hidden @change="choose">
        <input class="url-input" :value="modelValue" placeholder="Or paste image URL…" @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)">
        <small>JPG, PNG, WEBP, AVIF or GIF · Up to 10 MB</small>
        
      </div>
    </div>
  </div>
</template>
<style scoped>
.cms-image-field{display:grid;gap:7px}.field-label{font-size:13px;font-weight:700;color:#263548}.image-control{display:grid;grid-template-columns:150px minmax(0,1fr);gap:14px;padding:12px;border:1px solid #e1e8ee;border-radius:12px;background:#fbfdfe}.image-preview{height:112px;border-radius:9px;overflow:hidden;background:#eef2f5}.image-preview img{width:100%;height:100%;object-fit:contain}.placeholder{height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;color:#8793a2;font-size:11px}.image-actions p{margin:0 0 8px;color:#718096;font-size:11px}.action-row{display:flex;gap:8px;margin-bottom:9px}.action-row button{display:inline-flex;align-items:center;gap:6px;padding:8px 11px;border-radius:8px;font-size:11px;font-weight:750;cursor:pointer}.upload{background:#087b49;color:white;border:1px solid #087b49}.upload:disabled{opacity:.6}.remove{background:white;border:1px solid #dce4ea;color:#b42318}.url-input{width:100%;padding:9px 10px;border:1px solid #dce4ea;border-radius:8px;font:inherit;font-size:11px;box-sizing:border-box}.image-actions small{display:block;margin-top:6px;color:#8a96a4;font-size:10px}.error{color:#b42318!important;margin-top:6px!important}@media(max-width:560px){.image-control{grid-template-columns:1fr}.image-preview{height:150px}}

:global(.swal2-container) { z-index: 32000 !important; }
:global(.swal2-container.swal2-top-end) { padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important; }
:global(.madina-website-toast) { width: min(420px, calc(100vw - 28px)) !important; border: 1px solid #e4eaf0 !important; border-radius: 14px !important; box-shadow: 0 16px 42px rgba(15,23,42,.20) !important; padding: 13px 16px !important; }
:global(.madina-website-toast .swal2-title) { margin: 0 !important; color: #172033 !important; font-size: 13px !important; font-weight: 650 !important; line-height: 1.5 !important; text-align: left !important; }
</style>
