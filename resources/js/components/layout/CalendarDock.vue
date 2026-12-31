<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Icon from '@/components/dashboard/Icon.vue';

type CalendarEvent = {id:number;title:string;description:string|null;type:string;starts_at:string;ends_at:string|null;assigned_to:number|null;customer_id:number|null;priority:string;status:string;assignee_name?:string|null;customer_name?:string|null;customer_phone?:string|null};
type Option = {id:number;name:string;email?:string;designation?:string;phone?:string;customer_code?:string};
const props=defineProps<{open:boolean}>();
const emit=defineEmits<{close:[]}>();
const month=ref(new Date()); const events=ref<CalendarEvent[]>([]); const users=ref<Option[]>([]); const customers=ref<Option[]>([]);
const currentUserId=ref<number|null>(null); let refreshTimer:ReturnType<typeof setInterval>|null=null; const loading=ref(false); const saving=ref(false); const error=ref(''); const showForm=ref(false); const editingId=ref<number|null>(null);
const draft=ref({title:'',description:'',type:'task',starts_at:'',ends_at:'',assigned_to:String(currentUserId.value||''),customer_id:'',priority:'normal'});
const monthLabel=computed(()=>month.value.toLocaleDateString(undefined,{month:'long',year:'numeric'}));
const days=computed(()=>{const first=new Date(month.value.getFullYear(),month.value.getMonth(),1);const start=new Date(first);start.setDate(1-first.getDay());return Array.from({length:42},(_,i)=>{const d=new Date(start);d.setDate(start.getDate()+i);return d})});
const selectedDay=ref(new Date());
const detailItem=ref<CalendarEvent|null>(null);
const monthStatusFilter=ref<'all'|'pending'|'completed'>('all');
const monthEvents=computed(()=>events.value.filter(e=>{const d=new Date(e.starts_at);return d.getFullYear()===month.value.getFullYear()&&d.getMonth()===month.value.getMonth()}).filter(e=>monthStatusFilter.value==='all'||(monthStatusFilter.value==='completed'?e.status==='completed':e.status!=='completed')).sort((a,b)=>a.starts_at.localeCompare(b.starts_at)));
const monthPending=computed(()=>events.value.filter(e=>{const d=new Date(e.starts_at);return d.getFullYear()===month.value.getFullYear()&&d.getMonth()===month.value.getMonth()&&e.status!=='completed'}).length);
const monthCompleted=computed(()=>events.value.filter(e=>{const d=new Date(e.starts_at);return d.getFullYear()===month.value.getFullYear()&&d.getMonth()===month.value.getMonth()&&e.status==='completed'}).length);
const dayEvents=computed(()=>events.value.filter(e=>new Date(e.starts_at).toDateString()===selectedDay.value.toDateString()).sort((a,b)=>a.starts_at.localeCompare(b.starts_at)));
function openDetails(item:CalendarEvent){detailItem.value=item}

