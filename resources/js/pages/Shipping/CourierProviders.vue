<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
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
    <Head title="Courier Providers" />
    <ErpLayout>
        <section class="orders-page shipping-providers-page order-master-page">
            <header class="orders-hero shipping-hero">
                <div>
                    <div class="orders-breadcrumb">
                        <a href="/backend/shipping-delivery">Shipping &amp; Delivery</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Courier Providers</strong>
                    </div>
                    <div class="orders-title">
                        <span class="orders-title-icon"><Icon name="truck" :size="24" /></span>
                        <div>
                            <h1>Courier Providers</h1>
                            <p>Manage delivery partners, capabilities, service zones and courier rate rules.</p>
                        </div>
                    </div>
                </div>
                <button v-if="props.canManage" class="orders-primary" @click="create">
                    <Icon name="plus" :size="17" /> Add provider
                </button>
            </header>

            <div v-if="error" class="orders-error" role="alert">
                <Icon name="alert-circle" :size="18" /><span>{{ error }}</span>
            </div>
            <div v-if="success" class="orders-notice" role="status">
                <Icon name="check-circle" :size="18" /><span>{{ success }}</span>
            </div>

            <div v-if="loading" class="shipping-loading">
                <span class="shipping-loading-spinner"></span>
                Loading courier providers…
            </div>
            <section v-else class="shipping-provider-grid" aria-label="Courier provider directory">
                <article v-for="p in providers" :key="p.id" class="shipping-provider-card">
                    <div class="shipping-provider-card-head">
                        <div class="shipping-provider-identity">
                            <span class="shipping-provider-logo"><img v-if="p.logo_url" :src="p.logo_url" :alt="p.name" /><Icon v-else name="truck" :size="20" /></span>
                            <div class="min-w-0">
                                <h2>{{ p.name }}</h2>
                                <p>{{ p.code }} <span>·</span> Priority {{ p.priority }}</p>
                            </div>
                        </div>
                        <span :class="p.is_enabled ? 'is-active' : 'is-inactive'" class="shipping-provider-status">
                            <span></span>{{ p.is_enabled ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                    <p class="shipping-provider-description">{{ p.description || 'No description added.' }}</p>
                    <div class="shipping-capabilities">
                        <span v-for="c in p.capabilities" :key="c">{{ c }}</span>
                    </div>
                    <div class="shipping-provider-meta">
                        <span><Icon name="layers" :size="14" /> {{ p.rates.length }} rate rules</span>
                        <span><Icon name="server" :size="14" /> {{ p.environment }}</span>
                        <span :class="p.health_status === 'healthy' || p.health_status === 'connected' ? 'health-good' : 'health-muted'">{{ p.health_status.replaceAll('_', ' ') }}</span>
                    </div>
                    <p v-if="connectionResults[p.id]" class="shipping-connection-result" :class="connectionResults[p.id].startsWith('Connected') ? 'is-success' : 'is-error'">
                        {{ connectionResults[p.id] }}
                    </p>
                    <div v-if="props.canManage" class="shipping-provider-actions">
                        <button class="orders-secondary" @click="edit(p)"><Icon name="settings-2" :size="15" /> Configure</button>
                        <button v-if="p.code === 'steadfast'" class="orders-secondary" @click="testConnection(p)" :disabled="connectionBusy === p.id || !p.has_credentials">
                            <Icon name="activity" :size="15" /> {{ connectionBusy === p.id ? 'Testing…' : 'Test connection' }}
                        </button>
                        <button class="shipping-toggle-button" :class="p.is_enabled ? 'is-disable' : 'is-enable'" @click="toggle(p)">
                            <Icon :name="p.is_enabled ? 'power' : 'check'" :size="15" /> {{ p.is_enabled ? 'Disable' : 'Enable' }}
                        </button>
                    </div>
                </article>
            </section>

            <aside class="shipping-safety-note">
                <Icon name="shield-check" :size="19" />
                <p><strong>Integration safety</strong> Enabling a provider only makes it available in configuration. It does not prove that API credentials, serviceability, live quotes or booking are operational. Verify each provider in sandbox before production use. Rates entered here are administrative rates, not verified live quotes.</p>
            </aside>
        </section>

        <div v-if="modal" class="shipping-modal-backdrop">
            <div class="shipping-modal orders-dialog">
                <div class="shipping-modal-head">
                    <div>
                        <span class="shipping-modal-eyebrow">COURIER CONFIGURATION</span>
                        <h2>{{ editing ? 'Configure courier provider' : 'Add courier provider' }}</h2>
                        <p>Manage provider details, credentials, service zones and rate rules.</p>
                    </div>
                    <button class="shipping-modal-close" aria-label="Close dialog" @click="modal = false"><Icon name="x" :size="18" /></button>
                </div>

                <div class="shipping-form-section">
                    <h3><Icon name="building" :size="16" /> Provider details</h3>
                    <div class="shipping-form-grid">
                        <label>Provider code<select v-model="form.code" :disabled="editing" class="shipping-form-control"><option v-for="c in ['steadfast','carrybee','bangladesh_post','pathao','redx']" :key="c" :value="c">{{ c }}</option></select></label>
                        <label>Display name<input v-model="form.name" class="shipping-form-control" /></label>
                        <label>Priority<input v-model.number="form.priority" type="number" min="1" class="shipping-form-control" /></label>
                        <label>Environment<select v-model="form.environment" class="shipping-form-control"><option value="sandbox">Sandbox</option><option value="production">Production</option></select></label>
                        <label class="span-two">Description<input v-model="form.description" class="shipping-form-control" /></label>
                        <label class="span-two">Logo URL<input v-model="form.logo_url" class="shipping-form-control" /></label>
                    </div>
                    <div class="shipping-checkbox-row">
                        <label><input v-model="form.is_enabled" type="checkbox" /> Active</label>
                        <label v-for="c in ['quote','booking','tracking','cod','webhook']" :key="c"><input v-model="form.capabilities" type="checkbox" :value="c" /> {{ c }}</label>
                    </div>
                </div>

                <div class="shipping-form-section">
                    <h3><Icon name="key" :size="16" /> API credentials</h3>
                    <p class="shipping-form-help">Credentials are encrypted at rest. Leave blank to retain existing credentials. Never enter credentials in storefront code.</p>
                    <div class="shipping-form-grid">
                        <label v-for="key in ['api_key','secret_key','webhook_token','access_token','store_id','base_url','api_token']" :key="key">{{ key }}<input v-model="form.credentials[key]" :type="key.includes('key') || key.includes('token') ? 'password' : 'text'" class="shipping-form-control" /></label>
                    </div>
                </div>

                <div v-if="editing && availableLocations.length" class="shipping-form-section">
                    <h3><Icon name="map-pin" :size="16" /> Per-location availability</h3>
                    <p class="shipping-form-help">Inherit uses global provider settings. Location overrides can disable the courier or restrict its service zones.</p>
                    <div v-for="location in availableLocations" :key="location.id" class="shipping-location-rule">
                        <div class="shipping-location-rule-head">
                            <strong>{{ location.name }}</strong>
                            <div>
                                <select v-model="locationDraft[location.id].mode" class="shipping-form-control compact"><option value="inherit">Inherit global</option><option value="enabled">Enabled override</option><option value="disabled">Disabled at location</option></select>
                                <button class="orders-secondary compact" @click="saveLocationOverride(location.id)" :disabled="saving">Save</button>
                            </div>
                        </div>
                        <div v-if="locationDraft[location.id].mode !== 'inherit'" class="shipping-location-fields">
                            <div class="shipping-checkbox-row">
                                <label v-for="zone in zones" :key="zone.value"><input v-model="locationDraft[location.id].service_zones" type="checkbox" :value="zone.value" /> {{ zone.label }}</label>
                            </div>
                            <label>Pickup address (optional)<input v-model="locationDraft[location.id].pickup_address" class="shipping-form-control" /></label>
                            <label>Pickup phone (optional)<input v-model="locationDraft[location.id].pickup_phone" class="shipping-form-control" /></label>
                        </div>
                    </div>
                </div>

                <div class="shipping-form-section">
                    <div class="shipping-rate-heading">
                        <div><h3><Icon name="scale" :size="16" /> Weight-based rate rules</h3><p class="shipping-form-help">Configure administrative delivery charges by service zone and parcel weight.</p></div>
                        <button class="orders-secondary compact" @click="addRate"><Icon name="plus" :size="14" /> Add rate</button>
                    </div>
                    <div v-for="(r, i) in form.rates" :key="i" class="shipping-rate-row">
                        <label>Zone<select v-model="r.zone_code" class="shipping-form-control"><option v-for="z in zones" :key="z.value" :value="z.value">{{ z.label }}</option></select></label>
                        <label>Min grams<input v-model.number="r.min_weight_grams" type="number" min="0" class="shipping-form-control" /></label>
                        <label>Max grams<input v-model.number="r.max_weight_grams" type="number" min="1" placeholder="No max" class="shipping-form-control" /></label>
                        <label>Base charge ৳<input v-model.number="r.base_charge" type="number" min="0" class="shipping-form-control" /></label>
                        <label>Additional / kg<input v-model.number="r.additional_per_kg" type="number" min="0" class="shipping-form-control" /></label>
                        <label>COD %<input v-model.number="r.cod_charge_percent" type="number" min="0" max="100" step="0.001" class="shipping-form-control" /></label>
                        <label class="shipping-inline-check"><input v-model="r.is_enabled" type="checkbox" /> Enabled</label>
                        <button class="shipping-remove-rate" @click="removeRate(Number(i))"><Icon name="trash-2" :size="14" /> Remove rate</button>
                    </div>
                </div>

                <div class="shipping-modal-footer">
                    <button class="orders-secondary" @click="modal = false">Cancel</button>
                    <button class="orders-primary" @click="save" :disabled="saving">{{ saving ? 'Saving…' : 'Save provider' }}</button>
                </div>
            </div>
        </div>
    </ErpLayout>
</template>
<style scoped>
.shipping-providers-page { display:flex; flex-direction:column; gap:18px; min-width:0; }
.shipping-hero { align-items:flex-end; justify-content:space-between; gap:20px; margin:0 !important; }
.shipping-providers-page .orders-primary,
.shipping-providers-page .orders-secondary { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:40px; padding:0 14px; border:1px solid var(--ms-border); border-radius:10px; background:var(--ms-surface); color:var(--ms-text-primary); font-size:12px; font-weight:650; text-decoration:none; }
.shipping-providers-page .orders-primary { min-height:42px; border-color:var(--ms-primary); background:var(--ms-primary); color:#fff; }
.shipping-providers-page .orders-secondary:hover { border-color:var(--ms-primary); background:var(--ms-primary-soft); color:var(--ms-primary); }
.shipping-provider-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
.shipping-provider-card { display:flex; flex-direction:column; min-width:0; padding:18px; border:1px solid var(--ms-border); border-radius:15px; background:var(--ms-surface); box-shadow:var(--ms-shadow-card); transition:border-color .16s ease,box-shadow .16s ease,transform .16s ease; }
.shipping-provider-card:hover { transform:translateY(-2px); border-color:color-mix(in srgb,var(--ms-primary) 24%,var(--ms-border)); box-shadow:0 12px 26px #1020400d; }
.shipping-provider-card-head,.shipping-provider-identity { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; min-width:0; }
.shipping-provider-identity { align-items:center; justify-content:flex-start; }
.shipping-provider-logo { display:grid; place-items:center; width:42px; height:42px; flex:0 0 42px; overflow:hidden; border:1px solid var(--ms-border); border-radius:12px; background:var(--ms-primary-soft); color:var(--ms-primary); }
.shipping-provider-logo img { width:100%; height:100%; object-fit:contain; }
.shipping-provider-identity h2 { margin:0; color:var(--ms-text-primary); font-size:15px; font-weight:700; }
.shipping-provider-identity p { margin:4px 0 0; color:var(--ms-text-muted); font-size:10px; font-weight:650; letter-spacing:.04em; text-transform:uppercase; }
.shipping-provider-status { display:inline-flex; align-items:center; gap:6px; flex:0 0 auto; padding:6px 9px; border-radius:999px; font-size:10px; font-weight:700; }
.shipping-provider-status > span { width:6px; height:6px; border-radius:50%; background:currentColor; }
.shipping-provider-status.is-active { background:#e9f8f1; color:#07865f; }
.shipping-provider-status.is-inactive { background:var(--ms-surface-muted); color:var(--ms-text-muted); }
.shipping-provider-description { min-height:36px; margin:14px 0 0; color:var(--ms-text-secondary); font-size:12px; line-height:1.5; }
.shipping-capabilities { display:flex; flex-wrap:wrap; gap:6px; margin-top:13px; }
.shipping-capabilities span { padding:5px 8px; border:1px solid color-mix(in srgb,var(--ms-primary) 12%,var(--ms-border)); border-radius:7px; background:var(--ms-primary-soft); color:var(--ms-primary); font-size:10px; font-weight:650; }
.shipping-provider-meta { display:flex; align-items:center; flex-wrap:wrap; gap:8px 12px; margin-top:15px; padding-top:12px; border-top:1px solid var(--ms-border); color:var(--ms-text-muted); font-size:10px; }
.shipping-provider-meta span { display:inline-flex; align-items:center; gap:5px; }
.shipping-provider-meta .health-good { color:var(--ms-success); font-weight:700; }
.shipping-provider-meta .health-muted { color:var(--ms-text-muted); }
.shipping-connection-result { margin:10px 0 0; font-size:11px; line-height:1.45; }
.shipping-connection-result.is-success { color:var(--ms-success); }
.shipping-connection-result.is-error { color:var(--ms-danger); }
.shipping-provider-actions { display:flex; flex-wrap:wrap; gap:7px; margin-top:auto; padding-top:15px; }
.shipping-provider-actions button { flex:1 1 auto; min-width:0; }
.shipping-providers-page .shipping-toggle-button { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:40px; padding:0 12px; border:1px solid transparent; border-radius:10px; font-size:11px; font-weight:700; }
.shipping-toggle-button.is-disable { border-color:#f2dfb0; background:#fff8e6; color:#a66a00; }
.shipping-toggle-button.is-enable { border-color:#c9eedc; background:#eaf8f1; color:#07865f; }
.shipping-safety-note { display:flex; align-items:flex-start; gap:11px; padding:14px 16px; border:1px solid color-mix(in srgb,var(--ms-primary) 24%,var(--ms-border)); border-radius:12px; background:var(--ms-surface); color:var(--ms-text-secondary); }
.shipping-safety-note :deep(svg) { flex:0 0 auto; margin-top:1px; color:var(--ms-primary); }
.shipping-safety-note p { margin:0; font-size:11px; line-height:1.6; }
.shipping-safety-note strong { color:var(--ms-text-primary); }
.shipping-loading { display:flex; align-items:center; justify-content:center; gap:10px; min-height:180px; color:var(--ms-text-secondary); font-size:13px; }
.shipping-loading-spinner { width:18px; height:18px; border:2px solid var(--ms-border); border-top-color:var(--ms-primary); border-radius:50%; animation:shipping-spin .7s linear infinite; }
@keyframes shipping-spin { to { transform:rotate(360deg); } }
.shipping-modal-backdrop { position:fixed; inset:0; z-index:80; display:flex; align-items:flex-start; justify-content:center; overflow-y:auto; padding:22px; background:#0f172a80; backdrop-filter:blur(4px); }
.shipping-modal { width:min(100%,900px); max-height:calc(100dvh - 44px); overflow:auto; padding:22px; border:1px solid var(--ms-border); border-radius:18px; background:var(--ms-surface); color:var(--ms-text-primary); box-shadow:0 28px 90px #02081740; }
.shipping-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; padding-bottom:17px; border-bottom:1px solid var(--ms-border); }
.shipping-modal-head h2 { margin:4px 0 0; color:var(--ms-text-primary); font-size:19px; font-weight:750; }
.shipping-modal-head p { margin:5px 0 0; color:var(--ms-text-secondary); font-size:11px; line-height:1.5; }
.shipping-modal-eyebrow { color:var(--ms-primary); font-size:9px; font-weight:800; letter-spacing:.12em; }
.shipping-modal-close { display:grid; place-items:center; width:34px; height:34px; flex:0 0 34px; border:1px solid var(--ms-border); border-radius:9px; background:var(--ms-surface); color:var(--ms-text-secondary); }
.shipping-form-section { margin-top:19px; }
.shipping-form-section h3 { display:flex; align-items:center; gap:7px; margin:0 0 10px; color:var(--ms-text-primary); font-size:13px; font-weight:750; }
.shipping-form-section h3 svg { color:var(--ms-primary); }
.shipping-form-help { margin:0 0 10px; color:var(--ms-text-muted); font-size:10px; line-height:1.5; }
.shipping-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:11px; }
.shipping-form-grid label,.shipping-import-form label,.shipping-reconcile-fields label,.shipping-location-fields label,.shipping-rate-row label { display:flex; flex-direction:column; gap:5px; min-width:0; color:var(--ms-text-secondary); font-size:11px; font-weight:600; }
.shipping-form-control { width:100%; min-width:0; min-height:38px; padding:8px 10px; border:1px solid var(--ms-border); border-radius:9px; background:var(--ms-control-bg,var(--ms-surface)); color:var(--ms-text-primary); font:inherit; font-size:12px; }
.shipping-form-control:disabled { opacity:.6; }
.shipping-form-control.compact { width:auto; min-width:145px; min-height:34px; padding:6px 9px; }
.shipping-form-grid .span-two { grid-column:span 2; }
.shipping-checkbox-row { display:flex; align-items:center; flex-wrap:wrap; gap:12px 17px; margin-top:13px; }
.shipping-checkbox-row label,.shipping-inline-check { display:inline-flex !important; flex-direction:row !important; align-items:center; gap:6px !important; color:var(--ms-text-secondary); font-size:11px; }
.shipping-checkbox-row input,.shipping-inline-check input { accent-color:var(--ms-primary); }
.shipping-location-rule { margin-top:10px; padding:12px; border:1px solid var(--ms-border); border-radius:10px; background:var(--ms-surface-muted); }
.shipping-location-rule-head { display:flex; align-items:center; justify-content:space-between; gap:10px; }
.shipping-location-rule-head strong { color:var(--ms-text-primary); font-size:12px; }
.shipping-location-rule-head > div { display:flex; align-items:center; gap:7px; }
.shipping-location-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; margin-top:12px; }
.shipping-location-fields .shipping-checkbox-row { grid-column:1/-1; margin:0; }
.shipping-rate-heading { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; }
.shipping-rate-row { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:9px; margin-top:10px; padding:12px; border:1px solid var(--ms-border); border-radius:10px; background:var(--ms-surface-muted); }
.shipping-rate-row .shipping-inline-check { align-self:end; min-height:36px; }
.shipping-remove-rate { display:inline-flex; align-items:center; gap:5px; align-self:end; min-height:35px; color:var(--ms-danger); font-size:11px; font-weight:650; }
.shipping-modal-footer { display:flex; justify-content:flex-end; gap:8px; margin-top:22px; padding-top:15px; border-top:1px solid var(--ms-border); }
.shipping-modal-footer .orders-primary,.shipping-modal-footer .orders-secondary { min-height:40px; padding:0 16px; border-radius:9px; }
@media(max-width:1050px) { .shipping-provider-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .shipping-rate-row { grid-template-columns:repeat(3,minmax(0,1fr)); } }
@media(max-width:760px) { .shipping-hero { align-items:flex-start; flex-direction:column; } .shipping-provider-grid { grid-template-columns:1fr; } .shipping-modal-backdrop { padding:10px; } .shipping-modal { max-height:calc(100dvh - 20px); padding:16px; } }
@media(max-width:560px) { .shipping-form-grid,.shipping-location-fields,.shipping-rate-row { grid-template-columns:1fr; } .shipping-form-grid .span-two { grid-column:auto; } .shipping-location-rule-head { align-items:flex-start; flex-direction:column; } .shipping-location-rule-head > div { width:100%; } .shipping-location-rule-head select { flex:1; min-width:0; } .shipping-modal-footer { flex-direction:column-reverse; } .shipping-modal-footer button { width:100%; } }
</style>