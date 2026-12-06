<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

type Conversation = {
  id:number; type:'website'|'internal'; status:string; customer_name:string|null;
  customer_phone:string|null; participant_names?:string[]; last_message:string|null;
  last_message_at:string|null; unread_count:number; assigned_to:number|null; assigned_to_name:string|null;
};
type Message = {id:number;sender_type:string;sender_id:number|null;sender_name:string;message:string;created_at:string;read_at?:string|null;delivered_at?:string|null};
const props=defineProps<{open:boolean;userName?:string}>();
const emit=defineEmits<{close:[]; unreadCount:[value:number] }>();
const conversations=ref<Conversation[]>([]);
const active=ref<Conversation|null>(null);
const messages=ref<Message[]>([]);
const draft=ref('');
const inboxQuery=ref('');
const typeFilter=ref<'all'|'website'|'internal'>('all');
const refreshing=ref(false);
const busy=ref(false);
const error=ref('');
const loading=ref(false);
const unreadCount=computed(()=>conversations.value.reduce((n,c)=>n+(c.unread_count||0),0));
let timer:ReturnType<typeof setInterval>|null=null;
const title=(c:Conversation)=>c.type==='website'?(c.customer_name||'Website visitor'):(c.participant_names||[]).filter(n=>n!==props.userName).join(', ')||'Team conversation';
const filteredConversations=computed(()=>{const q=inboxQuery.value.trim().toLowerCase();return conversations.value.filter(c=>(typeFilter.value==='all'||c.type===typeFilter.value)&&(!q||title(c).toLowerCase().includes(q)||(c.last_message||'').toLowerCase().includes(q)||(c.customer_phone||'').includes(q)))});

