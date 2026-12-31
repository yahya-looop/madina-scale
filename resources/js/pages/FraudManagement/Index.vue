<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Restriction { id:number; ip_address:string; reason:string; status:string; starts_at:string; expires_at:string|null; creator?:{name:string}; }
interface Assessment { id:number; score:number; level:string; decision:string; signals?:Array<{code:string;message:string;points:number}>; order?:{order_number:string;customer_name:string;customer_phone:string;status:string}; created_at:string; }
interface Overview { total_assessments:number; high_risk:number; pending_review:number; active_ip_blocks:number; assessments:Assessment[]; ip_restrictions:Restriction[]; ip_activity:Array<{checkout_ip_address:string;order_count:number;last_order_at:string}>; }
const props = defineProps<{userName?:string;userEmail?:string}>();
const data = ref<Overview|null>(null); const loading = ref(false); const saving = ref(false); const error = ref('');
const form = reactive({ip_address:'',reason:'',duration:'24h',expires_at:''});
const csrf = () => decodeURIComponent(document.cookie.split('; ').find(v=>v.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
async function api<T>(url:string, options:RequestInit={}):Promise<T>{
 const response=await fetch(url,{credentials:'same-origin',...options,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest',...(options.body?{'Content-Type':'application/json','X-XSRF-TOKEN':csrf()}:{}),...options.headers}});
 const body=await response.json().catch(()=>({})); if(!response.ok) throw new Error(body.message??'Request failed'); return body as T;
}
async function load(){loading.value=true;error.value='';try{const result=await api<{data:Overview}>('/api/v1/backend/fraud-management/overview');data.value=result.data;}catch(e){error.value=e instanceof Error?e.message:'Unable to load fraud data';}finally{loading.value=false;}}
async function blockIp(){saving.value=true;try{await api('/api/v1/backend/fraud-management/ip-restrictions',{method:'POST',body:JSON.stringify(form)});form.ip_address='';form.reason='';form.duration='24h';form.expires_at='';await load();await Swal.fire({icon:'success',title:'IP restriction created',timer:1500,showConfirmButton:false});}catch(e){await Swal.fire({icon:'error',title:'Could not block IP',text:e instanceof Error?e.message:'Please try again'});}finally{saving.value=false;}}
async function release(item:Restriction){const result=await Swal.fire({title:'Release IP restriction?',text:`${item.ip_address} will be allowed to access checkout again.`,icon:'warning',showCancelButton:true,confirmButtonText:'Release restriction'});if(!result.isConfirmed)return;try{await api(`/api/v1/backend/fraud-management/ip-restrictions/${item.id}/release`,{method:'POST',body:JSON.stringify({})});await load();}catch(e){await Swal.fire({icon:'error',title:'Release failed',text:e instanceof Error?e.message:'Please try again'});}}
const activeBlocks=computed(()=>data.value?.ip_restrictions.filter(x=>x.status==='active'&&(!x.expires_at||new Date(x.expires_at)>new Date())).length??0);
onMounted(load);
</script>

<template>
 <Head title="Fraud Management" />
 <ErpLayout>
  <div class="fraud-page">
   <header class="fraud-header"><div><span class="eyebrow">ORDER MANAGEMENT / SECURITY</span><h1>Fraud Management</h1><p>Monitor order risk and manage temporary or permanent network restrictions.</p></div><button class="refresh" :disabled="loading" @click="load"><Icon name="refresh-cw"/> Refresh</button></header>
   <div v-if="error" class="error">{{ error }}</div>
   <div class="stats">
    <article><span>Total risk assessments</span><strong>{{ data?.total_assessments ?? '—' }}</strong></article>
    <article><span>High-risk orders</span><strong class="danger-text">{{ data?.high_risk ?? '—' }}</strong></article>
    <article><span>Pending review</span><strong>{{ data?.pending_review ?? '—' }}</strong></article>
    <article><span>Active IP restrictions</span><strong>{{ activeBlocks }}</strong></article>
   </div>
   <section class="panel"><div class="panel-heading"><div><h2>IP Intelligence & Blocking</h2><p>Restrictions are enforced on storefront checkout and abandoned-checkout endpoints.</p></div></div>
    <form class="block-form" @submit.prevent="blockIp">
     <label>IP address<input v-model.trim="form.ip_address" required placeholder="203.0.113.10" /></label>
     <label>Block duration<select v-model="form.duration"><option value="15m">15 minutes</option><option value="1h">1 hour</option><option value="6h">6 hours</option><option value="24h">24 hours</option><option value="3d">3 days</option><option value="7d">7 days</option><option value="30d">30 days</option><option value="custom">Custom expiry</option><option value="permanent">Permanent</option></select></label>
     <label v-if="form.duration==='custom'">Expires at<input v-model="form.expires_at" type="datetime-local" required /></label>
     <label class="reason">Reason<input v-model.trim="form.reason" required minlength="3" maxlength="500" placeholder="Repeated automated checkout attempts" /></label>
     <button class="danger-button" type="submit" :disabled="saving">{{ saving?'Applying…':'Block IP' }}</button>
    </form>
    <div class="table-wrap"><table><thead><tr><th>IP address</th><th>Reason</th><th>Status</th><th>Expires</th><th>Created by</th><th></th></tr></thead><tbody><tr v-for="item in data?.ip_restrictions??[]" :key="item.id"><td class="mono">{{ item.ip_address }}</td><td>{{ item.reason }}</td><td><span class="status" :class="item.status">{{ item.status }}</span></td><td>{{ item.expires_at?new Date(item.expires_at).toLocaleString():'Permanent' }}</td><td>{{ item.creator?.name??'System' }}</td><td><button v-if="item.status==='active'" class="text-button" @click="release(item)">Unblock</button></td></tr><tr v-if="!data?.ip_restrictions.length"><td colspan="6" class="empty">No IP restrictions recorded.</td></tr></tbody></table></div>
   </section>
   <section class="panel"><div class="panel-heading"><div><h2>IP Order Activity · Last 7 Days</h2><p>Storefront order counts grouped by network IP. High frequency is a review signal, not proof of fraud.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>IP address</th><th>Storefront orders</th><th>Last order</th></tr></thead><tbody><tr v-for="entry in data?.ip_activity??[]" :key="entry.checkout_ip_address"><td class="mono">{{ entry.checkout_ip_address }}</td><td>{{ entry.order_count }}</td><td>{{ new Date(entry.last_order_at).toLocaleString() }}</td></tr><tr v-if="!data?.ip_activity.length"><td colspan="3" class="empty">No storefront IP activity recorded yet.</td></tr></tbody></table></div>
   </section>
   <section class="panel"><div class="panel-heading"><div><h2>Recent Risk Assessments</h2><p>Existing Order Risk Service assessments and their recorded signals.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Score</th><th>Level</th><th>Decision</th><th>Signals</th><th>Created</th></tr></thead><tbody><tr v-for="risk in data?.assessments??[]" :key="risk.id"><td>{{ risk.order?.order_number??`#${risk.id}` }}</td><td>{{ risk.order?.customer_name??'—' }}<small>{{ risk.order?.customer_phone??'' }}</small></td><td><strong>{{ risk.score }}/100</strong></td><td><span class="status" :class="risk.level">{{ risk.level }}</span></td><td>{{ risk.decision.replace('_',' ') }}</td><td>{{ risk.signals?.map(s=>s.message).join(' · ')||'—' }}</td><td>{{ new Date(risk.created_at).toLocaleString() }}</td></tr><tr v-if="!data?.assessments.length"><td colspan="7" class="empty">No risk assessments yet.</td></tr></tbody></table></div>
   </section>
   <p class="footnote">IP address is a shared network signal, not proof of fraud. Review household, office and carrier-NAT scenarios before applying restrictions. Expired restrictions stop being enforced automatically and are marked expired when the overview is refreshed.</p>
  </div>
 </ErpLayout>
</template>

<style scoped>
.fraud-page{display:grid;gap:20px;color:var(--erp-text,#17211d)}.fraud-header{display:flex;align-items:center;justify-content:space-between;gap:16px}.eyebrow{font-size:11px;font-weight:700;letter-spacing:.09em;color:#64756d}.fraud-header h1{margin:5px 0;font-size:27px}.fraud-header p,.panel-heading p{margin:0;color:#738078;font-size:13px}.refresh,.text-button{border:1px solid #dce5df;background:#fff;border-radius:9px;padding:9px 13px;display:flex;gap:7px;align-items:center}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.stats article,.panel{background:#fff;border:1px solid #e5ebe7;border-radius:14px;padding:17px}.stats span{display:block;color:#758078;font-size:12px}.stats strong{display:block;font-size:27px;margin-top:8px}.danger-text{color:#c43d3d}.panel{display:grid;gap:16px}.panel-heading{display:flex;justify-content:space-between}.panel-heading h2{font-size:17px;margin:0 0 5px}.block-form{display:grid;grid-template-columns:1.1fr 1fr 1.5fr auto;gap:10px;align-items:end}.block-form label{display:grid;gap:6px;font-size:12px;font-weight:650;color:#526159}.block-form input,.block-form select{height:39px;border:1px solid #dce5df;border-radius:8px;padding:0 10px;min-width:0;background:white;color:#1c2922}.block-form .reason{min-width:180px}.danger-button{height:39px;border:0;border-radius:8px;background:#b93434;color:white;padding:0 16px;font-weight:650}.danger-button:disabled{opacity:.6}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;font-size:12px;min-width:760px}th,td{text-align:left;padding:11px 10px;border-bottom:1px solid #edf1ee;vertical-align:top}th{font-size:11px;color:#78847d;font-weight:700;background:#fafcfb}td small{display:block;color:#87928b;margin-top:3px}.mono{font-family:ui-monospace,monospace}.status{display:inline-flex;padding:4px 8px;border-radius:20px;background:#eef2ef;text-transform:capitalize;font-size:11px}.status.active,.status.low{background:#e9f7ee;color:#18713b}.status.high,.status.expired,.status.released{background:#fceeee;color:#a93636}.status.medium{background:#fff5df;color:#95640a}.empty{text-align:center;color:#89938d;padding:24px}.text-button{padding:5px 9px;color:#b93434}.footnote{font-size:11px;color:#78847d;margin:0}.error{background:#fff0f0;color:#a83232;padding:10px 13px;border-radius:9px}@media(max-width:900px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.block-form{grid-template-columns:repeat(2,minmax(0,1fr))}.block-form .reason{grid-column:1/-1}}@media(max-width:560px){.fraud-header{align-items:flex-start;flex-direction:column}.stats{gap:8px}.stats article{padding:12px}.stats strong{font-size:22px}.block-form{grid-template-columns:1fr}.block-form .reason{grid-column:auto}}
</style>
