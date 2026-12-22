<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

const props=withDefaults(defineProps<{canManage?:boolean}>(),{canManage:false});
type Rate={id?:number;zone_code:string;min_weight_grams:number;max_weight_grams:number|null;base_charge:number;additional_per_kg:number;cod_charge_percent:number;is_enabled:boolean};
type LocationOption={id:number;name:string;code?:string|null};
type LocationSetting={id:number;location_id:number;location_name:string|null;is_enabled:boolean;service_zones:string[];pickup_address:string|null;pickup_phone:string|null};
type Provider={id:number;code:string;name:string;description:string|null;logo_url:string|null;is_enabled:boolean;priority:number;environment:string;capabilities:string[];service_zones:string[];has_credentials:boolean;health_status:string;rates:Rate[];location_settings?:LocationSetting[]};
const providers=ref<Provider[]>([]),availableLocations=ref<LocationOption[]>([]),loading=ref(false),saving=ref(false),error=ref(''),success=ref('');
const locationDraft=ref<Record<number,{mode:string;service_zones:string[];pickup_address:string;pickup_phone:string}>>({});
const connectionBusy=ref(0),connectionResults=ref<Record<number,string>>({});
const providerSearch=ref(''), providerStatus=ref('all'), providerSort=ref('priority');
const filteredProviders=computed(()=>{
 const q=providerSearch.value.trim().toLowerCase();
 return [...providers.value]
  .filter(p=>providerStatus.value==='all' || (providerStatus.value==='active'?p.is_enabled:!p.is_enabled))
  .filter(p=>!q || [p.name,p.code,p.description??'',p.environment,p.health_status,...p.capabilities].join(' ').toLowerCase().includes(q))
  .sort((a,b)=>providerSort.value==='name'?a.name.localeCompare(b.name):providerSort.value==='status'?Number(b.is_enabled)-Number(a.is_enabled)||a.priority-b.priority:a.priority-b.priority);
});

