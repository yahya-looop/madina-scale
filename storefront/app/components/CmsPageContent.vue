<script setup lang="ts">

type CmsSection = {
  key: string
  name: string
  type: string
  content: Record<string, any>
}

defineProps<{
  page: {
    title: string
    excerpt?: string | null
    content?: string | null
    sections?: CmsSection[]
    featuredImage?: string | null
    updatedAt?: string | null
  }
}>()

function sectionText(content: Record<string, any>, ...keys: string[]): string {
  for (const key of keys) {
    const value = content?.[key]
    if (typeof value === 'string' && value.trim()) return value
  }
  return ''
}

function sectionItems(content: Record<string, any>): Array<Record<string, any>> {
  const value = content?.features ?? content?.items ?? content?.cards ?? []
  return Array.isArray(value) ? value.filter((item) => item && typeof item === 'object') : []
}
</script>

<template>
  <main class="container max-w-4xl py-10 md:py-16 cms-page-content">
    <article class="surface p-6 md:p-10">
      <StorefrontImage
        v-if="page.featuredImage"
        :src="page.featuredImage"
        :alt="page.title"
        kind="banner"
        label="Editorial Image"
        dimensions="1600 × 900 px"
        ratio="16 / 9"
        :width="1600"
        :height="900"
        fit="cover"
      />
      <h1 class="text-3xl font-extrabold">{{ page.title }}</h1>
      <p v-if="page.excerpt" class="mt-4 text-lg muted">{{ page.excerpt }}</p>
      <div v-if="page.content" class="cms-content mt-8" v-html="page.content" />

      <div v-if="page.sections?.length" class="cms-sections mt-10">
        <section
          v-for="(section, index) in page.sections"
          :key="`${section.key || section.name}-${index}`"
          class="cms-section"
          :class="`cms-section--${section.type}`"
        >
          <template v-if="section.type === 'hero'">
            <img
              v-if="sectionText(section.content, 'image_url', 'image')"
              class="cms-section-image"
              :src="sectionText(section.content, 'image_url', 'image')"
              :alt="sectionText(section.content, 'image_alt', 'alt_text') || section.name"
              loading="lazy"
            />
            <div class="cms-section-copy">
              <p v-if="sectionText(section.content, 'eyebrow')" class="cms-section-eyebrow">
                {{ sectionText(section.content, 'eyebrow') }}
              </p>
              <h2>{{ sectionText(section.content, 'title', 'heading') || section.name }}</h2>
              <p v-if="sectionText(section.content, 'description', 'text', 'body')">
                {{ sectionText(section.content, 'description', 'text', 'body') }}
              </p>
              <a
                v-if="sectionText(section.content, 'button_url', 'cta_url', 'link_url')"
                class="cms-section-button"
                :href="sectionText(section.content, 'button_url', 'cta_url', 'link_url')"
              >
                {{ sectionText(section.content, 'button_label', 'cta_label', 'link_label') || 'Learn more' }}
              </a>
            </div>
          </template>

          <template v-else-if="section.type === 'image_text'">
            <img
              v-if="sectionText(section.content, 'image_url', 'image')"
              class="cms-section-image"
              :src="sectionText(section.content, 'image_url', 'image')"
              :alt="sectionText(section.content, 'image_alt', 'alt_text') || section.name"
              loading="lazy"
            />
            <div class="cms-section-copy">
              <h2>{{ sectionText(section.content, 'title', 'heading') || section.name }}</h2>
              <p v-if="sectionText(section.content, 'description', 'text', 'body')">
                {{ sectionText(section.content, 'description', 'text', 'body') }}
              </p>
            </div>
          </template>

          <template v-else-if="section.type === 'feature_grid'">
            <div class="cms-section-copy">
              <h2>{{ sectionText(section.content, 'title', 'heading') || section.name }}</h2>
              <p v-if="sectionText(section.content, 'description', 'intro')">
                {{ sectionText(section.content, 'description', 'intro') }}
              </p>
            </div>
            <div v-if="sectionItems(section.content).length" class="cms-feature-grid">
              <article v-for="(item, itemIndex) in sectionItems(section.content)" :key="itemIndex" class="cms-feature-card">
                <span class="cms-feature-icon"><UiIcon name="check" :size="19" /></span>
                <h3>{{ item.title || item.name || `Feature ${itemIndex + 1}` }}</h3>
                <p v-if="item.description || item.text">{{ item.description || item.text }}</p>
              </article>
            </div>
          </template>

          <template v-else-if="section.type === 'cta'">
            <div class="cms-cta-copy">
              <h2>{{ sectionText(section.content, 'title', 'heading') || section.name }}</h2>
              <p v-if="sectionText(section.content, 'description', 'text', 'body')">
                {{ sectionText(section.content, 'description', 'text', 'body') }}
              </p>
              <a
                v-if="sectionText(section.content, 'button_url', 'cta_url', 'link_url')"
                class="cms-section-button"
                :href="sectionText(section.content, 'button_url', 'cta_url', 'link_url')"
              >
                {{ sectionText(section.content, 'button_label', 'cta_label', 'link_label') || 'Get in touch' }}
              </a>
            </div>
          </template>

          <template v-else>
            <div class="cms-section-copy">
              <h2>{{ sectionText(section.content, 'title', 'heading') || section.name }}</h2>
              <div
                v-if="sectionText(section.content, 'html', 'body_html')"
                class="cms-content"
                v-html="sectionText(section.content, 'html', 'body_html')"
              />
              <p v-else-if="sectionText(section.content, 'description', 'text', 'body')">
                {{ sectionText(section.content, 'description', 'text', 'body') }}
              </p>
            </div>
          </template>
        </section>
      </div>
    </article>
  </main>