const endBeforeStart=computed(()=>Boolean(draft.value.ends_at&&draft.value.starts_at&&new Date(draft.value.ends_at)<new Date(draft.value.starts_at)));
const formReady=computed(()=>draft.value.title.trim().length>0&&Boolean(draft.value.starts_at)&&!endBeforeStart.value&&!saving.value);
function dateKey(d:Date){return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`}
function dateTimeLocal(d:Date){const x=new Date(d.getTime()-d.getTimezoneOffset()*60000);return x.toISOString().slice(0,16)}
async function csrf(){const r=await fetch('/api/v1/storefront/csrf-token',{credentials:'same-origin'});if(!r.ok)throw new Error('Session expired. Refresh and try again.');return (await r.json()).token as string}
async function load(){loading.value=true;error.value='';try{const from=new Date(month.value.getFullYear(),month.value.getMonth(),1);const to=new Date(month.value.getFullYear(),month.value.getMonth()+1,0);const qs=new URLSearchParams({from:dateKey(from),to:dateKey(to)});const [a,b,c]=await Promise.all([fetch(`/api/v1/backend/workspace/calendar?${qs}`,{credentials:'same-origin'}),fetch('/api/v1/backend/workspace/calendar/users',{credentials:'same-origin'}),fetch('/api/v1/backend/workspace/calendar/customers',{credentials:'same-origin'})]);if(!a.ok||!b.ok||!c.ok)throw new Error('Unable to load calendar workspace.');events.value=(await a.json()).data;const userPayload=await b.json();users.value=userPayload.data;currentUserId.value=Number(userPayload.current_user_id)||null;customers.value=(await c.json()).data}catch(e:any){error.value=e.message||'Calendar unavailable.'}finally{loading.value=false}}
function moveMonth(delta:number){month.value=new Date(month.value.getFullYear(),month.value.getMonth()+delta,1);void load()}
function openCreate(){editingId.value=null;draft.value={title:'',description:'',type:'task',starts_at:dateTimeLocal(selectedDay.value),ends_at:'',assigned_to:String(currentUserId.value||''),customer_id:'',priority:'normal'};showForm.value=true}
function openEdit(item:CalendarEvent){editingId.value=item.id;draft.value={title:item.title,description:item.description||'',type:item.type,starts_at:dateTimeLocal(new Date(item.starts_at)),ends_at:item.ends_at?dateTimeLocal(new Date(item.ends_at)):'',assigned_to:item.assigned_to?String(item.assigned_to):'',customer_id:item.customer_id?String(item.customer_id):'',priority:item.priority};showForm.value=true}
async function save(){if(!draft.value.title.trim()||!draft.value.starts_at||endBeforeStart.value)return;saving.value=true;error.value='';try{const token=await csrf();const editing=editingId.value!==null;const r=await fetch(editing?`/api/v1/backend/workspace/calendar/${editingId.value}`:'/api/v1/backend/workspace/calendar',{method:editing?'PATCH':'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({...draft.value,assigned_to:draft.value.assigned_to||null,customer_id:draft.value.customer_id||null,ends_at:draft.value.ends_at||null})});if(!r.ok){const body=await r.json().catch(()=>({}));throw new Error(body.message||'Could not save this item.')}showForm.value=false;await load()}catch(e:any){error.value=e.message||'Could not save.'}finally{saving.value=false}}
async function complete(item:CalendarEvent){try{const token=await csrf();const r=await fetch(`/api/v1/backend/workspace/calendar/${item.id}`,{method:'PATCH',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({status:item.status==='completed'?'pending':'completed'})});if(!r.ok)throw new Error('Could not update task.');await load();if(detailItem.value?.id===item.id)detailItem.value=events.value.find(e=>e.id===item.id)||null}catch(e:any){error.value=e.message}}
watch(()=>props.open,v=>{if(v){void load();if(!refreshTimer)refreshTimer=setInterval(()=>void load(),30000)}else if(refreshTimer){clearInterval(refreshTimer);refreshTimer=null}});
onMounted(()=>{if(props.open){void load();refreshTimer=setInterval(()=>void load(),30000)}});
onBeforeUnmount(()=>{if(refreshTimer)clearInterval(refreshTimer)});
</script>
<template>
<Teleport to="body"><Transition name="calendar-pop"><div v-if="open" class="calendar-backdrop" @click.self="emit('close')"><section class="calendar-dock" role="dialog" aria-modal="true" aria-label="Calendar and task planner">
 <header class="cal-head"><div class="cal-brand"><span class="cal-mark"><Icon name="calendar" :size="20"/></span><div><strong>Calendar & Planner</strong><small>Tasks, follow-ups and team schedule</small></div></div><button class="cal-close" @click="emit('close')" aria-label="Close calendar"><Icon name="x" :size="19"/></button></header>
 <div class="cal-toolbar"><div class="cal-month"><button @click="moveMonth(-1)" aria-label="Previous month"><Icon name="chevron-left"/></button><strong>{{monthLabel}}</strong><button @click="moveMonth(1)" aria-label="Next month"><Icon name="chevron-right"/></button></div><div class="cal-actions"><button class="cal-today" @click="month=new Date();selectedDay=new Date();load()">Today</button><button class="cal-add" @click="openCreate"><Icon name="plus" :size="15"/> New task</button></div></div>
 <div class="cal-content"><div class="cal-grid"><div class="cal-week" v-for="w in ['Sun','Mon','Tue','Wed','Thu','Fri','Sat']" :key="w">{{w}}</div><button v-for="day in days" :key="dateKey(day)" class="cal-day" :class="{outside:day.getMonth()!==month.getMonth(),selected:dateKey(day)===dateKey(selectedDay),today:dateKey(day)===dateKey(new Date())}" @click="selectedDay=day"><span>{{day.getDate()}}</span><i v-if="events.some(e=>new Date(e.starts_at).toDateString()===day.toDateString())"></i></button></div>
 <aside class="cal-agenda">
  <div class="agenda-title"><div><strong>{{monthLabel}} overview</strong><small>{{monthEvents.length}} item{{monthEvents.length===1?'':'s'}} in this month</small></div><button @click="openCreate" title="Add item"><Icon name="plus" :size="17"/></button></div>
  <div class="month-summary">
   <div class="month-stat"><span class="stat-dot pending-dot"></span><strong>{{monthPending}}</strong><small>To do</small></div>
   <div class="month-stat"><span class="stat-dot completed-dot"></span><strong>{{monthCompleted}}</strong><small>Completed</small></div>
   <div class="month-stat"><span class="stat-dot all-dot"></span><strong>{{monthPending+monthCompleted}}</strong><small>Total</small></div>
  </div>
  <div class="month-filter" aria-label="Filter monthly schedule">
   <button :class="{active:monthStatusFilter==='all'}" @click="monthStatusFilter='all'">All <span>{{monthPending+monthCompleted}}</span></button>
   <button :class="{active:monthStatusFilter==='pending'}" @click="monthStatusFilter='pending'">To do <span>{{monthPending}}</span></button>
   <button :class="{active:monthStatusFilter==='completed'}" @click="monthStatusFilter='completed'">Completed <span>{{monthCompleted}}</span></button>
  </div>
  <div v-if="loading" class="cal-empty">Loading monthly schedule…</div>
  <div v-else-if="!monthEvents.length" class="cal-empty"><Icon name="calendar-check" :size="25"/><strong>{{monthStatusFilter==='completed'?'No completed items':monthStatusFilter==='pending'?'No pending items':'Nothing scheduled this month'}}</strong><span>{{monthStatusFilter==='all'?'Create a task or customer follow-up to start your schedule.':'Try another status filter to see more items.'}}</span></div>
  <div v-else class="month-task-list">
   <button v-for="item in monthEvents" :key="item.id" type="button" class="month-task" :class="['priority-'+item.priority,{ 'is-completed':item.status==='completed'}]" @click="openDetails(item)">
    <span class="task-date"><strong>{{new Date(item.starts_at).toLocaleDateString(undefined,{day:'2-digit'})}}</strong><small>{{new Date(item.starts_at).toLocaleDateString(undefined,{month:'short'})}}</small></span>
    <span class="task-main"><strong>{{item.title}}</strong><small>{{new Date(item.starts_at).toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'})}} · {{item.type.replace('_',' ')}}</small><small v-if="item.assignee_name">{{item.assignee_name}}</small></span>
    <span class="task-state" :class="{done:item.status==='completed'}"><Icon :name="item.status==='completed'?'check-circle':'clock'" :size="17"/>{{item.status==='completed'?'Done':'To do'}}</span>
   </button>
  </div>
  <div class="selected-day-strip"><span>Selected day</span><strong>{{selectedDay.toLocaleDateString(undefined,{weekday:'short',month:'short',day:'numeric'})}}</strong><small>{{dayEvents.length}} item{{dayEvents.length===1?'':'s'}} scheduled</small></div>
 </aside></div>
 <p v-if="error" class="cal-error">{{error}}</p>
 <Teleport to="body"><Transition name="calendar-pop"><div v-if="showForm" class="cal-form-backdrop" @click.self="showForm=false">
 <form class="cal-form cal-form-modal" @submit.prevent="save" role="dialog" aria-modal="true" aria-labelledby="calendar-form-title">
  <div class="form-head">
   <div class="form-heading"><span class="form-heading-icon"><Icon :name="editingId ? 'calendar-check' : 'calendar'" :size="19"/></span><div><strong id="calendar-form-title">{{ editingId ? 'Edit schedule item' : 'Create schedule item' }}</strong><small>{{ editingId ? 'Update the details and assignment.' : 'Add a task, meeting or customer follow-up to your schedule.' }}</small></div></div>
   <button type="button" class="form-close" @click="showForm=false" aria-label="Close form"><Icon name="x" :size="19"/></button>
  </div>
  <div class="form-body">
   <section class="form-section">
    <div class="form-section-title"><span>01</span> Basic information</div>
    <label class="form-field form-field-full"><span>Title <b>*</b></span><input v-model="draft.title" required maxlength="180" placeholder="e.g. Follow up with customer" autocomplete="off"/><small class="field-hint">{{draft.title.length}} / 180 characters</small></label>
    <div class="form-row">
     <label class="form-field"><span>Schedule type</span><select v-model="draft.type"><option value="task">Task</option><option value="follow_up">Customer follow-up</option><option value="meeting">Meeting</option><option value="reminder">Reminder</option></select></label>
     <label class="form-field"><span>Priority</span><select v-model="draft.priority"><option value="low">Low priority</option><option value="normal">Normal priority</option><option value="high">High priority</option><option value="urgent">Urgent</option></select></label>
    </div>
   </section>
   <section class="form-section">
    <div class="form-section-title"><span>02</span> Date & time</div>
    <div class="form-row">
     <label class="form-field"><span>Start date & time <b>*</b></span><input v-model="draft.starts_at" type="datetime-local" required/></label>
     <label class="form-field"><span>End date & time <small>(optional)</small></span><input v-model="draft.ends_at" type="datetime-local" :min="draft.starts_at || undefined"/></label>
    </div>
    <p v-if="endBeforeStart" class="form-validation"><Icon name="alert-circle" :size="15"/> End time must be the same as or later than the start time.</p>
   </section>
   <section class="form-section">
    <div class="form-section-title"><span>03</span> People & customer</div>
    <div class="form-row">
     <label class="form-field"><span>Assign to</span><select v-model="draft.assigned_to"><option value="">Unassigned</option><option v-for="u in users" :key="u.id" :value="String(u.id)">{{u.name}}<template v-if="u.designation"> · {{u.designation}}</template></option></select><small class="field-hint">Choose the team member responsible.</small></label>
     <label class="form-field"><span>Link customer <small>(optional)</small></span><select v-model="draft.customer_id"><option value="">No customer linked</option><option v-for="c in customers" :key="c.id" :value="String(c.id)">{{c.name}} · {{c.phone||c.customer_code||''}}</option></select><small class="field-hint">Connect this item to a customer record.</small></label>
    </div>
   </section>
   <section class="form-section form-section-last">
    <div class="form-section-title"><span>04</span> Notes & context</div>
    <label class="form-field form-field-full"><span>Notes <small>(optional)</small></span><textarea v-model="draft.description" rows="3" maxlength="2000" placeholder="Add context, agenda or next steps…"/><small class="field-hint">Add details that will help the assignee complete this item.</small></label>
   </section>
   <p v-if="error" class="form-error"><Icon name="alert-triangle" :size="16"/> {{error}}</p>
  </div>
  <div class="form-actions"><button type="button" class="cal-today" @click="showForm=false" :disabled="saving">Cancel</button><button class="cal-add" :disabled="!formReady"><Icon :name="saving?'clock':(editingId?'check-circle':'plus')" :size="16"/>{{saving?'Saving…':(editingId?'Save changes':'Create schedule item')}}</button></div>
 </form>
 </div></Transition></Teleport>
 <Teleport to="body"><Transition name="calendar-pop"><div v-if="detailItem" class="cal-detail-backdrop" @click.self="detailItem=null">
  <section class="cal-detail-card" role="dialog" aria-modal="true" aria-labelledby="cal-detail-title">
   <header class="cal-detail-head"><div class="detail-head-icon"><Icon name="clipboard-list" :size="20"/></div><div class="detail-head-copy"><strong>Schedule details</strong><small>Task information and completion status</small></div><button type="button" class="form-close" @click="detailItem=null" aria-label="Close details"><Icon name="x" :size="19"/></button></header>
   <div class="cal-detail-body">
    <div class="detail-status-row"><span class="detail-status" :class="{'is-done':detailItem.status==='completed'}"><Icon :name="detailItem.status==='completed'?'check-circle':'clock'" :size="15"/>{{detailItem.status==='completed'?'Completed':'Pending'}}</span><span class="detail-priority" :class="'priority-'+detailItem.priority">{{detailItem.priority}} priority</span></div>
    <h2 id="cal-detail-title">{{detailItem.title}}</h2>
    <p class="detail-type">{{detailItem.type.replace('_',' ')}}</p>
    <div class="detail-info-grid">
     <div class="detail-info"><span><Icon name="calendar" :size="15"/> Date</span><strong>{{new Date(detailItem.starts_at).toLocaleDateString(undefined,{weekday:'long',year:'numeric',month:'long',day:'numeric'})}}</strong></div>
     <div class="detail-info"><span><Icon name="clock" :size="15"/> Start time</span><strong>{{new Date(detailItem.starts_at).toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'})}}</strong></div>
     <div v-if="detailItem.ends_at" class="detail-info"><span><Icon name="calendar-clock" :size="15"/> End time</span><strong>{{new Date(detailItem.ends_at).toLocaleString()}}</strong></div>
     <div class="detail-info"><span><Icon name="user-round" :size="15"/> Assigned to</span><strong>{{detailItem.assignee_name||'Unassigned'}}</strong></div>
     <div v-if="detailItem.customer_name" class="detail-info"><span><Icon name="users" :size="15"/> Customer</span><strong>{{detailItem.customer_name}}<template v-if="detailItem.customer_phone"> · {{detailItem.customer_phone}}</template></strong></div>
    </div>
    <div v-if="detailItem.description" class="detail-notes"><span>Notes & context</span><p>{{detailItem.description}}</p></div>
    <div v-else class="detail-notes detail-no-notes"><span>Notes & context</span><p>No additional notes were added.</p></div>
   </div>
   <footer class="cal-detail-actions"><button type="button" class="cal-today" @click="openEdit(detailItem);detailItem=null"><Icon name="pencil" :size="15"/> Edit details</button><button type="button" class="cal-add detail-done-button" @click="complete(detailItem)"><Icon :name="detailItem.status==='completed'?'rotate-ccw':'check-circle'" :size="16"/>{{detailItem.status==='completed'?'Mark as pending':'Mark as done'}}</button></footer>
  </section>
 </div></Transition></Teleport>
</section></div></Transition></Teleport>
</template>
<style scoped>
.calendar-backdrop{position:fixed;inset:0;z-index:1300;display:grid;place-items:center;padding:28px;background:rgba(8,20,31,.58);backdrop-filter:blur(8px)}.calendar-dock{position:relative;display:flex;flex-direction:column;width:min(1040px,calc(100vw - 56px));height:min(760px,calc(100vh - 56px));overflow:hidden;background:var(--surface,#fff);color:var(--text-primary,#142033);border:1px solid var(--border,#e2e8f0);border-radius:20px;box-shadow:0 24px 70px #0f172a2b;font-size:13px}.cal-head,.cal-toolbar,.cal-brand,.cal-actions,.cal-month,.form-head,.form-actions{display:flex;align-items:center;justify-content:space-between}.cal-head{padding:20px 24px;border-bottom:1px solid var(--border,#e2e8f0)}.cal-brand{justify-content:flex-start;gap:11px}.cal-mark{width:40px;height:40px;border-radius:12px;background:#e9f8f1;color:#07854e;display:grid;place-items:center}.cal-brand strong,.cal-brand small{display:block}.cal-brand strong{font-size:15px}.cal-brand small,.agenda-title small{color:var(--text-secondary,#718096);font-size:11px;margin-top:3px}.cal-close,.cal-month button,.agenda-title button,.form-head button{border:0;background:transparent;color:inherit;cursor:pointer}.cal-close{width:34px;height:34px;border-radius:9px}.cal-close:hover,.cal-month button:hover,.agenda-title button:hover{background:var(--surface-secondary,#f1f5f9)}.cal-toolbar{padding:16px 24px}.cal-month{gap:12px}.cal-month button{width:30px;height:30px;border-radius:8px}.cal-month strong{font-size:14px;min-width:145px;text-align:center}.cal-actions{gap:8px}.cal-today,.cal-add{height:34px;padding:0 12px;border-radius:9px;font-weight:650;cursor:pointer}.cal-today{background:var(--surface-secondary,#f1f5f9);border:1px solid var(--border,#e2e8f0);color:inherit}.cal-add{display:inline-flex;align-items:center;gap:6px;background:#07854e;border:1px solid #07854e;color:white}.cal-add:disabled{opacity:.6;cursor:wait}.cal-content{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);flex:1;min-height:0;overflow:auto;border-top:1px solid var(--border,#e2e8f0)}.cal-grid{padding:22px 24px;display:grid;grid-template-columns:repeat(7,minmax(0,1fr));grid-auto-rows:46px;gap:4px;border-right:1px solid var(--border,#e2e8f0)}.cal-week{text-align:center;color:var(--text-secondary,#718096);font-size:10px;font-weight:700;padding:7px 0}.cal-day{position:relative;border:0;border-radius:10px;background:transparent;color:inherit;cursor:pointer;font-size:12px}.cal-day:hover{background:var(--surface-secondary,#f1f5f9)}.cal-day.outside{opacity:.3}.cal-day.selected{background:#e7f7ef;color:#067a47;font-weight:800}.cal-day.today span{outline:1px solid #0a9a5c;outline-offset:4px;border-radius:3px}.cal-day i{position:absolute;bottom:5px;left:calc(50% - 2px);width:4px;height:4px;border-radius:50%;background:#07965a}.cal-agenda{padding:22px 24px;min-height:310px;max-height:560px;overflow:auto}.agenda-title{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}.agenda-title strong,.agenda-title small{display:block}.agenda-title button{width:30px;height:30px;border-radius:8px;color:#07854e}.agenda-item{display:flex;gap:10px;padding:11px 9px;border:1px solid var(--border,#e2e8f0);border-left:3px solid #0b9660;border-radius:10px;margin-bottom:8px}.agenda-item.priority-high,.agenda-item.priority-urgent{border-left-color:#e58b25}.agenda-time{font-size:11px;font-weight:700;color:var(--text-secondary,#718096);min-width:48px;padding-top:2px}.agenda-copy{flex:1;min-width:0;text-align:left;border:0;background:transparent;color:inherit;cursor:pointer;padding:0}.agenda-edit:hover strong{text-decoration:underline;text-decoration-color:#07965a}.agenda-copy strong,.agenda-copy small{display:block}.agenda-copy strong{font-size:12px}.agenda-copy small{font-size:10px;color:var(--text-secondary,#718096);margin-top:4px}.agenda-done{border:0;background:transparent;color:#94a3b8;cursor:pointer}.agenda-done.done{color:#07965a}.cal-empty{min-height:190px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center;color:var(--text-secondary,#718096);font-size:11px}.cal-empty strong{color:var(--text-primary,#142033);font-size:12px}.cal-form{padding:18px 20px;display:grid;gap:12px;background:var(--surface,#fff)}.form-head{margin-bottom:2px}.form-head button{width:28px;height:28px}.cal-form label{display:grid;gap:5px;font-size:11px;font-weight:700;color:var(--text-secondary,#64748b)}.cal-form input,.cal-form select,.cal-form textarea{width:100%;min-height:36px;border:1px solid var(--border,#dbe3ed);border-radius:8px;padding:8px 10px;background:var(--surface,#fff);color:var(--text-primary,#142033);font:inherit}.form-row{display:grid;grid-template-columns:1fr 1fr;gap:10px}.form-actions{justify-content:flex-end;gap:8px}.cal-error{color:#b42318;padding:0 20px}.calendar-pop-enter-active,.calendar-pop-leave-active{transition:opacity .16s ease,transform .16s ease}.calendar-pop-enter-from,.calendar-pop-leave-to{opacity:0;transform:translateY(-7px)}.cal-form-backdrop{position:fixed;inset:0;z-index:1400;display:grid;place-items:center;padding:18px;background:rgba(4,20,15,.56);backdrop-filter:blur(5px)}.cal-form-modal{width:min(560px,100%);max-height:min(88vh,760px);overflow:auto;border:1px solid var(--border,#dce7e1);border-radius:20px;box-shadow:0 28px 90px rgba(0,0,0,.28)}.cal-form-modal .form-head strong{font-size:16px;color:var(--text-primary,#142033)}.cal-form-modal .cal-add{min-height:40px;padding:0 16px;background:#075b3d;border-color:#075b3d;color:#fff}.cal-form-modal .cal-today{min-height:40px;padding:0 15px}@media(max-width:760px){.calendar-backdrop{padding:10px}.calendar-dock{width:calc(100vw - 20px);max-height:calc(100vh - 20px);overflow:auto}.cal-content{grid-template-columns:1fr;max-height:none}.cal-grid{border-right:0;border-bottom:1px solid var(--border,#e2e8f0);grid-auto-rows:38px}.cal-agenda{min-height:220px;max-height:none}.cal-toolbar{gap:12px;flex-wrap:wrap}.cal-month strong{min-width:120px}.cal-form-backdrop{padding:10px}.cal-form-modal{max-height:92vh}.cal-grid{border-right:0;border-bottom:1px solid var(--border,#e2e8f0);grid-auto-rows:38px}.cal-agenda{min-height:220px}.form-row{grid-template-columns:1fr}}

.cal-head{flex:0 0 auto;background:var(--surface,#fff)}
.cal-brand{gap:13px}
.cal-mark{width:44px;height:44px;border-radius:14px;box-shadow:0 5px 14px rgba(7,133,78,.12)}
.cal-brand strong{font-size:16px;letter-spacing:-.02em}
.cal-brand small{font-size:11px}
.cal-close{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;min-width:38px;padding:0;margin:0;border:1px solid var(--border,#e2e8f0);border-radius:12px;line-height:1;vertical-align:middle;transition:background .16s ease,color .16s ease,transform .16s ease}
.cal-close:hover{background:var(--surface-secondary,#f1f5f9);color:#07854e;transform:rotate(4deg)}
.cal-toolbar{flex:0 0 auto;background:var(--surface,#fff)}
.cal-month{gap:14px}
.cal-month button{width:36px;height:36px;border:1px solid var(--border,#e2e8f0);background:var(--surface,#fff);transition:.16s ease}
.cal-month button:hover{border-color:#07965a;color:#07854e;background:#effaf4}
.cal-month strong{font-size:16px;letter-spacing:-.02em}
.cal-today{height:38px;padding:0 16px}
.cal-add{height:38px;padding:0 16px;border-radius:10px;background:linear-gradient(135deg,#0b9b65,#067348);box-shadow:0 5px 13px rgba(7,133,78,.17)}
.cal-day{margin:2px;font-size:13px;transition:background .14s ease,color .14s ease}
.cal-day.selected{background:#dcf5e8;color:#05633f;box-shadow:inset 0 0 0 1px rgba(7,133,78,.22)}
.cal-day.today span{outline-color:#07965a}
.cal-agenda{background:var(--surface-secondary,#fbfcfd)}
.agenda-title{padding-bottom:12px;border-bottom:1px solid var(--border,#e2e8f0)}
.agenda-title strong{font-size:15px;letter-spacing:-.01em}
.agenda-title button{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;min-width:34px;padding:0;margin:0;border:1px solid rgba(7,133,78,.22);border-radius:10px;background:#effaf4;line-height:1;vertical-align:middle}
.agenda-item{background:var(--surface,#fff);padding:13px 11px;border-radius:12px;transition:border-color .14s ease,transform .14s ease}
.agenda-item:hover{border-color:rgba(7,133,78,.34);transform:translateY(-1px)}
.cal-empty{border:1px dashed var(--border,#dbe3ed);border-radius:14px;padding:22px;min-height:210px}
.cal-empty strong{font-size:14px}
.cal-form-modal{padding:0;gap:0;background:var(--surface,#fff)}
.cal-form-modal .form-head{position:sticky;top:0;z-index:2;display:flex;justify-content:space-between;align-items:center;padding:20px 24px;margin:0;border-bottom:1px solid var(--border,#e2e8f0);background:var(--surface,#fff)}
.cal-form-modal .form-head strong{font-size:17px;font-weight:750;letter-spacing:-.025em}
.cal-form-modal .form-head button{width:36px;height:36px;border:1px solid var(--border,#e2e8f0);border-radius:10px}
.cal-form-modal>label,.cal-form-modal>.form-row{margin-left:24px;margin-right:24px}
.cal-form-modal>label:first-of-type{margin-top:20px}
.cal-form-modal label{gap:7px;font-size:11px;font-weight:700;color:var(--text-secondary,#64748b)}
.cal-form-modal input,.cal-form-modal select,.cal-form-modal textarea{min-height:42px;border-radius:10px;padding:10px 12px;transition:border-color .15s ease,box-shadow .15s ease}
.cal-form-modal input:focus,.cal-form-modal select:focus,.cal-form-modal textarea:focus{outline:none;border-color:#07965a;box-shadow:0 0 0 3px rgba(7,150,90,.11)}
.cal-form-modal .form-row{gap:12px}
.cal-form-modal .form-actions{position:sticky;bottom:0;padding:14px 24px;margin-top:18px;border-top:1px solid var(--border,#e2e8f0);background:var(--surface,#fff)}
.cal-form-modal .cal-add{height:42px;border-radius:10px;box-shadow:0 5px 13px rgba(7,91,61,.16)}
.cal-form-modal .cal-today{height:42px;border-radius:10px}
@media(max-width:760px){.calendar-dock{height:calc(100vh - 20px)}.cal-form-modal>label,.cal-form-modal>.form-row{margin-left:16px;margin-right:16px}.cal-form-modal .form-head{padding:16px}.cal-form-modal .form-actions{padding:12px 16px}}

/* Keep the close and add controls perfectly centered regardless of Icon SVG sizing. */
.calendar-dock .cal-head .cal-close,
.calendar-dock .agenda-title > button {
    display: inline-grid !important;
    place-items: center !important;
    align-content: center !important;
    justify-content: center !important;
    padding: 0 !important;
    line-height: 0 !important;
    text-align: center !important;
}
.calendar-dock .cal-head .cal-close > *,
.calendar-dock .agenda-title > button > * {
    display: block;
    place-self: center;
    margin: 0;
    line-height: 0;
}
.calendar-dock .cal-head .cal-close svg,
.calendar-dock .agenda-title > button svg {
    display: block;
    width: 19px;
    height: 19px;
    margin: auto;
}

/* Schedule editor — structured, responsive and validation-aware */
.cal-form-backdrop{z-index:1450;padding:20px;background:rgba(5,20,16,.64);backdrop-filter:blur(9px)}
.cal-form-modal{display:flex;flex-direction:column;width:min(720px,calc(100vw - 40px));max-height:min(880px,calc(100vh - 40px));overflow:hidden;background:var(--surface,#fff);color:var(--text-primary,#142033);border:1px solid rgba(7,112,72,.16);border-radius:22px;box-shadow:0 32px 100px rgba(4,20,14,.32)}
.cal-form-modal .form-head{position:relative;flex:0 0 auto;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px 24px;border-bottom:1px solid var(--border,#e2e8f0);background:linear-gradient(180deg,#fff,#fbfdfc)}
.form-heading{display:flex;align-items:center;gap:13px;min-width:0}
.form-heading-icon{display:grid;place-items:center;flex:0 0 44px;width:44px;height:44px;border-radius:14px;background:#e9f8f1;color:#067448}
.form-heading strong,.form-heading small{display:block}
.form-heading strong{font-size:17px;line-height:1.25;font-weight:760;letter-spacing:-.025em;color:#10251c}
.form-heading small{margin-top:4px;color:#718096;font-size:11px;line-height:1.45}
.cal-form-modal .form-close{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;padding:0;border:1px solid #e2e8f0;border-radius:11px;background:#fff;color:#334155}
.cal-form-modal .form-close:hover{background:#f0faf4;color:#067448;border-color:#b9e5ce}
.cal-form-modal .form-body{flex:1;min-height:0;overflow:auto;padding:20px 24px 8px;overscroll-behavior:contain}
.form-section{padding:0 0 20px;margin:0 0 19px;border-bottom:1px solid #edf1ef}
.form-section-last{padding-bottom:4px;margin-bottom:0;border-bottom:0}
.form-section-title{display:flex;align-items:center;gap:9px;margin:0 0 14px;color:#173d2d;font-size:12px;font-weight:760;letter-spacing:.01em}
.form-section-title>span{display:grid;place-items:center;width:25px;height:25px;border-radius:8px;background:#eaf8f0;color:#08764b;font-size:10px;font-weight:800}
.cal-form-modal .form-field{display:flex;flex-direction:column;gap:7px;min-width:0;margin:0 0 13px;color:#536477;font-size:11px;font-weight:700}
.cal-form-modal .form-field>span{display:flex;align-items:center;gap:5px;color:#526274}
.cal-form-modal .form-field>span b{color:#d14343}
.cal-form-modal .form-field>span small{font-weight:500;color:#8793a1}
.cal-form-modal .form-field input,.cal-form-modal .form-field select,.cal-form-modal .form-field textarea{width:100%;min-width:0;min-height:43px;padding:10px 12px;border:1px solid #dfe7e3;border-radius:11px;background:#fff;color:#172b22;font-size:12px;font-weight:500;font-family:inherit;transition:border-color .15s ease,box-shadow .15s ease,background .15s ease}
.cal-form-modal .form-field textarea{min-height:88px;resize:vertical;line-height:1.5}
.cal-form-modal .form-field input:hover,.cal-form-modal .form-field select:hover,.cal-form-modal .form-field textarea:hover{border-color:#b9d8c7}
.cal-form-modal .form-field input:focus,.cal-form-modal .form-field select:focus,.cal-form-modal .form-field textarea:focus{outline:none;border-color:#078653;box-shadow:0 0 0 3px rgba(7,134,83,.12);background:#fcfffd}
.cal-form-modal .form-field input::placeholder,.cal-form-modal .form-field textarea::placeholder{color:#a0aab4;font-weight:400}
.cal-form-modal .form-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.cal-form-modal .field-hint{margin-top:-2px;color:#8995a1;font-size:10px;font-weight:450;line-height:1.4}
.form-validation,.form-error{display:flex;align-items:flex-start;gap:7px;padding:10px 12px;border-radius:10px;font-size:11px;line-height:1.45}
.form-validation{margin:0;background:#fff7ed;border:1px solid #fed7aa;color:#b45309}
.form-error{margin:8px 0 12px;background:#fff1f2;border:1px solid #fecdd3;color:#be123c}
.cal-form-modal .form-actions{position:relative;z-index:2;flex:0 0 auto;display:flex;justify-content:flex-end;align-items:center;gap:10px;padding:14px 24px;border-top:1px solid #e8eeea;background:#fff;box-shadow:0 -8px 18px rgba(16,40,27,.035)}
.cal-form-modal .cal-today,.cal-form-modal .cal-add{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:42px;padding:0 17px;border-radius:11px;font-size:12px;font-weight:700}
.cal-form-modal .cal-add{background:linear-gradient(135deg,#0a9560,#075b3d);border:1px solid #075b3d;color:#fff;box-shadow:0 5px 13px rgba(7,91,61,.17)}
.cal-form-modal .cal-add:disabled{opacity:.48;cursor:not-allowed;box-shadow:none}
.cal-form-modal .cal-today{background:#f4f7f5;border:1px solid #e0e8e3;color:#304438}
@media(max-width:640px){.cal-form-backdrop{padding:8px}.cal-form-modal{width:calc(100vw - 16px);max-height:calc(100dvh - 16px);border-radius:17px}.cal-form-modal .form-head{padding:15px 16px}.form-heading-icon{width:38px;height:38px;flex-basis:38px}.form-heading strong{font-size:15px}.form-heading small{max-width:250px}.cal-form-modal .form-body{padding:16px 16px 4px}.cal-form-modal .form-row{grid-template-columns:1fr;gap:0}.form-section{padding-bottom:14px;margin-bottom:14px}.cal-form-modal .form-actions{padding:12px 16px}.cal-form-modal .cal-today,.cal-form-modal .cal-add{flex:1}}

/* Monthly task overview and detail panel */
.cal-agenda{display:flex;flex-direction:column;min-height:0}
.month-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:16px 0 13px}
.month-stat{display:grid;grid-template-columns:9px 1fr;column-gap:7px;align-items:center;padding:10px;border:1px solid #e7eee9;border-radius:12px;background:#fbfdfc}
.month-stat strong{font-size:17px;line-height:1.1;color:#173d2d}
.month-stat small{grid-column:2;color:#7b8990;font-size:10px;margin-top:2px}
.stat-dot{width:8px;height:8px;border-radius:50%}.pending-dot{background:#e39a32}.completed-dot{background:#0b9a62}.all-dot{background:#64748b}
.month-filter{display:flex;gap:6px;padding:4px;margin-bottom:12px;border:1px solid #e8eeea;border-radius:11px;background:#f7faf8}
.month-filter button{display:flex;align-items:center;justify-content:center;gap:6px;flex:1;min-width:0;padding:8px 6px;border:0;border-radius:8px;background:transparent;color:#66756d;font-size:10px;font-weight:650;cursor:pointer}
.month-filter button span{display:grid;place-items:center;min-width:18px;height:18px;padding:0 4px;border-radius:8px;background:#e8efeb;color:#52645a;font-size:9px}
.month-filter button.active{background:#fff;color:#075b3d;box-shadow:0 1px 4px #0b392014}
.month-filter button.active span{background:#e6f6ed;color:#08784b}
.month-task-list{display:flex;flex-direction:column;gap:8px;min-height:0;overflow:auto;padding:1px 3px 8px 1px}
.month-task{display:flex;align-items:center;gap:11px;width:100%;padding:11px 10px;text-align:left;border:1px solid #e6ece8;border-left:3px solid #d69a3b;border-radius:12px;background:#fff;color:#1d2c25;cursor:pointer;transition:transform .15s ease,border-color .15s ease,box-shadow .15s ease}
.month-task:hover{transform:translateY(-1px);border-color:#b9ddc8;box-shadow:0 5px 15px rgba(9,64,39,.07)}
.month-task.is-completed{border-left-color:#0b9a62;background:#fbfefc}
.task-date{display:flex;flex-direction:column;align-items:center;justify-content:center;flex:0 0 39px;width:39px;height:42px;border-radius:10px;background:#f0f7f2;color:#176444}
.task-date strong{font-size:15px;line-height:1}.task-date small{margin-top:3px;font-size:9px;text-transform:uppercase}
.task-main{display:flex;flex:1;flex-direction:column;gap:3px;min-width:0}
.task-main strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px;font-weight:750}
.task-main small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#829087;font-size:9px;text-transform:capitalize}
.task-state{display:flex;align-items:center;gap:4px;flex:0 0 auto;color:#a66b1d;font-size:9px;font-weight:700}
.task-state.done{color:#078653}
.selected-day-strip{display:flex;align-items:center;gap:8px;margin-top:auto;padding:12px 2px 0;border-top:1px solid #edf1ee;color:#87938c;font-size:10px}
.selected-day-strip strong{margin-left:auto;color:#315242;font-size:10px}.selected-day-strip small{color:#89958e;font-size:9px}
.cal-detail-backdrop{position:fixed;inset:0;z-index:1500;display:grid;place-items:center;padding:18px;background:rgba(4,20,15,.62);backdrop-filter:blur(8px)}
.cal-detail-card{display:flex;flex-direction:column;width:min(620px,calc(100vw - 36px));max-height:min(760px,calc(100vh - 36px));overflow:hidden;border:1px solid #dce9e1;border-radius:20px;background:#fff;color:#14251c;box-shadow:0 30px 90px rgba(0,0,0,.3)}
.cal-detail-head{display:flex;align-items:center;gap:12px;padding:18px 22px;border-bottom:1px solid #e9efeb}
.detail-head-icon{display:grid;place-items:center;flex:0 0 42px;width:42px;height:42px;border-radius:13px;background:#eaf8f0;color:#08764b}
.detail-head-copy{display:flex;flex:1;flex-direction:column;gap:3px}.detail-head-copy strong{font-size:15px}.detail-head-copy small{color:#839087;font-size:10px}
.cal-detail-head .form-close{display:grid;place-items:center;width:36px;height:36px;border:1px solid #e2e8e4;border-radius:10px;background:#fff;color:#34443a;cursor:pointer}
.cal-detail-body{overflow:auto;padding:22px 24px}
.detail-status-row{display:flex;align-items:center;gap:8px;margin-bottom:14px}
.detail-status,.detail-priority{display:inline-flex;align-items:center;gap:5px;padding:6px 9px;border-radius:20px;font-size:10px;font-weight:750;text-transform:capitalize}
.detail-status{background:#fff6e8;color:#a66b1d}.detail-status.is-done{background:#e9f8ef;color:#08794b}
.detail-priority{background:#f3f5f4;color:#66736b}
.cal-detail-body h2{margin:0;color:#14251c;font-size:23px;line-height:1.25;letter-spacing:-.03em;overflow-wrap:anywhere}
.detail-type{margin:5px 0 20px;color:#829087;font-size:11px;text-transform:capitalize}
.detail-info-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.detail-info{display:flex;flex-direction:column;gap:7px;min-width:0;padding:12px;border:1px solid #e8efea;border-radius:12px;background:#fbfdfc}
.detail-info>span{display:flex;align-items:center;gap:6px;color:#7d8b82;font-size:10px;font-weight:650}
.detail-info>strong{color:#263b30;font-size:11px;line-height:1.45;overflow-wrap:anywhere}
.detail-notes{margin-top:14px;padding:14px;border:1px solid #e8efea;border-radius:12px;background:#fbfdfc}
.detail-notes>span{color:#607267;font-size:10px;font-weight:750}.detail-notes p{margin:7px 0 0;color:#43564a;font-size:11px;line-height:1.65;white-space:pre-wrap;overflow-wrap:anywhere}
.detail-no-notes p{color:#9aa59e;font-style:italic}
.cal-detail-actions{display:flex;justify-content:flex-end;gap:9px;padding:14px 22px;border-top:1px solid #e9efeb;background:#fff}
.cal-detail-actions .cal-today,.cal-detail-actions .cal-add{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:0 14px;border-radius:10px;font-size:11px;font-weight:700;cursor:pointer}
.detail-done-button{background:#08794d!important;border-color:#08794d!important;color:#fff!important}
@media(max-width:760px){.cal-agenda{max-height:430px}.month-summary{margin-top:12px}.month-task{gap:8px;padding:9px}.task-state{font-size:8px}.cal-detail-backdrop{padding:8px}.cal-detail-card{width:calc(100vw - 16px);max-height:calc(100dvh - 16px);border-radius:16px}.cal-detail-head{padding:14px 16px}.cal-detail-body{padding:17px 16px}.cal-detail-body h2{font-size:20px}.detail-info-grid{grid-template-columns:1fr}.cal-detail-actions{padding:12px 16px}.cal-detail-actions button{flex:1}}
</style>
