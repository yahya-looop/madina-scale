<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import { getMessagingEcho } from '@/lib/echo';

type Conversation = {
  id:number; type:'website'|'internal'; status:string; subject:string|null;
  customer_name:string|null; customer_phone:string|null; participant_names?:string[]; visitor_ip:string|null;
  visitor_country:string|null; visitor_region:string|null; visitor_city:string|null;
  visitor_isp:string|null; visitor_device:string|null; visitor_browser:string|null;
  visitor_os:string|null; visitor_first_seen_at:string|null; visitor_last_seen_at:string|null; customer_match:{id:number;customer_code:string|null;name:string;phone:string|null;email:string|null;company_name:string|null;status:string|null;address:string;orders_count:number}|null;
  last_message:string|null; last_message_at:string|null; messages_count:number; unread_count:number; assigned_to:number|null; assigned_to_name:string|null; last_staff_sender_name:string|null; staff_activity:{staff_id:number|null;staff_name:string;sent_at:string|null}[];
};
type Message = { id:number; sender_type:string; sender_id:number|null; sender_name:string; message:string; created_at:string; delivered_at?:string|null; read_at?:string|null };
type StaffUser={id:number;name:string;email:string|null};
const props=defineProps<{user:{id:number;name:string}}>();
const conversations=ref<Conversation[]>([]), messages=ref<Message[]>([]);
const active=ref<Conversation|null>(null), filter=ref<'all'|'website'|'internal'>('all');
const search=ref(''), draft=ref(''), loading=ref(false), refreshing=ref(false), sending=ref(false), error=ref('');
const sortMode=ref<'recent'|'unread'|'oldest'>('recent');
const statusFilter=ref<'all'|'open'|'closed'|'unassigned'|'unread'>('all');
const reason=ref(''), privileged=ref(false), connectionState=ref('connecting'), assigning=ref(false);
const staffUsers=ref<StaffUser[]>([]), showTeamComposer=ref(false), selectedRecipient=ref(''), teamMessage=ref(''), customerTyping=ref(false);
const teamSubmitting=ref(false), statusUpdating=ref(false);
const messageScroll=ref<HTMLElement|null>(null), showJumpToLatest=ref(false);
let typingDebounce:ReturnType<typeof setTimeout>|null=null;
let staffTypingActive=false;
let timer:ReturnType<typeof setInterval>|null=null, subscribedId:number|null=null;
let connection:any=null, connectionHandler:(()=>void)|null=null;
const visibleConversations=computed(()=>{
  const q=search.value.trim().toLowerCase();
  const result=conversations.value.filter(item=>{
    const matchesSearch=!q || [item.customer_name,item.customer_phone,(item.participant_names||[]).join(' '),item.last_message,item.subject,String(item.id)].some(v=>(v||'').toLowerCase().includes(q));
    const matchesStatus=statusFilter.value==='all'
      || (statusFilter.value==='open'&&item.status!=='closed')
      || (statusFilter.value==='closed'&&item.status==='closed')
      || (statusFilter.value==='unassigned'&&item.type==='website'&&!item.assigned_to)
      || (statusFilter.value==='unread'&&item.unread_count>0);
    return matchesSearch&&matchesStatus;
  });
  return result.sort((a,b)=>{
    if(sortMode.value==='unread')return (b.unread_count||0)-(a.unread_count||0)||new Date(b.last_message_at||0).getTime()-new Date(a.last_message_at||0).getTime();
    const delta=new Date(b.last_message_at||0).getTime()-new Date(a.last_message_at||0).getTime();
    return sortMode.value==='oldest'?-delta:delta;
  });
});
const websiteCount=computed(()=>conversations.value.filter(c=>c.type==='website').length);
const internalCount=computed(()=>conversations.value.filter(c=>c.type==='internal').length);
const unreadCount=computed(()=>conversations.value.reduce((total,c)=>total+(c.unread_count||0),0));
const canReply=computed(()=>!!active.value&&(active.value.type==='internal'||(active.value.status!=='closed'&&(!active.value.assigned_to||active.value.assigned_to===props.user.id))));
const csrf=async()=>{
  const response=await fetch('/api/v1/storefront/csrf-token',{credentials:'same-origin',headers:{Accept:'application/json'}});
  if(!response.ok)throw new Error(await responseError(response,'Your session expired. Refresh the page.'));
  return (await response.json()).token as string;
};
async function responseError(response:Response,fallback:string):Promise<string>{
  try{
    const payload=await response.clone().json();
    const errors=payload?.errors&&typeof payload.errors==='object'?Object.values(payload.errors).flat():[];
    const validation=errors.find((value:any)=>typeof value==='string') as string|undefined;
    if(typeof payload?.message==='string'&&payload.message.trim())return payload.message;
    if(validation)return validation;
  }catch{}
  if(response.status===401||response.status===419)return 'Your session expired. Refresh the page and sign in again.';
  if(response.status===403)return 'You do not have permission to perform this action.';
  if(response.status===409)return 'This conversation is closed or assigned to another agent. Check the conversation owner and status.';
  if(response.status===422)return 'The message could not be accepted. Check the message and try again.';
  return `${fallback} (HTTP ${response.status})`;
}
function stopPolling(){if(timer)clearInterval(timer);timer=null}
function startPolling(){stopPolling();timer=setInterval(async()=>{if(connectionState.value!=='live'){await loadInbox();if(active.value&&!privileged.value)await loadMessages()}if(active.value?.type==='website'){try{const r=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/status`,{credentials:'same-origin'});const status=await r.json();customerTyping.value=status.customer_typing===true;if(Array.isArray(status.read_message_ids)){const ids=new Set(status.read_message_ids);messages.value=messages.value.map(m=>ids.has(m.id)?{...m,read_at:m.read_at||new Date().toISOString()}:m)}}catch{}}},2000)}
function unsubscribeConversation(){if(subscribedId!==null)getMessagingEcho()?.leave(`messaging.conversation.${subscribedId}`);if(connection&&connectionHandler)connection.unbind('state_change',connectionHandler);subscribedId=null;connectionHandler=null}
function subscribeConversation(){
  unsubscribeConversation();const echo=getMessagingEcho();
  if(!active.value||privileged.value||!echo){connectionState.value='polling';startPolling();return}
  subscribedId=active.value.id;
  echo.private(`messaging.conversation.${active.value.id}`).listen('.message.created',(payload:{conversation_id:number;message_id:number})=>{
    if(active.value?.id===payload.conversation_id){void loadMessages().then(()=>loadInbox())}
  });
  connection=echo.connector.pusher.connection;
  connectionHandler=()=>{connectionState.value=connection.state==='connected'?'live':'polling';if(connection.state==='connected'){connectionState.value='live';if(!timer)startPolling()}else startPolling()};
  connection.bind('state_change',connectionHandler);connectionHandler();
}
async function refreshInbox(){
  if(refreshing.value)return;
  refreshing.value=true;error.value='';
  try{await loadInbox();if(active.value&&!privileged.value)await loadMessages()}
  catch(e:any){error.value=e.message||'Unable to refresh the messaging inbox.'}
  finally{refreshing.value=false}
}
async function loadInbox(){
  const query=filter.value==='all'?'':`?type=${filter.value}`;
  const response=await fetch(`/api/v1/backend/messaging/conversations${query}`,{credentials:'same-origin',headers:{Accept:'application/json'}});
  if(!response.ok)throw new Error('Could not load messaging inbox.');
  conversations.value=(await response.json()).data;
  if(active.value){const refreshed=conversations.value.find(c=>c.id===active.value?.id);if(refreshed)active.value=refreshed}
}
async function openConversation(item:Conversation){
  active.value=item;privileged.value=false;reason.value='';error.value='';messages.value=[];showJumpToLatest.value=false;
  pendingStaffRequestId=null;pendingStaffMessage=null;
  await loadMessages();await loadInbox();subscribeConversation();
}
async function markConversationRead(){
  if(!active.value)return;
  try{const token=await csrf();await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/read`,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,Accept:'application/json'}})}catch{}
}
async function loadMessages(){
  if(!active.value)return;
  const query=privileged.value?`?privileged=1&reason=${encodeURIComponent(reason.value)}`:'';
  const response=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/messages${query}`,{credentials:'same-origin',headers:{Accept:'application/json'}});
  if(!response.ok)throw new Error(response.status===403?'You do not have permission to read this conversation.':'Unable to load messages.');
  const previousCount=messages.value.length;
  const shouldFollowLatest=!messageScroll.value || messageScroll.value.scrollHeight-messageScroll.value.scrollTop-messageScroll.value.clientHeight<140;
  messages.value=(await response.json()).data;
  await nextTick();
  if(shouldFollowLatest && messageScroll.value){
    messageScroll.value.scrollTo({top:messageScroll.value.scrollHeight,behavior:'smooth'});
    showJumpToLatest.value=false;
  }else if(messages.value.length>previousCount){
    showJumpToLatest.value=true;
  }
  if(!privileged.value)await markConversationRead()
}
function handleMessageScroll(){
  const el=messageScroll.value;
  if(!el){showJumpToLatest.value=false;return}
  showJumpToLatest.value=el.scrollHeight-el.scrollTop-el.clientHeight>160;
}
function jumpToLatest(){
  const el=messageScroll.value;
  if(!el)return;
  el.scrollTo({top:el.scrollHeight,behavior:'smooth'});
  showJumpToLatest.value=false;
}
async function updateTyping(typing:boolean){
  if(!active.value||active.value.type!=='website')return;
  try{const token=await csrf();await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/typing`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({typing})})}catch{}
}
function onDraftInput(){if(active.value?.type!=='website')return;if(!staffTypingActive){staffTypingActive=true;void updateTyping(true)}if(typingDebounce)clearTimeout(typingDebounce);typingDebounce=setTimeout(()=>{staffTypingActive=false;void updateTyping(false)},1800)}
async function loadTeamUsers(){const response=await fetch('/api/v1/backend/messaging/users',{credentials:'same-origin',headers:{Accept:'application/json'}});if(!response.ok)throw new Error('Unable to load team members.');staffUsers.value=(await response.json()).data.filter((u:StaffUser)=>u.id!==props.user.id)}
async function createInternal(){
  error.value='';try{await loadTeamUsers();selectedRecipient.value='';teamMessage.value='';showTeamComposer.value=true}catch(e:any){error.value=e.message||'Unable to load team members.'}
}
async function submitTeamMessage(){
  if(!selectedRecipient.value||!teamMessage.value.trim()||teamSubmitting.value)return;
  teamSubmitting.value=true;error.value='';
  try{
    const token=await csrf();
    const response=await fetch('/api/v1/backend/messaging/internal',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({recipient_id:Number(selectedRecipient.value),message:teamMessage.value.trim()})});
    if(!response.ok)throw new Error(await responseError(response,'Could not start the team conversation.'));
    const item=(await response.json()).data;showTeamComposer.value=false;await loadInbox();const found=conversations.value.find(c=>c.id===item.id);if(found)await openConversation(found);
  }catch(e:any){error.value=e.message||'Could not start the team conversation.'}
  finally{teamSubmitting.value=false}
}
let pendingStaffRequestId: string | null = null;
let pendingStaffMessage: string | null = null;
function newStaffRequestId(): string {
  return typeof crypto !== 'undefined' && 'randomUUID' in crypto
    ? crypto.randomUUID()
    : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
      });
}
async function sendMessage(){
  if(!active.value||!draft.value.trim()||sending.value)return;
  if(!canReply.value){error.value=active.value.status==='closed'?'This conversation is closed. Reopen it before replying.':`This conversation is assigned to ${active.value.assigned_to_name||'another agent'}.`;return}
  const conversationId = active.value.id;
  if(!pendingStaffRequestId){
    pendingStaffRequestId=newStaffRequestId();
    pendingStaffMessage=draft.value.trim();
  }
  // Retry with the exact original body for this idempotency key.
  const messageText = pendingStaffMessage as string;
  const requestId = pendingStaffRequestId;
  sending.value=true;error.value='';
  try{
    const token=await csrf();
    const response=await fetch(`/api/v1/backend/messaging/conversations/${conversationId}/messages`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({message:messageText,request_id:requestId})});
    if(!response.ok)throw new Error(await responseError(response,'Message could not be sent.'));
    const payload=await response.json();
    if(!messages.value.some(m=>m.id===payload.data.id))messages.value.push(payload.data);
    pendingStaffRequestId=null;pendingStaffMessage=null;
    if(draft.value.trim()===messageText)draft.value='';
    await loadInbox();
  } catch(e:any){error.value=e.message||'Message could not be sent. You can safely retry.'}
  finally{sending.value=false}
}
async function assignToMe(){
  if(!active.value||active.value.type!=='website'||assigning.value)return;
  assigning.value=true;error.value='';
  try{
    const token=await csrf();
    const response=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/assign-to-me`,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,Accept:'application/json'}});
    if(!response.ok)throw new Error(await responseError(response,'Could not assign this conversation to you.'));
    const payload=await response.json();active.value={...active.value,...payload.data};
    await loadInbox();
  }catch(e:any){error.value=e.message||'Assignment failed.'}
  finally{assigning.value=false}
}
async function updateConversationStatus(){
  if(!active.value||active.value.type!=='website'||statusUpdating.value)return;
  statusUpdating.value=true;error.value='';
  try{
    const nextStatus=active.value.status==='closed'?'open':'closed';
    const token=await csrf();
    const response=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/status`,{method:'PATCH',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({status:nextStatus})});
    if(!response.ok)throw new Error(await responseError(response,'Could not update conversation status.'));
    const payload=await response.json();active.value={...active.value,...payload.data};
    await loadInbox();
  }catch(e:any){error.value=e.message||'Could not update conversation status.'}
  finally{statusUpdating.value=false}
}
async function requestPrivilegedReview(){
  if(!active.value||active.value.type!=='website')return;
  const value=window.prompt('Explain why privileged message access is required (minimum 12 characters):');
  if(!value||value.trim().length<12)return;
  try{reason.value=value.trim();privileged.value=true;unsubscribeConversation();stopPolling();await loadMessages()}
  catch(e:any){error.value=e.message||'Unable to open the privileged conversation review.'}
}

