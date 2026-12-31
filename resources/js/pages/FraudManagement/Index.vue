<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Restriction { id:number; ip_address:string; reason:string; status:string; source?:'automatic'|'manual'; trigger_order_count?:number|null; detection_window_minutes?:number|null; starts_at:string; expires_at:string|null; creator?:{name:string}; }
interface AutomaticOrder {id:number;order_number:string;customer_name:string|null;customer_phone:string|null;status:string;grand_total:string|number;payment_method:string|null;created_at:string;}
interface AutomaticRestriction {id:number;ip_address:string;reason:string;status:string;starts_at:string;expires_at:string|null;released_at:string|null;release_note:string|null;released_by:string|null;created_by:string|null;trigger_order_count:number|null;detection_window_minutes:number;orders:AutomaticOrder[];}
interface RiskSignal { code:string; message:string; points:number; }
interface Assessment { id:number; score:number; level:string; decision:string; signals?:RiskSignal[]; order?:{order_number:string;customer_name:string;customer_phone:string;status:string;created_at?:string}; created_at:string; }
interface IpActivity { checkout_ip_address:string; order_count:number; last_order_at:string; }
interface Overview { total_assessments:number; high_risk:number; pending_review:number; active_ip_blocks:number; automatic_blocks:number; recent_automatic_blocks:number; automation_settings:{enabled:boolean;threshold:number;window_minutes:number;duration_minutes:number}; assessments:Assessment[]; ip_restrictions:Restriction[]; automatic_restrictions:AutomaticRestriction[]; ip_activity:IpActivity[]; }
defineProps<{userName?:string;userEmail?:string}>();
const data = ref<Overview|null>(null);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const form = reactive({ip_address:'',reason:'',duration:'24h',expires_at:''});
const riskSearch = ref('');
const riskLevel = ref('all');
const riskDecision = ref('all');
const restrictionSearch = ref('');
const restrictionStatus = ref('all');
const selectedRisk = ref<Assessment|null>(null);
const detailsOpen = ref(false);
const automationForm = reactive({enabled:true,threshold:3,window_minutes:10,duration_minutes:60});
const automationSaving = ref(false);

