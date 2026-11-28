<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import { getMessagingEcho } from '@/lib/echo';

type Conversation = {
  id:number; type:'website'|'internal'; status:string; subject:string|null;
  customer_name:string|null; customer_phone:string|null; visitor_ip:string|null;
  visitor_country:string|null; visitor_region:string|null; visitor_city:string|null;
  visitor_isp:string|null; visitor_device:string|null; visitor_browser:string|null;
  visitor_os:string|null; visitor_first_seen_at:string|null; visitor_last_seen_at:string|null;
  last_message:string|null; last_message_at:string|null; messages_count:number;
};
type Message = { id:number; sender_type:string; sender_id:number|null; sender_name:string; message:string; created_at:string };
const conversations=ref<Conversation[]>([]), messages=ref<Message[]>([]);
const active=ref<Conversation|null>(null), filter=ref<'all'|'website'|'internal'>('all');
const search=ref(''), draft=ref(''), loading=ref(false), sending=ref(false), error=ref('');
const reason=ref(''), privileged=ref(false), connectionState=ref('connecting');
let timer:ReturnType<typeof setInterval>|null=null, subscribedId:number|null=null;
let connection:any=null, connectionHandler:(()=>void)|null=null;
const visibleConversations=computed(()=>conversations.value.filter(item=>{
  const q=search.value.trim().toLowerCase();
  return !q || [item.customer_name,item.customer_phone,item.last_message,item.subject,String(item.id)].some(v=>(v||'').toLowerCase().includes(q));
}));
const websiteCount=computed(()=>conversations.value.filter(c=>c.type==='website').length);
const internalCount=computed(()=>conversations.value.filter(c=>c.type==='internal').length);
const unreadCount=computed(()=>0);
const csrf=async()=>{const r=await fetch('/api/v1/storefront/csrf-token',{credentials:'same-origin'});return (await r.json()).token as string};
function stopPolling(){if(timer)clearInterval(timer);timer=null}
function startPolling(){stopPolling();timer=setInterval(async()=>{if(connectionState.value!=='connected'){await loadInbox();if(active.value&&!privileged.value)await loadMessages()}},5000)}
function unsubscribeConversation(){if(subscribedId!==null)getMessagingEcho()?.leave(`messaging.conversation.${subscribedId}`);subscribedId=null}
function subscribeConversation(){
  unsubscribeConversation();const echo=getMessagingEcho();
  if(!active.value||privileged.value||!echo){connectionState.value='polling';startPolling();return}
  subscribedId=active.value.id;
  echo.private(`messaging.conversation.${active.value.id}`).listen('.message.created',(payload:{conversation_id:number;message:Message})=>{
    if(active.value?.id===payload.conversation_id&&!messages.value.some(m=>m.id===payload.message.id)){messages.value.push(payload.message);void loadInbox()}
  });
  connection=echo.connector.pusher.connection;
  connectionHandler=()=>{connectionState.value=connection.state==='connected'?'live':'polling';if(connection.state==='connected')stopPolling();else startPolling()};
  connection.bind('state_change',connectionHandler);connectionHandler();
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
  await loadMessages();subscribeConversation();
}
async function loadMessages(){
  if(!active.value)return;
  const query=privileged.value?`?privileged=1&reason=${encodeURIComponent(reason.value)}`:'';
  const response=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/messages${query}`,{credentials:'same-origin',headers:{Accept:'application/json'}});
  if(!response.ok)throw new Error(response.status===403?'You do not have permission to read this conversation.':'Unable to load messages.');
  messages.value=(await response.json()).data;
}
async function sendMessage(){
  if(!active.value||!draft.value.trim()||sending.value)return;
  sending.value=true;error.value='';
  try{const token=await csrf();const response=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/messages`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({message:draft.value.trim()})});if(!response.ok)throw new Error('Message could not be sent.');const payload=await response.json();if(!messages.value.some(m=>m.id===payload.data.id))messages.value.push(payload.data);draft.value='';await loadInbox()}
  catch(e:any){error.value=e.message||'Message could not be sent.'}finally{sending.value=false}
}
async function requestPrivilegedReview(){
  if(!active.value||active.value.type!=='website')return;
  const value=window.prompt('Explain why privileged message access is required (minimum 12 characters):');
  if(!value||value.trim().length<12)return;
  reason.value=value.trim();privileged.value=true;unsubscribeConversation();stopPolling();await loadMessages();
}
async function createInternal(){
  const recipient=window.prompt('Enter the recipient staff user ID:');if(!recipient||!/^\d+$/.test(recipient))return;
  const message=window.prompt('Write your first message:');if(!message?.trim())return;
  const token=await csrf();const response=await fetch('/api/v1/backend/messaging/internal',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({recipient_id:Number(recipient),message})});
  if(!response.ok){error.value='Could not start internal conversation. Check permissions and recipient ID.';return}
  const item=(await response.json()).data;await loadInbox();const found=conversations.value.find(c=>c.id===item.id);if(found)await openConversation(found)
}
function formatDate(value:string|null){return value?new Date(value).toLocaleString():'—'}
onMounted(async()=>{try{await loadInbox();const id=Number(new URLSearchParams(window.location.search).get('conversation'));if(id){const item=conversations.value.find(c=>c.id===id);if(item)await openConversation(item)}startPolling()}catch(e:any){error.value=e.message||'Unable to load inbox.'}});
onUnmounted(()=>{stopPolling();unsubscribeConversation();if(connection&&connectionHandler)connection.unbind('state_change',connectionHandler)});
</script>

