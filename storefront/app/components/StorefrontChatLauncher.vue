<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'
import { useStorefrontCustomer } from '~/composables/useStorefrontCustomer'

type ChatMessage = { id:number; sender_type:string; sender_name:string; message:string; created_at:string; delivered_at?:string|null; read_at?:string|null }
type StartResponse = { data:{ conversation_id:number; customer_name?:string; customer_phone?:string; messages:ChatMessage[] } }
type BroadcastPayload = { conversation_id:number; message_id:number }
const config = useRuntimeConfig()
const isOpen = ref(false)
const loading = ref(false)
const sending = ref(false)
const registering = ref(false)
const error = ref('')
const conversationId = ref<number|null>(null)
const messages = ref<ChatMessage[]>([])
const draft = ref('')
const visitorName = ref('')
const visitorPhone = ref('')
const registered = ref(false)
const { customer } = useStorefrontCustomer()
const { t } = useStorefrontLocale()
let poller: ReturnType<typeof setInterval>|null = null
let echo: ReturnType<typeof import('~/utils/messagingEcho.client').getStorefrontMessagingEcho> = null
let subscribedId: number|null = null
let connectionHandler: (() => void)|null = null
const lastId = computed(() => messages.value.reduce((max, item) => Math.max(max,item.id),0))
const staffTyping = ref(false)
let typingTimer: ReturnType<typeof setTimeout>|null = null
let visitorTypingActive = false
let pendingRequestId: string | null = null
const endpoint = (path:string) => `${config.public.apiBase}/support-chat/${path}`
const phoneValid = computed(() => /^\+?[0-9][0-9\s()-]{7,19}$/.test(visitorPhone.value.trim()))
async function csrf() {
  const result = await $fetch<{token:string}>(`${config.public.apiBase}/csrf-token`, { credentials:'include' })
  return result.token
}
function addMessage(message: ChatMessage) {
  if (!messages.value.some(item => item.id === message.id)) messages.value.push(message)
}
function stopPolling() { if (poller) clearInterval(poller); poller = null }
function startPolling() {
  stopPolling()
  poller = setInterval(() => {
    void poll()
  }, 2000)
}
async function subscribe(token: string) {
  if (!conversationId.value || !customer.value) { startPolling(); return }
  const { getStorefrontMessagingEcho } = await import('~/utils/messagingEcho.client')
  echo = getStorefrontMessagingEcho(token)
  if (!echo) { startPolling(); return }
  subscribedId = conversationId.value
  const channel = echo.private(`messaging.conversation.${subscribedId}`)
  channel.listen('.message.created', (payload: BroadcastPayload) => {
    if (payload.conversation_id === conversationId.value) void poll()
  })
  channel.subscribed(() => stopPolling())
  channel.error(() => startPolling())
  const connection = echo.connector.pusher.connection
  connectionHandler = () => {
    if (connection.state !== 'connected') startPolling()
    else if (channel.subscription?.subscribed) stopPolling()
  }
  connection.bind('state_change', connectionHandler)
  connectionHandler()
}
function unsubscribe() {
  if (subscribedId !== null) echo?.leave(`messaging.conversation.${subscribedId}`)
  if (echo && connectionHandler) echo.connector.pusher.connection.unbind('state_change', connectionHandler)
  subscribedId = null; connectionHandler = null; stopPolling()
}
async function start() {
  loading.value=true; error.value=''
  try {
    const token=await csrf()
    const response=await $fetch<StartResponse>(endpoint('start'), {
      method:'POST', credentials:'include', headers:{'X-CSRF-TOKEN':token},
      body: customer.value ? {} : { name:visitorName.value.trim(), phone:visitorPhone.value.trim() },
    })
    conversationId.value=response.data.conversation_id
    if (response.data.customer_name) visitorName.value=response.data.customer_name
    if (response.data.customer_phone) visitorPhone.value=response.data.customer_phone
    messages.value=response.data.messages
    registered.value=true
    await markRead()
    await subscribe(token)
  } catch (e:any) {
    const payload = e?.data?.errors
    error.value = payload ? (Object.values(payload).flat()[0] as string) : t('Unable to start chat. Please try again.','চ্যাট শুরু করা যাচ্ছে না। আবার চেষ্টা করুন।')
  } finally { loading.value=false; registering.value=false }
}
async function poll() {
  if(!conversationId.value) return
  try {
    const response=await $fetch<{data:ChatMessage[]}>(endpoint(`messages?conversation_id=${conversationId.value}&after=${lastId.value}`),{credentials:'include'})
    response.data.forEach(addMessage)
    const status=await $fetch<{staff_typing:boolean}>(endpoint(`status?conversation_id=${conversationId.value}`),{credentials:'include'})
    staffTyping.value=status.staff_typing
    if(Array.isArray((status as any).read_message_ids)){const readIds=new Set((status as any).read_message_ids);messages.value=messages.value.map(m=>readIds.has(m.id)?{...m,read_at:m.read_at||new Date().toISOString()}:m)}
  } catch { /* retry next interval */ }
}
async function markRead() {
  if(!conversationId.value) return
  try { const token=await csrf(); await $fetch(endpoint('read'),{method:'POST',credentials:'include',headers:{'X-CSRF-TOKEN':token},body:{conversation_id:conversationId.value}}) } catch { /* retried by next poll */ }
}
async function updateTyping(typing:boolean) {
  if(!conversationId.value) return
  try { const token=await csrf(); await $fetch(endpoint('typing'),{method:'POST',credentials:'include',headers:{'X-CSRF-TOKEN':token},body:{conversation_id:conversationId.value,typing}}) } catch { /* best effort presence */ }
}
function onDraftInput() {
  if(!visitorTypingActive){visitorTypingActive=true;void updateTyping(true)}
  if(typingTimer) clearTimeout(typingTimer)
  typingTimer=setTimeout(()=>{visitorTypingActive=false;void updateTyping(false)},1800)
}
async function send() {
  if(!conversationId.value||!draft.value.trim()||sending.value) return
  sending.value=true; error.value=''
  try {
    const token=await csrf()
    const response=await $fetch<{data:ChatMessage}>(endpoint('messages'),{
      method:'POST',credentials:'include',headers:{'X-CSRF-TOKEN':token},
      body:{conversation_id:conversationId.value,message:draft.value.trim(),request_id:pendingRequestId || (pendingRequestId = crypto.randomUUID())},
    })
    addMessage(response.data); draft.value=''; pendingRequestId=null; visitorTypingActive=false; void updateTyping(false)
  } catch { error.value=t('Message could not be sent. Please retry.','মেসেজ পাঠানো যায়নি। আবার চেষ্টা করুন।') }
  finally { sending.value=false }
}
async function toggle() {
  isOpen.value=!isOpen.value
  if (!isOpen.value) return
  if (customer.value) { if (!conversationId.value && !loading.value) await start(); return }
  if (registered.value) { if (!conversationId.value && !loading.value) await start(); return }
}
async function submitRegistration() {
  if (!visitorName.value.trim() || visitorName.value.trim().length < 2 || !phoneValid.value) return
  registering.value=true
  await start()
}
onUnmounted(()=>{unsubscribe();if(typingTimer)clearTimeout(typingTimer);visitorTypingActive=false;void updateTyping(false)})
</script>

