<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'
import { useStorefrontCustomer } from '~/composables/useStorefrontCustomer'

type ChatMessage = { id:number; sender_type:string; sender_name:string; message:string; created_at:string; delivered_at?:string|null; read_at?:string|null }
type StartResponse = { data:{ conversation_id:number; customer_name?:string; customer_phone?:string; messages:ChatMessage[] } }
type BroadcastPayload = { conversation_id:number; message:ChatMessage }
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
    if (payload.conversation_id === conversationId.value) addMessage(payload.message)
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
.chat-launcher{position:fixed;right:24px;bottom:24px;z-index:45}.chat-panel{position:fixed;right:24px;top:198px;bottom:24px;width:min(600px,calc(100vw - 48px));height:auto;max-height:none;display:flex;flex-direction:column;border:1px solid #dce9e1;border-radius:18px;background:#fff;box-shadow:0 18px 55px #0b34252a;overflow:hidden;z-index:35}
.chat-panel__header{flex:none;display:flex;align-items:center;gap:12px;padding:13px;background:linear-gradient(120deg,#0b5039,#087b49);color:white}
.chat-panel__header strong,.chat-panel__header small{display:block}.chat-panel__header small{font-size:11px;opacity:.8;margin-top:3px}
.chat-panel__avatar,.chat-welcome-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:14px;background:#ffffff20}
.chat-panel__body{display:flex;flex:1;min-height:0;flex-direction:column;padding:13px;background:#f8fbf9;overflow:hidden}.chat-panel__note{text-align:center;padding:18px;color:#61746a;font-size:13px}
.chat-registration{display:flex;max-height:100%;flex-direction:column;gap:9px;overflow-y:auto}.chat-welcome-icon{background:#e4f5eb;color:#087b49;margin:0 auto 2px}
.chat-registration h3{text-align:center;font-weight:750;color:#173c2c;font-size:17px}.chat-registration>p{text-align:center;color:#6b7c73;font-size:12px;margin-bottom:5px}
.chat-registration label{font-size:11px;font-weight:700;color:#355747}.chat-registration input{width:100%;border:1px solid #d9e5de;border-radius:10px;background:white;padding:11px 12px;font-size:13px;outline:none}.chat-registration input:focus{border-color:#0a8751;box-shadow:0 0 0 3px #0a87511a}
.chat-start{display:flex;align-items:center;justify-content:center;gap:8px;background:#087b49;color:white;border-radius:11px;padding:12px;font-size:13px;font-weight:700;margin-top:4px}.chat-start:disabled{opacity:.45}
.chat-privacy{font-size:10px;text-align:center;color:#87968e;line-height:1.5;margin-top:2px}
.chat-messages{display:flex;flex:1;min-height:0;flex-direction:column;gap:10px;max-height:none;overflow:auto;padding:4px 3px 12px}
.chat-message{align-self:flex-start;max-width:88%;padding:10px 12px;border-radius:14px 14px 14px 4px;background:#fff;border:1px solid #e5eee8;color:#172b25;box-shadow:0 2px 5px #0b34250a}
.chat-message--mine{align-self:flex-end;background:#e1f3e9;border-color:#d4ebdc;border-radius:14px 14px 4px 14px}
.chat-message small,.chat-message time{display:block;font-size:10px;opacity:.65}.chat-message p{white-space:pre-wrap;overflow-wrap:anywhere;font-size:13px;margin:4px 0}.chat-message time{text-align:right}
.chat-compose{display:flex;gap:8px;align-items:end;border:1px solid #dce7e1;border-radius:12px;padding:7px;background:white}
.chat-compose textarea{width:100%;resize:none;border:0;outline:0;background:transparent;font:inherit;font-size:13px}.chat-compose button{flex:none;border-radius:9px;background:#145b43;color:white;padding:9px}.chat-compose button:disabled{opacity:.4}
.chat-security-note{font-size:10px;color:#82928b;margin-top:8px}.chat-error{color:#b42318}
.chat-typing{flex:none;padding:0 8px 7px;color:#148054;font-size:11px}.chat-typing span{display:inline-block;margin-left:7px;letter-spacing:2px;animation:chatDots 1s infinite}@keyframes chatDots{50%{opacity:.3}}
.chat-panel__footer{flex:none;border-top:1px solid #edf2ee;padding:10px;text-align:center;color:#84938b;font-size:10px;background:white}
@media(max-width:768px){.chat-launcher{right:12px;bottom:14px}.chat-panel{right:12px;left:12px;top:140px;bottom:12px;width:auto;height:auto;max-height:none;border-radius:16px}.chat-panel__header{padding:11px}.chat-panel__body{padding:11px}}
@media(max-height:620px){.chat-panel{top:150px;bottom:10px}}
.chat-launcher__button{position:relative;z-index:46}
</style>