const csrf = () => decodeURIComponent(document.cookie.split('; ').find(v=>v.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
async function api<T>(url:string, options:RequestInit={}):Promise<T>{
 const response=await fetch(url,{credentials:'same-origin',...options,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest',...(options.body?{'Content-Type':'application/json','X-XSRF-TOKEN':csrf()}:{}),...options.headers}});
 const body=await response.json().catch(()=>({}));
 if(!response.ok) throw new Error(body.message??'Request failed');
 return body as T;
}
async function load(){
 loading.value=true; error.value='';
 try { const result=await api<{data:Overview}>('/api/v1/backend/fraud-management/overview'); data.value=result.data;
  if(result.data.automation_settings){
   automationForm.enabled=result.data.automation_settings.enabled;
   automationForm.threshold=result.data.automation_settings.threshold;
   automationForm.window_minutes=result.data.automation_settings.window_minutes;
   automationForm.duration_minutes=result.data.automation_settings.duration_minutes;
  }
 }
 catch(e){ error.value=e instanceof Error?e.message:'Unable to load fraud data'; }
 finally { loading.value=false; }
}
async function saveAutomationSettings(){
 automationSaving.value=true;
 try{
  const result=await api<{data:Overview['automation_settings']}>('/api/v1/backend/fraud-management/automation-settings',{method:'PUT',body:JSON.stringify(automationForm)});
  if(data.value){data.value.automation_settings=result.data;}
  await Swal.fire({icon:'success',title:'Protection settings saved',text:'New settings are now active.',timer:1700,showConfirmButton:false});
 }catch(e){await Swal.fire({icon:'error',title:'Could not save settings',text:e instanceof Error?e.message:'Please try again'});}
 finally{automationSaving.value=false;}
}
async function blockIp(){
 saving.value=true;
 try {
  await api('/api/v1/backend/fraud-management/ip-restrictions',{method:'POST',body:JSON.stringify(form)});
  form.ip_address=''; form.reason=''; form.duration='24h'; form.expires_at='';
  await load();
  await Swal.fire({icon:'success',title:'IP restriction created',text:'The restriction is now active.',timer:1800,showConfirmButton:false});
 } catch(e){ await Swal.fire({icon:'error',title:'Could not block IP',text:e instanceof Error?e.message:'Please try again'}); }
 finally { saving.value=false; }
}
async function release(item:Restriction){
 const {value:note,isConfirmed}=await Swal.fire<string>({title:'Release IP restriction?',text:`${item.ip_address} will be allowed to access checkout again.`,input:'textarea',inputLabel:'Release note (optional)',inputPlaceholder:'Why is this restriction being released?',showCancelButton:true,confirmButtonText:'Release restriction',confirmButtonColor:'#0b9f6b',cancelButtonText:'Keep blocked'});
 if(!isConfirmed)return;
 try {
  await api(`/api/v1/backend/fraud-management/ip-restrictions/${item.id}/release`,{method:'POST',body:JSON.stringify({release_note:note||null})});
  await load();
  await Swal.fire({icon:'success',title:'Restriction released',timer:1500,showConfirmButton:false});
 } catch(e){await Swal.fire({icon:'error',title:'Release failed',text:e instanceof Error?e.message:'Please try again'});}
}
function quickBlock(ip:string, count:number){
 form.ip_address=ip;
 form.reason=`High order frequency detected (${count} orders in the last 7 days). Review before blocking if this is a shared network.`;
 document.getElementById('ip-block-form')?.scrollIntoView({behavior:'smooth',block:'center'});
}
function openRisk(risk:Assessment){selectedRisk.value=risk;detailsOpen.value=true;}
function closeDetails(){detailsOpen.value=false;selectedRisk.value=null;}
function formatDate(value?:string|null){if(!value)return '—';const d=new Date(value);return Number.isNaN(d.getTime())?value:d.toLocaleString('en-GB',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});}
function titleCase(value:string){return String(value||'Unknown').replaceAll('_',' ').replace(/\b\w/g,c=>c.toUpperCase());}
const activeBlocks=computed(()=>data.value?.ip_restrictions.filter(x=>x.status==='active'&&(!x.expires_at||new Date(x.expires_at)>new Date())).length??0);
const filteredRisks=computed(()=>{
 const q=riskSearch.value.trim().toLowerCase();
 return (data.value?.assessments??[]).filter(r=>{
  const text=[r.order?.order_number,r.order?.customer_name,r.order?.customer_phone,r.decision,r.level].join(' ').toLowerCase();
  return (!q||text.includes(q))&&(riskLevel.value==='all'||r.level===riskLevel.value)&&(riskDecision.value==='all'||r.decision===riskDecision.value);
 });
});
const filteredRestrictions=computed(()=>{
 const q=restrictionSearch.value.trim().toLowerCase();
 return (data.value?.ip_restrictions??[]).filter(r=>(!q||`${r.ip_address} ${r.reason} ${r.creator?.name??''}`.toLowerCase().includes(q))&&(restrictionStatus.value==='all'||r.status===restrictionStatus.value));
});
const maxActivity=computed(()=>Math.max(1,...(data.value?.ip_activity??[]).map(x=>Number(x.order_count))));
const highFrequencyCount=computed(()=> (data.value?.ip_activity??[]).filter(x=>Number(x.order_count)>=3).length);
const automaticRestrictions=computed(()=>data.value?.automatic_restrictions??[]);
onMounted(load);
</script>

<template>
 <Head title="Fraud Management" />
 <ErpLayout>
  <main class="fraud-page">
   <header class="page-header">
    <div class="heading-copy">
     <div class="breadcrumb"><span>Workspace</span><Icon name="chevron-right"/><span>Sales</span><Icon name="chevron-right"/><strong>Fraud Management</strong></div>
     <div class="title-line"><span class="title-icon"><Icon name="shield"/></span><div><h1>Fraud Management</h1><p>Detect suspicious order activity, review risk signals and control abusive checkout traffic.</p></div></div>
    </div>
    <button class="btn btn-light" :disabled="loading" @click="load"><Icon name="refresh" :class="loading?'spin':''"/> Refresh records</button>
   </header>
   <div v-if="error" class="error-banner"><Icon name="alert-circle"/><span>{{ error }}</span><button @click="load">Try again</button></div>

   <section class="stats-grid">
    <article class="stat-card"><span class="stat-icon green"><Icon name="activity"/></span><div><small>Total risk assessments</small><strong>{{ data?.total_assessments ?? '—' }}</strong><em>Recorded checks</em></div></article>
    <article class="stat-card"><span class="stat-icon red"><Icon name="shield"/></span><div><small>High-risk orders</small><strong class="red-text">{{ data?.high_risk ?? '—' }}</strong><em>Require attention</em></div></article>
    <article class="stat-card"><span class="stat-icon amber"><Icon name="clipboard-list"/></span><div><small>Pending review</small><strong>{{ data?.pending_review ?? '—' }}</strong><em>Verify or manual review</em></div></article>
    <article class="stat-card"><span class="stat-icon blue"><Icon name="shield-check"/></span><div><small>Active IP restrictions</small><strong>{{ activeBlocks }}</strong><em>Currently enforced</em></div></article>
    <article class="stat-card"><span class="stat-icon amber"><Icon name="fingerprint"/></span><div><small>Auto-blocks · 7 days</small><strong>{{ data?.recent_automatic_blocks ?? 0 }}</strong><em>{{ data?.automatic_blocks ?? 0 }} total automatic blocks</em></div></article>
   </section>

   <section class="panel block-panel" id="ip-block-form">
    <div class="section-heading"><div><span class="section-icon red-bg"><Icon name="ban"/></span><div><h2>Manual IP Restriction</h2><p>Apply a temporary or permanent checkout restriction to a suspicious network.</p></div></div><span class="live-tag"><i></i> Enforcement active</span></div>
    <form class="block-form" @submit.prevent="blockIp">
     <label>IP address<input v-model.trim="form.ip_address" required inputmode="decimal" placeholder="203.0.113.10"/></label>
     <label>Block duration<select v-model="form.duration"><option value="15m">15 minutes</option><option value="1h">1 hour</option><option value="6h">6 hours</option><option value="24h">24 hours</option><option value="3d">3 days</option><option value="7d">7 days</option><option value="30d">30 days</option><option value="custom">Custom expiry</option><option value="permanent">Permanent</option></select></label>
     <label v-if="form.duration==='custom'">Expires at<input v-model="form.expires_at" type="datetime-local" required/></label>
     <label class="reason-field">Reason<input v-model.trim="form.reason" required minlength="3" maxlength="500" placeholder="Repeated automated checkout attempts"/></label>
     <button class="btn btn-danger" type="submit" :disabled="saving"><Icon name="ban"/>{{ saving?'Applying…':'Block IP' }}</button>
    </form>
   </section>

   <section class="panel automation-panel">
    <div class="section-heading"><div><span class="section-icon green-bg"><Icon name="settings"/></span><div><h2>Automatic Protection Settings</h2><p>Configure the detection policy and temporary checkout restrictions.</p></div></div><span class="automation-label">Database managed</span></div>
    <div class="automation-settings" v-if="data?.automation_settings">
     <div class="automation-settings-head"><div><strong>Protection policy</strong><p>Saved changes take effect immediately. No .env editing or server restart is required.</p></div><span class="policy-state" :class="{disabled:!automationForm.enabled}"><i></i>{{ automationForm.enabled ? 'Protection enabled' : 'Protection paused' }}</span></div>
     <div class="automation-settings-grid">
      <label class="toggle-setting"><span><strong>Automatic IP protection</strong><small>Automatically restrict checkout when order velocity exceeds the threshold.</small></span><input v-model="automationForm.enabled" type="checkbox"/></label>
      <label>Order threshold<input v-model.number="automationForm.threshold" type="number" min="2" max="100"/></label>
      <label>Detection window (minutes)<input v-model.number="automationForm.window_minutes" type="number" min="1" max="1440"/></label>
      <label>Block duration (minutes)<input v-model.number="automationForm.duration_minutes" type="number" min="1" max="43200"/></label>
      <button class="btn btn-primary" :disabled="automationSaving" @click="saveAutomationSettings"><Icon name="device-floppy"/>{{ automationSaving?'Saving…':'Save protection settings' }}</button>
     </div>
     <p class="settings-hint">Example: 3 orders within 10 minutes = automatic 60-minute checkout restriction.</p>
    </div>
   </section>

   <section class="panel history-panel">
    <div class="section-heading"><div><span class="section-icon blue-bg"><Icon name="history"/></span><div><h2>IP Restriction History</h2><p>Review automatic and manually created restrictions, and release active blocks.</p></div></div><span class="count-pill">{{ filteredRestrictions.length }} records</span></div>
    <div class="table-toolbar"><div><h3>Restriction records</h3><p>{{ filteredRestrictions.length }} records shown</p></div><div class="filters"><div class="search-box"><Icon name="search"/><input v-model="restrictionSearch" placeholder="Search IP, reason or user"/></div><select v-model="restrictionStatus" aria-label="Filter restriction status"><option value="all">All statuses</option><option value="active">Active</option><option value="released">Released</option><option value="expired">Expired</option><option value="superseded">Superseded</option></select></div></div>
    <div class="table-wrap"><table><thead><tr><th>IP address</th><th>Reason</th><th>Status</th><th>Expires</th><th>Source</th><th>Created by</th><th class="action-col">Action</th></tr></thead><tbody>
     <tr v-for="item in filteredRestrictions" :key="item.id"><td><strong class="mono">{{ item.ip_address }}</strong></td><td class="reason-cell">{{ item.reason }}</td><td><span class="status" :class="item.status">{{ titleCase(item.status) }}</span></td><td>{{ item.expires_at?formatDate(item.expires_at):'Permanent' }}</td><td><span class="source-pill" :class="item.source==='automatic'?'auto':'manual'">{{ item.source==='automatic'?'Automatic':'Manual' }}</span><small v-if="item.source==='automatic'">{{ item.trigger_order_count??'—' }} orders / {{ item.detection_window_minutes??'—' }} min</small></td><td>{{ item.creator?.name??(item.source==='automatic'?'Fraud protection':'System') }}</td><td><button v-if="item.status==='active'" class="table-action" @click="release(item)">Unblock</button><span v-else class="muted">—</span></td></tr>
     <tr v-if="!filteredRestrictions.length"><td colspan="7" class="empty-state"><Icon name="shield-check"/><strong>No matching restrictions</strong><span>Try changing the filters or add a new IP restriction.</span></td></tr>
    </tbody></table></div>
   </section>

   <section class="panel automatic-history-panel">
    <div class="section-heading"><div><span class="section-icon green-bg"><Icon name="shield-check"/></span><div><h2>Automatic IP Blocks & Triggering Orders</h2><p>Every automatically restricted IP, the orders that triggered the rule, and its full restriction lifecycle.</p></div></div><span class="count-pill">{{ automaticRestrictions.length }} automatic records</span></div>
    <div v-if="automaticRestrictions.length" class="automatic-block-list">
     <article v-for="item in automaticRestrictions" :key="item.id" class="automatic-block-card">
      <div class="automatic-block-top">
       <div class="automatic-ip-heading"><span class="automatic-ip-icon"><Icon name="shield-alert"/></span><div><strong class="mono">{{ item.ip_address }}</strong><small>Restriction #{{ item.id }} · Triggered {{ formatDate(item.starts_at) }}</small></div></div>
       <div class="automatic-block-badges"><span class="source-pill auto">Automatic</span><span class="status" :class="item.status">{{ titleCase(item.status) }}</span></div>
      </div>
      <div class="automatic-metrics">
       <div><small>Triggering orders</small><strong>{{ item.trigger_order_count ?? item.orders.length }}</strong></div>
       <div><small>Detection window</small><strong>{{ item.detection_window_minutes }} min</strong></div>
       <div><small>Restriction expires</small><strong>{{ item.expires_at ? formatDate(item.expires_at) : 'Permanent' }}</strong></div>
       <div><small>Orders found</small><strong>{{ item.orders.length }}</strong></div>
      </div>
      <p class="automatic-reason"><Icon name="info"/>{{ item.reason }}</p>
      <details class="trigger-orders">
       <summary><span><Icon name="shopping-bag"/> View triggering orders and customer details</span><span class="orders-count">{{ item.orders.length }} orders <Icon name="chevron-down"/></span></summary>
       <div class="table-wrap"><table class="trigger-orders-table"><thead><tr><th>Order</th><th>Customer</th><th>Phone</th><th>Amount</th><th>Payment</th><th>Status</th><th>Created</th></tr></thead><tbody>
        <tr v-for="order in item.orders" :key="order.id"><td><strong>{{ order.order_number }}</strong></td><td>{{ order.customer_name || 'Unknown' }}</td><td>{{ order.customer_phone || '—' }}</td><td>BDT {{ Number(order.grand_total || 0).toLocaleString('en-BD',{minimumFractionDigits:2,maximumFractionDigits:2}) }}</td><td>{{ titleCase(order.payment_method || 'Unknown') }}</td><td><span class="status" :class="order.status">{{ titleCase(order.status) }}</span></td><td>{{ formatDate(order.created_at) }}</td></tr>
        <tr v-if="!item.orders.length"><td colspan="7" class="empty-state"><strong>No matching order details found</strong><span>Orders may have been removed or the IP was not stored for the detection window.</span></td></tr>
       </tbody></table></div>
      </details>
      <div v-if="item.status==='released'" class="release-audit"><Icon name="check-circle"/> Released {{ formatDate(item.released_at) }}<span v-if="item.released_by">by {{ item.released_by }}</span><span v-if="item.release_note">· {{ item.release_note }}</span></div>
      <div class="automatic-block-actions"><span class="automatic-created-by">Created by {{ item.created_by || 'Fraud protection system' }}</span><button v-if="item.status==='active'" class="table-action" @click="release(item)">Release IP</button></div>
     </article>
    </div>
    <div v-else class="empty-state"><Icon name="shield-check"/><strong>No automatic IP blocks yet</strong><span>When an IP crosses the configured order threshold, its restriction and triggering orders will appear here.</span></div>
   </section>

   <section class="panel">
    <div class="section-heading"><div><span class="section-icon blue-bg"><Icon name="network"/></span><div><h2>IP Order Activity · Last 7 Days</h2><p>Order frequency grouped by checkout IP. High frequency is a review signal, not proof of fraud.</p></div></div><span class="count-pill">{{ highFrequencyCount }} high-frequency IPs</span></div>
    <div v-if="data?.ip_activity.length" class="activity-grid">
     <article v-for="entry in data.ip_activity" :key="entry.checkout_ip_address" class="activity-row"><div class="activity-main"><strong class="mono">{{ entry.checkout_ip_address }}</strong><span>{{ entry.order_count }} orders</span></div><div class="activity-track"><i :style="{width:`${Math.max(5,Number(entry.order_count)/maxActivity*100)}%`}"></i></div><small>Last order: {{ formatDate(entry.last_order_at) }}</small><button class="subtle-action" @click="quickBlock(entry.checkout_ip_address,Number(entry.order_count))"><Icon name="ban"/> Review / block</button></article>
    </div>
    <div v-else class="empty-state"><Icon name="network"/><strong>No storefront IP activity</strong><span>Checkout IP activity will appear here when orders are recorded.</span></div>
   </section>

   <section class="panel">
    <div class="section-heading"><div><span class="section-icon amber-bg"><Icon name="search"/></span><div><h2>Recent Risk Assessments</h2><p>Review risk scores, decisions and the signals recorded by the Order Risk Service.</p></div></div><span class="count-pill">{{ filteredRisks.length }} assessments</span></div>
    <div class="risk-toolbar"><div class="search-box"><Icon name="search"/><input v-model="riskSearch" placeholder="Search order, customer or phone"/></div><select v-model="riskLevel" aria-label="Filter risk level"><option value="all">All risk levels</option><option value="high">High risk</option><option value="medium">Medium risk</option><option value="low">Low risk</option></select><select v-model="riskDecision" aria-label="Filter risk decision"><option value="all">All decisions</option><option value="manual_review">Manual review</option><option value="verify">Verify</option><option value="allow">Allow</option><option value="block">Block</option></select></div>
    <div class="table-wrap"><table class="risk-table"><thead><tr><th>Order / Customer</th><th>Risk score</th><th>Risk level</th><th>Decision</th><th>Signals</th><th>Assessed</th><th></th></tr></thead><tbody>
     <tr v-for="risk in filteredRisks" :key="risk.id"><td><strong>{{ risk.order?.order_number??`#${risk.id}` }}</strong><small>{{ risk.order?.customer_name??'Unknown customer' }} · {{ risk.order?.customer_phone??'No phone' }}</small></td><td><div class="score-cell"><strong>{{ risk.score }}</strong><span>/100</span><div class="score-track"><i :class="risk.level" :style="{width:`${Math.min(100,Math.max(0,risk.score))}%`}"></i></div></div></td><td><span class="status" :class="risk.level">{{ titleCase(risk.level) }}</span></td><td>{{ titleCase(risk.decision) }}</td><td>{{ risk.signals?.length??0 }} signal(s)</td><td>{{ formatDate(risk.created_at) }}</td><td><button class="view-action" @click="openRisk(risk)">View details <Icon name="chevron-right"/></button></td></tr>
     <tr v-if="!filteredRisks.length"><td colspan="7" class="empty-state"><Icon name="search"/><strong>No matching risk assessments</strong><span>Risk assessments will appear after orders are evaluated.</span></td></tr>
    </tbody></table></div>
   </section>
   <p class="safety-note"><Icon name="info"/> IP addresses can represent shared households, offices or carrier networks. Review order context before blocking. Expired restrictions are marked expired when this page refreshes.</p>
  </main>

  <Teleport to="body">
   <div v-if="detailsOpen && selectedRisk" class="modal-backdrop" @click.self="closeDetails" @keydown.esc="closeDetails">
    <section class="details-modal" role="dialog" aria-modal="true" aria-labelledby="risk-modal-title">
     <header class="modal-header"><div><span class="modal-kicker">RISK ASSESSMENT DETAILS</span><h2 id="risk-modal-title">{{ selectedRisk.order?.order_number??`Assessment #${selectedRisk.id}` }}</h2><p>{{ selectedRisk.order?.customer_name??'Unknown customer' }}</p></div><button class="icon-close" aria-label="Close details" @click="closeDetails"><Icon name="x"/></button></header>
     <div class="modal-body">
      <div class="risk-summary"><div><small>Risk score</small><strong>{{ selectedRisk.score }}<span>/100</span></strong></div><span class="status" :class="selectedRisk.level">{{ titleCase(selectedRisk.level) }} risk</span><span class="decision-chip">{{ titleCase(selectedRisk.decision) }}</span></div>
      <div class="detail-grid"><div><small>Customer phone</small><strong>{{ selectedRisk.order?.customer_phone??'—' }}</strong></div><div><small>Order status</small><strong>{{ titleCase(selectedRisk.order?.status??'Unknown') }}</strong></div><div><small>Assessment time</small><strong>{{ formatDate(selectedRisk.created_at) }}</strong></div><div><small>Order number</small><strong>{{ selectedRisk.order?.order_number??'—' }}</strong></div></div>
      <div class="signals-heading"><h3>Risk signals</h3><span>{{ selectedRisk.signals?.length??0 }} detected</span></div>
      <div v-if="selectedRisk.signals?.length" class="signal-list"><article v-for="(signal,index) in selectedRisk.signals" :key="`${signal.code}-${index}`"><span class="signal-points">+{{ signal.points }}</span><div><strong>{{ titleCase(signal.code) }}</strong><p>{{ signal.message }}</p></div></article></div>
      <div v-else class="no-signals">No individual risk signals were attached to this assessment.</div>
     </div>
     <footer class="modal-footer"><span>Assessment data is read-only.</span><button class="btn btn-light" @click="closeDetails">Close</button></footer>
    </section>
   </div>
  </Teleport>
 </ErpLayout>
</template>

<style scoped>
.fraud-page{display:grid;gap:20px;color:var(--erp-text,#17211d);padding:2px 0 28px;max-width:1600px;margin:0 auto}.page-header{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;padding:2px 1px 4px}.breadcrumb{display:flex;align-items:center;gap:8px;color:#8a9690;font-size:11px;margin-bottom:16px}.breadcrumb :deep(svg){width:12px;height:12px}.breadcrumb strong{color:#536159;font-weight:650}.title-line{display:flex;align-items:center;gap:13px}.title-icon{width:52px;height:52px;display:grid;place-items:center;border-radius:16px;background:linear-gradient(145deg,#e7f7ef,#f3fbf6);border:1px solid #d9eee2;color:#078b60;box-shadow:0 5px 14px #0b9b6710}.title-icon :deep(svg){width:24px;height:24px}.page-header h1{font-size:27px;letter-spacing:-.9px;margin:0 0 5px;font-weight:780;color:#18251f}.page-header p,.section-heading p{margin:0;color:#849088;font-size:12px;line-height:1.5}.btn{height:42px;border:0;border-radius:9px;padding:0 15px;display:inline-flex;align-items:center;justify-content:center;gap:8px;font-size:13px;font-weight:650;cursor:pointer;white-space:nowrap}.btn :deep(svg){width:16px;height:16px}.btn-light{background:#fff;border:1px solid #e3e9e5;color:#27332d}.btn-light:hover{background:#f8faf9}.btn-danger{background:#b93636;color:#fff}.btn-danger:hover{background:#a72e2e}.btn:disabled{opacity:.6;cursor:not-allowed}.spin{animation:spin 1s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}.error-banner{display:flex;align-items:center;gap:10px;padding:12px 14px;background:#fff1f0;border:1px solid #f4d5d2;color:#a8322e;border-radius:10px;font-size:13px}.error-banner button{margin-left:auto;border:0;background:transparent;color:inherit;font-weight:700}.stats-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px}.stat-card{display:flex;align-items:center;gap:13px;background:linear-gradient(180deg,#fff,#fdfefd);border:1px solid #e6ece8;border-radius:16px;padding:18px 17px;min-width:0;min-height:112px;box-shadow:0 2px 8px #17251d05;transition:border-color .18s ease,transform .18s ease,box-shadow .18s ease}.stat-card:hover{border-color:#d5e7dc;transform:translateY(-2px);box-shadow:0 8px 22px #17251d0b}.stat-icon{width:44px;height:44px;flex:0 0 44px;border-radius:14px;display:grid;place-items:center;border:1px solid currentColor;border-color:color-mix(in srgb,currentColor 10%,transparent)}.stat-icon :deep(svg){width:20px;height:20px}.green{background:#e8f7ef;color:#0b9c68}.red{background:#fff0ef;color:#c33b38}.amber{background:#fff6e6;color:#b77b16}.blue{background:#edf4ff;color:#3976c9}.stat-card small{display:block;color:#7c8881;font-size:11px}.stat-card strong{display:block;font-size:25px;line-height:1.25;margin:3px 0}.stat-card em{font-style:normal;color:#9aa49e;font-size:10px}.red-text{color:#c43d3d}.panel{background:#fff;border:1px solid #e5ebe7;border-radius:17px;padding:21px;display:grid;gap:17px;min-width:0;box-shadow:0 3px 14px #17251d05}.section-heading{display:flex;justify-content:space-between;align-items:center;gap:12px}.section-heading>div{display:flex;align-items:center;gap:11px;min-width:0}.section-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:13px;background:#fff0ef;color:#c33d39;flex:0 0 42px;border:1px solid #f7e3e1}.section-icon :deep(svg){width:19px;height:19px}.blue-bg{background:#edf4ff;color:#3976c9;border-color:#e0eaff}.amber-bg{background:#fff6e6;color:#b77b16;border-color:#f5ebd4}.green-bg{background:#eaf8f0;color:#0b9665;border-color:#d9f0e3}.red-bg{background:#fff0ef;color:#bd3d39;border-color:#f7e2e0}.section-heading h2{font-size:16px;letter-spacing:-.35px;margin:0 0 4px;font-weight:750;color:#1e2b24}.live-tag,.count-pill{border:1px solid #e7ece9;background:#fafcfb;color:#69766e;border-radius:30px;padding:7px 10px;font-size:10px;white-space:nowrap}.automation-settings{display:grid;gap:17px;padding:18px;border:1px solid #e4eee7;background:linear-gradient(145deg,#fbfefc,#f7fbf8);border-radius:14px}.automation-settings-head{display:flex;align-items:center;justify-content:space-between;gap:12px}.automation-settings-head strong{display:block;font-size:12px;color:#34453b}.policy-state{display:inline-flex;align-items:center;gap:7px;padding:6px 10px;border:1px solid #d9eee2;background:#f0faf4;border-radius:30px;color:#168057;font-size:10px;font-weight:750;white-space:nowrap}.policy-state i{width:7px;height:7px;border-radius:50%;background:#12a36d}.policy-state.disabled{color:#77827b;border-color:#e4e9e5;background:#f7f9f7}.policy-state.disabled i{background:#9aa49d}.automation-settings-head p{font-size:10px;color:#849188;margin:4px 0 0}.automation-settings-grid{display:grid;grid-template-columns:minmax(220px,1.45fr) repeat(3,minmax(125px,1fr)) auto;gap:13px;align-items:end}.automation-settings-grid>label{display:grid;gap:7px;font-size:10px;font-weight:750;color:#526158}.automation-settings-grid input[type=number]{height:42px;border:1px solid #dce6df;border-radius:10px;padding:0 11px;font-size:12px;min-width:0;width:100%;background:#fff;color:#25332b;transition:border-color .15s,box-shadow .15s}.automation-settings-grid input[type=number]:focus{outline:0;border-color:#0b9f6b;box-shadow:0 0 0 3px #0b9f6b16}.toggle-setting{display:flex!important;align-items:center;justify-content:space-between;gap:12px;min-height:42px;padding:0 4px 0 0}.toggle-setting strong,.toggle-setting small{display:block}.toggle-setting small{font-size:9px;font-weight:400;color:#8a968e;margin-top:3px;line-height:1.4}.toggle-setting input{width:19px;height:19px;accent-color:#0b9f6b;cursor:pointer;flex:0 0 auto}.btn-primary{background:linear-gradient(135deg,#0b9f6b,#07895d);color:#fff;min-height:42px;box-shadow:0 4px 10px #0b9f6b20}.btn-primary:hover{filter:brightness(.97);transform:translateY(-1px)}.settings-hint{font-size:10px;color:#7d8981;margin:0}.automation-banner{display:flex;align-items:center;gap:10px;padding:11px 13px;border:1px solid #dcefe5;background:#f5fbf7;border-radius:10px}.automation-indicator{width:9px;height:9px;border-radius:50%;background:#0ba36e;box-shadow:0 0 0 4px #0ba36e18;flex:0 0 auto}.automation-indicator.off{background:#a3aaa5;box-shadow:none}.automation-banner strong,.automation-banner small{display:block}.automation-banner strong{font-size:11px;color:#2c4939}.automation-banner small{font-size:10px;color:#718078;margin-top:3px}.automation-label{margin-left:auto;color:#0b8c60;font-size:9px;font-weight:750;white-space:nowrap}.source-pill{display:inline-flex;padding:4px 8px;border-radius:20px;font-size:9px;font-weight:750}.source-pill.auto{background:#e8f7ef;color:#087b52}.source-pill.manual{background:#eef2f5;color:#61717d}.live-tag i{display:inline-block;width:7px;height:7px;background:#0ba36e;border-radius:50%;margin-right:6px}.block-form{display:grid;grid-template-columns:1.05fr .9fr 1.7fr auto;gap:12px;align-items:end}.block-form label{display:grid;gap:6px;font-size:11px;font-weight:700;color:#59665e}.block-form input,.block-form select,.filters select,.risk-toolbar select{height:43px;border:1px solid #dfe7e2;border-radius:10px;padding:0 12px;min-width:0;background:#fff;color:#27332d;font:inherit;font-size:12px;outline:none;transition:border-color .15s,box-shadow .15s}.block-form input:focus,.block-form select:focus,.search-box:focus-within,.filters select:focus,.risk-toolbar select:focus{border-color:#0ba36e;box-shadow:0 0 0 3px #0ba36e14}.table-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #eef1ef;padding-top:15px}.table-toolbar h3{font-size:13px;margin:0 0 3px}.table-toolbar p{font-size:10px;color:#98a29c;margin:0}.filters,.risk-toolbar{display:flex;gap:8px;align-items:center}.search-box{height:39px;display:flex;align-items:center;gap:8px;border:1px solid #e0e7e2;border-radius:9px;padding:0 10px;min-width:210px;background:#fff}.search-box :deep(svg){width:15px;height:15px;color:#8b9890;flex:0 0 auto}.search-box input{border:0;outline:0;min-width:0;width:100%;font-size:11px;background:transparent;color:#27332d}.filters select,.risk-toolbar select{height:39px}.table-wrap{overflow:auto;border:1px solid #e9efeb;border-radius:12px;background:#fff}table{width:100%;border-collapse:collapse;font-size:11px;min-width:760px}th,td{text-align:left;padding:12px 11px;border-bottom:1px solid #eef1ef;vertical-align:middle}th{font-size:9px;color:#738078;font-weight:800;background:#f7f9f8;text-transform:uppercase;letter-spacing:.055em}tbody tr:last-child td{border-bottom:0}tbody tr:hover{background:#f9fcfa}td small{display:block;color:#929d96;margin-top:4px;font-size:10px}.mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace}.reason-cell{max-width:280px;color:#66736b}.status{display:inline-flex;align-items:center;padding:5px 9px;border-radius:20px;background:#eef2ef;text-transform:capitalize;font-size:10px;font-weight:700;white-space:nowrap}.status.active,.status.low{background:#e8f7ee;color:#18713b}.status.high,.status.expired,.status.released{background:#fff0ef;color:#aa3835}.status.medium,.status.superseded{background:#fff5df;color:#95640a}.table-action{border:1px solid #f0d9d7;background:#fff;color:#b43b37;border-radius:8px;padding:6px 10px;font-size:10px;font-weight:700;cursor:pointer}.table-action:hover{background:#fff4f3}.muted{color:#a2aba5}.empty-state{height:125px;text-align:center;color:#8a9690;padding:22px!important}.empty-state :deep(svg){display:block;margin:0 auto 8px;width:23px;height:23px;color:#9aa79f}.empty-state strong,.empty-state span{display:block}.empty-state strong{color:#55635b;font-size:12px;margin-bottom:4px}.empty-state span{font-size:10px}.activity-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.activity-row{display:grid;grid-template-columns:1fr auto;gap:8px 12px;align-items:center;border:1px solid #e9efeb;border-radius:12px;padding:14px;background:#fff;transition:border-color .15s,box-shadow .15s}.activity-row:hover{border-color:#d7e8dd;box-shadow:0 5px 15px #17251d08}.activity-main{display:flex;align-items:center;gap:12px;min-width:0}.activity-main strong{font-size:11px}.activity-main span{font-size:10px;color:#65736a;white-space:nowrap}.activity-track{height:6px;background:#edf2ef;border-radius:10px;overflow:hidden}.activity-track i{display:block;height:100%;background:#0ca36e;border-radius:10px}.activity-row small{font-size:9px;color:#929d96}.subtle-action{grid-column:2;grid-row:1/4;display:flex;align-items:center;gap:5px;border:1px solid #e4ebe6;background:#fff;border-radius:8px;padding:7px 9px;color:#526259;font-size:10px;cursor:pointer}.subtle-action :deep(svg){width:13px;height:13px}.risk-toolbar{display:flex}.risk-toolbar .search-box{flex:1}.risk-table{min-width:900px}.score-cell{display:grid;grid-template-columns:auto auto;align-items:center;gap:2px 3px;width:76px}.score-cell strong{font-size:13px}.score-cell>span{font-size:9px;color:#9aa49e}.score-track{grid-column:1/-1;height:4px;background:#edf1ee;border-radius:5px;overflow:hidden}.score-track i{display:block;height:100%;background:#0b9e6b}.score-track i.high{background:#c43d3d}.score-track i.medium{background:#d59a2a}.view-action{display:flex;align-items:center;gap:4px;border:0;background:transparent;color:#078e62;font-size:10px;font-weight:700;white-space:nowrap;cursor:pointer}.view-action :deep(svg){width:13px;height:13px}.safety-note{display:flex;align-items:flex-start;gap:8px;margin:0;color:#7e8a82;font-size:10px;line-height:1.6}.safety-note :deep(svg){width:15px;height:15px;flex:0 0 auto;margin-top:1px}.modal-backdrop{position:fixed;inset:0;z-index:10000;background:rgba(12,22,17,.48);backdrop-filter:blur(3px);display:grid;place-items:center;padding:20px}.details-modal{width:min(660px,100%);max-height:min(88vh,780px);overflow:auto;background:#fff;border:1px solid #e5ece7;border-radius:18px;box-shadow:0 28px 90px #101b1540}.modal-header{display:flex;align-items:flex-start;justify-content:space-between;padding:21px 23px;border-bottom:1px solid #edf1ee}.modal-kicker{font-size:9px;letter-spacing:.1em;font-weight:800;color:#0a9968}.modal-header h2{font-size:19px;margin:5px 0 3px}.modal-header p{font-size:12px;color:#7d8982;margin:0}.icon-close{width:33px;height:33px;border:1px solid #e8edea;border-radius:9px;background:#fff;display:grid;place-items:center;color:#6d7972}.icon-close :deep(svg){width:16px;height:16px}.modal-body{padding:20px 23px;display:grid;gap:17px}.risk-summary{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:14px;background:#f8faf9;border:1px solid #edf1ee;border-radius:11px}.risk-summary>div{margin-right:auto}.risk-summary small,.detail-grid small{display:block;color:#89958e;font-size:10px;margin-bottom:4px}.risk-summary strong{font-size:25px}.risk-summary strong span{font-size:11px;color:#9aa49e}.decision-chip{font-size:10px;font-weight:700;color:#526159;background:#edf1ee;padding:6px 9px;border-radius:20px}.detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.detail-grid strong{font-size:11px;color:#354239}.signals-heading{display:flex;align-items:center;justify-content:space-between}.signals-heading h3{font-size:13px;margin:0}.signals-heading span{font-size:10px;color:#8c9891}.signal-list{display:grid;gap:8px}.signal-list article{display:flex;gap:11px;padding:11px;border:1px solid #edf1ee;border-radius:9px}.signal-points{display:grid;place-items:center;align-self:flex-start;min-width:36px;height:28px;border-radius:8px;background:#fff2e7;color:#a96318;font-size:10px;font-weight:800}.signal-list strong{font-size:11px}.signal-list p{font-size:11px;color:#76827a;margin:3px 0 0;line-height:1.5}.no-signals{font-size:11px;color:#87938b;padding:15px;background:#f8faf9;border-radius:9px}.modal-footer{display:flex;align-items:center;justify-content:space-between;padding:14px 23px;border-top:1px solid #edf1ee}.modal-footer span{font-size:10px;color:#8b9690}

.automatic-block-list{display:grid;gap:12px}
.automatic-block-card{border:1px solid #e5ece7;border-radius:14px;padding:15px;background:linear-gradient(180deg,#fff,#fcfefc);display:grid;gap:12px}
.automatic-block-top{display:flex;align-items:center;justify-content:space-between;gap:12px}
.automatic-ip-heading{display:flex;align-items:center;gap:10px;min-width:0}
.automatic-ip-icon{width:38px;height:38px;display:grid;place-items:center;flex:0 0 38px;border-radius:11px;background:#eaf8f0;color:#0b9665}
.automatic-ip-icon :deep(svg){width:18px;height:18px}
.automatic-ip-heading strong{display:block;font-size:13px;color:#26352c}
.automatic-ip-heading small{display:block;margin-top:4px;font-size:10px;color:#87938b}
.automatic-block-badges{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.automatic-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.automatic-metrics>div{padding:10px 11px;border:1px solid #edf1ee;background:#fafcfb;border-radius:9px;min-width:0}
.automatic-metrics small{display:block;font-size:9px;color:#87938e;margin-bottom:5px}
.automatic-metrics strong{display:block;font-size:11px;color:#344239;overflow-wrap:anywhere}
.automatic-reason{display:flex;align-items:flex-start;gap:7px;margin:0;color:#69776e;font-size:10px;line-height:1.5}
.automatic-reason :deep(svg){width:14px;height:14px;flex:0 0 auto;color:#8b9990}
.trigger-orders{border:1px solid #e9efeb;border-radius:10px;overflow:hidden}
.trigger-orders summary{list-style:none;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;background:#f8faf9;cursor:pointer;color:#3e5045;font-size:11px;font-weight:750}
.trigger-orders summary::-webkit-details-marker{display:none}
.trigger-orders summary>span{display:flex;align-items:center;gap:7px}
.trigger-orders summary :deep(svg){width:15px;height:15px;color:#0a9665}
.trigger-orders[open] summary{border-bottom:1px solid #e9efeb}
.orders-count{font-size:9px;color:#8a968f;font-weight:600}
.trigger-orders-table{min-width:900px}
.release-audit{display:flex;align-items:center;gap:6px;flex-wrap:wrap;color:#178258;font-size:10px;padding:9px 11px;background:#f1faf4;border-radius:8px}
.release-audit :deep(svg){width:14px;height:14px}
.automatic-block-actions{display:flex;align-items:center;justify-content:space-between;gap:10px}
.automatic-created-by{font-size:9px;color:#8b968f}
@media(max-width:800px){.automatic-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.automatic-block-top{align-items:flex-start;flex-direction:column}.automatic-block-actions{align-items:flex-start}.trigger-orders summary{align-items:flex-start;flex-direction:column}}

@media(max-width:1150px){.automation-settings-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.stats-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.block-form{grid-template-columns:repeat(2,minmax(0,1fr))}.block-form .reason-field{grid-column:1/-1}.activity-grid{grid-template-columns:1fr}}@media(max-width:700px){.page-header{align-items:flex-start;flex-direction:column}.page-header>.btn{align-self:flex-end}.section-heading{align-items:flex-start}.section-heading>div{align-items:flex-start}.live-tag,.count-pill{font-size:9px}.automation-settings-grid{grid-template-columns:1fr}.automation-settings-head{align-items:flex-start;flex-direction:column}.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.panel{padding:15px;border-radius:14px}.page-header{align-items:flex-start;flex-direction:column}.page-header h1{font-size:22px}.panel{padding:14px}.section-heading{align-items:flex-start}.section-heading .count-pill,.live-tag{display:none}.table-toolbar{align-items:stretch;flex-direction:column}.filters,.risk-toolbar{align-items:stretch;flex-direction:column}.search-box{min-width:0;width:100%}.filters select,.risk-toolbar select{width:100%}.block-form{grid-template-columns:1fr}.block-form .reason-field{grid-column:auto}.stats-grid{gap:8px}.stat-card{padding:12px;gap:9px}.stat-icon{width:34px;height:34px;flex-basis:34px}.stat-card strong{font-size:21px}.stat-card small{font-size:10px}.stat-card em{font-size:9px}.activity-row{grid-template-columns:1fr}.subtle-action{grid-column:auto;grid-row:auto;justify-self:start}.detail-grid{grid-template-columns:1fr}.modal-backdrop{padding:10px}.modal-header,.modal-body{padding:16px}.modal-footer{padding:12px 16px}}
</style>
