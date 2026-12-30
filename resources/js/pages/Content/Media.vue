<script setup lang="ts">
import Swal from 'sweetalert2';
import { computed, onMounted, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

async function confirmDestructiveAction(title: string, text: string): Promise<boolean> {
    const result = await Swal.fire({
        title, text, icon: "warning",
        showCancelButton: true, confirmButtonText: "Continue", cancelButtonText: "Cancel",
        reverseButtons: true, focusCancel: true,
        confirmButtonColor: "#079866", cancelButtonColor: "#64748b",
        buttonsStyling: false,
        customClass: {
            popup: "madina-website-confirm",
            confirmButton: "madina-website-confirm-primary",
            cancelButton: "madina-website-confirm-cancel",
        },
    });
    return result.isConfirmed;
}

type Media = { id:number; url:string; original_name:string; mime_type:string; size:number; alt_text:string|null; };
const items=ref<Media[]>([]), error=ref(''), success=ref(''), busy=ref(false), uploading=ref(false), query=ref(''), selected=ref<Media|null>(null), altText=ref(''), saving=ref(false);
const csrf=()=>document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content??'';
async function request(url:string,method='GET',body?:BodyInit,headers:Record<string,string>={}) {
 const r=await fetch(url,{method,credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf(),...headers},body});
 const d=await r.json().catch(()=>({}));
 if(!r.ok){const details=Object.values(d.errors??{}).flat().join(' ');throw Error(details||d.message||'Request failed');}
 return d;
}
async function load(){busy.value=true;error.value='';try{const d=await request('/api/v1/backend/cms/media?per_page=100');items.value=d.data??[];}catch(e){error.value=(e as Error).message;}finally{busy.value=false;}}
async function uploadFiles(files:FileList|null){if(!files?.length)return;uploading.value=true;error.value='';try{for(const file of Array.from(files)){if(!file.type.startsWith('image/'))throw Error(`${file.name}: only image files are allowed.`);if(file.size>10*1024*1024)throw Error(`${file.name}: file exceeds 10 MB.`);const f=new FormData();f.append('file',file);await request('/api/v1/backend/cms/media-library','POST',f);}await load();success.value='Media uploaded successfully.';}catch(e){error.value=(e as Error).message;}finally{uploading.value=false;}}
function onFiles(e:Event){uploadFiles((e.target as HTMLInputElement).files);(e.target as HTMLInputElement).value='';}
function edit(m:Media){selected.value=m;altText.value=m.alt_text??'';}
async function saveAlt(){if(!selected.value)return;saving.value=true;error.value='';try{await request(`/api/v1/backend/cms/media/${selected.value.id}`,'PATCH',JSON.stringify({alt_text:altText.value}),{'Content-Type':'application/json'});selected.value=null;await load();success.value='Image details saved successfully.';}catch(e){error.value=(e as Error).message;}finally{saving.value=false;}}
async function remove(m:Media){if(!(await confirmDestructiveAction('Delete media file?',`${m.original_name} will be permanently deleted. This cannot be undone.`)))return;try{await request(`/api/v1/backend/cms/media/${m.id}`,'DELETE');success.value='Media file deleted successfully.';await load();}catch(e){error.value=(e as Error).message;}}
async function copyUrl(m:Media){try{await navigator.clipboard.writeText(m.url);success.value='Image URL copied.';}catch{error.value='Could not copy automatically. Open the image and copy its URL.';}}
const filtered=computed(()=>items.value.filter(m=>[m.original_name,m.mime_type,m.alt_text??''].some(v=>v.toLowerCase().includes(query.value.toLowerCase()))));
function formatSize(n:number){return n>=1024*1024?`${(n/1024/1024).toFixed(2)} MB`:`${(n/1024).toFixed(1)} KB`;}
onMounted(load);

const websiteToast = Swal.mixin({
  toast: true,
  position: 'top-end',
  showConfirmButton: false,
  timer: 4500,
  timerProgressBar: true,
  background: '#ffffff',
  color: '#172033',
  customClass: { popup: 'madina-website-toast' },
});

// Website Management feedback is presented as global SweetAlert2 toasts.
watch(error, (message) => {
  if (message) {
    void websiteToast.fire({ icon: 'error', title: message });
  }
});