const zones=[{value:'inside_dhaka',label:'Inside Dhaka'},{value:'outside_dhaka',label:'Outside Dhaka'},{value:'remote_special',label:'Remote / Special'}];
const blank=()=>({id:0,code:'steadfast',name:'',description:'',logo_url:'',is_enabled:false,priority:10,environment:'sandbox',capabilities:['booking','tracking','cod'],service_zones:zones.map(z=>z.value),credentials:{},rates:[{zone_code:'inside_dhaka',min_weight_grams:0,max_weight_grams:500,base_charge:60,additional_per_kg:20,cod_charge_percent:0,is_enabled:true},{zone_code:'outside_dhaka',min_weight_grams:0,max_weight_grams:500,base_charge:100,additional_per_kg:25,cod_charge_percent:0,is_enabled:true},{zone_code:'remote_special',min_weight_grams:0,max_weight_grams:500,base_charge:130,additional_per_kg:30,cod_charge_percent:0,is_enabled:true}] as Rate[]});
const form=reactive<any>(blank()),editing=ref(false),modal=ref(false);
const csrf=()=>decodeURIComponent(document.cookie.split('; ').find(v=>v.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')??'');
async function api(url:string,method='GET',body?:unknown){const r=await fetch(url,{method,credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest',...(body?{'Content-Type':'application/json','X-XSRF-TOKEN':csrf()}:{})},body:body?JSON.stringify(body):undefined});const j=await r.json().catch(()=>({}));if(!r.ok)throw new Error(j.message||Object.values(j.errors??{}).flat().join(' ')||`Request failed (${r.status})`);return j;}
async function load(){loading.value=true;error.value='';try{const r=await api('/api/v1/backend/shipping/courier-providers');providers.value=r.data;availableLocations.value=r.available_locations??[];}catch(e:any){error.value=e.message;}finally{loading.value=false;}}
function create(){Object.assign(form,blank());editing.value=false;modal.value=true;}
function edit(p:Provider){Object.assign(form,{...blank(),...JSON.parse(JSON.stringify(p)),credentials:{}});const draft:Record<number,{mode:string;service_zones:string[];pickup_address:string;pickup_phone:string}>={};for(const location of availableLocations.value){const setting=p.location_settings?.find(item=>item.location_id===location.id);draft[location.id]={mode:setting?(setting.is_enabled?'enabled':'disabled'):'inherit',service_zones:setting?.service_zones??[],pickup_address:setting?.pickup_address??'',pickup_phone:setting?.pickup_phone??''};}locationDraft.value=draft;editing.value=true;modal.value=true;}
async function saveLocationOverride(locationId:number){const draft=locationDraft.value[locationId];if(!draft)return;saving.value=true;error.value='';try{if(draft.mode==='inherit'){await api(`/api/v1/backend/shipping/courier-providers/${form.id}/locations/${locationId}`,'DELETE',{});}else{await api(`/api/v1/backend/shipping/courier-providers/${form.id}/locations/${locationId}`,'PUT',{is_enabled:draft.mode==='enabled',service_zones:draft.service_zones,pickup_address:draft.pickup_address||null,pickup_phone:draft.pickup_phone||null});}success.value='Location courier settings saved.';await load();}catch(e:any){error.value=e.message;}finally{saving.value=false;}}
async function save(){saving.value=true;error.value='';success.value='';try{const payload={...form,credentials:form.credentials&&Object.keys(form.credentials).length?form.credentials:undefined};await api(editing.value?`/api/v1/backend/shipping/courier-providers/${form.id}`:'/api/v1/backend/shipping/courier-providers',editing.value?'PUT':'POST',payload);modal.value=false;success.value='Courier provider settings saved.';await load();}catch(e:any){error.value=e.message;}finally{saving.value=false;}}
async function toggle(p:Provider){try{await api(`/api/v1/backend/shipping/courier-providers/${p.id}`,'PUT',{is_enabled:!p.is_enabled});await load();}catch(e:any){error.value=e.message;}}
async function testConnection(p:Provider){
 connectionBusy.value=p.id; error.value=''; connectionResults.value={...connectionResults.value,[p.id]:''};
 try{
  const r=await api(`/api/v1/backend/shipping/courier-providers/${p.id}/test-connection`,'POST',{});
  connectionResults.value={...connectionResults.value,[p.id]:`Connected · Balance ৳${r.data.current_balance}`};
  await load();
 }catch(e:any){connectionResults.value={...connectionResults.value,[p.id]:e.message};}
 finally{connectionBusy.value=0;}
}
function addRate(){form.rates.push({zone_code:'inside_dhaka',min_weight_grams:0,max_weight_grams:1000,base_charge:0,additional_per_kg:0,cod_charge_percent:0,is_enabled:true});}
function removeRate(i:number){form.rates.splice(i,1);}
onMounted(load);
</script>
<template>
<Head title="Courier Providers"/><ErpLayout>
<section class="orders-page courier-providers-page order-master-page">
 <header class="orders-hero courier-hero">
  <div>
   <div class="orders-breadcrumb"><a href="/backend/dashboard">Workspace</a><Icon name="chevron-right" :size="13"/><a href="/backend/shipping-delivery">Shipping &amp; Delivery</a><Icon name="chevron-right" :size="13"/><strong>Courier Providers</strong></div>
   <div class="orders-title"><span class="orders-title-icon courier-title-icon"><Icon name="truck" :size="24"/></span><div><h1>Courier Providers</h1><p>Manage delivery partners, capabilities, service zones and demo/admin rate rules.</p></div></div>
  </div>
  <div class="courier-header-actions">
   <button v-if="props.canManage" @click="create" class="orders-primary"><Icon name="plus" :size="17"/> Add provider</button>
  </div>
 </header>
 <div v-if="error" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{error}}</div><div v-if="success" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">{{success}}</div>
 <div v-if="loading" class="courier-loading-state">
  <span class="courier-loading-mark"><Icon name="truck" :size="22"/></span>
  <strong>Loading courier providers</strong>
  <span>Syncing provider settings and service capabilities…</span>
 </div>
 <section v-else class="courier-directory">
  <div class="courier-directory-head">
   <div class="courier-directory-title">
    <div><h2>Provider directory</h2><p>Manage availability, service capabilities and courier connections.</p></div>
    <span class="courier-result-count">{{ filteredProviders.length }} <span>of {{ providers.length }} providers</span></span>
   </div>
   <div class="courier-directory-tools">
    <label class="courier-search">
     <Icon name="search" :size="17"/>
     <input v-model="providerSearch" type="search" placeholder="Search provider, code or capability…" aria-label="Search courier providers"/>
     <button v-if="providerSearch" type="button" @click="providerSearch=''" aria-label="Clear search"><Icon name="x" :size="15"/></button>
    </label>
    <label class="courier-filter">
     <span>Status</span>
     <select v-model="providerStatus" aria-label="Filter providers by status">
      <option value="all">All providers</option><option value="active">Active only</option><option value="inactive">Inactive only</option>
     </select>
    </label>
    <label class="courier-filter">
     <span>Sort by</span>
     <select v-model="providerSort" aria-label="Sort courier providers">
      <option value="priority">Priority</option><option value="name">Name</option><option value="status">Status</option>
     </select>
    </label>
   </div>
  </div>

  <div v-if="!filteredProviders.length" class="courier-empty-state">
   <span class="courier-empty-icon"><Icon name="search" :size="22"/></span>
   <strong>No courier providers found</strong>
   <p>{{ providers.length ? 'Try changing your search or status filter.' : 'Add a courier provider to start managing delivery partners.' }}</p>
   <button v-if="providerSearch || providerStatus!=='all'" type="button" class="orders-secondary" @click="providerSearch='';providerStatus='all';providerSort='priority'">Clear filters</button>
   <button v-else-if="props.canManage" type="button" class="orders-primary" @click="create"><Icon name="plus" :size="16"/> Add provider</button>
  </div>

  <div v-else class="courier-provider-grid">
   <article v-for="p in filteredProviders" :key="p.id" class="courier-provider-card">
    <div class="courier-card-accent" :class="p.is_enabled?'is-active':'is-inactive'"></div>
    <div class="courier-card-main">
     <div class="courier-card-top">
      <div class="courier-brand">
       <span class="courier-brand-mark">
        <img v-if="p.logo_url" :src="p.logo_url" :alt="p.name+' logo'" loading="lazy"/>
        <Icon v-else name="truck" :size="21"/>
       </span>
       <div class="courier-brand-copy">
        <h3>{{ p.name }}</h3>
        <p>{{ p.code.replaceAll('_',' ') }}</p>
       </div>
      </div>
      <span class="courier-status-pill" :class="p.is_enabled?'is-active':'is-inactive'">
       <i></i>{{ p.is_enabled?'Active':'Inactive' }}
      </span>
     </div>

     <p class="courier-description">{{ p.description || 'No description added yet.' }}</p>

     <div class="courier-capability-block">
      <span class="courier-overline">SERVICE CAPABILITIES</span>
      <div class="courier-capabilities">
       <span v-for="c in p.capabilities" :key="c" class="courier-capability">
        <Icon :name="c==='tracking'?'map-pin':c==='cod'?'wallet':c==='booking'?'package':c==='quote'?'calculator':'webhook'" :size="13"/>
        {{ c }}
       </span>
       <span v-if="!p.capabilities.length" class="courier-no-capabilities">No capabilities configured</span>
      </div>
     </div>

     <div class="courier-card-metrics">
      <div class="courier-mini-metric">
       <span class="courier-mini-icon"><Icon name="sliders" :size="15"/></span>
       <span><strong>{{ p.rates.length }}</strong><small>Rate rules</small></span>
      </div>
      <div class="courier-mini-metric">
       <span class="courier-mini-icon"><Icon name="layers" :size="15"/></span>
       <span><strong>Priority {{ p.priority }}</strong><small>Dispatch order</small></span>
      </div>
      <div class="courier-mini-metric">
       <span class="courier-mini-icon"><Icon name="shield-check" :size="15"/></span>
       <span><strong>{{ p.environment }}</strong><small>Environment</small></span>
      </div>
     </div>

     <div class="courier-connection-row">
      <span class="courier-connection-label">Connection health</span>
      <span class="courier-health" :class="'health-'+(p.health_status||'unknown').toLowerCase().replaceAll(' ','-')">
       <i></i>{{ p.health_status || 'Not configured' }}
      </span>
     </div>
     <div v-if="connectionResults[p.id]" class="courier-connection-result" :class="connectionResults[p.id].startsWith('Connected')?'is-success':'is-error'">
      <Icon :name="connectionResults[p.id].startsWith('Connected')?'check-circle':'alert-circle'" :size="14"/>
      {{ connectionResults[p.id] }}
     </div>

     <div v-if="props.canManage" class="courier-provider-actions">
      <button type="button" @click="edit(p)" class="orders-secondary courier-configure"><Icon name="settings-2" :size="15"/> Configure</button>
      <button v-if="p.code==='steadfast'" type="button" @click="testConnection(p)" :disabled="connectionBusy===p.id || !p.has_credentials" class="courier-test">
       <Icon name="activity-log" :size="15"/>{{ connectionBusy===p.id?'Testing…':'Test connection' }}
      </button>
      <button type="button" @click="toggle(p)" class="courier-toggle" :class="p.is_enabled?'is-disable':'is-enable'">
       <Icon :name="p.is_enabled?'power-off':'power'" :size="15"/>{{ p.is_enabled?'Disable':'Enable' }}
      </button>
     </div>
     <div v-else class="courier-readonly-note"><Icon name="lock" :size="13"/> Read-only access</div>
    </div>
   </article>
  </div>
 </section>
 <div class="courier-safety-note"><strong>Integration safety:</strong> Enabling a provider only makes it available in configuration. It does not prove that API credentials, serviceability, live quotes or booking are operational. Verify each provider in sandbox before production use. Rates entered here are administrative rates, not verified live quotes.</div>
</section>
<div v-if="modal" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/50 p-4"><div class="my-6 w-full max-w-3xl rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-900">
 <div class="mb-5 flex items-center justify-between"><h2 class="text-lg font-semibold">{{editing?'Configure':'Add'}} courier provider</h2><button @click="modal=false" class="text-slate-500">✕</button></div>
 <div class="grid gap-3 md:grid-cols-2"><label class="text-sm">Provider code<select v-model="form.code" :disabled="editing" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"><option v-for="c in ['steadfast','carrybee','bangladesh_post','pathao','redx']" :key="c" :value="c">{{c}}</option></select></label><label class="text-sm">Display name<input v-model="form.name" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"/></label><label class="text-sm">Priority<input v-model.number="form.priority" type="number" min="1" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"/></label><label class="text-sm">Environment<select v-model="form.environment" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"><option value="sandbox">Sandbox</option><option value="production">Production</option></select></label><label class="text-sm md:col-span-2">Description<input v-model="form.description" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"/></label><label class="text-sm md:col-span-2">Logo URL<input v-model="form.logo_url" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"/></label></div>
 <div class="mt-4 flex flex-wrap gap-4 text-sm"><label><input v-model="form.is_enabled" type="checkbox" class="mr-2"/>Active</label><label v-for="c in ['quote','booking','tracking','cod','webhook']" :key="c"><input v-model="form.capabilities" type="checkbox" :value="c" class="mr-1"/>{{c}}</label></div>
 <div class="mt-4"><h3 class="mb-2 font-semibold">API credentials (encrypted at rest)</h3><p class="mb-2 text-xs text-slate-500">Leave blank to retain existing credentials. Never enter credentials in storefront code.</p><div class="grid gap-2 md:grid-cols-2"><label v-for="key in ['api_key','secret_key','webhook_token','access_token','store_id','base_url','api_token']" :key="key" class="text-sm">{{key}}<input v-model="form.credentials[key]" :type="key.includes('key')||key.includes('token')?'password':'text'" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"/></label></div></div>
 <div v-if="editing && availableLocations.length" class="mt-5 rounded-xl border border-slate-200 p-4 dark:border-slate-700"><h3 class="font-semibold">Per-location availability</h3><p class="mt-1 text-xs text-slate-500">Inherit uses the global provider settings. Location overrides can disable the courier or restrict its service zones. Leave all zones unchecked to inherit global zones.</p><div v-for="location in availableLocations" :key="location.id" class="mt-3 rounded-lg border p-3 dark:border-slate-700"><div class="flex flex-wrap items-center justify-between gap-2"><strong class="text-sm">{{location.name}}</strong><div class="flex items-center gap-2"><select v-model="locationDraft[location.id].mode" class="rounded border p-2 text-xs dark:bg-slate-800"><option value="inherit">Inherit global</option><option value="enabled">Enabled override</option><option value="disabled">Disabled at location</option></select><button @click="saveLocationOverride(location.id)" :disabled="saving" class="rounded bg-indigo-600 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">Save</button></div></div><div v-if="locationDraft[location.id].mode !== 'inherit'" class="mt-3 grid gap-3 md:grid-cols-2"><div class="flex flex-wrap gap-3 text-xs"><label v-for="zone in zones" :key="zone.value"><input v-model="locationDraft[location.id].service_zones" type="checkbox" :value="zone.value" class="mr-1"/>{{zone.label}}</label></div><label class="text-xs">Pickup address (optional)<input v-model="locationDraft[location.id].pickup_address" class="mt-1 w-full rounded border p-2 dark:bg-slate-800"/></label><label class="text-xs">Pickup phone (optional)<input v-model="locationDraft[location.id].pickup_phone" class="mt-1 w-full rounded border p-2 dark:bg-slate-800"/></label></div></div></div>
 <div class="mt-5"><div class="mb-2 flex items-center justify-between"><h3 class="font-semibold">Weight-based rate rules</h3><button @click="addRate" class="text-sm font-medium text-indigo-600">+ Add rate</button></div><div v-for="(r,i) in form.rates" :key="i" class="mb-3 grid gap-2 rounded-lg border p-3 md:grid-cols-4"><select v-model="r.zone_code" class="rounded border p-2 text-sm dark:bg-slate-800"><option v-for="z in zones" :key="z.value" :value="z.value">{{z.label}}</option></select><input v-model.number="r.min_weight_grams" type="number" min="0" placeholder="Min grams" class="rounded border p-2 text-sm"/><input v-model.number="r.max_weight_grams" type="number" min="1" placeholder="Max grams (blank = no max)" class="rounded border p-2 text-sm"/><input v-model.number="r.base_charge" type="number" min="0" placeholder="Base charge ৳" class="rounded border p-2 text-sm"/><input v-model.number="r.additional_per_kg" type="number" min="0" placeholder="Additional / kg" class="rounded border p-2 text-sm"/><input v-model.number="r.cod_charge_percent" type="number" min="0" max="100" step="0.001" placeholder="COD %" class="rounded border p-2 text-sm"/><label class="flex items-center text-sm"><input v-model="r.is_enabled" type="checkbox" class="mr-2"/>Enabled</label><button @click="removeRate(Number(i))" class="text-left text-sm text-red-600">Remove rate</button></div></div>
 <div class="mt-6 flex justify-end gap-2"><button @click="modal=false" class="rounded-lg border px-4 py-2 text-sm">Cancel</button><button @click="save" :disabled="saving" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{saving?'Saving…':'Save provider'}}</button></div>
</div></div>
</ErpLayout>
</template>

<style scoped>

/* Shared Orders Management visual primitives, intentionally mirrored here. */
.orders-page {
    max-width: 1600px; margin: 0 auto; padding: clamp(18px, 2.2vw, 32px);
    color: var(--foreground, #172033); display: grid; gap: 20px;
}
.orders-hero {
    display:flex; align-items:flex-end; justify-content:space-between;
    gap:20px; flex-wrap:wrap;
}
.orders-breadcrumb {
    display:flex; align-items:center; gap:8px; margin-bottom:14px;
    color:var(--muted-foreground,#788397); font-size:12px;
}
.orders-breadcrumb a { color:inherit; text-decoration:none; }
.orders-title { display:flex; align-items:center; gap:14px; }
.orders-title-icon {
    width:50px; height:50px; flex:0 0 50px; display:grid; place-items:center;
    border:1px solid #d1fae5; border-radius:16px;
    background:linear-gradient(145deg,#f0fdf7,#e7f8ef); color:#059669;
}
.orders-title h1 {
    margin:0; color:var(--foreground,#172033);
    font-size:clamp(24px,2.2vw,32px); line-height:1.2;
    font-weight:750; letter-spacing:-.04em;
}
.orders-title p {
    margin:5px 0 0; color:var(--muted-foreground,#788397);
    font-size:13px; line-height:1.5;
}
.orders-primary,.orders-secondary {
    display:inline-flex; align-items:center; justify-content:center; gap:8px;
    min-height:42px; padding:0 15px; border:1px solid transparent;
    border-radius:11px; font-size:13px; font-weight:650; cursor:pointer;
    transition:.15s ease; white-space:nowrap;
}
.orders-primary {
    border-color:#059669; background:#059669; color:#fff;
    box-shadow:0 5px 14px #05966920;
}
.orders-primary:hover:not(:disabled) { border-color:#047857; background:#047857; transform:translateY(-1px); }
.orders-secondary {
    border-color:var(--border,#dfe5ef); background:var(--card,#fff);
    color:var(--foreground,#172033); text-decoration:none;
}
.orders-secondary:hover:not(:disabled) { background:var(--muted,#f8fafc); }
.orders-primary:disabled,.orders-secondary:disabled { opacity:.5; cursor:not-allowed; }
.orders-panel {
    overflow:hidden; border:1px solid var(--border,#e2e8f0);
    border-radius:18px; background:var(--card,#fff);
    box-shadow:0 8px 24px #10204006;
}
.orders-panel-head {
    display:flex; align-items:center; justify-content:space-between;
    gap:12px; padding:20px 22px; border-bottom:1px solid var(--border,#e8edf4);
}
.orders-panel-head h2 { margin:0; font-size:17px; font-weight:700; color:var(--foreground,#172033); }
.orders-panel-head p { margin:5px 0 0; color:var(--muted-foreground,#788397); font-size:13px; }
.orders-table-wrap { max-width:100%; overflow:auto; }
.orders-table { width:100%; border-collapse:collapse; white-space:nowrap; }
.orders-table th {
    padding:12px 16px; background:var(--muted,#f8fafc);
    color:var(--muted-foreground,#788397); text-align:left;
    font-size:10px; text-transform:uppercase; letter-spacing:.08em; font-weight:700;
}
.orders-table td { padding:14px 16px; border-top:1px solid var(--border,#edf0f5); font-size:12px; }
.orders-table tbody tr:hover { background:color-mix(in srgb,var(--muted,#f8fafc) 65%,transparent); }
@media(max-width:760px) {
    .orders-page { padding:16px; gap:16px; }
    .orders-hero { align-items:flex-start; flex-direction:column; }
    .orders-panel-head { align-items:flex-start; flex-direction:column; padding:16px; }
}

.courier-providers-page { gap:20px; }
.courier-hero { align-items:flex-end; }
.courier-title-icon { width:50px;height:50px;display:grid;place-items:center;border:1px solid #d1fae5;border-radius:16px;background:linear-gradient(145deg,#f0fdf7,#e6f7ef);color:#059669; }
.courier-header-actions { display:flex;align-items:center;gap:8px; }
.courier-provider-grid { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px; }
.courier-provider-card {
 min-width:0; padding:20px; border:1px solid var(--border,#e2e8f0); border-radius:16px;
 background:var(--card,#fff); box-shadow:0 2px 8px #10204005;
}
.courier-provider-card h2 { color:var(--foreground,#172033);font-size:16px;font-weight:750; }
.courier-provider-card p { line-height:1.5; }
.courier-provider-actions { display:flex;flex-wrap:wrap;gap:8px;margin-top:16px; }
.courier-provider-actions button { min-height:38px;padding:0 13px;border-radius:10px;font-size:12px;font-weight:650;cursor:pointer; }
.courier-provider-actions .courier-configure { flex:1; }
.courier-provider-actions .courier-test { border-color:#a7f3d0;color:#047857; }
.courier-toggle { border:1px solid transparent; }
.courier-toggle.is-disable { background:#fff7e6;color:#a16207; }
.courier-toggle.is-enable { background:#ecfdf5;color:#047857; }
.courier-safety-note { padding:14px 16px;border:1px solid #fde68a;border-radius:12px;background:#fffbeb;color:#92400e;font-size:12px;line-height:1.6; }
.courier-providers-page input:not([type=checkbox]),.courier-providers-page select,.courier-providers-page textarea {
 min-height:40px;border:1px solid var(--border,#dfe5ef);border-radius:10px;background:var(--background,#fff);padding:9px 11px;color:var(--foreground,#172033);font-size:13px;
}
.courier-providers-page button.bg-indigo-600 { border:1px solid #059669!important;border-radius:10px!important;background:#059669!important;color:white!important;padding:9px 14px!important;font-size:12px;font-weight:700; }
.courier-providers-page button.bg-indigo-600:hover { background:#047857!important; }
.courier-providers-page + div input:not([type=checkbox]),.courier-providers-page + div select,.courier-providers-page + div textarea {
 min-height:40px;border:1px solid var(--border,#dfe5ef);border-radius:10px;background:var(--background,#fff);padding:9px 11px;color:var(--foreground,#172033);font-size:13px;
}
.courier-providers-page + div button.bg-indigo-600 { border:1px solid #059669!important;border-radius:10px!important;background:#059669!important;color:#fff!important;padding:9px 14px!important;font-size:12px;font-weight:700; }
@media(max-width:1100px) { .courier-provider-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:760px) { .courier-hero { align-items:flex-start;flex-direction:column; } .courier-provider-grid { grid-template-columns:1fr; } }

/* Premium provider directory */
.courier-directory {
    overflow:hidden; border:1px solid var(--border,#e4e9f0);
    border-radius:20px; background:var(--card,#fff);
    box-shadow:0 10px 30px rgba(20,35,60,.045);
}
.courier-directory-head {
    display:grid; gap:18px; padding:20px 22px;
    border-bottom:1px solid var(--border,#edf0f5);
    background:linear-gradient(180deg,#fff 0%,#fbfcfe 100%);
}
.courier-directory-title {
    display:flex; align-items:center; justify-content:space-between; gap:12px;
}
.courier-directory-title h2 { margin:0; color:var(--foreground,#172033); font-size:17px; font-weight:750; letter-spacing:-.02em; }
.courier-directory-title p { margin:5px 0 0; color:var(--muted-foreground,#788397); font-size:12px; }
.courier-result-count {
    flex:0 0 auto; display:inline-flex; align-items:center; gap:5px;
    padding:7px 10px; border:1px solid #dcefe7; border-radius:999px;
    background:#f1fbf6; color:#047857; font-size:12px; font-weight:750;
}
.courier-result-count span { color:#64748b; font-weight:500; }
.courier-directory-tools { display:grid; grid-template-columns:minmax(240px,1fr) minmax(145px,190px) minmax(145px,190px); gap:10px; }
.courier-search {
    min-width:0; height:42px; display:flex; align-items:center; gap:9px;
    padding:0 12px; border:1px solid var(--border,#dfe5ef); border-radius:11px;
    background:var(--card,#fff); color:#8994a5; transition:border-color .16s,box-shadow .16s;
}
.courier-search:focus-within { border-color:#10a477; box-shadow:0 0 0 3px rgba(16,164,119,.10); }
.courier-search input { width:100%; min-width:0; height:100%; padding:0; border:0!important; outline:0; box-shadow:none!important; background:transparent!important; color:var(--foreground,#172033); font-size:12px; }
.courier-search input::placeholder { color:#9aa4b2; }
.courier-search button { display:grid; place-items:center; width:25px; height:25px; flex:0 0 auto; border:0; border-radius:7px; background:#f1f5f9; color:#64748b; cursor:pointer; }
.courier-filter { display:flex; align-items:center; gap:8px; min-width:0; height:42px; padding:0 10px; border:1px solid var(--border,#dfe5ef); border-radius:11px; background:var(--card,#fff); }
.courier-filter > span { flex:0 0 auto; color:#8a94a3; font-size:11px; }
.courier-filter select { min-width:0; width:100%; height:100%; padding:0 3px; border:0!important; outline:0; background:transparent!important; color:var(--foreground,#273449); font-size:12px; font-weight:650; }
.courier-provider-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; padding:16px; background:#f8fafc; }
.courier-provider-card {
    position:relative; display:flex; flex-direction:column; min-width:0; overflow:hidden;
    padding:0; border:1px solid #e5eaf1; border-radius:17px;
    background:var(--card,#fff); box-shadow:0 2px 7px rgba(15,23,42,.025);
    transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease;
}
.courier-provider-card:hover {
    transform:translateY(-3px); border-color:#cfe8dc;
    box-shadow:0 12px 26px rgba(15,50,40,.075);
}
.courier-card-accent { height:3px; flex:0 0 3px; background:#cbd5e1; }
.courier-card-accent.is-active { background:linear-gradient(90deg,#059669,#6ee7b7); }
.courier-card-accent.is-inactive { background:linear-gradient(90deg,#cbd5e1,#e2e8f0); }
.courier-card-main { display:flex; flex:1; flex-direction:column; padding:17px 17px 15px; }
.courier-card-top { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; }
.courier-brand { display:flex; align-items:center; gap:11px; min-width:0; }
.courier-brand-mark {
    display:grid; place-items:center; width:43px; height:43px; flex:0 0 43px;
    overflow:hidden; border:1px solid #e5eee9; border-radius:13px;
    background:linear-gradient(145deg,#f4fbf7,#edf7f1); color:#078b63;
}
.courier-brand-mark img { width:100%; height:100%; object-fit:contain; padding:5px; }
.courier-brand-copy { min-width:0; }
.courier-brand-copy h3 { overflow:hidden; margin:0; color:var(--foreground,#172033); font-size:15px; font-weight:750; letter-spacing:-.025em; text-overflow:ellipsis; white-space:nowrap; }
.courier-brand-copy p { margin:4px 0 0; color:#929cab; font-size:10px; font-weight:650; letter-spacing:.065em; text-transform:uppercase; }
.courier-status-pill {
    display:inline-flex; align-items:center; gap:6px; flex:0 0 auto;
    padding:6px 9px; border:1px solid transparent; border-radius:999px;
    font-size:10px; font-weight:750; line-height:1;
}
.courier-status-pill i,.courier-health i { width:6px; height:6px; border-radius:50%; background:currentColor; }
.courier-status-pill.is-active { border-color:#c8f1dd; background:#edfbf4; color:#07865d; }
.courier-status-pill.is-inactive { border-color:#e8edf2; background:#f5f7f9; color:#7c8796; }
.courier-description { min-height:34px; margin:14px 0 13px; color:#748094; font-size:12px; line-height:1.55; }
.courier-capability-block { display:grid; gap:8px; }
.courier-overline { color:#9aa4b2; font-size:9px; font-weight:800; letter-spacing:.105em; }
.courier-capabilities { display:flex; flex-wrap:wrap; gap:6px; min-height:25px; }
.courier-capability {
    display:inline-flex; align-items:center; gap:5px; padding:5px 8px;
    border:1px solid #e5eafa; border-radius:7px; background:#f6f8ff;
    color:#5966a6; font-size:10px; font-weight:650; text-transform:capitalize;
}
.courier-no-capabilities { color:#a0a8b4; font-size:11px; }
.courier-card-metrics {
    display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:7px;
    margin-top:15px; padding:12px 0; border-top:1px solid #edf0f4; border-bottom:1px solid #edf0f4;
}
.courier-mini-metric { display:flex; align-items:center; gap:7px; min-width:0; }
.courier-mini-icon { display:grid; place-items:center; width:28px; height:28px; flex:0 0 28px; border-radius:9px; background:#f3f7f5; color:#648274; }
.courier-mini-metric > span:last-child { display:grid; gap:2px; min-width:0; }
.courier-mini-metric strong { overflow:hidden; color:#354154; font-size:10px; font-weight:750; text-overflow:ellipsis; white-space:nowrap; }
.courier-mini-metric small { color:#9aa3b0; font-size:9px; white-space:nowrap; }
.courier-connection-row { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:11px 0 2px; }
.courier-connection-label { color:#8b95a3; font-size:10px; }
.courier-health { display:inline-flex; align-items:center; gap:6px; color:#8993a1; font-size:10px; font-weight:700; text-transform:capitalize; }
.courier-health.health-connected,.courier-health.health-healthy,.courier-health.health-operational { color:#07865d; }
.courier-health.health-error,.courier-health.health-failed,.courier-health.health-unhealthy { color:#dc5353; }
.courier-connection-result { display:flex; align-items:flex-start; gap:6px; margin-top:8px; padding:8px 9px; border-radius:8px; font-size:10px; line-height:1.4; }
.courier-connection-result.is-success { background:#effbf4; color:#087b56; }
.courier-connection-result.is-error { background:#fff2f2; color:#be4242; }
.courier-provider-actions { display:flex; align-items:stretch; flex-wrap:wrap; gap:7px; margin-top:auto; padding-top:14px; }
.courier-provider-actions button { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:36px; padding:0 10px; border-radius:9px; font-size:10px; font-weight:750; cursor:pointer; transition:background .15s,border-color .15s,transform .15s; }
.courier-provider-actions .courier-configure { flex:1 1 100px; min-width:0; }
.courier-provider-actions .courier-test { flex:0 1 auto; border:1px solid #ccefe0; background:#f2fbf6; color:#07845d; }
.courier-provider-actions .courier-test:hover:not(:disabled) { background:#e4f8ed; }
.courier-provider-actions .courier-test:disabled { opacity:.45; cursor:not-allowed; }
.courier-toggle { display:inline-flex; align-items:center; gap:6px; border:1px solid transparent; }
.courier-toggle.is-disable { background:#fff8eb; color:#a36a12; }
.courier-toggle.is-disable:hover { background:#fff0d2; }
.courier-toggle.is-enable { background:#eafaf2; color:#07845d; }
.courier-toggle.is-enable:hover { background:#d8f5e6; }
.courier-readonly-note { display:flex; align-items:center; gap:6px; margin-top:auto; padding-top:14px; color:#8b95a3; font-size:10px; }
.courier-empty-state,.courier-loading-state {
    display:grid; justify-items:center; gap:8px; padding:54px 20px;
    background:#fff; color:#667085; text-align:center;
}
.courier-empty-icon,.courier-loading-mark { display:grid; place-items:center; width:48px; height:48px; margin-bottom:5px; border-radius:15px; background:#effaf4; color:#079568; }
.courier-empty-state strong,.courier-loading-state strong { color:#263246; font-size:14px; font-weight:750; }
.courier-empty-state p,.courier-loading-state span:last-child { margin:0; color:#929cab; font-size:12px; }
.courier-empty-state .orders-secondary,.courier-empty-state .orders-primary { margin-top:8px; min-height:36px; font-size:11px; }
@media(max-width:1120px) {
 .courier-provider-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
 .courier-directory-tools { grid-template-columns:minmax(200px,1fr) 150px 150px; }
}
@media(max-width:760px) {
 .courier-directory-head { padding:16px; }
 .courier-directory-title { align-items:flex-start; flex-direction:column; }
 .courier-directory-tools { grid-template-columns:1fr; }
 .courier-provider-grid { grid-template-columns:1fr; padding:12px; }
 .courier-card-main { padding:15px; }
}
@media(prefers-reduced-motion:reduce) {
 .courier-provider-card,.courier-provider-actions button { transition:none; }
 .courier-provider-card:hover { transform:none; }
}



/* Authoritative responsive grid rules */
.courier-directory .courier-provider-grid {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 16px;
    align-items: stretch;
}
.courier-directory .courier-provider-card {
    width: 100%;
    min-width: 0;
    height: 100%;
}
.courier-directory .courier-card-main {
    min-width: 0;
    height: 100%;
}
.courier-directory .courier-brand-copy,
.courier-directory .courier-brand-copy h3 {
    min-width: 0;
    overflow-wrap: anywhere;
}
.courier-directory .courier-capabilities {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
.courier-directory .courier-card-metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}
.courier-directory .courier-mini-metric {
    min-width: 0;
}
.courier-directory .courier-provider-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    gap: 8px;
}
.courier-directory .courier-provider-actions > button {
    min-width: 0;
    max-width: 100%;
}
@media (max-width: 767px) {
    .courier-directory .courier-provider-grid {
        grid-template-columns: minmax(0, 1fr) !important;
        gap: 12px;
        padding: 12px;
    }
    .courier-directory .courier-directory-head {
        padding: 15px;
    }
    .courier-directory .courier-directory-tools {
        grid-template-columns: minmax(0, 1fr);
    }
    .courier-directory .courier-card-main {
        padding: 15px;
    }
    .courier-directory .courier-card-metrics {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
    }
    .courier-directory .courier-provider-actions > button {
        flex: 1 1 auto;
    }
}
@media (max-width: 380px) {
    .courier-directory .courier-card-top {
        flex-wrap: wrap;
    }
    .courier-directory .courier-status-pill {
        margin-left: 51px;
    }
    .courier-directory .courier-card-metrics {
        grid-template-columns: 1fr;
    }
    .courier-directory .courier-provider-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
    }
    .courier-directory .courier-provider-actions .courier-configure {
        grid-column: 1 / -1;
    }
}
</style>