<template>
  <div class="chat-launcher">
    <section v-if="isOpen" class="chat-panel" aria-label="MADINA customer live chat">
      <header class="chat-panel__header">
        <span class="chat-panel__avatar"><UiIcon name="headset" :size="22" /></span>
        <div class="min-w-0 flex-1"><strong>{{ t('MADINA Support', 'MADINA সাপোর্ট') }}</strong><small>{{ t('Customer care · We are here to help','কাস্টমার কেয়ার · আমরা সাহায্য করতে প্রস্তুত') }}</small><small v-if="registered && visitorName">{{ visitorName }}</small></div>
        <button type="button" :aria-label="t('Close chat','চ্যাট বন্ধ করুন')" @click="isOpen=false"><UiIcon name="x" :size="18" /></button>
      </header>
      <div class="chat-panel__body">
        <div v-if="loading" class="chat-panel__note">{{ t('Connecting securely…','নিরাপদ সংযোগ তৈরি হচ্ছে…') }}</div>
        <form v-else-if="!customer && !registered && !conversationId" class="chat-registration" @submit.prevent="submitRegistration">
          <div class="chat-welcome-icon"><UiIcon name="message-circle" :size="24"/></div>
          <h3>{{ t('Welcome to MADINA SCALE','MADINA SCALE-এ স্বাগতম') }}</h3>
          <p>{{ t('Please share your details before starting a conversation.','চ্যাট শুরু করার আগে আপনার তথ্য দিন।') }}</p>
          <label>{{ t('Full name','সম্পূর্ণ নাম') }}</label>
          <input v-model="visitorName" autocomplete="name" maxlength="160" required :placeholder="t('Your name','আপনার নাম')"/>
          <label>{{ t('Mobile number','মোবাইল নম্বর') }}</label>
          <input v-model="visitorPhone" autocomplete="tel" inputmode="tel" maxlength="32" required :placeholder="t('+880 1XXXXXXXXX','+880 1XXXXXXXXX')"/>
          <p v-if="error" class="chat-error">{{ error }}</p>
          <button class="chat-start" type="submit" :disabled="registering||visitorName.trim().length<2||!phoneValid">{{ t('Start conversation','কথোপকথন শুরু করুন') }} <UiIcon name="arrow-right" :size="16"/></button>
          <small class="chat-privacy">{{ t('Your details are shared with our support team to assist your request.','আপনার তথ্য কেবল সহায়তার জন্য আমাদের সাপোর্ট টিমের সঙ্গে শেয়ার হবে।') }}</small>
        </form>
        <template v-else>
          <div class="chat-messages" aria-live="polite">
            <div v-for="message in messages" :key="message.id" class="chat-message" :class="message.sender_type==='customer'||message.sender_type==='guest'?'chat-message--mine':''">
              <small>{{ message.sender_name }}</small><p>{{ message.message }}</p><time>{{ new Date(message.created_at).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}) }}<span v-if="message.sender_type==='customer'||message.sender_type==='guest'"> · {{message.read_at ? t('Seen','দেখেছেন') : message.delivered_at ? t('Delivered','পৌঁছেছে') : t('Sent','পাঠানো হয়েছে')}}</span></time>
            </div>
          </div>
          <p v-if="staffTyping" class="chat-typing">{{ t('Support agent is typing','সাপোর্ট এজেন্ট লিখছেন') }}<span>•••</span></p>
          <p v-if="error" class="chat-panel__note chat-error">{{ error }}</p>
          <form class="chat-compose" @submit.prevent="send">
            <textarea v-model="draft" rows="2" maxlength="3000" :placeholder="t('Write your message…','আপনার মেসেজ লিখুন…')" @input="onDraftInput" @keydown.enter.exact.prevent="send" />
            <button type="submit" :disabled="sending||!draft.trim()" :aria-label="t('Send message','মেসেজ পাঠান')"><UiIcon name="send" :size="18" /></button>
          </form>
          <p class="chat-security-note">{{ t('Your conversation is protected with encrypted message storage.','আপনার কথোপকথন এনক্রিপ্টেডভাবে সংরক্ষিত।') }}</p>
        </template>
      </div>
      <footer class="chat-panel__footer">{{ t('MADINA Weighing Solutions · Live Support', 'MADINA Weighing Solutions · লাইভ সাপোর্ট') }}</footer>
    </section>
    <button type="button" class="chat-launcher__button" :aria-expanded="isOpen" @click="toggle">
      <UiIcon :name="isOpen ? 'x' : 'message-circle'" :size="21" />
      <span>{{ isOpen ? t('Close', 'বন্ধ') : t('Live Chat', 'লাইভ চ্যাট') }}</span>
    </button>
  </div>