function formatDate(value:string|null){return value?new Date(value).toLocaleString():'—'}
function formatClock(value:string|null){return value?new Date(value).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}):'—'}
function initials(value:string|null|undefined){return (value||'').trim().split(/\s+/).slice(0,2).map(part=>part[0]||'').join('').toUpperCase()||'MS'}
onMounted(async()=>{loading.value=true;try{await loadInbox();const id=Number(new URLSearchParams(window.location.search).get('conversation'));if(id){const item=conversations.value.find(c=>c.id===id);if(item)await openConversation(item)}startPolling()}catch(e:any){error.value=e.message||'Unable to load inbox.'}finally{loading.value=false}});
watch(draft,()=>{if(active.value?.type==='website'&&draft.value)onDraftInput();else if(!draft.value){staffTypingActive=false;if(typingDebounce)clearTimeout(typingDebounce);void updateTyping(false)}});
onUnmounted(()=>{stopPolling();unsubscribeConversation();if(typingDebounce)clearTimeout(typingDebounce);void updateTyping(false);if(connection&&connectionHandler)connection.unbind('state_change',connectionHandler)});
</script>

<template>
<ErpLayout>
 <div class="messaging-workspace mx-auto max-w-[1760px] space-y-5 p-3 md:p-5 order-master-page">
  <header class="inbox-page-header flex flex-wrap items-center justify-between gap-4">
   <div class="flex min-w-0 items-center gap-3.5">
    <div class="inbox-hero-icon grid h-14 w-14 shrink-0 place-items-center rounded-2xl border border-emerald-100 bg-emerald-50 text-emerald-700"><Icon name="message-circle" :size="27" /></div>
    <div class="min-w-0">
     <div class="mb-1 flex flex-wrap items-center gap-2 text-[11px] font-bold uppercase tracking-[.17em] text-emerald-700"><span>Workspace</span><span class="text-slate-300">/</span><span>Communication</span></div>
     <h1 class="text-2xl font-bold tracking-tight text-slate-900 md:text-[28px]">Inbox</h1>
     <p class="mt-1 text-sm text-slate-500">Customer support and private team conversations, managed from one workspace.</p>
    </div>
   </div>
   <div class="flex flex-wrap items-center gap-2">
    <span class="inbox-connection-pill inline-flex items-center gap-2 rounded-xl border px-3 py-2.5 text-xs font-semibold" :class="connectionState==='live'?'border-emerald-200 bg-emerald-50 text-emerald-800':'border-amber-200 bg-amber-50 text-amber-800'"><span class="h-2 w-2 rounded-full" :class="connectionState==='live'?'bg-emerald-500 animate-pulse':'bg-amber-500'"></span>{{connectionState==='live'?'Live connection':'Polling fallback'}}</span>
    <button type="button" @click="refreshInbox" :disabled="refreshing" class="inbox-secondary-action inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-800 disabled:cursor-wait disabled:opacity-60"><Icon name="refresh" :size="16" />{{refreshing?'Refreshing…':'Refresh'}}</button>
    <button type="button" @click="createInternal" class="inbox-primary-action inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800"><Icon name="plus" :size="17" />New team message</button>
   </div>
  </header>

  <div class="inbox-kpi-grid grid grid-cols-2 gap-3 xl:grid-cols-4">
   <div class="inbox-kpi-card"><div class="inbox-kpi-icon text-emerald-700"><Icon name="message-circle" :size="19" /></div><p class="inbox-kpi-label">All conversations</p><p class="inbox-kpi-value">{{conversations.length}}</p><p class="inbox-kpi-note">Available in your workspace</p></div>
   <div class="inbox-kpi-card"><div class="inbox-kpi-icon inbox-kpi-blue"><Icon name="headphones" :size="19" /></div><p class="inbox-kpi-label">Website support</p><p class="inbox-kpi-value">{{websiteCount}}</p><p class="inbox-kpi-note">Customer conversations</p></div>
   <div class="inbox-kpi-card"><div class="inbox-kpi-icon inbox-kpi-violet"><Icon name="users" :size="19" /></div><p class="inbox-kpi-label">Team conversations</p><p class="inbox-kpi-value">{{internalCount}}</p><p class="inbox-kpi-note">Private staff discussions</p></div>
   <div class="inbox-kpi-card" :class="{'has-unread':unreadCount>0}"><div class="inbox-kpi-icon inbox-kpi-amber"><Icon name="bell" :size="19" /></div><p class="inbox-kpi-label">Unread messages</p><p class="inbox-kpi-value">{{unreadCount}}</p><p class="inbox-kpi-note">{{unreadCount?'Waiting for your attention':'You are all caught up'}}</p></div>
  </div>

  <p v-if="error" role="alert" class="inbox-error rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><Icon name="alert-circle" :size="16" class="mr-2 inline" />{{error}}</p>

  <div class="inbox-shell">
   <!-- Conversation list -->
   <aside class="inbox-list-panel flex min-h-0 flex-col">
    <div class="inbox-list-toolbar">
     <div class="flex items-center justify-between gap-2">
      <div class="flex items-center gap-2"><h2 class="text-[15px] font-bold tracking-tight text-slate-900">Conversations</h2><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">{{visibleConversations.length}}</span></div>
      <span class="text-[10px] font-medium text-slate-400">{{unreadCount}} unread</span>
     </div>
     <div class="inbox-search-wrap mt-3"><Icon name="search" :size="16" /><input v-model="search" aria-label="Search conversations" placeholder="Search people or messages…" /></div>
     <div class="mt-3 flex items-center justify-between gap-2"><span class="text-[11px] font-medium text-slate-500">Filter by channel</span><label class="flex items-center gap-1.5 text-[10px] font-semibold text-slate-500">Sort <select v-model="sortMode" aria-label="Sort conversations"><option value="recent">Recent</option><option value="unread">Unread first</option><option value="oldest">Oldest</option></select></label></div>
     <div class="inbox-channel-tabs mt-2" role="group" aria-label="Conversation channel">
      <button v-for="f in ['all','website','internal'] as const" :key="f" type="button" @click="filter=f;loadInbox()" :class="filter===f?'is-active':''">{{f==='all'?'All':f==='website'?'Website':'Team'}}</button>
     </div>
     <div class="mt-2 flex flex-wrap gap-1.5">
      <button v-for="status in [{id:'all',label:'All'},{id:'open',label:'Open'},{id:'unread',label:'Unread'},{id:'unassigned',label:'Unassigned'},{id:'closed',label:'Closed'}] as const" :key="status.id" type="button" @click="statusFilter=status.id" class="inbox-filter-chip" :class="statusFilter===status.id?'is-active':''">{{status.label}}</button>
     </div>
    </div>
    <div class="inbox-conversation-scroll">
     <div v-if="loading&&!conversations.length" class="space-y-4 p-4" aria-label="Loading conversations"><div v-for="n in 5" :key="n" class="animate-pulse flex gap-3"><div class="h-10 w-10 shrink-0 rounded-full bg-slate-200"></div><div class="flex-1 space-y-2 pt-1"><div class="h-3 w-2/3 rounded bg-slate-200"></div><div class="h-2.5 w-full rounded bg-slate-100"></div><div class="h-2.5 w-1/2 rounded bg-slate-100"></div></div></div></div>
     <button v-for="item in visibleConversations" :key="item.id" type="button" @click="openConversation(item)" class="inbox-conversation-item w-full text-left" :class="active?.id===item.id?'is-selected':''">
      <span class="inbox-list-avatar" :class="item.type==='website'?'is-customer':'is-team'">{{initials(item.type==='internal'?(item.participant_names||[]).filter(n=>n!==props.user.name).join(' ')||'Team':item.customer_name||'Visitor')}}</span>
      <span class="min-w-0 flex-1">
       <span class="flex min-w-0 items-center justify-between gap-2"><strong class="truncate text-[13px] font-bold text-slate-800">{{item.type==='internal' ? (item.participant_names||[]).filter(n=>n!==props.user.name).join(', ')||'Team conversation' : item.customer_name||'Website visitor'}}</strong><time class="shrink-0 text-[10px] text-slate-400">{{formatClock(item.last_message_at)}}</time></span>
       <span class="mt-1 flex items-center justify-between gap-2"><span class="truncate text-[11px] text-slate-500">{{item.last_message||'No messages yet'}}</span><span v-if="item.unread_count>0" class="inbox-unread-count">{{item.unread_count}}</span></span>
       <span class="mt-2 flex items-center gap-1.5"><span class="inbox-channel-label" :class="item.type==='website'?'is-website':'is-internal'">{{item.type==='website'?'Website':'Team'}}</span><span class="text-[10px] text-slate-400">#{{item.id}}</span><span class="inbox-status-dot" :class="item.status==='closed'?'is-closed':'is-open'"></span><span class="text-[10px] text-slate-400">{{item.status}}</span><span v-if="item.type==='website'&&!item.assigned_to" class="ml-auto text-[10px] font-semibold text-amber-700">Unassigned</span></span>
      </span>
     </button>
     <div v-if="!visibleConversations.length&&!loading" class="inbox-empty-state"><span class="inbox-empty-icon"><Icon name="inbox" :size="22" /></span><p class="mt-3 text-sm font-bold text-slate-700">{{search||statusFilter!=='all'?'No matching conversations':'Your inbox is clear'}}</p><p class="mt-1 text-xs leading-5 text-slate-400">Try a different filter or refresh to check for new messages.</p><button type="button" @click="search='';statusFilter='all';filter='all';loadInbox()">Clear filters</button></div>
    </div>
    <div class="inbox-list-footer"><span><span class="inbox-status-dot is-open"></span> Open</span><span><span class="inbox-status-dot is-closed"></span> Closed</span><button type="button" @click="refreshInbox" :disabled="refreshing"><Icon name="refresh-cw" :size="13" /> {{refreshing?'Refreshing':'Refresh list'}}</button></div>
   </aside>

   <!-- Message thread -->
   <section class="inbox-chat-panel flex min-h-0 min-w-0 flex-col">
    <template v-if="active">
     <header class="inbox-chat-header">
      <div class="flex min-w-0 items-center gap-3">
       <span class="inbox-chat-avatar" :class="active.type==='website'?'is-customer':'is-team'">{{initials(active.type==='internal'?(active.participant_names||[]).filter(n=>n!==props.user.name).join(' ')||'Team':active.customer_name||'Visitor')}}</span>
       <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h2 class="truncate text-[15px] font-bold text-slate-900">{{active.type==='internal' ? (active.participant_names||[]).filter(n=>n!==props.user.name).join(', ')||'Team conversation' : active.customer_name||'Website visitor'}}</h2><span class="inbox-channel-label" :class="active.type==='website'?'is-website':'is-internal'">{{active.type==='website'?'Website support':'Private team'}}</span></div><p class="mt-1 text-[11px] text-slate-500">Conversation #{{active.id}} <span class="mx-1 text-slate-300">·</span><span class="font-semibold" :class="active.status==='closed'?'text-slate-500':'text-emerald-700'">{{active.status}}</span><span v-if="active.type==='website'"> <span class="mx-1 text-slate-300">·</span>{{active.assigned_to_name||'Unassigned'}}</span></p></div>
      </div>
      <div class="inbox-chat-actions">
       <button v-if="active.type==='website'" type="button" @click="assignToMe" :disabled="assigning||active.assigned_to===props.user.id||!!active.assigned_to" class="inbox-action-assign"><Icon name="user-check" :size="14" />{{assigning?'Assigning…':active.assigned_to===props.user.id?'Assigned to you':active.assigned_to?'Assigned':'Assign to me'}}</button>
       <button v-if="active.type==='website'" type="button" @click="updateConversationStatus" :disabled="statusUpdating" class="inbox-action-muted"><Icon :name="active.status==='closed'?'refresh':'check-circle'" :size="14" />{{statusUpdating?'Updating…':active.status==='closed'?'Reopen':'Close'}}</button>
       <button v-if="active.type==='website'" type="button" @click="requestPrivilegedReview" class="inbox-action-muted"><Icon name="shield-check" :size="14" />Audit</button>
      </div>
     </header>
     <div ref="messageScroll" class="inbox-message-scroll" @scroll.passive="handleMessageScroll">
      <div v-if="active.type==='website'" class="inbox-owner-notice"><span><Icon name="user" :size="14" /> Conversation owner</span><strong>{{active.assigned_to_name||'Not assigned yet'}}</strong></div>
      <div class="inbox-started-divider"><span>Conversation started · {{formatDate(active.visitor_first_seen_at||active.last_message_at)}}</span></div>
      <div v-if="customerTyping && active.type==='website'" class="inbox-typing"><span class="inbox-typing-dots"><i></i><i></i><i></i></span>Customer is typing…</div>
      <div v-if="!messages.length" class="inbox-thread-empty"><span><Icon name="message-circle" :size="22" /></span><strong>No messages yet</strong><p>The conversation will appear here when a message is sent.</p></div>
      <div v-for="m in messages" :key="m.id" class="inbox-message-row" :class="m.sender_type==='staff'?'is-outgoing':'is-incoming'">
       <span v-if="m.sender_type!=='staff'" class="inbox-message-avatar">{{initials(m.sender_name)}}</span>
       <div class="inbox-message-content" :class="m.sender_type==='staff'?'is-outgoing':'is-incoming'">
        <p class="inbox-message-sender" :class="m.sender_type==='staff'?'is-outgoing':''">{{m.sender_name}}</p>
        <div class="inbox-message-bubble" :class="m.sender_type==='staff'?'is-outgoing':'is-incoming'"><p>{{m.message}}</p><div class="inbox-message-meta"><time>{{formatClock(m.created_at)}}</time><span v-if="m.sender_type==='staff'">· {{m.read_at?'Seen':m.delivered_at?'Delivered':'Sent'}}</span></div></div>
       </div>
      </div>
      <button v-if="showJumpToLatest" type="button" class="inbox-jump-latest" @click="jumpToLatest"><Icon name="arrow-down" :size="14" /> New messages · Jump to latest</button>
      <div v-if="customerTyping && active.type==='website'" class="sr-only" aria-live="polite">Customer is typing</div>
     </div>
     <form @submit.prevent="sendMessage" class="inbox-composer">
      <div class="inbox-composer-box" :class="!canReply?'is-disabled':''">
       <textarea v-model="draft" rows="2" maxlength="5000" :disabled="!canReply||sending" :placeholder="!canReply?(active.status==='closed'?'Reopen this conversation to reply…':`Assigned to ${active.assigned_to_name||'another agent'}`):'Write a secure message…'" aria-label="Write a message" @keydown.enter.exact.prevent="sendMessage"></textarea>
       <div class="inbox-composer-controls"><span>{{draft.length.toLocaleString()}} / 5,000 <span class="mx-1">·</span> Enter to send <span class="mx-1">·</span> Shift + Enter for a new line</span><button type="submit" :disabled="sending||!draft.trim()||!canReply"><Icon :name="sending?'loader-circle':'send'" :size="15" :class="sending?'animate-spin':''" />{{sending?'Sending…':'Send message'}}</button></div>
      </div>
      <p class="inbox-composer-hint" :class="!canReply?'is-warning':''"><Icon :name="!canReply?'lock':'shield-check'" :size="13" />{{!canReply?(active.status==='closed'?'This conversation is closed. Reopen it to continue.':`Only ${active.assigned_to_name||'the assigned agent'} can reply until it is transferred.`):'Keep customer information safe. Never request passwords or payment credentials.'}}</p>
     </form>
    </template>
    <div v-else class="inbox-welcome-state"><span class="inbox-welcome-icon"><Icon name="message-circle" :size="28" /></span><h3>Your communication workspace</h3><p>Select a conversation to view its messages, reply to customers or coordinate with your team.</p><button type="button" @click="createInternal"><Icon name="plus" :size="15" /> Start a team conversation</button></div>
   </section>

  </div>
   <!-- Customer and conversation details: moved below the chat workspace -->
   <section class="inbox-details-panel inbox-details-bottom flex min-w-0 flex-col">
    <div class="inbox-details-heading"><div><h3>{{active?.type==='internal'?'Team conversation':'Customer details'}}</h3><p>{{active?.type==='internal'?'Participants and conversation activity':'Contact and session intelligence'}}</p></div><span class="inbox-details-heading-icon"><Icon :name="active?.type==='internal'?'users':'user'" :size="17" /></span></div>
    <div v-if="active?.type==='website'" class="inbox-details-scroll inbox-details-grid">
     <section class="inbox-detail-card inbox-agent-card"><p class="inbox-detail-eyebrow">Support assignment</p><strong>{{active.assigned_to_name||'Awaiting first agent reply'}}</strong><p>Latest staff reply: {{active.last_staff_sender_name||'No staff reply yet'}}</p></section>
     <section class="inbox-detail-section"><h4>Customer</h4><div class="inbox-customer-identity"><span class="inbox-customer-avatar">{{initials(active.customer_name||'Visitor')}}</span><div class="min-w-0"><strong>{{active.customer_name||'Unknown visitor'}}</strong><span>{{active.customer_phone||'Phone not provided'}}</span></div></div></section>
     <section v-if="active.customer_match" class="inbox-detail-card"><div class="flex items-center justify-between gap-2"><p class="inbox-detail-eyebrow">Existing customer</p><span class="inbox-customer-status">{{active.customer_match.status||'Customer'}}</span></div><strong>{{active.customer_match.name}}</strong><p>{{active.customer_match.customer_code||'Customer record'}} · {{active.customer_match.phone||'No phone'}}</p><p v-if="active.customer_match.company_name">{{active.customer_match.company_name}}</p><p v-if="active.customer_match.email">{{active.customer_match.email}}</p><p v-if="active.customer_match.address">{{active.customer_match.address}}</p><div class="inbox-order-count">{{active.customer_match.orders_count}} previous orders</div></section>
     <section v-else class="inbox-detail-card"><strong class="text-slate-700">New visitor</strong><p>No matching customer record found for this phone number.</p></section>
     <section class="inbox-detail-section"><h4>Recent staff activity</h4><div v-if="active.staff_activity?.length" class="inbox-activity-list"><div v-for="(entry,index) in active.staff_activity" :key="`${entry.staff_id}-${entry.sent_at}-${index}`"><span class="inbox-activity-avatar">{{initials(entry.staff_name)}}</span><span class="min-w-0 flex-1"><strong>{{entry.staff_name}}</strong><small>{{formatDate(entry.sent_at)}}</small></span></div></div><p v-else class="text-xs text-slate-400">No staff replies yet.</p></section>
     <section class="inbox-detail-section"><h4>Visitor session</h4><dl class="inbox-detail-list"><div><dt>IP address</dt><dd>{{active.visitor_ip||'Not available'}}</dd></div><div><dt>Location</dt><dd>{{[active.visitor_city,active.visitor_region,active.visitor_country].filter(Boolean).join(', ')||'Not resolved'}}</dd></div><div v-if="active.visitor_isp"><dt>Network</dt><dd>{{active.visitor_isp}}</dd></div><div><dt>Device</dt><dd>{{active.visitor_device||'—'}}</dd></div><div><dt>Browser</dt><dd>{{active.visitor_browser||'—'}}</dd></div><div><dt>Operating system</dt><dd>{{active.visitor_os||'—'}}</dd></div><div><dt>First seen</dt><dd>{{formatDate(active.visitor_first_seen_at)}}</dd></div><div><dt>Last seen</dt><dd>{{formatDate(active.visitor_last_seen_at)}}</dd></div></dl></section>
     <p class="inbox-privacy-note"><Icon name="shield-check" :size="14" />Location is approximate and depends on trusted network headers. Exact street addresses are not collected.</p>
    </div>
    <div v-else-if="active?.type==='internal'" class="inbox-details-scroll inbox-details-grid">
     <section class="inbox-team-summary"><span class="inbox-team-summary-icon"><Icon name="users" :size="22" /></span><strong>Private team conversation</strong><p>Messages in this thread are visible to its participants and authorized workspace users.</p></section>
     <section class="inbox-detail-section"><h4>Participants</h4><div v-for="name in active.participant_names||[]" :key="name" class="inbox-participant-row"><span class="inbox-activity-avatar">{{initials(name)}}</span><span>{{name}}</span><span v-if="name===props.user.name" class="inbox-you-label">You</span></div></section>
     <section class="inbox-detail-section"><h4>Conversation overview</h4><dl class="inbox-detail-list"><div><dt>Conversation ID</dt><dd>#{{active.id}}</dd></div><div><dt>Status</dt><dd class="capitalize">{{active.status}}</dd></div><div><dt>Messages</dt><dd>{{active.messages_count}}</dd></div><div><dt>Unread</dt><dd>{{active.unread_count}}</dd></div><div><dt>Last activity</dt><dd>{{formatDate(active.last_message_at)}}</dd></div></dl></section>
    </div>
    <div v-else class="inbox-details-empty"><span><Icon name="panel-right" :size="22" /></span><strong>No conversation selected</strong><p>Choose a conversation to see customer, participant and activity details here.</p></div>
   </section>
 </div>
 <div v-if="showTeamComposer" class="inbox-modal-backdrop" @click.self="showTeamComposer=false"><section class="inbox-team-modal" role="dialog" aria-modal="true" aria-labelledby="team-modal-title"><div class="flex items-start justify-between gap-4"><div><span class="inbox-modal-icon"><Icon name="users" :size="19" /></span><h2 id="team-modal-title" class="mt-3 text-lg font-bold text-slate-900">New team message</h2><p class="mt-1 text-xs text-slate-500">Choose a team member and start a private conversation.</p></div><button type="button" class="inbox-modal-close" aria-label="Close dialog" @click="showTeamComposer=false"><Icon name="x" :size="18" /></button></div><label class="mt-5 block text-xs font-semibold text-slate-700">Team member</label><select v-model="selectedRecipient" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm outline-none focus:border-emerald-500"><option value="" disabled>Select a team member</option><option v-for="member in staffUsers" :key="member.id" :value="String(member.id)">{{member.name}} · {{member.email||'Staff account'}}</option></select><label class="mt-4 block text-xs font-semibold text-slate-700">First message</label><textarea v-model="teamMessage" rows="4" maxlength="5000" placeholder="Write your message…" class="mt-2 w-full resize-y rounded-xl border border-slate-200 p-3 text-sm outline-none focus:border-emerald-500"></textarea><div class="mt-4 flex justify-end gap-2"><button type="button" class="inbox-modal-cancel" @click="showTeamComposer=false">Cancel</button><button type="button" class="inbox-modal-submit" :disabled="!selectedRecipient||!teamMessage.trim()||teamSubmitting" @click="submitTeamMessage"><Icon :name="teamSubmitting?'loader-circle':'send'" :size="14" :class="teamSubmitting?'animate-spin':''" />{{teamSubmitting?'Starting…':'Start conversation'}}</button></div></section></div>
