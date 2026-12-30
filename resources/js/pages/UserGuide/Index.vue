<script setup lang="ts">
import { computed, defineComponent, h, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';

interface GuideBlock {
    type: 'paragraph' | 'heading' | 'list' | 'step' | 'callout' | 'quote' | string;
    text?: string;
    items?: string[];
}
interface GuideArticle {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    chapter: string;
    menu_label: string | null;
    menu_path: string | null;
    blocks: GuideBlock[];
    estimated_read_minutes: number;
    roles: { id: number; name: string }[];
}
const props = defineProps<{
    articles: GuideArticle[];
    userRoles: { id: number; name: string }[];
    isDeveloper: boolean;
}>();

/* Local SVG icon set: no external icon registry or runtime icon dependency. */
const iconPaths: Record<string, string[]> = {
    help: ['M9.1 9a3 3 0 1 1 5.8 1c-.9 1.1-2.9 1.6-2.9 3.5', 'M12 17.5h.01', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z'],
    search: ['m20.5 20.5-4.2-4.2', 'M18.5 10.5a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z'],
    close: ['m18 6-12 12', 'm6 6 12 12'],
    book: ['M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 1 4 17.5z', 'M4 5.5v12', 'M8 7h8', 'M8 11h8'],
    layers: ['m12 3 9 5-9 5-9-5 9-5Z', 'm3 12 9 5 9-5', 'm3 16 9 5 9-5'],
    clock: ['M12 7v5l3 2', 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
    arrow: ['M5 12h14', 'm13 6 6 6-6 6'],
    external: ['M14 4h6v6', 'm20 4-10 10', 'M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5'],
    check: ['m5 12 4 4L19 6'],
    list: ['M9 6h11', 'M9 12h11', 'M9 18h11', 'M4 6h.01', 'M4 12h.01', 'M4 18h.01'],
    bulb: ['M9 18h6', 'M10 22h4', 'M8.5 14.5a7 7 0 1 1 7 0c-.8.5-1.5 1.5-1.5 3.5h-4c0-2-.7-3-1.5-3.5Z'],
    file: ['M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z', 'M14 2v6h6', 'M8 13h8', 'M8 17h6'],
    shield: ['M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z', 'm9 12 2 2 4-4'],
    spark: ['m12 3 1.9 5.8L20 11l-6.1 2.2L12 19l-1.9-5.8L4 11l6.1-2.2L12 3Z', 'm19 14 1.1 2.9L23 18l-2.9 1.1L19 22l-1.1-2.9L15 18l2.9-1.1L19 14Z'],
    menu: ['M4 6h16', 'M4 12h16', 'M4 18h16'],
};
const GuideIcon = defineComponent({
    name: 'GuideIcon',
    props: { name: { type: String, required: true } },
    setup(iconProps, { attrs }) {
        return () => h('svg', {
            xmlns: 'http://www.w3.org/2000/svg',
            viewBox: '0 0 24 24',
            fill: 'none',
            stroke: 'currentColor',
            'stroke-width': 1.8,
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round',
            'aria-hidden': 'true',
            focusable: 'false',
            ...attrs,
        }, (iconPaths[iconProps.name] ?? iconPaths.help).map((d, i) => h('path', { d, key: i })));
    },
});

const query = ref('');
const activeId = ref<number | null>(props.articles[0]?.id ?? null);
const openChapters = ref<string[]>([]);
const filteredArticles = computed(() => {
    const term = query.value.trim().toLocaleLowerCase();
    if (!term) return props.articles;
    return props.articles.filter(article => [
        article.title, article.excerpt, article.chapter, article.menu_label,
        ...article.blocks.flatMap(block => [block.text, ...(block.items ?? [])]),
    ].filter(Boolean).join(' ').toLocaleLowerCase().includes(term));
});
const groupedArticles = computed(() => {
    const groups = new Map<string, GuideArticle[]>();
    filteredArticles.value.forEach(article => {
        const chapter = article.chapter?.trim() || 'Getting started';
        groups.set(chapter, [...(groups.get(chapter) ?? []), article]);
    });
    return [...groups.entries()].map(([name, articles]) => ({ name, articles }));
});
const activeArticle = computed(() => filteredArticles.value.find(article => article.id === activeId.value) ?? filteredArticles.value[0] ?? null);
const totalMinutes = computed(() => props.articles.reduce((total, article) => total + (article.estimated_read_minutes || 0), 0));
const totalChapters = computed(() => new Set(props.articles.map(article => article.chapter || 'Getting started')).size);
watch(filteredArticles, articles => {
    if (!articles.some(article => article.id === activeId.value)) activeId.value = articles[0]?.id ?? null;
});
watch(groupedArticles, groups => {
    openChapters.value = [...new Set([...openChapters.value, ...groups.map(group => group.name)])];
}, { immediate: true });
function toggleChapter(name: string) {
    openChapters.value = openChapters.value.includes(name)
        ? openChapters.value.filter(chapter => chapter !== name)
        : [...openChapters.value, name];
}
function clearSearch() {
    query.value = '';
}
</script>

<template>
    <Head title="User Guide" />
    <ErpLayout>
        <main class="mx-auto w-full max-w-[1580px] space-y-6 p-4 sm:p-6 xl:p-8">
            <!-- New white + deep-green masthead -->
            <header class="overflow-hidden rounded-[26px] border border-emerald-900/10 bg-white shadow-[0_12px_38px_-28px_rgba(5,70,48,.45)] dark:border-emerald-300/10 dark:bg-slate-900">
                <div class="relative isolate overflow-hidden bg-[#06452f] px-6 py-7 text-white sm:px-9 sm:py-8">
                    <div class="pointer-events-none absolute -right-16 -top-24 -z-10 h-72 w-72 rounded-full border-[42px] border-white/[0.045]"></div>
                    <div class="pointer-events-none absolute -bottom-28 right-[23%] -z-10 h-64 w-64 rounded-full bg-emerald-300/10 blur-3xl"></div>
                    <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
                        <div class="max-w-3xl">
                            <div class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-[11px] font-bold uppercase tracking-[.14em] text-emerald-100">
                                <GuideIcon name="book" class="h-4 w-4" />
                                Madina Scale · Knowledge Hub
                            </div>
                            <h1 class="mt-4 text-3xl font-bold tracking-tight !text-white sm:text-[38px]">Learn your workspace.</h1>
                            <p class="mt-2 max-w-2xl text-sm leading-7 !text-emerald-50/90 sm:text-base">
                                আপনার কাজের প্রতিটি ধাপ বুঝুন, প্রয়োজনীয় workflow শিখুন এবং আত্মবিশ্বাসের সঙ্গে Madina Scale ব্যবহার করুন।
                            </p>
                            <div class="mt-5 flex flex-wrap items-center gap-2">
                                <span class="text-xs font-medium !text-emerald-100/80">Guides for your role</span>
                                <span v-for="role in userRoles" :key="role.id" class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold !text-white">{{ role.name }}</span>
                                <span v-if="!userRoles.length" class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs !text-white">Workspace learning</span>
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-2 sm:min-w-[330px] sm:gap-3">
                            <div class="rounded-2xl border border-white/15 bg-white/10 px-3 py-4 text-center backdrop-blur-sm">
                                <div class="text-2xl font-bold !text-white sm:text-3xl">{{ articles.length }}</div>
                                <div class="mt-1 text-[10px] font-semibold !text-emerald-100/85 sm:text-xs">Lessons</div>
                            </div>
                            <div class="rounded-2xl border border-white/15 bg-white/10 px-3 py-4 text-center backdrop-blur-sm">
                                <div class="text-2xl font-bold !text-white sm:text-3xl">{{ totalChapters }}</div>
                                <div class="mt-1 text-[10px] font-semibold !text-emerald-100/85 sm:text-xs">Chapters</div>
                            </div>
                            <div class="rounded-2xl border border-white/15 bg-white/10 px-3 py-4 text-center backdrop-blur-sm">
                                <div class="text-2xl font-bold !text-white sm:text-3xl">{{ totalMinutes }}</div>
                                <div class="mt-1 text-[10px] font-semibold !text-emerald-100/85 sm:text-xs">Minutes</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 bg-white px-6 py-3.5 dark:bg-slate-900 sm:px-9">
                    <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        Role-based learning library
                    </div>
                    <div class="flex items-center gap-2 text-xs font-medium text-emerald-800 dark:text-emerald-300">
                        <GuideIcon name="shield" class="h-4 w-4" />
                        Only your assigned guides are shown
                    </div>
                </div>
            </header>

            <section class="grid min-w-0 items-start gap-5 xl:grid-cols-[350px_minmax(0,1fr)]">
                <!-- White navigation panel -->
                <aside class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_8px_30px_-24px_rgba(15,23,42,.35)] dark:border-slate-700 dark:bg-slate-900 xl:sticky xl:top-5">
                    <div class="border-b border-slate-100 px-5 pb-4 pt-5 dark:border-slate-800">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base font-bold text-slate-900 dark:text-white">Learning library</h2>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Choose a topic to get started</p>
                            </div>
                            <span class="rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-bold text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300">{{ filteredArticles.length }} items</span>
                        </div>
                        <label class="relative mt-4 block">
                            <GuideIcon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-[17px] w-[17px] -translate-y-1/2 text-slate-400" />
                            <input v-model="query" type="search" placeholder="Search lessons or workflows..." aria-label="Search lessons" class="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 pl-10 pr-10 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:ring-4 focus:ring-emerald-600/10 dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:focus:bg-slate-800" />
                            <button v-if="query" type="button" @click="clearSearch" aria-label="Clear search" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-700">
                                <GuideIcon name="close" class="h-4 w-4" />
                            </button>
                        </label>
                    </div>
                    <nav class="max-h-[66vh] space-y-2 overflow-y-auto p-3" aria-label="Learning chapters">
                        <section v-for="group in groupedArticles" :key="group.name" class="rounded-xl">
                            <button type="button" @click="toggleChapter(group.name)" class="flex w-full items-center justify-between rounded-xl px-3 py-3 text-left transition hover:bg-emerald-50/70 dark:hover:bg-emerald-400/5">
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="layers" class="h-4 w-4" /></span>
                                    <span class="truncate text-xs font-bold uppercase tracking-[.1em] text-slate-600 dark:text-slate-300">{{ group.name }}</span>
                                </span>
                                <span class="flex items-center gap-2">
                                    <span class="text-[11px] font-semibold text-slate-400">{{ group.articles.length }}</span>
                                    <span class="text-xs text-emerald-800 dark:text-emerald-300">{{ openChapters.includes(group.name) ? '−' : '+' }}</span>
                                </span>
                            </button>
                            <div v-if="openChapters.includes(group.name)" class="space-y-1 pb-1 pl-2">
                                <button v-for="article in group.articles" :key="article.id" type="button" @click="activeId = article.id" class="group flex w-full items-start gap-3 rounded-xl border px-3 py-3 text-left transition" :class="activeArticle?.id === article.id ? 'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-400/20 dark:bg-emerald-400/10 dark:text-emerald-100' : 'border-transparent text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'">
                                    <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg" :class="activeArticle?.id === article.id ? 'bg-[#075b3d] text-white' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300'">
                                        <GuideIcon name="file" class="h-4 w-4" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold leading-5">{{ article.title }}</span>
                                        <span class="mt-1 block text-[11px] text-slate-400">{{ article.estimated_read_minutes || 1 }} min read</span>
                                    </span>
                                    <GuideIcon v-if="activeArticle?.id === article.id" name="arrow" class="mt-1 h-4 w-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                </button>
                            </div>
                        </section>
                        <div v-if="!filteredArticles.length" class="px-4 py-9 text-center">
                            <span class="mx-auto grid h-11 w-11 place-items-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300"><GuideIcon name="search" class="h-5 w-5" /></span>
                            <p class="mt-3 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ query ? 'No matching lessons' : 'No lessons published yet' }}</p>
                            <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ query ? 'Try a different keyword.' : 'Published guides assigned to your role will appear here.' }}</p>
                            <button v-if="query" type="button" @click="clearSearch" class="mt-3 text-xs font-bold text-emerald-800 hover:underline dark:text-emerald-300">Clear search</button>
                        </div>
                    </nav>
                </aside>

                <!-- Clean white lesson canvas -->
                <article v-if="activeArticle" class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_8px_30px_-24px_rgba(15,23,42,.35)] dark:border-slate-700 dark:bg-slate-900">
                    <div class="border-b border-slate-100 px-5 py-6 dark:border-slate-800 sm:px-8 sm:py-7">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-900 dark:bg-emerald-400/10 dark:text-emerald-200">{{ activeArticle.chapter || 'Getting started' }}</span>
                            <span class="inline-flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400"><GuideIcon name="clock" class="h-3.5 w-3.5" /> {{ activeArticle.estimated_read_minutes || 1 }} min read</span>
                            <span v-if="activeArticle.menu_label" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ activeArticle.menu_label }}</span>
                        </div>
                        <h2 class="mt-4 max-w-4xl text-2xl font-bold leading-tight tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ activeArticle.title }}</h2>
                        <p v-if="activeArticle.excerpt" class="mt-3 max-w-3xl text-sm leading-7 text-slate-600 dark:text-slate-300">{{ activeArticle.excerpt }}</p>
                        <div class="mt-5 flex flex-wrap items-center gap-4 border-t border-slate-100 pt-4 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                            <span class="inline-flex items-center gap-2"><GuideIcon name="list" class="h-4 w-4 text-emerald-700 dark:text-emerald-300" /> {{ activeArticle.blocks.length }} content blocks</span>
                            <span class="inline-flex items-center gap-2"><GuideIcon name="shield" class="h-4 w-4 text-emerald-700 dark:text-emerald-300" /> Role-specific guide</span>
                        </div>
                    </div>
                    <div class="px-5 py-7 sm:px-8 sm:py-9">
                        <div class="mx-auto max-w-4xl space-y-7">
                            <section v-for="(block, index) in activeArticle.blocks" :key="index" :class="block.type === 'callout' ? 'rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 dark:border-emerald-400/20 dark:bg-emerald-400/5' : block.type === 'quote' ? 'rounded-r-xl border-l-4 border-emerald-600 bg-slate-50 px-5 py-4 dark:bg-slate-800/60' : block.type === 'step' ? 'relative rounded-2xl border border-slate-200 bg-white p-5 pl-16 dark:border-slate-700 dark:bg-slate-900' : ''">
                                <h3 v-if="block.type === 'heading'" class="border-b border-slate-100 pb-3 text-lg font-bold text-slate-900 dark:border-slate-800 dark:text-white">{{ block.text }}</h3>
                                <template v-else-if="block.type === 'step'">
                                    <span class="absolute left-5 top-5 grid h-8 w-8 place-items-center rounded-xl bg-[#075b3d] text-sm font-bold !text-white">{{ index + 1 }}</span>
                                    <p class="whitespace-pre-line text-sm leading-8 text-slate-700 dark:text-slate-200">{{ block.text }}</p>
                                    <p class="mt-3 text-[10px] font-bold uppercase tracking-[.15em] text-emerald-800 dark:text-emerald-300">Step {{ index + 1 }}</p>
                                </template>
                                <p v-else-if="block.type === 'paragraph'" class="whitespace-pre-line text-sm leading-8 text-slate-700 dark:text-slate-200">{{ block.text }}</p>
                                <div v-else-if="block.type === 'callout'" class="flex items-start gap-3">
                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-900 dark:bg-emerald-400/10 dark:text-emerald-200"><GuideIcon name="bulb" class="h-5 w-5" /></span>
                                    <p class="whitespace-pre-line pt-1 text-sm leading-7 text-emerald-950 dark:text-emerald-100">{{ block.text }}</p>
                                </div>
                                <p v-else-if="block.type === 'quote'" class="whitespace-pre-line text-sm italic leading-7 text-slate-600 dark:text-slate-300">{{ block.text }}</p>
                                <ul v-else-if="block.type === 'list'" class="space-y-3">
                                    <li v-for="(item, itemIndex) in block.items" :key="itemIndex" class="flex items-start gap-3 text-sm leading-7 text-slate-700 dark:text-slate-200">
                                        <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-600"></span>{{ item }}
                                    </li>
                                </ul>
                            </section>
                            <div v-if="activeArticle.menu_path" class="border-t border-slate-100 pt-6 dark:border-slate-800">
                                <a :href="activeArticle.menu_path" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#075b3d] px-5 py-3 text-sm font-bold !text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-[#06472f] focus:outline-none focus:ring-4 focus:ring-emerald-600/20">
                                    Open {{ activeArticle.menu_label || 'related page' }}
                                    <GuideIcon name="external" class="h-4 w-4" />
                                </a>
                            </div>
                        </div>
                    </div>
                </article>

                <!-- Compact, responsive learning empty state -->
                <section v-else class="relative min-h-[420px] min-w-0 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-[0_14px_40px_-30px_rgba(4,65,45,.35)] dark:border-slate-700 dark:bg-slate-900">
                    <div class="relative overflow-hidden bg-[#06452f] px-5 py-5 text-white sm:px-7">
                        <div class="pointer-events-none absolute -right-10 -top-20 h-48 w-48 rounded-full border-[28px] border-white/[0.05]"></div>
                        <div class="relative flex flex-wrap items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-white/15 bg-white/10 text-emerald-100">
                                    <GuideIcon :name="query ? 'search' : 'book'" class="h-5 w-5" />
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold !text-white">{{ query ? 'Search the learning library' : 'Learning workspace' }}</p>
                                    <p class="mt-0.5 text-xs !text-emerald-100/80">{{ query ? 'No matching lessons found' : 'Guidance for your day-to-day work' }}</p>
                                </div>
                            </div>
                            <span class="inline-flex shrink-0 items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[11px] font-semibold !text-emerald-50">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
                                Role-based learning
                            </span>
                        </div>
                    </div>

                    <div class="px-5 py-7 sm:px-7 sm:py-8">
                        <div class="mx-auto max-w-2xl text-center">
                            <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-emerald-50 text-[#075b3d] ring-1 ring-emerald-100 dark:bg-emerald-400/10 dark:text-emerald-200 dark:ring-emerald-400/15">
                                <GuideIcon :name="query ? 'search' : 'layers'" class="h-6 w-6" />
                            </span>
                            <h2 class="mt-4 text-lg font-bold tracking-tight text-slate-900 dark:text-white sm:text-xl">
                                {{ query ? 'Try a different search' : 'Your guides will appear here' }}
                            </h2>
                            <p class="mx-auto mt-2 max-w-lg text-sm leading-6 text-slate-600 dark:text-slate-300">
                                <template v-if="query">এই keyword দিয়ে কোনো guide পাওয়া যায়নি। অন্য keyword দিয়ে search করুন অথবা search clear করুন।</template>
                                <template v-else>আপনার role-এর জন্য এখনো কোনো published guide assign করা হয়নি। Developer guide publish করলে এখানে স্বয়ংক্রিয়ভাবে দেখা যাবে।</template>
                            </p>
                        </div>

                        <div v-if="!query" class="mx-auto mt-7 grid max-w-2xl gap-3 sm:grid-cols-3">
                            <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 dark:border-slate-700 dark:bg-slate-800/60">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-white text-emerald-800 shadow-sm dark:bg-slate-700 dark:text-emerald-300"><GuideIcon name="shield" class="h-4 w-4" /></span>
                                <div><p class="text-xs font-bold text-slate-900 dark:text-white">Role-specific</p><p class="mt-1 text-[11px] leading-4 text-slate-500 dark:text-slate-400">Relevant guides only</p></div>
                            </div>
                            <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 dark:border-slate-700 dark:bg-slate-800/60">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-white text-emerald-800 shadow-sm dark:bg-slate-700 dark:text-emerald-300"><GuideIcon name="layers" class="h-4 w-4" /></span>
                                <div><p class="text-xs font-bold text-slate-900 dark:text-white">Step-by-step</p><p class="mt-1 text-[11px] leading-4 text-slate-500 dark:text-slate-400">Simple workflow lessons</p></div>
                            </div>
                            <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 dark:border-slate-700 dark:bg-slate-800/60">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-white text-emerald-800 shadow-sm dark:bg-slate-700 dark:text-emerald-300"><GuideIcon name="clock" class="h-4 w-4" /></span>
                                <div><p class="text-xs font-bold text-slate-900 dark:text-white">Learn anytime</p><p class="mt-1 text-[11px] leading-4 text-slate-500 dark:text-slate-400">Quick reference when needed</p></div>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap justify-center gap-3">
                            <button v-if="query" type="button" @click="clearSearch" class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-[#075b3d] px-4 py-2.5 text-sm font-semibold !text-white shadow-sm transition hover:bg-[#06472f] focus:outline-none focus:ring-4 focus:ring-emerald-600/20">
                                <GuideIcon name="close" class="h-4 w-4" /> Clear search
                            </button>
                            <a v-else-if="isDeveloper" href="/backend/developer/user-guide" class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-[#075b3d] px-4 py-2.5 text-sm font-semibold !text-white shadow-sm transition hover:bg-[#06472f] focus:outline-none focus:ring-4 focus:ring-emerald-600/20">
                                Manage guides <GuideIcon name="arrow" class="h-4 w-4" />
                            </a>
                            <span v-else class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-medium text-slate-600 dark:border-slate-700 dark:text-slate-300">
                                <GuideIcon name="help" class="h-4 w-4 text-emerald-700 dark:text-emerald-300" /> Contact your Developer for guidance
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-5 py-3 dark:border-slate-800 dark:bg-slate-800/40 sm:px-7">
                        <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Madina Scale · Learning Center</span>
                        <span class="text-[11px] font-semibold text-emerald-800 dark:text-emerald-300">Knowledge for better work</span>
                    </div>
                </section>
            </section>
        </main>
    </ErpLayout>
</template>