watch(success, (message) => { if (message) void websiteToast.fire({ icon: 'success', title: message }); });
</script>
<template>
<ErpLayout>
 <main class="media-page order-master-page">
  <header class="page-head"><div><div class="eyebrow">WEBSITE MANAGEMENT / ASSETS</div><h1>Media Library</h1><p>One place for every image used across your website. Upload once, reuse anywhere.</p></div>
   <label class="primary upload-button"><Icon name="upload" :size="16"/>{{ uploading?'Uploading…':'Upload images' }}<input type="file" accept="image/jpeg,image/png,image/webp,image/avif,image/gif" multiple hidden :disabled="uploading" @change="onFiles"></label>
  </header>
  <div v-if="false" class="alert error" role="alert"><Icon name="alert-circle" :size="16"/>{{error}}<button @click="load">Retry</button></div>
  <section class="toolbar"><div class="search"><Icon name="search" :size="17"/><input v-model="query" placeholder="Search files by name, alt text or type…"></div><span>{{filtered.length}} of {{items.length}} files</span></section>
  <label class="dropzone" :class="{busy:uploading}"><input type="file" accept="image/jpeg,image/png,image/webp,image/avif,image/gif" multiple hidden :disabled="uploading" @change="onFiles"><span class="drop-icon"><Icon name="cloud-upload" :size="24"/></span><strong>{{uploading?'Uploading your images…':'Drop images here or browse files'}}</strong><small>JPG, PNG, WEBP, AVIF or GIF · Maximum 10 MB per image</small></label>
  <div v-if="busy" class="state"><Icon name="loader-2" :size="18"/> Loading your media…</div>
  <section v-else class="asset-grid">
   <article v-for="m in filtered" :key="m.id" class="asset-card">
    <div class="asset-image"><img :src="m.url" :alt="m.alt_text||m.original_name" loading="lazy"><span class="file-text">{{m.mime_type.split('/').pop()?.toUpperCase()}}</span></div>
    <div class="asset-info"><strong :title="m.original_name">{{m.original_name}}</strong><small>{{formatSize(m.size)}} · {{m.alt_text?'Alt text added':'Alt text missing'}}</small><p>{{m.alt_text||'Add alternative text for accessibility'}}</p>
     <div class="asset-actions"><button @click="copyUrl(m)"><Icon name="copy" :size="14"/> Copy URL</button><button @click="edit(m)"><Icon name="pencil" :size="14"/> Edit</button><button class="delete" @click="remove(m)" aria-label="Delete image"><Icon name="trash-2" :size="14"/></button></div>
    </div>
   </article>
   <div v-if="!filtered.length" class="empty"><Icon name="images" :size="30"/><strong>{{query?'No matching images':'Your media library is empty'}}</strong><p>{{query?'Try another search term.':'Upload your first image above. You can reuse it in banners, pages and website settings.'}}</p></div>
  </section>
  <Teleport to="body">
<div v-if="selected" class="overlay" @click.self="selected=null"><form class="dialog" role="dialog" aria-modal="true" aria-labelledby="media-dialog-title" @submit.prevent="saveAlt"><header class="dialog-head"><div><span class="dialog-eyebrow">MEDIA LIBRARY</span><h2 id="media-dialog-title">Edit image details</h2><p>Improve accessibility and make this asset easier to identify.</p></div><button type="button" class="close" aria-label="Close dialog" @click="selected=null">×</button></header><div class="dialog-body"><img class="dialog-preview" :src="selected.url" :alt="selected.original_name"><label>Alternative text<input v-model="altText" maxlength="255" placeholder="Describe what appears in this image"></label></div><footer class="dialog-actions"><button type="button" @click="selected=null">Cancel</button><button class="primary" :disabled="saving">{{saving?'Saving…':'Save details'}}</button></footer></form></div>
</Teleport>
 </main>
