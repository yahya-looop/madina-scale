<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

type Conversation = {
  id:number; type:'website'|'internal'; status:string; customer_name:string|null;
  customer_phone:string|null; participant_names?:string[]; last_message:string|null;
  last_message_at:string|null; unread_count:number;
};
type Message = {id:number;sender_type:string;sender_id:number|null;sender_name:string;message:string;created_at:string;read_at?:string|null;delivered_at?:string|null};
const props=defineProps<{open:boolean;userName?:string}>();
const emit=defineEmits<{close:[]; unreadCount:[value:number] }>();
const conversations=ref<Conversation[]>([]);
const active=ref<Conversation|null>(null);
const messages=ref<Message[]>([]);
const draft=ref('');
const busy=ref(false);
const error=ref('');
const loading=ref(false);
const unreadCount=computed(()=>conversations.value.reduce((n,c)=>n+(c.unread_count||0),0));
let timer:ReturnType<typeof setInterval>|null=null;
const title=(c:Conversation)=>c.type==='website'?(c.customer_name||'Website visitor'):(c.participant_names||[]).filter(n=>n!==props.userName).join(', ')||'Team conversation';

async function csrf(){const r=await fetch('/api/v1/storefront/csrf-token',{credentials:'same-origin'});if(!r.ok)throw new Error('Session expired. Refresh the page.');return (await r.json()).token as string}
async function loadInbox(){
 const r=await fetch('/api/v1/backend/messaging/conversations',{credentials:'same-origin',headers:{Accept:'application/json'}});
 if(!r.ok)throw new Error('Unable to load messages.');conversations.value=(await r.json()).data;
 if(active.value)active.value=conversations.value.find(c=>c.id===active.value?.id)||active.value;emit('unreadCount',conversations.value.reduce((n,c)=>n+(c.unread_count||0),0));
}
async function markRead(){
 if(!active.value)return;
 try{const token=await csrf();await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/read`,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,Accept:'application/json'}})}catch{}
}
async function openConversation(c:Conversation){
 active.value=c;messages.value=[];error.value='';
 const r=await fetch(`/api/v1/backend/messaging/conversations/${c.id}/messages`,{credentials:'same-origin',headers:{Accept:'application/json'}});
 if(!r.ok){error.value='You do not have access to this conversation.';return}
 messages.value=(await r.json()).data;await markRead();await loadInbox();
}
async function send(){
 if(!active.value||!draft.value.trim()||busy.value)return;
 busy.value=true;error.value='';
 try{
  const token=await csrf();
  const r=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/messages`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,Accept:'application/json'},body:JSON.stringify({message:draft.value.trim()})});
  if(!r.ok)throw new Error('Message could not be sent.');
  const payload=await r.json();if(!messages.value.some(m=>m.id===payload.data.id))messages.value.push(payload.data);
  draft.value='';await loadInbox();
 }catch(e:any){error.value=e.message||'Message could not be sent.'}finally{busy.value=false}
}
async function refresh(){
 try{await loadInbox();if(active.value){const r=await fetch(`/api/v1/backend/messaging/conversations/${active.value.id}/messages`,{credentials:'same-origin',headers:{Accept:'application/json'}});if(r.ok)messages.value=(await r.json()).data;await markRead();await loadInbox()}}catch{}
}
watch(()=>props.open,async v=>{
 if(v){loading.value=true;try{await loadInbox();if(!timer)timer=setInterval(()=>void refresh(),3000)}catch(e:any){error.value=e.message||'Unable to load inbox.'}finally{loading.value=false}}
 else{active.value=null;messages.value=[]}
});
onMounted(()=>{void refresh();timer=setInterval(()=>void refresh(),4000)});
onUnmounted(()=>{if(timer)clearInterval(timer)});
</script>
<template>
 <Transition name="chatdock">
  <section v-if="open" class="chatdock" aria-label="Quick messaging">
   <header class="chatdock-head">
    <div><strong>Messages</strong><small>{{unreadCount}} unread · Live inbox</small></div>
    <button class="chatdock-close" @click="emit('close')" aria-label="Close">×</button>
   </header>
   <div class="chatdock-body">
    <aside class="chatdock-list">
     <button v-for="c in conversations" :key="c.id" @click="openConversation(c)" :class="{selected:active?.id===c.id}">
      <span class="kind">{{c.type==='website'?'CUSTOMER':'TEAM'}}</span>
      <strong>{{title(c)}}</strong><small>{{c.last_message||'No messages yet'}}</small>
      <i v-if="c.unread_count">{{c.unread_count}}</i>
     </button>
     <p v-if="!conversations.length&&!loading" class="empty">No conversations yet.</p>
    </aside>
    <main class="chatdock-thread">
     <template v-if="active">
      <div class="thread-title"><strong>{{title(active)}}</strong><small>{{active.type==='website'?'Customer support':'Internal team conversation'}} · #{{active.id}}</small></div>
      <div class="thread-messages">
       <article v-for="m in messages" :key="m.id" :class="{mine:m.sender_type==='staff'}">
        <small>{{m.sender_name}}</small><p>{{m.message}}</p><time>{{new Date(m.created_at).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'})}}<span v-if="m.sender_type==='staff'"> · {{m.read_at?'Seen':m.delivered_at?'Delivered':'Sent'}}</span></time>
       </article>
       <p v-if="!messages.length" class="empty">No messages in this conversation.</p>
      </div>
      <form class="thread-compose" @submit.prevent="send">
       <textarea v-model="draft" rows="2" placeholder="Write a message…" @keydown.enter.exact.prevent="send"></textarea>
       <button :disabled="busy||!draft.trim()">Send</button>
      </form>
     </template>
     <div v-else class="thread-empty"><span>✉</span><strong>Your inbox, right here</strong><p>Select a conversation to reply without leaving the dashboard.</p></div>
    </main>
   </div>
   <footer><a href="/backend/messaging">Open Message Center <span>↗</span></a><button @click="refresh">Refresh</button></footer>
   <p v-if="error" class="chatdock-error">{{error}}</p>
  </section>
 </Transition>
</template>
<style scoped>
.chatdock{position:fixed;z-index:80;right:24px;top:76px;width:min(760px,calc(100vw - 32px));height:min(620px,calc(100dvh - 100px));display:flex;flex-direction:column;background:#fff;border:1px solid #dce6e2;border-radius:18px;box-shadow:0 22px 70px #102b2233;overflow:hidden;color:#172b25}
.chatdock-head{height:66px;flex:none;display:flex;align-items:center;justify-content:space-between;padding:0 18px;background:linear-gradient(115deg,#07543b,#07834c);color:#fff}
.chatdock-head strong,.chatdock-head small{display:block}.chatdock-head small{font-size:11px;opacity:.8;margin-top:3px}.chatdock-close{width:34px;height:34px;border-radius:10px;background:#ffffff20;font-size:24px;line-height:1}
.chatdock-body{display:grid;grid-template-columns:250px minmax(0,1fr);flex:1;min-height:0}.chatdock-list{overflow:auto;border-right:1px solid #e8efeb;background:#fbfdfc}.chatdock-list button{position:relative;display:block;width:100%;padding:13px 14px;text-align:left;border-bottom:1px solid #edf2ef}.chatdock-list button.selected{background:#eaf7ef;border-left:3px solid #07834c;padding-left:11px}.chatdock-list strong,.chatdock-list small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.chatdock-list strong{font-size:13px;margin:4px 28px 3px 0}.chatdock-list small{font-size:11px;color:#77877f}.chatdock-list .kind{font-size:9px;letter-spacing:.1em;color:#07834c;font-weight:800}.chatdock-list i{position:absolute;right:12px;top:28px;border-radius:20px;background:#07834c;color:#fff;font-size:10px;font-style:normal;padding:2px 6px}
.chatdock-thread{display:flex;flex-direction:column;min-width:0;min-height:0;background:#f7faf8}.thread-title{padding:13px 16px;background:#fff;border-bottom:1px solid #e8efeb}.thread-title strong,.thread-title small{display:block}.thread-title strong{font-size:14px}.thread-title small{font-size:10px;color:#7c8d84;margin-top:3px}.thread-messages{flex:1;min-height:0;overflow:auto;padding:14px;display:flex;flex-direction:column;gap:9px}.thread-messages article{align-self:flex-start;max-width:86%;padding:9px 11px;background:#fff;border:1px solid #e5ece8;border-radius:13px 13px 13px 4px;box-shadow:0 2px 4px #102b2208}.thread-messages article.mine{align-self:flex-end;background:#e2f4e9;border-color:#d4ebdc;border-radius:13px 13px 4px 13px}.thread-messages small,.thread-messages time{display:block;font-size:10px;color:#75857d}.thread-messages p{font-size:13px;white-space:pre-wrap;overflow-wrap:anywhere;margin:4px 0;color:#172b25}.thread-messages time{text-align:right}.thread-compose{display:flex;align-items:end;gap:8px;padding:11px;background:#fff;border-top:1px solid #e8efeb}.thread-compose textarea{flex:1;resize:none;border:1px solid #dce7e1;border-radius:10px;padding:9px;font:inherit;font-size:12px;outline:none}.thread-compose button{background:#087b49;color:white;border-radius:10px;padding:10px 14px;font-size:12px;font-weight:700}.thread-compose button:disabled{opacity:.45}
.chatdock footer{display:flex;justify-content:space-between;padding:10px 16px;border-top:1px solid #edf2ef;background:#fff;font-size:11px;color:#718078}.chatdock footer a{color:#087b49;font-weight:800;text-decoration:none}.chatdock footer button{color:#64756c}.empty{padding:22px;text-align:center;font-size:12px;color:#91a098}.thread-empty{margin:auto;text-align:center;padding:20px}.thread-empty span{display:grid;place-items:center;width:48px;height:48px;margin:0 auto 10px;border-radius:14px;background:#e5f5eb;color:#087b49;font-size:22px}.thread-empty strong{font-size:14px}.thread-empty p{font-size:11px;color:#829189;margin-top:5px;max-width:230px}.chatdock-error{padding:7px 14px;background:#fff1f0;color:#b42318;font-size:11px}
.chatdock-enter-active,.chatdock-leave-active{transition:opacity .16s ease,transform .16s ease}.chatdock-enter-from,.chatdock-leave-to{opacity:0;transform:translateY(-8px)}
@media(max-width:640px){.chatdock{right:8px;left:8px;top:64px;width:auto;height:calc(100dvh - 76px)}.chatdock-body{grid-template-columns:115px minmax(0,1fr)}.chatdock-list button{padding:10px 8px}.chatdock-list button.selected{padding-left:5px}.chatdock-list strong{font-size:11px}.chatdock-list small{font-size:10px}.thread-compose{padding:8px}.thread-compose button{padding:9px}}
</style>