</template>

<style scoped>
.cms-content :deep(h2) { margin: 1.75rem 0 .75rem; font-size: 1.5rem; font-weight: 800; }
.cms-content :deep(h3) { margin: 1.5rem 0 .5rem; font-size: 1.2rem; font-weight: 700; }
.cms-content :deep(p) { margin: .9rem 0; line-height: 1.8; }
.cms-content :deep(ul), .cms-content :deep(ol) { margin: 1rem 0; padding-left: 1.5rem; }
.cms-content :deep(ul) { list-style: disc; }
.cms-content :deep(ol) { list-style: decimal; }
.cms-content :deep(a) { color: #087d3b; text-decoration: underline; }
.cms-sections { display: grid; gap: 24px; }
.cms-section { display: grid; gap: 18px; padding: 22px; border: 1px solid var(--line, #e4e7ec); border-radius: var(--card-radius, 16px); background: var(--surface, #f8faf9); }
.cms-section h2 { margin: 0; font-size: clamp(1.2rem, 2.5vw, 1.65rem); font-weight: 800; line-height: 1.25; color: var(--ink-900, #101828); }
.cms-section p { margin: 8px 0 0; line-height: 1.75; color: var(--ink-700, #344054); }
.cms-section-image { width: 100%; max-height: 420px; object-fit: cover; border-radius: 12px; }
.cms-section-copy { min-width: 0; }
.cms-section-eyebrow { margin: 0 0 8px !important; color: var(--brand-700, #087a32) !important; font-size: .72rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
.cms-section-button { display: inline-flex; align-items: center; justify-content: center; min-height: 42px; margin-top: 16px; padding: 0 18px; border-radius: var(--button-radius, 999px); background: var(--brand-700, #087a32); color: white; font-weight: 700; text-decoration: none; }
.cms-section--image_text { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: center; }
.cms-section--image_text .cms-section-image { height: 100%; min-height: 180px; }
.cms-feature-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr)); gap: 12px; }
.cms-feature-card { padding: 16px; border: 1px solid var(--line, #e4e7ec); border-radius: 12px; background: var(--card, #fff); }
.cms-feature-card h3 { margin: 10px 0 0; font-weight: 750; }
.cms-feature-card p { margin-top: 6px; font-size: .92rem; }
.cms-feature-icon { display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 10px; background: color-mix(in srgb, var(--brand-700, #087a32) 10%, white); color: var(--brand-700, #087a32); }
.cms-section--cta { background: var(--brand-700, #087a32); border-color: transparent; color: #fff; }
.cms-cta-copy h2, .cms-section--cta p { color: #fff; }
.cms-section--cta .cms-section-button { background: #fff; color: var(--brand-800, #056329); }
@media (max-width: 680px) { .cms-section--image_text { grid-template-columns: 1fr; } .cms-section { padding: 16px; } }
</style>