</template>

<style scoped>
.chat-launcher{position:fixed;right:24px;bottom:max(24px,env(safe-area-inset-bottom));z-index:10001}
.chat-panel{
  position:fixed;right:24px;bottom:92px;top:auto;
  width:min(448px,calc(100vw - 40px));
  height:min(620px,calc(100dvh - 140px));min-height:min(420px,calc(100dvh - 140px));
  display:flex;flex-direction:column;overflow:hidden;
  border:1px solid #dce9e1;border-radius:22px;background:#fff;
  box-shadow:0 24px 70px rgba(11,52,37,.20),0 4px 14px rgba(11,52,37,.08);
  z-index:10000;transform-origin:bottom right;animation:chatPanelIn .2s ease-out;
}
@keyframes chatPanelIn{from{opacity:0;transform:translateY(10px) scale(.985)}to{opacity:1;transform:translateY(0) scale(1)}}
.chat-panel__header{
  flex:none;display:flex;align-items:center;gap:12px;min-height:76px;padding:15px 17px;
  background:linear-gradient(115deg,#064b36 0%,#087b49 58%,#0b8a55 100%);color:#fff;
}
.chat-panel__header strong,.chat-panel__header small{display:block}
.chat-panel__header strong{font-size:14px;font-weight:750;letter-spacing:-.01em}
.chat-panel__header small{font-size:11px;line-height:1.4;opacity:.82;margin-top:4px}
.chat-panel__header button{
  flex:none;display:grid;place-items:center;width:36px;height:36px;border:1px solid #ffffff30;
  border-radius:11px;background:#ffffff16;color:#fff;transition:background .18s ease,transform .18s ease;
}
.chat-panel__header button:hover{background:#ffffff2b;transform:rotate(4deg)}
.chat-panel__avatar,.chat-welcome-icon{display:grid;place-items:center;flex:none;width:44px;height:44px;border-radius:15px;background:#ffffff20}
.chat-panel__body{display:flex;flex:1;min-height:0;flex-direction:column;padding:17px;background:#f7faf8;overflow:hidden}
.chat-panel__note{text-align:center;padding:18px;color:#61746a;font-size:13px}
.chat-registration{
  display:flex;width:100%;max-width:390px;max-height:100%;margin:auto;flex-direction:column;gap:10px;
  overflow-y:auto;padding:5px 2px;overscroll-behavior:contain;
}
.chat-welcome-icon{width:48px;height:48px;border-radius:16px;background:#e5f5ec;color:#087b49;margin:0 auto 3px}
.chat-registration h3{text-align:center;font-weight:780;color:#173c2c;font-size:18px;letter-spacing:-.025em;line-height:1.3}
.chat-registration>p{text-align:center;color:#74837b;font-size:12px;line-height:1.55;margin:0 0 7px}
.chat-registration label{font-size:11px;font-weight:750;color:#355747;margin:2px 0 -4px}
.chat-registration input{
  width:100%;min-height:48px;border:1px solid #dce7e0;border-radius:12px;background:#fff;
  padding:12px 14px;font-size:13px;color:#19392b;outline:none;transition:border-color .18s ease,box-shadow .18s ease;
}
.chat-registration input::placeholder{color:#a0aaa4}
.chat-registration input:focus{border-color:#0a8751;box-shadow:0 0 0 4px rgba(10,135,81,.10)}
.chat-start{
  display:flex;align-items:center;justify-content:center;gap:9px;min-height:49px;
  background:linear-gradient(110deg,#087b49,#0a8c54);color:#fff;border-radius:12px;
  padding:12px 16px;font-size:13px;font-weight:750;margin-top:5px;
  box-shadow:0 5px 12px rgba(8,123,73,.15);transition:transform .18s ease,box-shadow .18s ease,opacity .18s ease;
}
.chat-start:not(:disabled):hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(8,123,73,.22)}
.chat-start:disabled{opacity:.48;cursor:not-allowed;box-shadow:none}
.chat-privacy{font-size:10px;text-align:center;color:#89968f;line-height:1.55;margin-top:3px}
.chat-messages{
  display:flex;flex:1;min-height:0;flex-direction:column;gap:11px;overflow:auto;
  padding:4px 3px 14px;overscroll-behavior:contain;scrollbar-width:thin;scrollbar-color:#cbd9d0 transparent;
}
.chat-message{align-self:flex-start;max-width:86%;padding:11px 13px;border-radius:15px 15px 15px 5px;background:#fff;border:1px solid #e5eee8;color:#172b25;box-shadow:0 2px 7px rgba(11,52,37,.045)}
.chat-message--mine{align-self:flex-end;background:#e4f4eb;border-color:#d5ebdd;border-radius:15px 15px 5px 15px}
.chat-message small,.chat-message time{display:block;font-size:10px;opacity:.66}
.chat-message p{white-space:pre-wrap;overflow-wrap:anywhere;font-size:13px;line-height:1.55;margin:5px 0}
.chat-message time{text-align:right}
.chat-compose{flex:none;display:flex;gap:9px;align-items:end;border:1px solid #dce7e1;border-radius:15px;padding:8px;background:#fff;box-shadow:0 3px 10px rgba(11,52,37,.035)}
.chat-compose:focus-within{border-color:#80b99a;box-shadow:0 0 0 3px rgba(10,135,81,.08)}
.chat-compose textarea{width:100%;min-height:42px;max-height:112px;resize:none;border:0;outline:0;background:transparent;color:#19392b;font:inherit;font-size:13px;line-height:1.5;padding:8px 5px}
.chat-compose textarea::placeholder{color:#9aa69f}
.chat-compose button{flex:none;display:grid;place-items:center;width:40px;height:40px;border-radius:11px;background:#087b49;color:#fff;transition:background .18s ease,transform .18s ease}
.chat-compose button:not(:disabled):hover{background:#05643c;transform:translateY(-1px)}
.chat-compose button:disabled{opacity:.4;cursor:not-allowed}
.chat-security-note{font-size:10px;color:#87958d;text-align:center;line-height:1.45;margin-top:9px}
.chat-error{color:#b42318}
.chat-typing{flex:none;padding:0 8px 8px;color:#148054;font-size:11px}
.chat-typing span{display:inline-block;margin-left:7px;letter-spacing:2px;animation:chatDots 1s infinite}
@keyframes chatDots{50%{opacity:.3}}
.chat-panel__footer{flex:none;border-top:1px solid #edf2ee;padding:11px 12px;text-align:center;color:#84938b;font-size:10px;background:#fff}
.chat-launcher__button{
  position:relative;z-index:10002;
  display:flex;align-items:center;gap:9px;min-height:54px;padding:0 19px;border:1px solid #ffffff35;
  border-radius:999px;background:linear-gradient(120deg,#087b49,#069454);color:#fff;
  font-size:13px;font-weight:750;box-shadow:0 9px 25px rgba(5,103,60,.25);
  transition:transform .18s ease,box-shadow .18s ease;
}
.chat-launcher__button:hover{transform:translateY(-2px);box-shadow:0 13px 30px rgba(5,103,60,.3)}
.chat-launcher__button:focus-visible,.chat-panel button:focus-visible{outline:3px solid #8bd6ad;outline-offset:3px}
@media(max-width:640px){
  .chat-launcher{right:14px;bottom:max(14px,env(safe-area-inset-bottom))}
  .chat-panel{
    left:0;right:0;bottom:0;top:auto;width:100%;
    height: min(760px,100dvh);min-height:0;max-height:100dvh;
    border-radius:22px 22px 0 0;border-left:0;border-right:0;border-bottom:0;
    padding-bottom:env(safe-area-inset-bottom);
    transform-origin:bottom center;
  }
  .chat-panel__header{min-height:72px;padding:12px 15px}
  .chat-panel__body{padding:14px 13px}
  .chat-registration{max-width:440px;gap:10px}
  .chat-registration input{min-height:50px;font-size:16px}
  .chat-start{min-height:50px}
  .chat-compose textarea{font-size:16px}
  .chat-panel__footer{padding:9px 10px}
}
@media(max-width:380px){
  .chat-panel__header{gap:9px;padding:11px 12px}
  .chat-panel__avatar{width:40px;height:40px}
  .chat-panel__body{padding:11px 10px}
  .chat-registration h3{font-size:16px}
  .chat-message{max-width:92%}
}
@media(max-height:560px) and (min-width:641px){
  .chat-panel{height:calc(100dvh - 104px);min-height:360px;bottom:76px}
}
@media(prefers-reduced-motion:reduce){
  .chat-panel,.chat-panel *,.chat-launcher__button{animation:none!important;transition:none!important;scroll-behavior:auto!important}
}
</style>