</ErpLayout>
</template>
<style scoped>
.messaging-workspace{color:#172b25}
.inbox-details-bottom{margin-top:16px;overflow:hidden;border:1px solid #e1e9e4;border-radius:18px;background:linear-gradient(180deg,#fff,#fcfefd);box-shadow:0 10px 28px #12321f08}
.inbox-details-bottom .inbox-details-heading{padding:17px 19px;background:linear-gradient(110deg,#fbfefc,#fff)}
.inbox-details-bottom .inbox-details-heading h3{font-size:15px;letter-spacing:-.02em}
.inbox-details-bottom .inbox-details-scroll{padding:16px 18px 18px}
.inbox-details-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;align-content:start}
.inbox-details-grid .inbox-detail-card,.inbox-details-grid .inbox-detail-section{min-width:0;margin:0;border:1px solid #e8eee9;border-radius:13px;background:#fff;padding:14px}
.inbox-details-grid .inbox-agent-card{border-color:#d6ecdf;background:linear-gradient(145deg,#effaf3,#fff)}
.inbox-details-grid .inbox-detail-section h4{margin-bottom:12px}
.inbox-details-grid .inbox-privacy-note{align-self:start}
.inbox-details-grid .inbox-team-summary{margin:0}
@media(max-width:1150px){.inbox-details-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.inbox-details-grid{grid-template-columns:1fr}.inbox-details-bottom{margin-top:12px}.inbox-details-bottom .inbox-details-scroll{padding:12px}}

.inbox-page-header{padding:3px 2px 2px}
.inbox-hero-icon{box-shadow:0 5px 16px #087b4910}
.inbox-primary-action{box-shadow:0 6px 16px #087b4920;transition:transform .18s,box-shadow .18s,background-color .18s}
.inbox-primary-action:hover{transform:translateY(-1px);box-shadow:0 9px 20px #087b4928}
.inbox-secondary-action{transition:background-color .18s,border-color .18s,color .18s}
.inbox-kpi-card{min-height:132px;border:1px solid #e5ebe7;border-radius:17px;background:linear-gradient(145deg,#fff,#fcfefd);padding:15px 17px;box-shadow:0 3px 12px #17362907;transition:border-color .18s,box-shadow .18s,transform .18s}
.inbox-kpi-card:hover{transform:translateY(-2px);border-color:#cfe6d9;box-shadow:0 9px 22px #1736290d}
.inbox-kpi-icon{display:grid;width:35px;height:35px;place-items:center;border:1px solid #e7f1eb;border-radius:11px;background:#f0f8f3}
.inbox-kpi-blue{color:#2563eb;border-color:#dbeafe;background:#eff6ff}.inbox-kpi-violet{color:#7c3aed;border-color:#ede9fe;background:#f5f3ff}.inbox-kpi-amber{color:#b45309;border-color:#fef3c7;background:#fffbeb}
.inbox-kpi-label{margin-top:9px;color:#6f7c74;font-size:12px;font-weight:650}.inbox-kpi-value{margin-top:1px;color:#172b25;font-size:26px;font-weight:760;line-height:1.15;letter-spacing:-.04em;font-variant-numeric:tabular-nums}.inbox-kpi-note{margin-top:4px;color:#89958d;font-size:11px}.inbox-kpi-card.has-unread{border-color:#f2e6c9;background:linear-gradient(145deg,#fff,#fffdf8)}
.inbox-shell{display:grid;grid-template-columns:310px minmax(0,1fr);height:min(760px,calc(100dvh - 365px));min-height:570px;max-height:800px;overflow:hidden;border:1px solid #e1e9e4;border-radius:20px;background:#fff;box-shadow:0 12px 34px #12321f0a}
.inbox-list-panel{border-right:1px solid #e8eeea;background:#fff}.inbox-list-toolbar{flex:none;padding:15px 14px 12px;border-bottom:1px solid #edf1ee;background:linear-gradient(180deg,#fff,#fbfdfc)}
.inbox-search-wrap{display:flex;align-items:center;gap:9px;border:1px solid #e3eae5;border-radius:11px;background:#f8faf9;padding:0 11px;color:#8a9990;transition:border-color .16s,box-shadow .16s,background .16s}.inbox-search-wrap:focus-within{border-color:#72c7a2;background:#fff;box-shadow:0 0 0 3px #0b946015}.inbox-search-wrap input{width:100%;min-width:0;border:0;background:transparent;padding:10px 0;font-size:11px;color:#24362d;outline:none}.inbox-search-wrap input::placeholder{color:#9aa69f}
.inbox-list-toolbar select{max-width:115px;border:1px solid #e5ebe7;border-radius:8px;background:#fff;padding:5px 7px;color:#536158;outline:none}.inbox-channel-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3px;border-radius:11px;background:#f0f4f1;padding:4px}.inbox-channel-tabs button{border-radius:8px;padding:8px 5px;color:#718077;font-size:11px;font-weight:650;transition:background .16s,color .16s,box-shadow .16s}.inbox-channel-tabs button:hover{color:#087b55}.inbox-channel-tabs button.is-active{background:#fff;color:#087b55;box-shadow:0 1px 4px #163c2912}.inbox-filter-chip{border:1px solid #e5ebe7;border-radius:999px;background:#fff;padding:5px 9px;color:#718077;font-size:10px;font-weight:650;transition:all .16s}.inbox-filter-chip:hover{border-color:#b9dfca;color:#087b55}.inbox-filter-chip.is-active{border-color:#bce4ce;background:#eaf8f0;color:#087b55}
.inbox-conversation-scroll{min-height:0;flex:1;overflow-y:auto;overscroll-behavior:contain;scrollbar-width:thin;scrollbar-color:#d2ddd6 transparent}.inbox-conversation-item{display:flex;align-items:flex-start;gap:10px;border-bottom:1px solid #f0f3f1;padding:13px 12px;transition:background .16s,border-color .16s;position:relative}.inbox-conversation-item:hover{background:#f8fbf9}.inbox-conversation-item.is-selected{background:#effaf3}.inbox-conversation-item.is-selected:before{position:absolute;inset:0 auto 0 0;width:3px;background:#079568;content:''}.inbox-list-avatar,.inbox-chat-avatar,.inbox-message-avatar,.inbox-customer-avatar,.inbox-activity-avatar{display:grid;flex:none;place-items:center;border-radius:13px;font-size:11px;font-weight:750;letter-spacing:.01em}.inbox-list-avatar{width:39px;height:39px;border:1px solid #dceee3;background:#edf8f1;color:#087b55}.inbox-list-avatar.is-team,.inbox-chat-avatar.is-team{border-color:#e8e1fb;background:#f5f1ff;color:#7045b6}.inbox-unread-count{display:inline-grid;min-width:19px;height:19px;place-items:center;border-radius:999px;background:#079568;padding:0 5px;color:#fff;font-size:9px;font-weight:750}.inbox-channel-label{display:inline-flex;align-items:center;border-radius:6px;padding:3px 7px;font-size:9px;font-weight:750;letter-spacing:.02em}.inbox-channel-label.is-website{background:#edf5ff;color:#2862b8}.inbox-channel-label.is-internal{background:#f3efff;color:#7546b5}.inbox-status-dot{display:inline-block;width:6px;height:6px;border-radius:50%}.inbox-status-dot.is-open{background:#0a9b68}.inbox-status-dot.is-closed{background:#a1aaa4}.inbox-empty-state{padding:34px 20px;text-align:center}.inbox-empty-icon,.inbox-thread-empty>span,.inbox-details-empty>span{display:grid;width:46px;height:46px;margin:0 auto;place-items:center;border:1px solid #e2eee6;border-radius:15px;background:#f2f9f4;color:#0a9366}.inbox-empty-state button{margin-top:12px;color:#087b55;font-size:11px;font-weight:700}.inbox-list-footer{display:flex;flex:none;align-items:center;gap:12px;border-top:1px solid #edf1ee;background:#fbfdfc;padding:10px 12px;color:#839087;font-size:10px}.inbox-list-footer>span{display:flex;align-items:center;gap:5px}.inbox-list-footer button{display:flex;align-items:center;gap:4px;margin-left:auto;color:#087b55;font-size:10px;font-weight:700}.inbox-list-footer button:disabled{opacity:.5}
.inbox-chat-panel{background:#f7faf8}.inbox-chat-header{display:flex;flex:none;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #e7eeea;background:#fff;padding:13px 16px}.inbox-chat-avatar{width:42px;height:42px;border:1px solid #dceee3;background:#edf8f1;color:#087b55;font-size:12px}.inbox-chat-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:6px}.inbox-action-assign,.inbox-action-muted{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:1px solid #e1e9e4;border-radius:9px;background:#fff;padding:8px 10px;color:#58665d;font-size:10px;font-weight:700;transition:all .16s}.inbox-action-assign{border-color:#cce9d8;background:#effaf3;color:#087b55}.inbox-action-assign:hover{border-color:#8bd2aa;background:#e1f6e9}.inbox-action-muted:hover{border-color:#c9e5d3;background:#f4faf6;color:#087b55}.inbox-action-assign:disabled{cursor:not-allowed;opacity:.55}
.inbox-message-scroll{position:relative;min-height:0;flex:1;overflow-y:auto;overscroll-behavior:contain;padding:18px 20px 22px;scrollbar-width:thin;scrollbar-color:#d2ddd6 transparent}.inbox-owner-notice{display:flex;align-items:center;justify-content:space-between;gap:10px;border:1px solid #d8eee1;border-radius:11px;background:#eff9f3;padding:9px 12px;color:#236447;font-size:11px}.inbox-owner-notice span{display:flex;align-items:center;gap:6px}.inbox-owner-notice strong{color:#087b55}.inbox-started-divider{display:flex;align-items:center;gap:12px;margin:15px 0 20px;color:#9aa69e;font-size:10px}.inbox-started-divider:before,.inbox-started-divider:after{height:1px;flex:1;background:#e5ece7;content:''}.inbox-typing{display:flex;align-items:center;gap:8px;margin:0 0 12px 4px;color:#07865d;font-size:11px;font-weight:650}.inbox-typing-dots{display:flex;gap:3px}.inbox-typing-dots i{width:5px;height:5px;border-radius:50%;background:#079568;animation:inbox-bounce 1s infinite ease-in-out}.inbox-typing-dots i:nth-child(2){animation-delay:.12s}.inbox-typing-dots i:nth-child(3){animation-delay:.24s}@keyframes inbox-bounce{0%,60%,100%{transform:translateY(0);opacity:.55}30%{transform:translateY(-3px);opacity:1}}
.inbox-message-row{display:flex;align-items:flex-end;gap:8px;margin:0 0 15px}.inbox-message-row.is-outgoing{justify-content:flex-end}.inbox-message-avatar{width:27px;height:27px;border:1px solid #e1e9e4;background:#fff;color:#617168;font-size:9px}.inbox-message-content{display:flex;max-width:min(78%,600px);min-width:0;flex-direction:column;gap:5px}.inbox-message-content.is-outgoing{align-items:flex-end}.inbox-message-sender{padding:0 4px;color:#738078;font-size:10px;font-weight:700}.inbox-message-sender.is-outgoing{color:#64766b}.inbox-message-bubble{max-width:100%;border:1px solid #e3eae5;border-radius:17px 17px 17px 5px;background:#fff;padding:11px 14px;box-shadow:0 2px 7px #183a2708;color:#25372e}.inbox-message-bubble.is-outgoing{border-color:#087a58;border-radius:17px 17px 5px 17px;background:#087f5b;color:#fff;box-shadow:0 5px 14px #087f5b20}.inbox-message-bubble>p{white-space:pre-wrap;overflow-wrap:anywhere;color:inherit;font-size:13px;font-weight:500;line-height:1.65}.inbox-message-bubble.is-outgoing>p{color:#fff!important}.inbox-message-meta{display:flex;align-items:center;justify-content:flex-end;gap:4px;margin-top:8px;color:#73877d;font-size:9px;font-weight:600}.inbox-message-bubble.is-outgoing .inbox-message-meta{color:#e0fff0!important}.inbox-jump-latest{position:sticky;bottom:8px;z-index:3;display:flex;align-items:center;justify-content:center;gap:7px;width:max-content;max-width:100%;margin:12px auto 2px;border:1px solid #bfe5cf;border-radius:999px;background:#fff;padding:9px 13px;color:#087b55;font-size:11px;font-weight:750;box-shadow:0 8px 22px #12321f18;transition:transform .16s,background .16s}.inbox-jump-latest:hover{transform:translateY(-1px);background:#effaf3}\n.inbox-thread-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:50px 20px;text-align:center}.inbox-thread-empty>strong{margin-top:12px;color:#43564a;font-size:13px}.inbox-thread-empty>p{margin-top:4px;color:#94a098;font-size:11px}
.inbox-composer{flex:none;border-top:1px solid #e5ece7;background:#fff;padding:13px 15px 11px;box-shadow:0 -5px 18px #12321f04}.inbox-composer-box{border:1px solid #dfe8e2;border-radius:14px;background:#fbfdfc;padding:9px 10px 8px;transition:border-color .16s,box-shadow .16s,background .16s}.inbox-composer-box:focus-within{border-color:#72c7a2;background:#fff;box-shadow:0 0 0 3px #0b946012}.inbox-composer-box.is-disabled{background:#f5f7f5}.inbox-composer-box textarea{display:block;width:100%;min-height:49px;max-height:130px;resize:vertical;border:0;background:transparent;padding:3px 4px;color:#24362d;font-size:13px;line-height:1.55;outline:none}.inbox-composer-box textarea::placeholder{color:#9aa69f}.inbox-composer-box textarea:disabled{cursor:not-allowed;color:#8b968f}.inbox-composer-controls{display:flex;align-items:center;justify-content:space-between;gap:10px;border-top:1px solid #edf1ee;padding-top:8px}.inbox-composer-controls>span{color:#99a39d;font-size:9px}.inbox-composer-controls button{display:inline-flex;align-items:center;gap:7px;border-radius:9px;background:#07865f;padding:9px 13px;color:#fff;font-size:11px;font-weight:750;box-shadow:0 3px 8px #087f5b20;transition:background .16s,transform .16s,box-shadow .16s}.inbox-composer-controls button:hover:not(:disabled){transform:translateY(-1px);background:#066e4e;box-shadow:0 5px 12px #087f5b2b}.inbox-composer-controls button:disabled{cursor:not-allowed;background:#a7cdbb;box-shadow:none}.inbox-composer-hint{display:flex;align-items:center;gap:6px;margin:8px 2px 0;color:#89968e;font-size:9px}.inbox-composer-hint.is-warning{color:#a36a17}
.inbox-details-panel{border-left:1px solid #e8eeea;background:#fff}.inbox-details-heading{display:flex;flex:none;align-items:center;justify-content:space-between;gap:10px;border-bottom:1px solid #edf1ee;padding:15px}.inbox-details-heading h3{color:#26372e;font-size:13px;font-weight:750}.inbox-details-heading p{margin-top:4px;color:#8b9890;font-size:10px}.inbox-details-heading-icon{display:grid;width:34px;height:34px;flex:none;place-items:center;border:1px solid #e3eee6;border-radius:10px;background:#f3f9f5;color:#07865f}.inbox-details-scroll{min-height:0;flex:1;overflow-y:auto;padding:13px;scrollbar-width:thin;scrollbar-color:#d2ddd6 transparent}.inbox-detail-card{margin-bottom:12px;border:1px solid #e6ede8;border-radius:12px;background:#fbfdfb;padding:12px}.inbox-agent-card{border-color:#d9eee1;background:linear-gradient(145deg,#f0faf4,#fbfefc)}.inbox-detail-eyebrow{color:#07865f;font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}.inbox-detail-card>strong{display:block;margin-top:6px;color:#26372e;font-size:12px}.inbox-detail-card>p:not(.inbox-detail-eyebrow){margin-top:5px;color:#748178;font-size:10px;line-height:1.5;overflow-wrap:anywhere}.inbox-detail-section{margin:0 0 14px;border-bottom:1px solid #eef2ef;padding:2px 1px 13px}.inbox-detail-section h4{margin-bottom:10px;color:#748178;font-size:9px;font-weight:800;letter-spacing:.09em;text-transform:uppercase}.inbox-customer-identity{display:flex;align-items:center;gap:9px}.inbox-customer-avatar{width:36px;height:36px;border:1px solid #dceee3;background:#edf8f1;color:#087b55}.inbox-customer-identity strong,.inbox-customer-identity span{display:block;overflow-wrap:anywhere}.inbox-customer-identity strong{color:#2c3b32;font-size:11px}.inbox-customer-identity span{margin-top:3px;color:#89958d;font-size:10px}.inbox-customer-status,.inbox-you-label{border-radius:6px;background:#eaf7ef;padding:3px 6px;color:#087b55;font-size:9px;font-weight:750}.inbox-order-count{margin-top:9px;border-top:1px solid #e4eee7;padding-top:8px;color:#087b55;font-size:10px;font-weight:750}.inbox-activity-list{display:flex;flex-direction:column;gap:9px}.inbox-activity-list>div{display:flex;align-items:center;gap:8px}.inbox-activity-avatar{width:27px;height:27px;border:1px solid #e4ece6;background:#f3f7f4;color:#63746a;font-size:8px}.inbox-activity-list strong,.inbox-activity-list small{display:block}.inbox-activity-list strong{color:#536158;font-size:10px}.inbox-activity-list small{margin-top:2px;color:#9aa59e;font-size:9px}.inbox-detail-list{display:flex;flex-direction:column;gap:9px}.inbox-detail-list>div{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}.inbox-detail-list dt{flex:none;color:#96a199;font-size:10px}.inbox-detail-list dd{min-width:0;overflow-wrap:anywhere;text-align:right;color:#4b5c51;font-size:10px;font-weight:650}.inbox-privacy-note{display:flex;gap:7px;border:1px solid #f4e9cb;border-radius:9px;background:#fffbef;padding:9px;color:#96651a;font-size:9px;line-height:1.5}.inbox-team-summary{display:flex;flex-direction:column;align-items:center;margin-bottom:16px;border:1px solid #e8e2f6;border-radius:13px;background:#faf8ff;padding:17px 13px;text-align:center}.inbox-team-summary-icon{display:grid;width:42px;height:42px;place-items:center;border-radius:13px;background:#f0eaff;color:#7546b5}.inbox-team-summary strong{margin-top:10px;color:#3f315c;font-size:12px}.inbox-team-summary p{margin-top:5px;color:#8c829f;font-size:10px;line-height:1.5}.inbox-participant-row{display:flex;align-items:center;gap:8px;margin:8px 0;color:#526158;font-size:11px;font-weight:650}.inbox-you-label{margin-left:auto}.inbox-details-empty{display:flex;flex:1;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center}.inbox-details-empty strong{margin-top:12px;color:#536158;font-size:12px}.inbox-details-empty p{max-width:190px;margin-top:5px;color:#98a39c;font-size:10px;line-height:1.5}
.inbox-welcome-state{display:flex;flex:1;flex-direction:column;align-items:center;justify-content:center;padding:30px;text-align:center}.inbox-welcome-icon{display:grid;width:62px;height:62px;place-items:center;border:1px solid #d8eee1;border-radius:19px;background:#eff9f3;color:#07865f}.inbox-welcome-state h3{margin-top:15px;color:#26372e;font-size:17px;font-weight:750;letter-spacing:-.02em}.inbox-welcome-state p{max-width:350px;margin-top:6px;color:#87948c;font-size:12px;line-height:1.6}.inbox-welcome-state button{display:flex;align-items:center;gap:7px;margin-top:16px;border:1px solid #cce9d8;border-radius:10px;background:#effaf3;padding:9px 13px;color:#087b55;font-size:11px;font-weight:750}.inbox-welcome-state button:hover{background:#e1f6e9}
.inbox-modal-backdrop{position:fixed;inset:0;z-index:100;display:grid;place-items:center;background:#0d2119a6;padding:16px;backdrop-filter:blur(4px)}.inbox-team-modal{width:100%;max-width:480px;border:1px solid #e5ece7;border-radius:20px;background:#fff;padding:22px;box-shadow:0 25px 70px #0b211a40}.inbox-modal-icon{display:grid;width:38px;height:38px;place-items:center;border:1px solid #e6e0f7;border-radius:12px;background:#f5f1ff;color:#7546b5}.inbox-modal-close{display:grid;width:34px;height:34px;place-items:center;border-radius:9px;color:#7e8a82}.inbox-modal-close:hover{background:#f1f5f2}.inbox-modal-cancel,.inbox-modal-submit{display:inline-flex;align-items:center;gap:7px;border-radius:10px;padding:10px 14px;font-size:11px;font-weight:750}.inbox-modal-cancel{border:1px solid #e2e9e4;background:#fff;color:#637168}.inbox-modal-cancel:hover{background:#f7faf8}.inbox-modal-submit{background:#07865f;color:#fff}.inbox-modal-submit:hover:not(:disabled){background:#066e4e}.inbox-modal-submit:disabled{cursor:not-allowed;opacity:.45}
.messaging-workspace button:focus-visible,.messaging-workspace input:focus-visible,.messaging-workspace textarea:focus-visible,.messaging-workspace select:focus-visible{outline:3px solid #10a36b35;outline-offset:2px}
@media(max-width:1399px){.inbox-shell{grid-template-columns:285px minmax(0,1fr)}.inbox-chat-header{padding:12px}.inbox-chat-actions{max-width:260px}}
@media(max-width:1150px){.inbox-shell{grid-template-columns:270px minmax(0,1fr);height:auto;max-height:none;min-height:700px}.inbox-chat-panel{min-height:650px}.inbox-list-panel{grid-row:span 1}.inbox-details-grid{grid-template-columns:repeat(2,minmax(0,1fr));align-content:start;gap:12px}.inbox-detail-section{margin:0}.inbox-privacy-note{align-self:start}}
@media(max-width:760px){.messaging-workspace{padding:10px}.inbox-page-header{align-items:flex-start}.inbox-page-header>div:last-child{width:100%}.inbox-page-header>div:last-child>button,.inbox-page-header>div:last-child>span{flex:1;justify-content:center}.inbox-kpi-card{min-height:120px;padding:12px}.inbox-kpi-value{font-size:23px}.inbox-shell{display:flex;flex-direction:column;min-height:0;height:auto;overflow:visible;border-radius:16px}.inbox-list-panel{max-height:440px;border-right:0;border-bottom:1px solid #e8eeea}.inbox-conversation-scroll{max-height:280px}.inbox-chat-panel{min-height:620px}.inbox-chat-header{align-items:flex-start;flex-direction:column}.inbox-chat-actions{max-width:none;width:100%;justify-content:flex-start}.inbox-message-scroll{padding:14px 12px}.inbox-message-content{max-width:88%}.inbox-composer{padding:10px}.inbox-composer-controls{align-items:flex-end}.inbox-composer-controls>span{max-width:58%;line-height:1.5}.inbox-composer-controls button{padding:9px 10px}.inbox-details-panel{max-height:none}.inbox-details-grid{display:grid;grid-template-columns:1fr}.inbox-detail-section{margin-bottom:13px}.inbox-details-heading{padding:12px}}
@media(prefers-reduced-motion:reduce){.messaging-workspace *{scroll-behavior:auto!important;animation:none!important;transition:none!important}.inbox-primary-action:hover,.inbox-kpi-card:hover{transform:none}}
</style>