<template>
<ErpLayout>
 <div class="mx-auto max-w-[1700px] space-y-5 p-4 md:p-6">
  <header class="flex flex-wrap items-end justify-between gap-4">
   <div><div class="flex items-center gap-2 text-xs font-bold uppercase tracking-[.2em] text-emerald-700"><span class="h-2 w-2 rounded-full bg-emerald-500"></span> Communication workspace</div><h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Messaging Center</h1><p class="mt-1 text-sm text-slate-500">Customer support and private team conversations, together.</p></div>
   <div class="flex items-center gap-2"><span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600"><span class="h-2 w-2 rounded-full" :class="connectionState==='live'?'bg-emerald-500':'bg-amber-400'"></span>{{connectionState==='live'?'Live connection':'Polling fallback'}}</span><button @click="createInternal" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800">＋ New team message</button></div>
  </header>
  <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">All conversations</p><p class="mt-1 text-2xl font-bold text-slate-900">{{conversations.length}}</p><p class="mt-1 text-xs text-slate-400">Visible to your permissions</p></div>
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">Website support</p><p class="mt-1 text-2xl font-bold text-slate-900">{{websiteCount}}</p><p class="mt-1 text-xs text-slate-400">Customer conversations</p></div>
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">Team conversations</p><p class="mt-1 text-2xl font-bold text-slate-900">{{internalCount}}</p><p class="mt-1 text-xs text-slate-400">Private staff discussions</p></div>
   <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium text-slate-500">Unread</p><p class="mt-1 text-2xl font-bold text-slate-900">{{unreadCount}}</p><p class="mt-1 text-xs text-slate-400">Unread tracking not yet enabled</p></div>
  </div>
  <p v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">{{error}}</p>
  <div class="grid min-h-[720px] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm xl:grid-cols-[300px_minmax(380px,1fr)_290px]">
   <aside class="flex min-h-0 flex-col border-b border-slate-200 xl:border-b-0 xl:border-r">
    <div class="border-b border-slate-100 p-4"><div class="flex items-center justify-between"><h2 class="font-bold text-slate-900">Inbox</h2><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{visibleConversations.length}}</span></div><div class="relative mt-3"><input v-model="search" placeholder="Search people or messages…" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs outline-none focus:border-emerald-500"/><span class="absolute right-3 top-2.5 text-slate-400">⌕</span></div><div class="mt-3 flex gap-1 rounded-xl bg-slate-100 p-1"><button v-for="f in ['all','website','internal'] as const" :key="f" @click="filter=f;loadInbox()" class="flex-1 rounded-lg px-2 py-2 text-xs font-semibold capitalize" :class="filter===f?'bg-white text-emerald-800 shadow-sm':'text-slate-500'">{{f}}</button></div></div>
    <div class="min-h-0 flex-1 overflow-y-auto">
     <button v-for="item in visibleConversations" :key="item.id" @click="openConversation(item)" class="w-full border-b border-slate-100 p-4 text-left transition hover:bg-slate-50" :class="active?.id===item.id?'bg-emerald-50/80 border-l-[3px] border-l-emerald-600':''">
      <div class="flex items-center justify-between gap-2"><span class="truncate text-sm font-bold text-slate-800">{{item.customer_name||item.subject||'Team conversation'}}</span><span class="rounded-full px-2 py-1 text-[9px] font-bold uppercase" :class="item.type==='website'?'bg-blue-50 text-blue-700':'bg-violet-50 text-violet-700'">{{item.type}}</span></div>
      <p v-if="item.customer_phone" class="mt-1 text-[11px] text-slate-500">{{item.customer_phone}}</p><p class="mt-2 truncate text-xs text-slate-500">{{item.last_message||'No messages yet'}}</p><div class="mt-2 flex justify-between text-[10px] text-slate-400"><span>#{{item.id}} · {{item.status}}</span><span>{{formatDate(item.last_message_at)}}</span></div>
     </button>
     <p v-if="!visibleConversations.length" class="p-8 text-center text-sm text-slate-400">No matching conversations.</p>
    </div>
   </aside>
   <section class="flex min-h-[600px] min-w-0 flex-col bg-slate-50/60">
    <template v-if="active">
     <header class="flex items-center justify-between border-b border-slate-200 bg-white p-4"><div class="min-w-0"><p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">{{active.type==='website'?'Customer support':'Private team chat'}}</p><h2 class="truncate text-lg font-bold text-slate-900">{{active.customer_name||active.subject||'Conversation'}}</h2><p class="text-xs text-slate-500">Conversation #{{active.id}} · {{active.status}}</p></div><button v-if="active.type==='website'" @click="requestPrivilegedReview" class="ml-3 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Privileged review</button></header>
     <div class="flex-1 space-y-4 overflow-y-auto p-4 md:p-6">
      <div class="mx-auto max-w-md rounded-full bg-white px-4 py-2 text-center text-[10px] text-slate-400 shadow-sm">Conversation started · {{formatDate(active.visitor_first_seen_at||active.last_message_at)}}</div>
      <div v-for="m in messages" :key="m.id" class="flex" :class="m.sender_type==='staff'?'justify-end':'justify-start'"><div class="max-w-[82%] rounded-2xl px-4 py-3 shadow-sm" :class="m.sender_type==='staff'?'bg-emerald-700 text-white rounded-br-sm':'border border-slate-200 bg-white text-slate-800 rounded-bl-sm'"><p class="mb-1 text-[10px] font-bold opacity-65">{{m.sender_name}}</p><p class="whitespace-pre-wrap break-words text-sm leading-6">{{m.message}}</p><p class="mt-2 text-right text-[10px] opacity-60">{{new Date(m.created_at).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'})}}</p></div></div>
      <p v-if="!messages.length" class="py-16 text-center text-sm text-slate-400">No messages in this conversation yet.</p>
     </div>
     <form @submit.prevent="sendMessage" class="border-t border-slate-200 bg-white p-4"><div class="flex items-end gap-2 rounded-2xl border border-slate-200 bg-slate-50 p-2 focus-within:border-emerald-500"><textarea v-model="draft" rows="2" maxlength="5000" placeholder="Write a secure message…" class="min-w-0 flex-1 resize-none bg-transparent px-2 py-2 text-sm outline-none" @keydown.enter.exact.prevent="sendMessage"></textarea><button :disabled="sending||!draft.trim()" class="rounded-xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white disabled:opacity-40">Send ↑</button></div><p class="mt-2 text-[10px] text-slate-400">Messages are encrypted at rest. Do not share passwords or payment credentials.</p></form>
    </template>
    <div v-else class="grid flex-1 place-items-center p-8 text-center"><div><div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-emerald-100 text-emerald-800">✉</div><h3 class="mt-4 text-lg font-bold text-slate-800">Your communication hub</h3><p class="mt-1 max-w-sm text-sm text-slate-500">Choose a conversation from your inbox or start a private team discussion.</p></div></div>
   </section>
   <aside class="border-t border-slate-200 bg-white xl:border-l xl:border-t-0">
    <div class="border-b border-slate-100 p-4"><h3 class="font-bold text-slate-900">Visitor intelligence</h3><p class="mt-1 text-xs text-slate-500">Contact and session details</p></div>
    <div v-if="active?.type==='website'" class="space-y-4 p-4">
     <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Customer</p><p class="mt-1 font-semibold text-slate-800">{{active.customer_name||'Unknown visitor'}}</p><p class="mt-1 text-sm text-slate-600">{{active.customer_phone||'Phone not provided'}}</p></div>
     <div class="rounded-xl bg-slate-50 p-3"><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Network</p><p class="mt-2 text-xs text-slate-500">IP address</p><p class="break-all text-sm font-semibold text-slate-800">{{active.visitor_ip||'Not available'}}</p><p class="mt-2 text-xs text-slate-500">Approximate location</p><p class="text-sm text-slate-700">{{[active.visitor_city,active.visitor_region,active.visitor_country].filter(Boolean).join(', ')||'Not resolved — geolocation provider not configured'}}</p><p v-if="active.visitor_isp" class="mt-1 text-xs text-slate-500">{{active.visitor_isp}}</p></div>
     <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Device</p><div class="mt-2 space-y-2 text-sm"><div class="flex justify-between"><span class="text-slate-500">Device</span><span class="font-medium">{{active.visitor_device||'—'}}</span></div><div class="flex justify-between"><span class="text-slate-500">Browser</span><span class="font-medium">{{active.visitor_browser||'—'}}</span></div><div class="flex justify-between"><span class="text-slate-500">OS</span><span class="font-medium">{{active.visitor_os||'—'}}</span></div></div></div>
     <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Activity</p><p class="mt-2 text-xs text-slate-500">First seen</p><p class="text-xs font-medium text-slate-700">{{formatDate(active.visitor_first_seen_at)}}</p><p class="mt-2 text-xs text-slate-500">Last seen</p><p class="text-xs font-medium text-slate-700">{{formatDate(active.visitor_last_seen_at)}}</p></div>
     <p class="rounded-lg border border-amber-100 bg-amber-50 p-2 text-[10px] leading-4 text-amber-800">IP geolocation is approximate. Exact street address is not collected. Location fields remain blank until a trusted geolocation provider is configured.</p>
    </div>
    <div v-else-if="active" class="p-4 text-sm text-slate-500">Private team conversation. Visitor information is not applicable.</div>
    <div v-else class="p-4 text-sm text-slate-400">Select a website conversation to inspect customer and device details.</div>
   </aside>
  </div>
 </div>
</ErpLayout>
</template>
