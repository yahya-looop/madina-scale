<script setup lang="ts">
import { computed, defineComponent, h, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';



const iconPaths: Record<string, string[]> = {
    plus:['M12 5v14','M5 12h14'], close:['m18 6-12 12','m6 6 12 12'],
    search:['m20.5 20.5-4.2-4.2','M18.5 10.5a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z'],
    book:['M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 1 4 17.5z','M4 5.5v12','M8 7h8','M8 11h8'],
    layers:['m12 3 9 5-9 5-9-5 9-5Z','m3 12 9 5 9-5','m3 16 9 5 9-5'],
    clock:['M12 7v5l3 2','M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
    users:['M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2','M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z','M20 8v6','M17 11h6'],
    edit:['m16 4 4 4','M4 20l4-.8L19 8a2.8 2.8 0 0 0-4-4L4 15z','M4 15v5h5'],
    trash:['M3 6h18','M8 6V4h8v2','m19 6-1 14H6L5 6','M10 11v5','M14 11v5'],
    chevron:['m9 18 6-6-6-6'], file:['M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z','M14 2v6h6','M8 13h8','M8 17h6'],
    check:['m5 12 4 4L19 6'], alert:['M12 9v4','M12 17h.01','M10.3 3.9 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z'],
    arrow:['M5 12h14','m13 6 6 6-6 6'], sparkle:['m12 3 1.9 5.8L20 11l-6.1 2.2L12 19l-1.9-5.8L4 11l6.1-2.2L12 3Z'],
};
const GuideIcon = defineComponent({
    name:'GuideIcon', props:{name:{type:String,required:true}},
    setup(iconProps,{attrs}) {
        return () => h('svg',{xmlns:'http://www.w3.org/2000/svg',viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':1.8,'stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true',focusable:'false',...attrs},
            (iconPaths[iconProps.name]??iconPaths.file).map((d,i)=>h('path',{d,key:i})));
    },
});

interface Role { id:number; name:string; slug:string }
interface Block { type:'paragraph'|'heading'|'list'|'step'|'callout'|'quote'; text?:string; items?:string[] }
interface Article { id:number; title:string; slug:string; excerpt:string|null; chapter:string; menu_label:string|null; menu_path:string|null; blocks:Block[]; sort_order:number; estimated_read_minutes:number; status:'draft'|'published'|'archived'; roles:Role[] }
const props = defineProps<{ roles:Role[] }>();
const articles = ref<Article[]>([]);
const loading = ref(true), saving = ref(false), showEditor = ref(false);
const editingId = ref<number|null>(null), error = ref('');
const form = ref({ title:'', slug:'', excerpt:'', chapter:'Getting Started', menu_label:'', menu_path:'', sort_order:0, estimated_read_minutes:3, status:'draft' as 'draft'|'published'|'archived', role_ids:[] as number[], blocks:[{type:'paragraph',text:''}] as Block[] });
const chapters = computed(() => [...new Set(articles.value.map(a => a.chapter))]);
const query = ref('');
const statusFilter = ref<'all'|'published'|'draft'|'archived'>('all');
const filteredArticles = computed(() => articles.value.filter(a => {
    const term = query.value.trim().toLowerCase();
    const matchesTerm = !term || [a.title, a.chapter, a.excerpt, ...a.roles.map(r=>r.name)].filter(Boolean).join(' ').toLowerCase().includes(term);
    return matchesTerm && (statusFilter.value === 'all' || a.status === statusFilter.value);
}));
async function load() {
    loading.value = true;
    error.value = '';
    const endpoints = ['/api/user-guide/manage', '/api/v1/backend/user-guide/manage'];
    try {
        let lastError = 'Unable to load guides.';
        for (const endpoint of endpoints) {
            try {
                const response = await fetch(endpoint, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const contentType = response.headers.get('content-type') || '';
                const payload = contentType.includes('application/json')
                    ? await response.json()
                    : null;
                if (!response.ok) {
                    lastError = payload?.message || `Unable to load guides (HTTP ${response.status}).`;
                    // Try the alternate registered route for missing/incorrect API prefixes.
                    if (response.status === 404 || response.status === 405) continue;
                    throw new Error(lastError);
                }
                if (!Array.isArray(payload?.data)) {
                    throw new Error('The User Guide API returned an unexpected response. Check the backend response.');
                }
                articles.value = payload.data;
                return;
            } catch (requestError: any) {
                lastError = requestError?.message || lastError;
                if (String(lastError).includes('HTTP 404') || String(lastError).includes('HTTP 405')) continue;
                throw requestError;
            }
        }
        throw new Error(lastError);
    } catch (e: any) {
        error.value = e?.message || 'Unable to load guides. Check the Laravel log for the API error.';
    } finally {
        loading.value = false;
    }
}
function blank() { editingId.value=null; form.value={title:'',slug:'',excerpt:'',chapter:'Getting Started',menu_label:'',menu_path:'',sort_order:articles.value.length,estimated_read_minutes:3,status:'draft',role_ids:[],blocks:[{type:'paragraph',text:''}]}; showEditor.value=true; error.value=''; }
function edit(a:Article) { editingId.value=a.id; form.value={title:a.title,slug:a.slug,excerpt:a.excerpt??'',chapter:a.chapter,menu_label:a.menu_label??'',menu_path:a.menu_path??'',sort_order:a.sort_order,estimated_read_minutes:a.estimated_read_minutes,status:a.status,role_ids:a.roles.map(r=>r.id),blocks:JSON.parse(JSON.stringify(a.blocks))}; showEditor.value=true; error.value=''; }
function addBlock(type:Block['type']) { form.value.blocks.push(type==='list'?{type,items:['']}:{type,text:''}); }
function removeBlock(i:number) { if(form.value.blocks.length>1) form.value.blocks.splice(i,1); }
async function save() {
    error.value='';
    if(!form.value.title.trim() || !form.value.role_ids.length) { error.value='Title and at least one target role are required.'; return; }
    saving.value=true;
    try {
        const url=editingId.value?`/api/user-guide/manage/${editingId.value}`:'/api/user-guide/manage';
        const response=await fetch(url,{method:editingId.value?'PUT':'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':(document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content??''},body:JSON.stringify(form.value)});
        const payload=await response.json();
        if(!response.ok) throw new Error(payload.message??'Unable to save guide.');
        showEditor.value=false; await load();
    } catch(e:any) { error.value=e.message; } finally { saving.value=false; }
}
async function remove(a:Article) {
    if(!confirm(`Delete "${a.title}"? This cannot be undone.`)) return;
    const response=await fetch(`/api/user-guide/manage/${a.id}`,{method:'DELETE',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':(document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content??''}});
    if(response.ok) await load(); else error.value='Unable to delete this guide.';
}
onMounted(load);
</script>

<template>
    <Head title="User Guide Management" />
    <ErpLayout>
        <main class="mx-auto w-full max-w-[1580px] space-y-6 p-4 sm:p-6 xl:p-8">
            <header class="relative isolate overflow-hidden rounded-[26px] bg-[#06452f] px-6 py-7 text-white shadow-[0_20px_55px_-30px_rgba(4,75,48,.65)] sm:px-9 sm:py-8">
                <div class="pointer-events-none absolute -right-16 -top-24 -z-10 h-72 w-72 rounded-full border-[42px] border-white/[0.05]"></div>
                <div class="pointer-events-none absolute -bottom-28 right-[20%] -z-10 h-64 w-64 rounded-full bg-emerald-300/10 blur-3xl"></div>
                <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
                    <div class="max-w-3xl">
                        <div class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-[11px] font-bold uppercase tracking-[.14em] !text-emerald-100">
                            <GuideIcon name="sparkle" class="h-4 w-4" /> Developer workspace · Knowledge hub
                        </div>
                        <h1 class="mt-4 text-3xl font-bold tracking-tight !text-white sm:text-[38px]">User Guide Management</h1>
                        <p class="mt-2 max-w-2xl text-sm leading-7 !text-emerald-50/90 sm:text-base">Create clear, role-specific learning guides and publish the right knowledge to the right teams.</p>
                    </div>
                    <button type="button" @click="blank" aria-label="Create lesson" class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-xl border border-white/70 bg-white px-5 py-3 text-sm font-extrabold shadow-lg shadow-black/10 transition hover:-translate-y-0.5 hover:bg-emerald-50 focus:outline-none focus:ring-4 focus:ring-white/30" style="color:#06452f !important;">
                        <GuideIcon name="plus" class="h-4 w-4 shrink-0" style="color:#06452f !important;" />
                        <span class="whitespace-nowrap" style="color:#06452f !important;">Create lesson</span>
                    </button>
                </div>
            </header>

            <div v-if="error" class="flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-400/20 dark:bg-rose-400/5 dark:text-rose-200">
                <GuideIcon name="alert" class="mt-0.5 h-5 w-5 shrink-0" /><span>{{ error }}</span>
            </div>

            <section class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">Total lessons</span><span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="book" class="h-5 w-5"/></span></div>
                    <div class="mt-3 text-3xl font-bold tracking-tight text-slate-950 dark:text-white">{{ articles.length }}</div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">All created learning materials</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">Published</span><span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="check" class="h-5 w-5"/></span></div>
                    <div class="mt-3 text-3xl font-bold tracking-tight text-slate-950 dark:text-white">{{ articles.filter(a=>a.status==='published').length }}</div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Visible to assigned roles</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex items-center justify-between"><span class="text-sm font-medium text-slate-500 dark:text-slate-400">Available roles</span><span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="users" class="h-5 w-5"/></span></div>
                    <div class="mt-3 text-3xl font-bold tracking-tight text-slate-950 dark:text-white">{{ roles.length }}</div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Teams you can target</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="border-b border-slate-100 px-5 py-5 dark:border-slate-800 sm:px-6">
                    <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                        <div>
                            <h2 class="text-lg font-bold text-slate-950 dark:text-white">Lesson library</h2>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Manage content, publishing status and role access from one place.</p>
                        </div>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <label class="relative block sm:w-72">
                                <GuideIcon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"/>
                                <input v-model="query" type="search" placeholder="Search lessons, chapters, roles..." class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:ring-4 focus:ring-emerald-600/10 dark:border-slate-700 dark:bg-slate-800 dark:text-white"/>
                            </label>
                            <select v-model="statusFilter" aria-label="Filter lessons by status" class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                <option value="all">All statuses</option><option value="published">Published</option><option value="draft">Draft</option><option value="archived">Archived</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div v-if="loading" class="flex items-center justify-center gap-3 px-6 py-16 text-sm text-slate-500 dark:text-slate-400">
                    <span class="h-5 w-5 animate-spin rounded-full border-2 border-emerald-700 border-t-transparent"></span> Loading lesson library…
                </div>
                <div v-else-if="!filteredArticles.length" class="flex flex-col items-center px-6 py-14 text-center">
                    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon :name="query || statusFilter!=='all' ? 'search' : 'book'" class="h-6 w-6"/></span>
                    <h3 class="mt-4 text-base font-bold text-slate-900 dark:text-white">{{ articles.length ? 'No lessons match your filters' : 'Your lesson library is empty' }}</h3>
                    <p class="mt-1 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">{{ articles.length ? 'Try another search term or choose a different status.' : 'Create your first lesson to start building role-specific training for your team.' }}</p>
                    <button v-if="!articles.length" type="button" @click="blank" class="mt-5 inline-flex items-center gap-2 rounded-xl bg-[#075b3d] px-4 py-2.5 text-sm font-bold !text-white hover:bg-[#06472f]"><GuideIcon name="plus" class="h-4 w-4"/> Create first lesson</button>
                    <button v-else type="button" @click="query='';statusFilter='all'" class="mt-4 text-sm font-semibold text-emerald-800 hover:underline dark:text-emerald-300">Clear filters</button>
                </div>
                <div v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                    <article v-for="a in filteredArticles" :key="a.id" class="flex flex-col gap-4 px-5 py-5 transition hover:bg-slate-50/70 dark:hover:bg-slate-800/30 sm:flex-row sm:items-center sm:px-6">
                        <div class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="file" class="h-5 w-5"/></div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ a.title }}</h3>
                                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide" :class="a.status==='published'?'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300':a.status==='archived'?'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300':'bg-amber-50 text-amber-800 dark:bg-amber-400/10 dark:text-amber-300'">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ a.status }}
                                </span>
                            </div>
                            <p v-if="a.excerpt" class="mt-1 line-clamp-1 text-xs text-slate-500 dark:text-slate-400">{{ a.excerpt }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                                <span class="inline-flex items-center gap-1"><GuideIcon name="layers" class="h-3.5 w-3.5"/>{{ a.chapter }}</span>
                                <span class="inline-flex items-center gap-1"><GuideIcon name="users" class="h-3.5 w-3.5"/>{{ a.roles.map(r=>r.name).join(', ') || 'No roles assigned' }}</span>
                                <span class="inline-flex items-center gap-1"><GuideIcon name="clock" class="h-3.5 w-3.5"/>{{ a.estimated_read_minutes }} min</span>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2 sm:justify-end">
                            <button type="button" @click="edit(a)" class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-emerald-400/10"><GuideIcon name="edit" class="h-3.5 w-3.5"/> Edit</button>
                            <button type="button" @click="remove(a)" class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-50 dark:border-rose-400/20 dark:bg-slate-900 dark:text-rose-300"><GuideIcon name="trash" class="h-3.5 w-3.5"/> Delete</button>
                        </div>
                    </article>
                </div>
                <footer v-if="!loading && articles.length" class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-5 py-3 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-800/30 dark:text-slate-400">
                    <span>Showing {{ filteredArticles.length }} of {{ articles.length }} lessons</span>
                    <span>Changes are saved to the User Guide library</span>
                </footer>
            </section>

            <!-- Editor modal: redesigned but retains all existing fields and actions -->
            <div v-if="showEditor" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/65 p-3 backdrop-blur-sm sm:p-6" @click.self="showEditor=false">
                <section class="my-auto w-full max-w-5xl overflow-hidden rounded-[22px] border border-white/10 bg-white shadow-[0_30px_100px_-30px_rgba(0,0,0,.55)] dark:bg-slate-900">
                    <header class="relative isolate overflow-hidden bg-[#06452f] px-5 py-5 text-white sm:px-7">
                        <div class="pointer-events-none absolute -right-10 -top-20 -z-10 h-48 w-48 rounded-full border-[28px] border-white/[0.06]"></div>
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <div class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[.15em] !text-emerald-100"><GuideIcon name="book" class="h-4 w-4"/> Knowledge hub editor</div>
                                <h2 class="mt-2 text-xl font-bold !text-white sm:text-2xl">{{ editingId?'Edit lesson':'Create a new lesson' }}</h2>
                                <p class="mt-1 text-xs !text-emerald-50/85">Build a clear guide and choose which roles can access it.</p>
                            </div>
                            <button type="button" @click="showEditor=false" aria-label="Close editor" class="rounded-xl border border-white/20 bg-white/10 p-2.5 !text-white transition hover:bg-white/20"><GuideIcon name="close" class="h-5 w-5"/></button>
                        </div>
                    </header>
                    <div class="max-h-[72vh] space-y-6 overflow-y-auto bg-slate-50/70 p-4 dark:bg-slate-950/40 sm:p-6">
                        <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5">
                            <div class="mb-4 flex items-center gap-2"><span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="file" class="h-4 w-4"/></span><div><h3 class="text-sm font-bold text-slate-900 dark:text-white">Lesson information</h3><p class="text-[11px] text-slate-500 dark:text-slate-400">Set a title and organize the guide.</p></div></div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label class="sm:col-span-2 text-xs font-semibold text-slate-700 dark:text-slate-200">Lesson title <span class="text-rose-500">*</span><input v-model="form.title" class="mt-1.5 h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-normal text-slate-800 outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="e.g. How to manage sales orders"/></label>
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Chapter<input v-model="form.chapter" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-normal dark:border-slate-700 dark:bg-slate-800 dark:text-white"/></label>
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Slug <span class="font-normal text-slate-400">(optional)</span><input v-model="form.slug" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-normal dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="auto-generated-if-empty"/></label>
                                <label class="sm:col-span-2 text-xs font-semibold text-slate-700 dark:text-slate-200">Short description<textarea v-model="form.excerpt" rows="2" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="What will the learner understand after this lesson?"></textarea></label>
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Related menu<input v-model="form.menu_label" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-normal dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="Sales Orders"/></label>
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Menu URL<input v-model="form.menu_path" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-normal dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="/backend/orders"/></label>
                            </div>
                        </section>
                        <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5">
                            <div class="mb-4 flex items-center gap-2"><span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="users" class="h-4 w-4"/></span><div><h3 class="text-sm font-bold text-slate-900 dark:text-white">Audience & access</h3><p class="text-[11px] text-slate-500 dark:text-slate-400">Select one or more roles allowed to read this lesson.</p></div></div>
                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                <label v-for="role in roles" :key="role.id" class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-3 text-sm transition" :class="form.role_ids.includes(role.id)?'border-emerald-300 bg-emerald-50/70 text-emerald-950 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-100':'border-slate-200 text-slate-600 hover:border-emerald-200 dark:border-slate-700 dark:text-slate-300'">
                                    <input v-model="form.role_ids" type="checkbox" :value="role.id" class="h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"/>
                                    <span class="font-medium">{{ role.name }}</span>
                                    <GuideIcon v-if="form.role_ids.includes(role.id)" name="check" class="ml-auto h-4 w-4 text-emerald-700 dark:text-emerald-300"/>
                                </label>
                            </div>
                            <p v-if="!form.role_ids.length" class="mt-3 text-xs font-medium text-amber-700 dark:text-amber-300">Select at least one role before saving.</p>
                        </section>
                        <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5">
                            <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div class="flex items-center gap-2"><span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="layers" class="h-4 w-4"/></span><div><h3 class="text-sm font-bold text-slate-900 dark:text-white">Lesson content</h3><p class="text-[11px] text-slate-500 dark:text-slate-400">Arrange the explanation into easy-to-follow blocks.</p></div></div>
                                <div class="flex flex-wrap gap-1.5">
                                    <button v-for="type in (['paragraph','heading','list','step','callout','quote'] as const)" :key="type" type="button" @click="addBlock(type)" class="rounded-lg border border-emerald-200 bg-emerald-50/60 px-2.5 py-2 text-[11px] font-bold capitalize text-emerald-900 transition hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-emerald-400/5 dark:text-emerald-200">+ {{ type }}</button>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <div v-for="(block,i) in form.blocks" :key="i" class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/50">
                                    <div class="mb-2 flex items-center justify-between"><span class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-emerald-900 dark:text-emerald-300"><span class="grid h-6 w-6 place-items-center rounded-md bg-white text-[10px] text-slate-500 dark:bg-slate-700">{{ i+1 }}</span>{{ block.type }}</span><button type="button" @click="removeBlock(i)" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-400/10"><GuideIcon name="trash" class="h-3.5 w-3.5"/> Remove</button></div>
                                    <textarea v-if="block.type!=='list'" v-model="block.text" rows="3" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 dark:border-slate-700 dark:bg-slate-900 dark:text-white" :placeholder="block.type==='heading'?'Write a section heading…':'Write lesson content…'"></textarea>
                                    <div v-else class="space-y-2">
                                        <div v-for="(item,j) in block.items" :key="j" class="flex gap-2"><input v-model="block.items![j]" class="h-10 min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white" placeholder="List item"/><button type="button" @click="block.items!.splice(j,1)" aria-label="Remove list item" class="rounded-lg px-3 text-rose-600 hover:bg-rose-50">×</button></div>
                                        <button type="button" @click="block.items!.push('')" class="text-xs font-bold text-emerald-800 hover:underline dark:text-emerald-300">+ Add list item</button>
                                    </div>
                                </div>
                            </div>
                        </section>
                        <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5">
                            <div class="mb-4 flex items-center gap-2"><span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="check" class="h-4 w-4"/></span><div><h3 class="text-sm font-bold text-slate-900 dark:text-white">Publishing settings</h3><p class="text-[11px] text-slate-500 dark:text-slate-400">Control visibility and reading details.</p></div></div>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Status<select v-model="form.status" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select></label>
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Sort order<input v-model.number="form.sort_order" type="number" min="0" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"/></label>
                                <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">Read time (minutes)<input v-model.number="form.estimated_read_minutes" type="number" min="1" max="120" class="mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"/></label>
                            </div>
                        </section>
                    </div>
                    <footer class="flex flex-col-reverse justify-between gap-3 border-t border-slate-100 bg-white px-5 py-4 dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:px-7">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Required: lesson title and at least one target role.</p>
                        <div class="flex justify-end gap-2"><button type="button" @click="showEditor=false" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Cancel</button><button type="button" :disabled="saving" @click="save" class="inline-flex min-w-32 items-center justify-center gap-2 rounded-xl bg-[#075b3d] px-5 py-2.5 text-sm font-bold !text-white shadow-sm transition hover:bg-[#06472f] disabled:cursor-not-allowed disabled:opacity-50"><span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent"></span><GuideIcon v-else name="check" class="h-4 w-4"/>{{ saving?'Saving…':'Save lesson' }}</button></div>
                    </footer>
                </section>
            </div>
        </main>
    </ErpLayout>
</template>
