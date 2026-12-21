<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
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
  active.value=item;privileged.value=false;reason.value='';error.value='';messages.value=[];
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
  messages.value=(await response.json()).data;
  if(!privileged.value)await markConversationRead()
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
  if(!selectedRecipient.value||!teamMessage.value.trim())return;
  const token=await csrf();const response=await fetch('/api/v1/backend/messaging/internal',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({recipient_id:Number(selectedRecipient.value),message:teamMessage.value.trim()})});
  if(!response.ok){error.value='Could not start the team conversation.';return}
  const item=(await response.json()).data;showTeamComposer.value=false;await loadInbox();const found=conversations.value.find(c=>c.id===item.id);if(found)await openConversation(found)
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
  if(!active.value||active.value.type!=='website')return;
  const nextStatus=active.value.status==='closed'?'open':'closed';
  const token=await csrf();
  const response=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/status`,{method:'PATCH',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({status:nextStatus})});
  if(!response.ok)throw new Error(await responseError(response,'Could not update conversation status.'));
  const payload=await response.json();active.value={...active.value,...payload.data};
  await loadInbox();
}
async function requestPrivilegedReview(){
  if(!active.value||active.value.type!=='website')return;
  const value=window.prompt('Explain why privileged message access is required (minimum 12 characters):');
  if(!value||value.trim().length<12)return;
  reason.value=value.trim();privileged.value=true;unsubscribeConversation();stopPolling();await loadMessages();
}

function formatDate(value:string|null){return value?new Date(value).toLocaleString():'—'}
onMounted(async()=>{loading.value=true;try{await loadInbox();const id=Number(new URLSearchParams(window.location.search).get('conversation'));if(id){const item=conversations.value.find(c=>c.id===id);if(item)await openConversation(item)}startPolling()}catch(e:any){error.value=e.message||'Unable to load inbox.'}finally{loading.value=false}});
watch(draft,()=>{if(active.value?.type==='website'&&draft.value)onDraftInput();else if(!draft.value){staffTypingActive=false;if(typingDebounce)clearTimeout(typingDebounce);void updateTyping(false)}});
onUnmounted(()=>{stopPolling();unsubscribeConversation();if(typingDebounce)clearTimeout(typingDebounce);void updateTyping(false);if(connection&&connectionHandler)connection.unbind('state_change',connectionHandler)});
</script>

<template>
<ErpLayout>
 <div class="messaging-workspace mx-auto max-w-[1700px] space-y-4 p-3 md:p-5 order-master-page">
  <header class="flex flex-wrap items-end justify-between gap-4">
   <div><div class="flex items-center gap-2 text-xs font-bold uppercase tracking-[.2em] text-emerald-700"><span class="h-2 w-2 rounded-full bg-emerald-500"></span> Communication workspace</div><h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Messaging Center</h1><p class="mt-1 text-sm text-slate-500">Customer support and private team conversations, together.</p></div>
   <div class="flex items-center gap-2"><span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600"><span class="h-2 w-2 rounded-full" :class="connectionState==='live'?'bg-emerald-500':'bg-amber-400'"></span>{{connectionState==='live'?'Live connection':'Polling fallback'}}</span><button @click="createInternal" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800">＋ New team message</button></div>
  </header>
  <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">All conversations</p><p class="mt-1 text-2xl font-bold text-slate-900">{{conversations.length}}</p><p class="mt-1 text-xs text-slate-400">Visible to your permissions</p></div>
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">Website support</p><p class="mt-1 text-2xl font-bold text-slate-900">{{websiteCount}}</p><p class="mt-1 text-xs text-slate-400">Customer conversations</p></div>
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">Team conversations</p><p class="mt-1 text-2xl font-bold text-slate-900">{{internalCount}}</p><p class="mt-1 text-xs text-slate-400">Private staff discussions</p></div>
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">Unread</p><p class="mt-1 text-2xl font-bold text-slate-900">{{unreadCount}}</p><p class="mt-1 text-xs text-slate-400">Unread messages awaiting your reply</p></div>
  </div>
  <p v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">{{error}}</p>
  <div class="grid min-h-[620px] max-h-[calc(100vh-250px)] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm xl:grid-cols-[270px_minmax(360px,1fr)_260px]">
   <aside class="flex min-h-0 flex-col border-b border-slate-200 xl:border-b-0 xl:border-r">
    <div class="border-b border-slate-100 p-4"><div class="flex items-center justify-between"><div class="flex items-center gap-2"><h2 class="font-bold text-slate-900">Inbox</h2><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{visibleConversations.length}}</span></div><button type="button" @click="refreshInbox" :disabled="refreshing" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-[10px] font-semibold text-slate-600 hover:border-emerald-300 hover:text-emerald-700 disabled:cursor-wait disabled:opacity-60">{{refreshing?'Refreshing…':'↻ Refresh'}}</button></div><div class="relative mt-3"><input v-model="search" placeholder="Search people or messages…" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs outline-none focus:border-emerald-500"/><span class="absolute right-3 top-2.5 text-slate-400">⌕</span></div><div class="mt-2 flex items-center justify-between gap-2"><span class="text-[10px] font-medium text-slate-400">{{visibleConversations.length}} conversations</span><label class="flex items-center gap-2 text-[10px] font-semibold text-slate-500">Sort <select v-model="sortMode" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-[10px] text-slate-700 outline-none focus:border-emerald-500"><option value="recent">Most recent</option><option value="unread">Unread first</option><option value="oldest">Oldest first</option></select></label></div><div class="mt-3 flex gap-1 rounded-xl bg-slate-100 p-1"><button v-for="f in ['all','website','internal'] as const" :key="f" @click="filter=f;loadInbox()" class="flex-1 rounded-lg px-2 py-2 text-xs font-semibold capitalize" :class="filter===f?'bg-white text-emerald-800 shadow-sm':'text-slate-500'">{{f}}</button></div><div class="mt-2 flex flex-wrap gap-1.5"><button v-for="status in [{id:'all',label:'All status'},{id:'open',label:'Open'},{id:'unread',label:'Unread'},{id:'unassigned',label:'Unassigned'},{id:'closed',label:'Closed'}] as const" :key="status.id" @click="statusFilter=status.id" class="rounded-full border px-2.5 py-1 text-[10px] font-semibold transition" :class="statusFilter===status.id?'border-emerald-200 bg-emerald-50 text-emerald-800':'border-slate-200 bg-white text-slate-500 hover:border-emerald-200'">{{status.label}}</button></div></div>
    <div class="min-h-0 flex-1 overflow-y-auto">
     <div v-if="loading&&!conversations.length" class="space-y-3 p-4" aria-label="Loading conversations"><div v-for="n in 4" :key="n" class="animate-pulse space-y-2"><div class="h-3 w-2/3 rounded bg-slate-200"></div><div class="h-2.5 w-full rounded bg-slate-100"></div><div class="h-2.5 w-1/2 rounded bg-slate-100"></div></div></div>
     <button v-for="item in visibleConversations" :key="item.id" @click="openConversation(item)" class="w-full border-b border-slate-100 p-4 text-left transition hover:bg-slate-50" :class="active?.id===item.id?'bg-emerald-50/80 border-l-[3px] border-l-emerald-600':''">
      <div class="flex items-center justify-between gap-2"><span class="truncate text-sm font-bold text-slate-800">{{item.type==='internal' ? (item.participant_names||[]).filter(n=>n!==props.user.name).join(', ')||'Team conversation' : item.customer_name||'Website visitor'}}</span><span v-if="item.unread_count>0" class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold text-white">{{item.unread_count}}</span><span class="rounded-full px-2 py-1 text-[9px] font-bold uppercase" :class="item.type==='website'?'bg-blue-50 text-blue-700':'bg-violet-50 text-violet-700'">{{item.type}}</span></div>
      <p v-if="item.customer_phone" class="mt-1 text-[11px] text-slate-500">{{item.customer_phone}}</p><p class="mt-2 truncate text-xs text-slate-500">{{item.last_message||'No messages yet'}}</p><div class="mt-2 flex justify-between text-[10px] text-slate-400"><span>#{{item.id}} · {{item.status}}</span><span>{{formatDate(item.last_message_at)}}</span></div>
     </button>
     <div v-if="!visibleConversations.length&&!loading" class="p-8 text-center"><div class="mx-auto grid h-11 w-11 place-items-center rounded-2xl bg-slate-100 text-lg text-slate-400">⌕</div><p class="mt-3 text-sm font-semibold text-slate-700">{{search||statusFilter!=='all'?'No matching conversations':'Your inbox is clear'}}</p><p class="mt-1 text-xs text-slate-400">Try another filter or refresh the inbox.</p><button class="mt-3 text-xs font-semibold text-emerald-700" @click="search='';statusFilter='all';filter='all';loadInbox()">Clear filters</button></div>
    </div>
   </aside>
   <section class="flex min-h-[560px] min-w-0 flex-col bg-slate-50/60">
    <template v-if="active">
     <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3"><div class="min-w-0"><p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">{{active.type==='website'?'Customer support':'Private team chat'}}</p><h2 class="truncate text-base font-bold text-slate-900">{{active.type==='internal' ? (active.participant_names||[]).filter(n=>n!==props.user.name).join(', ')||'Team conversation' : active.customer_name||'Website visitor'}}</h2><p class="text-[11px] text-slate-500">#{{active.id}} · {{active.status}}<span v-if="active.type==='website'"> · Handling: {{active.assigned_to_name||'Unassigned'}}</span></p></div><div class="flex flex-wrap items-center gap-2"><button v-if="active.type==='website'" @click="assignToMe" :disabled="assigning||active.assigned_to===props.user.id||!!active.assigned_to" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800 disabled:opacity-50">{{assigning?'Assigning…':active.assigned_to===props.user.id?'Assigned to you':active.assigned_to?'Assigned to '+(active.assigned_to_name||'another agent'):'Assign to me'}}</button><button v-if="active.type==='website'" @click="updateConversationStatus" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">{{active.status==='closed'?'Reopen':'Close conversation'}}</button><button v-if="active.type==='website'" @click="requestPrivilegedReview" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Audit review</button></div></header>
     <div class="flex-1 space-y-3 overflow-y-auto p-3 md:p-4"><div v-if="active.type==='website'" class="flex items-center justify-between rounded-xl border border-emerald-100 bg-emerald-50/70 px-3 py-2 text-[11px]"><span class="text-emerald-900">Conversation owner</span><strong class="text-emerald-800">{{active.assigned_to_name||'Not assigned yet'}}</strong></div>
      <div class="mx-auto max-w-md rounded-full bg-white px-4 py-2 text-center text-[10px] text-slate-400 shadow-sm">Conversation started · {{formatDate(active.visitor_first_seen_at||active.last_message_at)}}</div>
      <div v-if="customerTyping && active.type==='website'" class="mb-2 flex items-center gap-2 text-xs font-medium text-emerald-700"><span class="flex gap-1"><i class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-600"></i><i class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-600 [animation-delay:120ms]"></i><i class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-600 [animation-delay:240ms]"></i></span>Customer is typing…</div>
      <div v-for="m in messages" :key="m.id" class="flex" :class="m.sender_type==='staff'?'justify-end':'justify-start'"><div class="max-w-[82%] rounded-2xl px-4 py-3 shadow-sm" :class="m.sender_type==='staff'?'bg-emerald-700 text-white rounded-br-sm':'border border-slate-200 bg-white text-slate-800 rounded-bl-sm'"><p class="mb-1 text-[10px] font-bold opacity-65">{{m.sender_name}}</p><p class="whitespace-pre-wrap break-words text-sm leading-6">{{m.message}}</p><p class="mt-2 text-right text-[10px] opacity-60">{{new Date(m.created_at).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'})}}<span v-if="m.sender_type==='staff'" class="ml-1">· {{m.read_at?'Seen':m.delivered_at?'Delivered':'Sent'}}</span></p></div></div>
      <p v-if="!messages.length" class="py-16 text-center text-sm text-slate-400">No messages in this conversation yet.</p>
     </div>
     <form @submit.prevent="sendMessage" class="border-t border-slate-200 bg-white p-4"><div class="flex items-end gap-2 rounded-2xl border border-slate-200 bg-slate-50 p-2 focus-within:border-emerald-500"><textarea v-model="draft" rows="2" maxlength="5000" :disabled="!canReply" :placeholder="!canReply?(active.status==='closed'?'Reopen this conversation to reply…':`Assigned to ${active.assigned_to_name||'another agent'}`):'Write a secure message…'" class="min-w-0 flex-1 resize-none bg-transparent px-2 py-2 text-sm outline-none disabled:cursor-not-allowed disabled:opacity-50" @keydown.enter.exact.prevent="sendMessage"></textarea><button :disabled="sending||!draft.trim()||!canReply" class="rounded-xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white disabled:opacity-40">Send ↑</button></div><p class="mt-2 text-[10px] text-slate-400">{{!canReply?(active.status==='closed'?'This conversation is closed. Reopen it to continue.':`Only ${active.assigned_to_name||'the assigned agent'} can reply until it is transferred.`):'Messages are encrypted at rest. Do not share passwords or payment credentials.'}}</p></form>
    </template>
    <div v-else class="grid flex-1 place-items-center p-8 text-center"><div><div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-emerald-100 text-emerald-800">✉</div><h3 class="mt-4 text-lg font-bold text-slate-800">Your communication hub</h3><p class="mt-1 max-w-sm text-sm text-slate-500">Choose a conversation from your inbox or start a private team discussion.</p></div></div>
   </section>
   <aside class="border-t border-slate-200 bg-white xl:border-l xl:border-t-0">
    <div class="border-b border-slate-100 p-4"><h3 class="font-bold text-slate-900">Visitor intelligence</h3><p class="mt-1 text-xs text-slate-500">Contact and session details</p></div>
    <div v-if="active?.type==='website'" class="space-y-3 p-3">
     <div class="rounded-xl border border-emerald-100 bg-emerald-50 p-3"><p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Support agent</p><p class="mt-1 text-sm font-bold text-emerald-950">{{active.assigned_to_name||'Awaiting first agent reply'}}</p><p class="mt-1 text-[10px] text-emerald-800">Latest staff reply: {{active.last_staff_sender_name||'No staff reply yet'}}</p></div><div class="rounded-xl border border-slate-200 p-3"><p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Recent staff activity</p><div v-if="active.staff_activity?.length" class="mt-2 space-y-2"><div v-for="(entry,index) in active.staff_activity" :key="`${entry.staff_id}-${entry.sent_at}-${index}`" class="flex items-center justify-between gap-2 text-[11px]"><span class="truncate font-semibold text-slate-700">{{entry.staff_name}}</span><span class="shrink-0 text-slate-400">{{formatDate(entry.sent_at)}}</span></div></div><p v-else class="mt-2 text-[11px] text-slate-400">No staff replies yet.</p></div><div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Customer</p><p class="mt-1 font-semibold text-slate-800">{{active.customer_name||'Unknown visitor'}}</p><p class="mt-1 text-sm text-slate-600">{{active.customer_phone||'Phone not provided'}}</p></div>
     <div v-if="active.customer_match" class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3"><div class="flex items-center justify-between"><p class="text-[10px] font-bold uppercase tracking-wider text-emerald-800">Existing customer matched</p><span class="rounded-full bg-white px-2 py-1 text-[9px] font-bold text-emerald-700">{{active.customer_match.status||'Customer'}}</span></div><p class="mt-2 text-sm font-bold text-slate-900">{{active.customer_match.name}}</p><p class="text-xs text-slate-600">{{active.customer_match.customer_code||'Customer record'}} · {{active.customer_match.phone||'No phone'}}</p><p v-if="active.customer_match.company_name" class="mt-1 text-xs text-slate-600">{{active.customer_match.company_name}}</p><p v-if="active.customer_match.email" class="mt-1 text-xs text-slate-600">{{active.customer_match.email}}</p><p v-if="active.customer_match.address" class="mt-1 text-xs text-slate-600">{{active.customer_match.address}}</p><p class="mt-2 text-xs font-semibold text-emerald-800">{{active.customer_match.orders_count}} previous orders</p></div><div v-else class="rounded-xl border border-slate-200 bg-slate-50 p-3"><p class="text-xs font-semibold text-slate-700">New visitor</p><p class="mt-1 text-[11px] text-slate-500">No matching customer record found for this phone number.</p></div>
     <div class="rounded-xl bg-slate-50 p-3"><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Network</p><p class="mt-2 text-xs text-slate-500">IP address</p><p class="break-all text-sm font-semibold text-slate-800">{{active.visitor_ip||'Not available'}}</p><p class="mt-2 text-xs text-slate-500">Approximate location</p><p class="text-sm text-slate-700">{{[active.visitor_city,active.visitor_region,active.visitor_country].filter(Boolean).join(', ')||'Not resolved — geolocation provider not configured'}}</p><p v-if="active.visitor_isp" class="mt-1 text-xs text-slate-500">{{active.visitor_isp}}</p></div>
     <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Device</p><div class="mt-2 space-y-2 text-sm"><div class="flex justify-between"><span class="text-slate-500">Device</span><span class="font-medium">{{active.visitor_device||'—'}}</span></div><div class="flex justify-between"><span class="text-slate-500">Browser</span><span class="font-medium">{{active.visitor_browser||'—'}}</span></div><div class="flex justify-between"><span class="text-slate-500">OS</span><span class="font-medium">{{active.visitor_os||'—'}}</span></div></div></div>
     <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Activity</p><p class="mt-2 text-xs text-slate-500">First seen</p><p class="text-xs font-medium text-slate-700">{{formatDate(active.visitor_first_seen_at)}}</p><p class="mt-2 text-xs text-slate-500">Last seen</p><p class="text-xs font-medium text-slate-700">{{formatDate(active.visitor_last_seen_at)}}</p></div>
     <p class="rounded-lg border border-amber-100 bg-amber-50 p-2 text-[10px] leading-4 text-amber-800">IP-based location is approximate and appears only when the hosting edge supplies trusted location headers. Exact street addresses are not collected.</p>
    </div>
    <div v-else-if="active" class="p-4 text-sm text-slate-500">Private team conversation. Visitor information is not applicable.</div>
    <div v-else class="p-4 text-sm text-slate-400">Select a website conversation to inspect customer and device details.</div>
   </aside>
  </div>
 </div>
  <div v-if="showTeamComposer" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/40 p-4" @click.self="showTeamComposer=false"><section class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-2xl"><div class="flex items-start justify-between"><div><h2 class="text-lg font-bold text-slate-900">New team message</h2><p class="mt-1 text-xs text-slate-500">Choose a current team member and start a private conversation.</p></div><button class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" @click="showTeamComposer=false">✕</button></div><label class="mt-5 block text-xs font-semibold text-slate-700">Team member</label><select v-model="selectedRecipient" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm outline-none focus:border-emerald-500"><option value="" disabled>Select a team member</option><option v-for="member in staffUsers" :key="member.id" :value="String(member.id)">{{member.name}} · {{member.email||'Staff account'}}</option></select><label class="mt-4 block text-xs font-semibold text-slate-700">First message</label><textarea v-model="teamMessage" rows="4" maxlength="5000" placeholder="Write your message…" class="mt-2 w-full rounded-xl border border-slate-200 p-3 text-sm outline-none focus:border-emerald-500"></textarea><div class="mt-4 flex justify-end gap-2"><button class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600" @click="showTeamComposer=false">Cancel</button><button class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-40" :disabled="!selectedRecipient||!teamMessage.trim()" @click="submitTeamMessage">Start conversation</button></div></section></div>
</ErpLayout>
</template>


<style scoped>
.messaging-workspace{color:#172b25}
.messaging-workspace :deep(button){transition:background-color .16s,border-color .16s,color .16s,box-shadow .16s,transform .16s}
.messaging-workspace :deep(button:focus-visible),.messaging-workspace :deep(input:focus-visible),.messaging-workspace :deep(textarea:focus-visible),.messaging-workspace :deep(select:focus-visible){outline:3px solid #10a36b35;outline-offset:2px}
.messaging-workspace>header{padding:4px 2px 8px}
.messaging-workspace>header h1{letter-spacing:-.04em}
.messaging-workspace>header>div:last-child>span{box-shadow:0 2px 8px #12321f08}
.messaging-workspace>header>div:last-child>button{box-shadow:0 5px 14px #087b4920}
.messaging-workspace>div:nth-of-type(1)>div{border-radius:17px;box-shadow:0 3px 12px #12321f05}
.messaging-workspace>div:nth-of-type(2){height:min(760px,calc(100dvh - 250px));max-height:none;min-height:620px;border-radius:20px;box-shadow:0 12px 35px #12321f0b}
.messaging-workspace>div:nth-of-type(2)>aside:first-child{min-height:0}
.messaging-workspace>div:nth-of-type(2)>section{min-height:0}
.messaging-workspace aside:first-child>div:first-child{position:relative;z-index:3}
.messaging-workspace aside:first-child>div:nth-child(2){overscroll-behavior:contain}
.messaging-workspace section>div.flex-1{overscroll-behavior:contain}
.messaging-workspace aside:last-child{overscroll-behavior:contain}
.messaging-workspace aside:first-child>div:first-child{background:linear-gradient(180deg,#fff,#fbfdfc)}
.messaging-workspace aside:first-child input{transition:border-color .16s,box-shadow .16s}
.messaging-workspace aside:first-child input:focus{box-shadow:0 0 0 3px #0b946015}
.messaging-workspace aside:first-child>div:nth-child(2)>button{min-height:92px}
.messaging-workspace aside:first-child>div:nth-child(2)>button:hover{background:#f4faf6}
.messaging-workspace aside:first-child>div:nth-child(2)>button:focus-visible{position:relative;z-index:1}
.messaging-workspace section>header{position:relative;z-index:1;box-shadow:0 2px 8px #12321f04}
.messaging-workspace section>div.flex-1{scrollbar-width:thin;scrollbar-color:#cbd8d0 transparent}
.messaging-workspace section>div.flex-1>div[class*="rounded-2xl"]{box-shadow:0 2px 8px #12321f05}
.messaging-workspace section form{box-shadow:0 -5px 18px #12321f05}
.messaging-workspace section form textarea{min-height:58px;max-height:150px}
.messaging-workspace aside:last-child{overflow-y:auto;scrollbar-width:thin;scrollbar-color:#cbd8d0 transparent}
.messaging-workspace aside:last-child>div:first-child{position:sticky;top:0;z-index:2;background:#fff}
.messaging-workspace aside:last-child .space-y-3>div{box-shadow:0 2px 8px #12321f04}
@media(max-width:1279px){.messaging-workspace>div:nth-of-type(2){height:auto;max-height:none;min-height:720px}.messaging-workspace aside:first-child{max-height:360px}.messaging-workspace aside:last-child{max-height:420px}}
@media(max-width:767px){.messaging-workspace{padding:10px}.messaging-workspace>div:nth-of-type(1){gap:8px}.messaging-workspace>div:nth-of-type(1)>div{padding:12px}.messaging-workspace>div:nth-of-type(2){display:flex;flex-direction:column;overflow:visible}.messaging-workspace aside:first-child{max-height:330px;border-right:0}.messaging-workspace section{min-height:560px}.messaging-workspace aside:last-child{max-height:none;border-left:0}.messaging-workspace section>header{padding:12px}.messaging-workspace section form{padding:10px}}
</style>