</ErpLayout>
</template>
<style scoped>
.media-page{padding:4px 0 32px;color:#172033}.page-head{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:22px}.eyebrow{font-size:10px;font-weight:850;letter-spacing:.13em;color:#07834b}.page-head h1{font-size:27px;letter-spacing:-.04em;margin:5px 0;font-weight:850}.page-head p{font-size:13px;color:#718096;margin:0}.primary,.upload-button{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:9px;background:#087b49;color:white;border:0;font-size:12px;font-weight:750;cursor:pointer;text-decoration:none}.toolbar{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:14px;color:#778496;font-size:11px}.search{display:flex;align-items:center;gap:9px;max-width:470px;width:100%;padding:10px 12px;border:1px solid #dfe7ed;border-radius:10px;background:#fff;color:#8793a2}.search input{width:100%;border:0;outline:0;font:inherit;color:#172033}.dropzone{min-height:130px;border:1.5px dashed #b9d7c6;border-radius:14px;background:#f7fcf9;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;cursor:pointer;margin-bottom:20px;text-align:center;padding:16px}.dropzone.busy{opacity:.7;cursor:wait}.drop-icon{width:38px;height:38px;border-radius:12px;background:#e4f5eb;color:#07834b;display:grid;place-items:center}.dropzone strong{font-size:13px;color:#263548}.dropzone small{font-size:10px;color:#8793a2}.asset-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(225px,1fr));gap:14px}.asset-card{border:1px solid #e2e9ee;border-radius:13px;background:white;overflow:hidden;min-width:0}.asset-image{height:155px;background:#f1f4f6;position:relative}.asset-image img{width:100%;height:100%;object-fit:contain}.type{position:absolute;top:9px;right:9px;background:#172033c9;color:white;padding:4px 6px;border-radius:5px;font-size:9px;font-weight:800}.asset-info{padding:12px}.asset-info strong{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12px}.asset-info small{display:block;color:#8793a2;font-size:10px;margin-top:4px}.asset-info p{font-size:10px;color:#788697;min-height:15px;margin:8px 0}.asset-actions{display:flex;gap:6px}.asset-actions button,.dialog-actions button{display:inline-flex;align-items:center;gap:5px;border:1px solid #dfe6eb;border-radius:7px;padding:7px 9px;background:white;color:#465568;font-size:10px;font-weight:700;cursor:pointer}.asset-actions .delete{margin-left:auto;color:#b42318}.empty,.state{grid-column:1/-1;min-height:180px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:9px;color:#8793a2;text-align:center}.empty strong{color:#344256;font-size:13px}.empty p{font-size:11px;margin:0}.alert{display:flex;align-items:center;gap:8px;padding:11px 13px;border-radius:9px;margin-bottom:12px;font-size:12px}.error{background:#fff1f1;color:#b42318}.alert button{margin-left:auto;border:0;background:transparent;color:inherit;text-decoration:underline;cursor:pointer}.overlay{position:fixed;inset:0;background:#10182788;z-index:1000;display:grid;place-items:center;padding:16px}.dialog{width:min(440px,100%);background:white;border-radius:15px;padding:20px;display:grid;gap:14px;box-shadow:0 20px 60px #0002}.dialog-head{display:flex;justify-content:space-between;gap:10px}.dialog h2{font-size:17px;margin:0}.dialog-head p{font-size:11px;color:#8793a2;margin:4px 0}.close{border:0;background:#f2f5f7;border-radius:7px;width:30px;height:30px;font-size:20px;cursor:pointer}.dialog-preview{width:100%;height:145px;object-fit:contain;background:#f1f4f6;border-radius:9px}.dialog label{display:grid;gap:6px;font-size:11px;font-weight:750}.dialog label input{padding:10px;border:1px solid #dfe6eb;border-radius:8px;font:inherit}.dialog-actions{display:flex;justify-content:flex-end;gap:8px}.dialog-actions .primary{background:#087b49;color:white;border:0}.dialog-actions button:disabled{opacity:.6}@media(max-width:650px){.page-head{align-items:flex-start;flex-direction:column}.toolbar{align-items:flex-start;flex-direction:column}.asset-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:420px){.asset-grid{grid-template-columns:1fr}}

/* Canonical Website Management modal shell */
.overlay { padding:18px; overflow:hidden; isolation:isolate; background:rgba(15,23,42,.58); backdrop-filter:blur(8px); }
.dialog { width:min(560px,100%); max-height:min(90dvh,760px); padding:0; display:flex; flex-direction:column; overflow:hidden; border:1px solid #e3e9ee; border-radius:20px; }
.dialog-head { flex:0 0 auto; align-items:flex-start; padding:20px 22px; border-bottom:1px solid #e8edf2; }
.dialog-eyebrow { color:#078b62; font-size:9px; font-weight:850; letter-spacing:.13em; }
.dialog-head h2 { margin:4px 0 3px; font-size:18px; font-weight:800; }
.dialog-body { flex:1 1 auto; min-height:0; overflow-y:auto; overscroll-behavior:contain; scrollbar-gutter:stable; display:grid; gap:15px; padding:18px 22px; }
.dialog-preview { height:220px; max-height:32dvh; }
.dialog-actions { flex:0 0 auto; padding:14px 22px; border-top:1px solid #e8edf2; }
@media(max-width:600px) {
 .overlay { padding:10px; }
 .dialog { max-height:94dvh; border-radius:16px; }
 .dialog-head { padding:16px 18px; }
 .dialog-body { padding:16px 18px; }
 .dialog-actions { padding:12px 18px; }
}


/* Global top-right SweetAlert2 notification styling */
:global(.swal2-container.swal2-top-end) { z-index: 21000 !important; }
:global(.madina-website-toast) {
  border: 1px solid #e5eaf0 !important;
  border-radius: 14px !important;
  box-shadow: 0 14px 38px rgba(15, 23, 42, .16) !important;
  padding: 13px 16px !important;
  font-size: 13px !important;
}

:global(.madina-website-confirm) {
  width: min(440px, calc(100vw - 28px)) !important;
  padding: 26px 24px 22px !important;
  border: 1px solid #e4eaf0 !important;
  border-radius: 20px !important;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .24) !important;
}
:global(.madina-website-confirm .swal2-title) { color: #172033 !important; font-size: 19px !important; font-weight: 800 !important; }
:global(.madina-website-confirm .swal2-html-container) { color: #64748b !important; font-size: 13px !important; line-height: 1.6 !important; }
:global(.madina-website-confirm-primary), :global(.madina-website-confirm-cancel) {
  min-height: 40px !important; padding: 0 18px !important; border: 0 !important;
  border-radius: 10px !important; font-size: 13px !important; font-weight: 750 !important;
}
:global(.madina-website-confirm-primary) { background: #079866 !important; color: #fff !important; }
:global(.madina-website-confirm-cancel) { background: #eef2f6 !important; color: #344054 !important; }

:global(.madina-website-toast .swal2-title) {
  font-size: 13px !important;
  font-weight: 650 !important;
  line-height: 1.5 !important;
  text-align: left !important;
}


/* Website Management — global SweetAlert2 notification layer */
:global(.swal2-container) {
  z-index: 32000 !important;
}
:global(.swal2-container.swal2-top-end) {
  inset: 0 0 auto auto !important;
  padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important;
}
:global(.madina-website-toast) {
  width: min(420px, calc(100vw - 28px)) !important;
  border: 1px solid #e4eaf0 !important;
  border-radius: 14px !important;
  box-shadow: 0 16px 42px rgba(15, 23, 42, .20) !important;
  padding: 13px 16px !important;
}
:global(.madina-website-toast .swal2-title) {
  margin: 0 !important;
  color: #172033 !important;
  font-size: 13px !important;
  font-weight: 650 !important;
  line-height: 1.5 !important;
  text-align: left !important;
}

/* Browser-viewport media details dialog */
.overlay {
  position: fixed !important; inset: 0 !important; z-index: 24000 !important;
  width: 100vw !important; height: 100dvh !important; min-height: 100dvh !important;
  display: grid !important; place-items: center !important;
  padding: clamp(12px, 3vw, 28px) !important; overflow: hidden !important;
  background: rgba(15, 23, 42, .58) !important; backdrop-filter: blur(8px);
}
.dialog {
  width: min(560px, 100%) !important; max-height: min(90dvh, 760px) !important;
  min-height: 0 !important; padding: 0 !important; margin: 0 !important;
  display: flex !important; flex-direction: column !important; overflow: hidden !important;
  border: 1px solid #e3e9ee !important; border-radius: 20px !important;
  background: #fff !important; box-shadow: 0 28px 90px rgba(15,23,42,.28) !important;
}
.dialog-head, .dialog-actions { flex: 0 0 auto !important; }
.dialog-body {
  flex: 1 1 auto !important; min-height: 0 !important; overflow-y: auto !important;
  overscroll-behavior: contain; scrollbar-gutter: stable; -webkit-overflow-scrolling: touch;
}
@media (max-width: 640px) {
  .overlay { padding: 8px !important; }
  .dialog { width: 100% !important; max-height: 96dvh !important; border-radius: 16px !important; }
}

</style>