async function csrf(){
 const r=await fetch('/api/v1/storefront/csrf-token',{credentials:'same-origin',headers:{Accept:'application/json'}});
 if(!r.ok)throw new Error(await responseError(r,'Your session expired. Refresh the page.'));
 return (await r.json()).token as string;
}
async function responseError(response:Response,fallback:string):Promise<string>{
 try{
  const payload=await response.clone().json();
  const validation=payload?.errors&&typeof payload.errors==='object'?Object.values(payload.errors).flat().find(v=>typeof v==='string') as string|undefined:undefined;
  if(typeof payload?.message==='string'&&payload.message.trim())return payload.message;
  if(validation)return validation;
 }catch{}
 if(response.status===401||response.status===419)return 'Your session expired. Refresh the page and sign in again.';
 if(response.status===403)return 'You do not have permission to perform this action.';
 if(response.status===409)return 'This conversation changed or is assigned to another agent. Refresh the inbox and check its owner/status.';
 if(response.status===422)return 'The message could not be accepted. Check the message and try again.';
 return `${fallback} (HTTP ${response.status})`;
}
async function loadInbox(){
 const r=await fetch('/api/v1/backend/messaging/conversations',{credentials:'same-origin',headers:{Accept:'application/json'}});
 if(!r.ok)throw new Error('Unable to load messages.');conversations.value=(await r.json()).data;
 if(active.value)active.value=conversations.value.find(c=>c.id===active.value?.id)||active.value;emit('unreadCount',conversations.value.reduce((n,c)=>n+(c.unread_count||0),0));
}
async function markRead(){
 if(!active.value)return;
 try{const token=await csrf();await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/read`,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,Accept:'application/json'}})}catch{}
}
let pendingStaffRequestId:string|null=null;
let pendingStaffMessage:string|null=null;
function newStaffRequestId():string{
 if(typeof crypto!=='undefined'&&'randomUUID'in crypto)return crypto.randomUUID();
 return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{
  const r=Math.random()*16|0;return(c==='x'?r:(r&0x3|0x8)).toString(16);
 });
}
async function openConversation(c:Conversation){
 active.value=c;messages.value=[];error.value='';
 // An idempotency key belongs to exactly one conversation and one message body.
 pendingStaffRequestId=null;pendingStaffMessage=null;
 const r=await fetch(`/api/v1/backend/messaging/conversations/${c.id}/messages`,{credentials:'same-origin',headers:{Accept:'application/json'}});
 if(!r.ok){error.value='You do not have access to this conversation.';return}
 messages.value=(await r.json()).data;await markRead();await loadInbox();
}
async function send(){
 if(!active.value||!draft.value.trim()||busy.value)return;
 if(active.value.type==='website'&&active.value.status==='closed'){error.value='This conversation is closed. Reopen it before replying.';return}
 const conversationId=active.value.id;
 if(!pendingStaffRequestId){
  pendingStaffRequestId=newStaffRequestId();
  pendingStaffMessage=draft.value.trim();
 }
 // Keep the original payload when retrying after a network failure. Reusing
 // an idempotency key with edited text would be an invalid retry.
 const messageText=pendingStaffMessage as string;
 const requestId=pendingStaffRequestId;
 busy.value=true;error.value='';
 try{
  const token=await csrf();
  const r=await fetch(`/api/v1/backend/messaging/conversations/${conversationId}/messages`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({message:messageText,request_id:requestId})});
  if(!r.ok)throw new Error(await responseError(r,'Message could not be sent.'));
  const payload=await r.json();
  if(active.value?.id===conversationId&&!messages.value.some(m=>m.id===payload.data.id))messages.value.push(payload.data);
  if(pendingStaffRequestId===requestId){pendingStaffRequestId=null;pendingStaffMessage=null}
  if(active.value?.id===conversationId&&draft.value.trim()===messageText)draft.value='';
  await loadInbox();
 }catch(e:any){error.value=e.message||'Message could not be sent. Please retry.'}
 finally{busy.value=false}
}
async function assignToMe(){
 if(!active.value||active.value.type!=='website'||active.value.assigned_to||busy.value)return;
 try{
  const token=await csrf();
  const r=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/assign-to-me`,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,Accept:'application/json'}});
  if(!r.ok)throw new Error(await responseError(r,'Could not assign this conversation.'));
  const payload=await r.json();active.value={...active.value,...payload.data};await loadInbox();
 }catch(e:any){error.value=e.message||'Could not assign this conversation.'}
}
async function toggleStatus(){
 if(!active.value||active.value.type!=='website')return;
 try{
  const token=await csrf();const next=active.value.status==='closed'?'open':'closed';
  const r=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/status`,{method:'PATCH',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({status:next})});
  if(!r.ok)throw new Error(await responseError(r,'Could not update conversation status.'));
  const payload=await r.json();active.value={...active.value,...payload.data};await loadInbox();
 }catch(e:any){error.value=e.message||'Could not update conversation status.'}
}
async function refresh(){
 if(refreshing.value)return;refreshing.value=true;
 try{await loadInbox();if(active.value){const r=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/messages`,{credentials:'same-origin',headers:{Accept:'application/json'}});if(r.ok)messages.value=(await r.json()).data;await markRead();await loadInbox()}}catch(e:any){error.value=e.message||'Unable to refresh inbox.'}finally{refreshing.value=false}
}
watch(()=>props.open,async v=>{
 if(v){loading.value=true;try{await loadInbox();if(!timer)timer=setInterval(()=>void refresh(),3000)}catch(e:any){error.value=e.message||'Unable to load inbox.'}finally{loading.value=false}}
 else{if(timer)clearInterval(timer);timer=null;active.value=null;messages.value=[]}
});
onMounted(()=>{if(props.open){void refresh();timer=setInterval(()=>void refresh(),4000)}});
onUnmounted(()=>{if(timer)clearInterval(timer)});
</script>
<template>
 <Transition name="chatdock">
  <section v-if="open" class="chatdock" aria-label="Quick messaging">
   <header class="chatdock-head">
    <div><div class="flex items-center gap-2"><strong>Messages</strong><span class="dock-live"><i></i> Auto-updating</span></div><small>{{unreadCount}} unread · {{conversations.length}} conversations</small></div>
    <button class="chatdock-close" @click="emit('close')" aria-label="Close">×</button>
   </header>
   <div class="chatdock-body">
    <aside class="chatdock-list">
     <div class="inbox-tools"><label><span>⌕</span><input v-model="inboxQuery" placeholder="Search name, phone or message…" aria-label="Search conversations"></label><div class="dock-filters"><button v-for="f in ['all','website','internal'] as const" :key="f" @click="typeFilter=f" :class="{active:typeFilter===f}">{{f==='all'?'All':f==='website'?'Customers':'Team'}}</button></div><small>{{filteredConversations.length}} of {{conversations.length}} conversations</small></div>
     <button v-for="c in filteredConversations" :key="c.id" @click="openConversation(c)" :class="{selected:active?.id===c.id}">
      <span class="kind">{{c.type==='website'?'CUSTOMER':'TEAM'}}</span>
      <strong>{{title(c)}}</strong><small>{{c.last_message||'No messages yet'}}</small><span class="dock-meta"><em>#{{c.id}} · {{c.status}}</em><b v-if="c.last_message_at">{{new Date(c.last_message_at).toLocaleDateString([], {month:'short',day:'numeric'})}}</b></span>
      <i v-if="c.unread_count">{{c.unread_count}}</i>
     </button>
     <div v-if="loading&&!conversations.length" class="dock-skeleton"><i v-for="n in 4" :key="n"></i></div><div v-else-if="!filteredConversations.length" class="empty-state"><span>⌕</span><strong>{{inboxQuery||typeFilter!=='all'?'No matches found':'Inbox is clear'}}</strong><small>Try another search or filter.</small><button v-if="inboxQuery||typeFilter!=='all'" @click="inboxQuery='';typeFilter='all'">Clear filters</button></div>
    </aside>
    <main class="chatdock-thread">
     <template v-if="active">
      <div class="thread-title"><div><strong>{{title(active)}}</strong><small>{{active.type==='website'?'Customer support':'Internal team conversation'}} · #{{active.id}} <span class="thread-status">{{active.status}}</span></small></div><div v-if="active.type==='website'" class="thread-actions"><span class="owner-pill">{{active.status==='closed'?'Closed':active.assigned_to_name?'Assigned · '+active.assigned_to_name:'Unassigned'}}</span><button v-if="!active.assigned_to" type="button" @click="assignToMe">Assign to me</button><button type="button" @click="toggleStatus">{{active.status==='closed'?'Reopen':'Close'}}</button></div></div>
      <div class="thread-messages">
       <div v-if="loading" class="thread-loading">Loading conversation…</div>
       <article v-for="m in messages" :key="m.id" :class="{mine:m.sender_type==='staff'}">
        <small>{{m.sender_name}}</small><p>{{m.message}}</p><time>{{new Date(m.created_at).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'})}}<span v-if="m.sender_type==='staff'"> · {{m.read_at?'Seen':m.delivered_at?'Delivered':'Sent'}}</span></time>
       </article>
       <p v-if="!messages.length" class="empty">No messages in this conversation.</p>
      </div>
      <form class="thread-compose" @submit.prevent="send">
       <textarea v-model="draft" rows="2" :disabled="active.type==='website'&&active.status==='closed'" :placeholder="active.type==='website'&&active.status==='closed'?'Reopen this conversation to reply…':'Write a message…'" @keydown.enter.exact.prevent="send"></textarea>
       <button :disabled="busy||!draft.trim()||(active.type==='website'&&active.status==='closed')">Send</button>
      </form>
     </template>
     <div v-else class="thread-empty"><span>✉</span><strong>Your inbox, right here</strong><p>Select a conversation to reply without leaving the dashboard.</p></div>
    </main>
   </div>
   <footer><a href="/backend/messaging">Open Message Center <span>↗</span></a><button :disabled="refreshing" @click="refresh">{{refreshing?'Refreshing…':'↻ Refresh'}}</button></footer>
   <p v-if="error" class="chatdock-error">{{error}}</p>
  </section>
 </Transition>
</template>
<style scoped>
.chatdock{position:fixed;z-index:1250;right:22px;top:76px;width:min(900px,calc(100vw - 36px));height:min(690px,calc(100dvh - 100px));display:flex;flex-direction:column;background:#fff;border:1px solid #dce7e1;border-radius:22px;box-shadow:0 30px 90px rgba(15,35,27,.26),0 6px 20px rgba(15,35,27,.08);overflow:hidden;color:#172b25}
.chatdock-head{min-height:72px;flex:none;display:flex;align-items:center;justify-content:space-between;padding:0 22px;background:linear-gradient(115deg,#064e38,#07834c);color:#fff}
.chatdock-head strong,.chatdock-head small{display:block}.chatdock-head strong{font-size:15px;letter-spacing:-.02em}.chatdock-head small{font-size:11px;opacity:.78;margin-top:4px}.chatdock-close{width:36px;height:36px;border-radius:11px;background:#ffffff20;font-size:23px;line-height:1;transition:background .15s}.chatdock-close:hover{background:#ffffff35}
.dock-live{display:inline-flex;align-items:center;gap:5px;border:1px solid #ffffff35;border-radius:30px;padding:3px 8px;font-size:9px;font-weight:700}.dock-live i{width:6px;height:6px;border-radius:50%;background:#78f0b0;box-shadow:0 0 0 3px #ffffff20}
.chatdock-body{display:grid;grid-template-columns:290px minmax(0,1fr);flex:1;min-height:0}.chatdock-list{overflow:auto;border-right:1px solid #e8efeb;background:#fbfdfc}.inbox-tools{position:sticky;top:0;z-index:2;padding:15px;background:#fbfdfc;border-bottom:1px solid #e8efeb}.inbox-tools label{height:40px;display:flex;align-items:center;gap:9px;padding:0 12px;border:1px solid #e1e9e4;border-radius:12px;background:#fff;color:#7b8b83;transition:border .15s,box-shadow .15s}.inbox-tools label:focus-within{border-color:#0b9460;box-shadow:0 0 0 3px #0b946015}.inbox-tools input{width:100%;min-width:0;border:0;outline:0;background:transparent;font:inherit;font-size:11px;color:#172b25}.inbox-tools small{display:block;margin-top:9px;color:#8a9991;font-size:10px}.dock-filters{display:flex;gap:4px;margin-top:10px;padding:3px;border-radius:10px;background:#edf3ef}.dock-filters button{flex:1;padding:7px 4px;border-radius:8px;color:#708078;font-size:10px;font-weight:700}.dock-filters button.active{background:#fff;color:#087b49;box-shadow:0 1px 3px #102b2215}
.chatdock-list>button{position:relative;display:block;width:100%;padding:15px 16px;text-align:left;border-bottom:1px solid #edf2ef;transition:background .15s}.chatdock-list>button:hover{background:#f2f8f4}.chatdock-list>button.selected{background:#eaf7ef;border-left:3px solid #07834c;padding-left:13px}.chatdock-list strong,.chatdock-list small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.chatdock-list strong{font-size:13px;margin:5px 34px 4px 0;color:#1d3028}.chatdock-list small{font-size:11px;color:#77877f}.chatdock-list .kind{font-size:9px;letter-spacing:.11em;color:#07834c;font-weight:800}.chatdock-list i{position:absolute;right:14px;top:37px;min-width:19px;text-align:center;border-radius:20px;background:#07834c;color:#fff;font-size:10px;font-style:normal;padding:3px 6px}.dock-meta{display:flex;justify-content:space-between;gap:6px;margin-top:8px;color:#98a49e}.dock-meta em{font-size:9px;font-style:normal;text-transform:capitalize}.dock-meta b{font-size:9px;font-weight:600}
.chatdock-thread{display:flex;flex-direction:column;min-width:0;min-height:0;background:#f6f9f7}.thread-title{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:15px 18px;background:#fff;border-bottom:1px solid #e8efeb}.thread-title strong,.thread-title small{display:block}.thread-title strong{font-size:14px;letter-spacing:-.01em}.thread-title small{font-size:10px;color:#7c8d84;margin-top:4px}.thread-status{display:inline-block;margin-left:5px;padding:2px 7px;border-radius:20px;background:#eef5f0;color:#547263;text-transform:capitalize}.thread-actions{display:flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:flex-end}.thread-actions button{border:1px solid #dce8e1;border-radius:9px;padding:7px 10px;color:#087b49;font-size:10px;font-weight:800;background:#fff;transition:background .15s,border .15s}.thread-actions button:hover{background:#eff8f2;border-color:#b9dfc8}.owner-pill{font-size:9px;color:#63756b;background:#eef5f0;border-radius:20px;padding:6px 9px;white-space:nowrap}
.thread-messages{flex:1;min-height:0;overflow:auto;padding:18px;display:flex;flex-direction:column;gap:11px;scroll-behavior:smooth}.thread-messages article{align-self:flex-start;max-width:82%;padding:11px 13px;background:#fff;border:1px solid #e5ece8;border-radius:15px 15px 15px 5px;box-shadow:0 2px 5px #102b2208}.thread-messages article.mine{align-self:flex-end;background:#e2f4e9;border-color:#d4ebdc;border-radius:15px 15px 5px 15px}.thread-messages small,.thread-messages time{display:block;font-size:10px;color:#75857d}.thread-messages p{font-size:13px;line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere;margin:5px 0;color:#172b25}.thread-messages time{text-align:right}.thread-loading{padding:10px;text-align:center;color:#829189;font-size:11px}
.thread-compose{display:flex;align-items:end;gap:9px;padding:13px 15px;background:#fff;border-top:1px solid #e8efeb}.thread-compose textarea{flex:1;resize:none;border:1px solid #dce7e1;border-radius:12px;padding:11px 12px;font:inherit;font-size:12px;outline:none;transition:border .15s,box-shadow .15s}.thread-compose textarea:focus{border-color:#0b9460;box-shadow:0 0 0 3px #0b946015}.thread-compose button{background:#087b49;color:white;border-radius:11px;padding:11px 17px;font-size:12px;font-weight:800;transition:background .15s}.thread-compose button:hover:not(:disabled){background:#06643d}.thread-compose button:disabled{opacity:.45;cursor:not-allowed}
.chatdock footer{display:flex;justify-content:space-between;padding:11px 17px;border-top:1px solid #edf2ef;background:#fff;font-size:11px;color:#718078}.chatdock footer a{color:#087b49;font-weight:800;text-decoration:none}.chatdock footer a:hover{text-decoration:underline}.chatdock footer button{color:#64756c;font-weight:700}.chatdock footer button:disabled{opacity:.5}.empty{padding:22px;text-align:center;font-size:12px;color:#91a098}.empty-state{display:flex;flex-direction:column;align-items:center;gap:6px;padding:34px 14px;text-align:center}.empty-state>span{display:grid;place-items:center;width:38px;height:38px;border-radius:12px;background:#eaf5ee;color:#087b49;font-size:20px}.empty-state strong{font-size:12px;color:#42564c}.empty-state small{font-size:10px;color:#8a9991}.empty-state button{margin-top:5px;color:#087b49;font-size:10px;font-weight:800}.dock-skeleton{padding:18px}.dock-skeleton i{display:block;height:52px;margin-bottom:12px;border-radius:10px;background:linear-gradient(90deg,#edf2ef,#f8faf9,#edf2ef);background-size:200% 100%;animation:dockshine 1.2s infinite}.thread-empty{margin:auto;text-align:center;padding:24px}.thread-empty span{display:grid;place-items:center;width:54px;height:54px;margin:0 auto 12px;border-radius:17px;background:#e5f5eb;color:#087b49;font-size:23px}.thread-empty strong{font-size:14px}.thread-empty p{font-size:11px;color:#829189;margin-top:5px;max-width:230px;line-height:1.5}.chatdock-error{padding:8px 14px;background:#fff1f0;color:#b42318;font-size:11px}
.chatdock-enter-active,.chatdock-leave-active{transition:opacity .18s ease,transform .18s ease}.chatdock-enter-from,.chatdock-leave-to{opacity:0;transform:translateY(-8px)}
@keyframes dockshine{to{background-position:-200% 0}}
@media(max-width:720px){.chatdock{right:8px;left:8px;top:64px;width:auto;height:calc(100dvh - 76px);border-radius:16px}.chatdock-body{grid-template-columns:minmax(120px,38%) minmax(0,1fr)}.chatdock-list>button{padding:12px 9px}.chatdock-list>button.selected{padding-left:6px}.chatdock-list strong{font-size:11px}.chatdock-list small{font-size:10px}.thread-title{align-items:flex-start;flex-direction:column}.thread-actions{justify-content:flex-start}.thread-messages{padding:11px}.thread-messages article{max-width:94%}.thread-compose{padding:8px}.thread-compose button{padding:10px}.inbox-tools{padding:8px}.inbox-tools label{height:34px}.dock-meta b{display:none}}
@media(max-width:420px){.chatdock-body{grid-template-columns:108px minmax(0,1fr)}.chatdock-list>button{padding:10px 7px}.chatdock-list>button.selected{padding-left:4px}.dock-filters button{font-size:9px}.thread-actions button{padding:6px 7px}}
:global(.dark) .chatdock,:global([data-theme='dark']) .chatdock{background:#111c2b;color:#e7eef7;border-color:#2a394b}
:global(.dark) .chatdock-list,:global([data-theme='dark']) .chatdock-list,:global(.dark) .inbox-tools,:global([data-theme='dark']) .inbox-tools{background:#101a28;border-color:#2a394b}
:global(.dark) .inbox-tools label,:global([data-theme='dark']) .inbox-tools label{background:#172536;border-color:#304154;color:#b7c5d5}
:global(.dark) .inbox-tools input,:global([data-theme='dark']) .inbox-tools input{color:#e7eef7}
:global(.dark) .chatdock-thread,:global([data-theme='dark']) .chatdock-thread{background:#0d1724}
:global(.dark) .thread-title,:global([data-theme='dark']) .thread-title,:global(.dark) .thread-compose,:global([data-theme='dark']) .thread-compose,:global(.dark) .chatdock footer,:global([data-theme='dark']) .chatdock footer{background:#142131;border-color:#2a394b}
:global(.dark) .thread-messages article,:global([data-theme='dark']) .thread-messages article{background:#1a2a3d;border-color:#304154}
:global(.dark) .thread-messages article.mine,:global([data-theme='dark']) .thread-messages article.mine{background:#174331;border-color:#205b43}
:global(.dark) .thread-messages p,:global([data-theme='dark']) .thread-messages p{color:#e7eef7}
:global(.dark) .thread-compose textarea,:global([data-theme='dark']) .thread-compose textarea{background:#0f1b2a;border-color:#304154;color:#e7eef7}
</style>