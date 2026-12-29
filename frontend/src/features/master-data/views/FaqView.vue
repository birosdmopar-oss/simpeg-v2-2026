<script setup lang="ts">
/**
 * G-10 — FAQ untuk pegawai (MTC-013, DBV-002/CR-003 §6): semua role yang login. Hanya entri yang seluruh rantainya
 * Aktif (topik, sub topik, artikel) — disaring backend. Navigasi kiri topik → sub topik → judul artikel, pencarian
 * judul & isi, panel detail (breadcrumb, konten HTML lewat SafeHtml/sanitizeHtml, artikel terkait, widget rating).
 * State ada di URL: /faq/:id? (artikel terbuka) + ?q= (kata kunci), sehingga tombol kembali & tautan berfungsi.
 * Kelola konten ada di halaman Master Data (role 1).
 *
 * CR-199 (V5, izin #26.6): tetap navigasi topik → sub topik → artikel seperti main (bukan accordion Figma). Kartu kaca
 * untuk judul + pencarian (UiSearchInput, testid/debounce tetap; batas karakter `maxChars` CR-212 R2), daftar topik, dan panel konten; tautan V5;
 * State Message untuk galat/kosong (Coba lagi memanggil loadTree yang sudah ada). Rating tetap Membantu / Kurang
 * Membantu (FaqRatingWidget bergaya V5).
 */
import { ArrowLeft, ChevronDown, ChevronRight, FileText } from 'lucide-vue-next'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { type RouteLocationRaw, useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import SafeHtml from '@/shared/components/SafeHtml.vue'
import { usePanelMuatLayar } from '@/shared/composables/usePanelMuatLayar'
import { UiButton, UiCard, UiSearchInput, UiStateMessage, UiContentSkeleton, tipeStateGalat } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import FaqRatingWidget from '../components/FaqRatingWidget.vue'
import { FAQ_SEARCH_MAX_LENGTH, faqService } from '../services/faq.service'
import type { FaqArticleDetail, FaqRate, FaqSearchResult, FaqTopic } from '../types'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const topics = ref<FaqTopic[]>([])
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const treeLoading = ref(true)
const treeError = ref('')
/** CR-229: tipe State Message galat pohon (jaringan = offline). */
const treeErrorType = ref<'offline' | 'error'>('error')
const expanded = ref(new Set<string>())

const activeQuery = computed(() => (typeof route.query.q === 'string' ? route.query.q.trim() : ''))
const articleId = computed(() => (typeof route.params.id === 'string' ? route.params.id : ''))

const searchInput = ref(activeQuery.value)
const results = ref<FaqSearchResult[]>([])
const searchLoading = ref(false)
const searchError = ref('')

const article = ref<FaqArticleDetail | null>(null)
const articleLoading = ref(false)
const articleError = ref('')
const articleErrorType = ref<'offline' | 'error'>('error')

/** Nomor urut request: respons lama (pencarian/artikel sebelumnya) diabaikan. */
let searchSeq = 0
let articleSeq = 0

const panelFirst = computed(() => articleId.value !== '' || activeQuery.value !== '')

function articleLink(id: string): RouteLocationRaw {
  return { name: 'faq', params: { id }, query: activeQuery.value ? { q: activeQuery.value } : {} }
}

function toggleTopic(id: string): void {
  const next = new Set(expanded.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  expanded.value = next
}

/**
 * CR-200 (E): nav topik (panel gulir mandiri di lg) selalu muat di layar dan item aktif (deep link `/faq/:id`) digulir ke
 * tampilan di dalam nav saja; di bawah lg halaman menggulir normal (artikel tampil lebih dulu).
 */
const navTopik = ref<HTMLElement | null>(null)
const { perbarui: perbaruiNav, gulirKeAktif } = usePanelMuatLayar(navTopik)
// CR-200 R1 (P1): gulir ke item aktif HANYA saat pohon selesai dimuat atau artikel aktif berganti; membuka/menutup
// topik tidak boleh melompatkan nav ke artikel aktif (cukup perbarui tinggi panel).
watch(
  [treeLoading, () => article.value?.id],
  async () => {
    if (treeLoading.value) return
    await nextTick()
    perbaruiNav()
    gulirKeAktif()
  },
  { flush: 'post' },
)
watch(expanded, () => perbaruiNav(), { flush: 'post' })

function expandTopic(id: string): void {
  if (!expanded.value.has(id)) expanded.value = new Set([...expanded.value, id])
}

async function loadTree(): Promise<void> {
  treeLoading.value = true
  treeError.value = ''
  try {
    topics.value = await faqService.tree()
    const first = topics.value[0]
    if (first && expanded.value.size === 0) expandTopic(first.id)
  } catch (err) {
    treeError.value = isApiError(err) ? err.message : 'Gagal memuat daftar FAQ.'
    treeErrorType.value = tipeStateGalat(err)
  } finally {
    treeLoading.value = false
  }
}

async function runSearch(query: string): Promise<void> {
  const seq = ++searchSeq
  searchError.value = ''
  if (query === '') {
    results.value = []
    searchLoading.value = false
    return
  }
  searchLoading.value = true
  try {
    const found = await faqService.search(query)
    if (seq === searchSeq) results.value = found
  } catch (err) {
    if (seq !== searchSeq) return
    results.value = []
    searchError.value = isApiError(err) ? (err.errors?.search?.[0] ?? err.message) : 'Gagal mencari FAQ.'
  } finally {
    if (seq === searchSeq) searchLoading.value = false
  }
}

async function loadArticle(id: string): Promise<void> {
  const seq = ++articleSeq
  articleError.value = ''
  if (id === '') {
    article.value = null
    articleLoading.value = false
    return
  }
  articleLoading.value = true
  try {
    const detail = await faqService.article(id)
    if (seq !== articleSeq) return
    article.value = detail
    expandTopic(detail.topic.id)
  } catch (err) {
    if (seq !== articleSeq) return
    article.value = null
    articleError.value = isApiError(err) ? err.message : 'Artikel tidak dapat dibuka.'
    articleErrorType.value = tipeStateGalat(err)
  } finally {
    if (seq === articleSeq) articleLoading.value = false
  }
}

const judul = ref<HTMLElement | null>(null)

/** CR-199 R1 (U10): "Coba lagi" pada galat pohon → muat ulang lalu fokus ke judul halaman (tidak jatuh ke body). */
async function cobaLagiPohon(): Promise<void> {
  await loadTree()
  await nextTick()
  judul.value?.focus()
}

function onRated(rate: FaqRate): void {
  if (article.value) article.value.rating = { can_rate: false, rated: true, rate }
}

/** Tanggal diperbarui (backend menulis timestamp UTC "YYYY-MM-DD HH:MM:SS"; dibaca lewat helper bersama CR-023). */
function formatUpdated(value: string | null): string {
  return formatApiDateTime(value, { day: 'numeric', month: 'long', year: 'numeric' }) ?? ''
}

watch(
  activeQuery,
  (query) => {
    if (searchInput.value.trim() !== query) searchInput.value = query
    void runSearch(query)
  },
  { immediate: true },
)

watch(articleId, (id) => void loadArticle(id), { immediate: true })

let searchTimer: ReturnType<typeof setTimeout> | undefined

function cancelSearchTimer(): void {
  clearTimeout(searchTimer)
  searchTimer = undefined
}

watch(searchInput, (value) => {
  cancelSearchTimer()
  // Sama dengan kata kunci di URL (termasuk setelah kolom cari disamakan dengan URL): tidak ada yang perlu dijalankan.
  if (value.trim() === activeQuery.value) return
  const scheduledAt = route.fullPath
  searchTimer = setTimeout(() => {
    searchTimer = undefined
    // Pengaman: route sudah berganti sejak timer dipasang (menu, tautan artikel, Back) → jangan membajak navigasi itu.
    if (route.name !== 'faq' || route.fullPath !== scheduledAt) return
    const query = value.trim()
    // Kata kunci baru → tampilkan hasil pencarian (artikel yang terbuka ditutup). Keluar dari artikel atau memulai
    // pencarian dari keadaan tanpa ?q= menambah entri history (Back kembali ke artikel/daftar); ketikan lanjutan di
    // halaman hasil hanya mengganti entri, agar history tidak bertambah per ketikan.
    const target: RouteLocationRaw = { name: 'faq', query: query ? { q: query } : {} }
    void (articleId.value !== '' || activeQuery.value === '' ? router.push(target) : router.replace(target))
  }, 300)
})

// Setiap perpindahan route membatalkan pencarian yang masih menunggu debounce, lalu kolom cari disamakan dengan URL.
// Navigasi milik timer sendiri tidak terdampak: timernya sudah selesai berjalan sebelum route berganti.
watch(
  () => route.fullPath,
  () => {
    cancelSearchTimer()
    if (route.name === 'faq' && searchInput.value.trim() !== activeQuery.value) searchInput.value = activeQuery.value
  },
)

onMounted(() => {
  void loadTree()
})

onBeforeUnmount(cancelSearchTimer)
</script>

<template>
  <section class="space-y-4">
    <UiCard glass>
      <template #header>
        <h1
          ref="judul"
          tabindex="-1"
          class="rounded-v5-sm text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        >
          FAQ
        </h1>
        <p class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary">Pertanyaan yang sering diajukan dan panduan penggunaan SIMPEG.</p>
      </template>
      <template v-if="auth.canManageMasterData" #actions>
        <UiButton variant="secondary" :to="{ name: 'master-data', params: { entity: 'faq-article' } }" data-testid="faq-manage">Kelola FAQ</UiButton>
      </template>

      <UiSearchInput
        v-model="searchInput"
        :max-chars="FAQ_SEARCH_MAX_LENGTH"
        placeholder="Cari pertanyaan atau panduan…"
        label="Cari FAQ"
        class="max-w-xl"
        data-testid="faq-search"
      />
    </UiCard>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)] lg:items-start">
      <nav ref="navTopik" class="glass-regular pane-scroll h-fit rounded-v5-xl p-2" aria-label="Topik FAQ" data-testid="faq-topic-nav">
        <UiContentSkeleton v-if="treeLoading" varian="baris" class="px-3 py-6" />
        <UiStateMessage v-else-if="treeError" :type="treeErrorType" compact :description="treeError" data-testid="faq-tree-error">
          <template #actions>
            <UiButton variant="secondary" size="sm" data-testid="faq-tree-retry" @click="cobaLagiPohon">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
        <UiStateMessage v-else-if="topics.length === 0" type="no-data" compact title="Belum ada FAQ." />
        <ul v-else class="space-y-1">
          <li v-for="topic in topics" :key="topic.id">
            <button
              type="button"
              class="flex w-full items-center gap-1.5 rounded-v5-md px-2 py-2 text-left text-[0.875rem] font-semibold text-v5-text hover:bg-[rgb(29_29_31/0.05)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
              :aria-expanded="expanded.has(topic.id)"
              :data-testid="`faq-topic-${topic.id}`"
              @click="toggleTopic(topic.id)"
            >
              <component :is="expanded.has(topic.id) ? ChevronDown : ChevronRight" class="h-4 w-4 shrink-0 text-v5-text-muted" aria-hidden="true" />
              {{ topic.nama }}
            </button>
            <div v-if="expanded.has(topic.id)" class="mb-2 space-y-2 pl-6">
              <p v-if="topic.sub_topics.length === 0" class="px-2 text-[0.8125rem] text-v5-text-secondary">Belum ada sub topik.</p>
              <div v-for="sub in topic.sub_topics" :key="sub.id">
                <p class="px-2 pt-1 text-[0.6875rem] font-semibold uppercase tracking-[0.88px] text-v5-text-muted">{{ sub.nama }}</p>
                <ul class="mt-1 space-y-0.5">
                  <li v-for="item in sub.articles" :key="item.id">
                    <RouterLink
                      :to="articleLink(item.id)"
                      class="block rounded-v5-md px-2 py-1.5 text-[0.875rem] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
                      :class="articleId === item.id ? 'bg-brand-secondary font-medium text-brand-primary' : 'text-v5-text-secondary hover:bg-[rgb(29_29_31/0.05)] hover:text-v5-text'"
                      :aria-current="articleId === item.id ? 'page' : undefined"
                      :data-testid="`faq-article-${item.id}`"
                    >
                      {{ item.title }}
                    </RouterLink>
                  </li>
                  <li v-if="sub.articles.length === 0" class="px-2 py-1 text-[0.8125rem] text-v5-text-secondary">Belum ada artikel.</li>
                </ul>
              </div>
            </div>
          </li>
        </ul>
      </nav>

      <div class="glass-regular min-w-0 rounded-v5-xl p-5" :class="panelFirst ? 'order-first lg:order-none' : ''" data-testid="faq-panel">
        <!-- Detail artikel -->
        <template v-if="articleId">
          <RouterLink
            v-if="activeQuery"
            :to="{ name: 'faq', query: { q: activeQuery } }"
            class="mb-3 inline-flex items-center gap-1 rounded-v5-sm text-[0.8125rem] font-medium text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
            data-testid="faq-back-results"
          >
            <ArrowLeft class="h-4 w-4" /> Kembali ke hasil pencarian
          </RouterLink>

          <UiContentSkeleton v-if="articleLoading" varian="detail" label="Memuat artikel" class="py-8" />
          <UiStateMessage v-else-if="articleError" :type="articleErrorType" compact :description="articleError">
            <template #actions>
              <RouterLink :to="{ name: 'faq' }" class="rounded-v5-sm text-[0.8125rem] font-medium text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary">Kembali ke daftar FAQ</RouterLink>
            </template>
          </UiStateMessage>
          <article v-else-if="article" class="space-y-5" data-testid="faq-detail">
            <header>
              <nav aria-label="Jejak halaman">
                <ol class="flex flex-wrap items-center gap-1 text-[0.75rem] text-v5-text-secondary">
                  <li>FAQ</li>
                  <li aria-hidden="true">›</li>
                  <li>{{ article.topic.nama }}</li>
                  <li aria-hidden="true">›</li>
                  <li>{{ article.sub_topic.nama }}</li>
                </ol>
              </nav>
              <h2 class="mt-1 text-[1.25rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">{{ article.title }}</h2>
              <p v-if="formatUpdated(article.updated_at)" class="text-[0.75rem] text-v5-text-secondary">Diperbarui {{ formatUpdated(article.updated_at) }}</p>
            </header>

            <SafeHtml :html="article.content" empty-text="Artikel ini belum berisi konten." />

            <FaqRatingWidget :key="article.id" :article-id="article.id" :rating="article.rating" @rated="onRated" />

            <section class="border-t border-v5-border-subtle pt-4">
              <h3 class="text-[0.875rem] font-semibold text-v5-text">Artikel Terkait</h3>
              <ul v-if="article.related.length > 0" class="mt-2 space-y-1">
                <li v-for="item in article.related" :key="item.id">
                  <RouterLink
                    :to="articleLink(item.id)"
                    class="inline-flex items-start gap-1.5 rounded-v5-sm text-[0.875rem] text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
                    :data-testid="`faq-related-${item.id}`"
                  >
                    <FileText class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /> {{ item.title }}
                  </RouterLink>
                </li>
              </ul>
              <p v-else class="mt-2 text-[0.8125rem] text-v5-text-secondary">Belum ada artikel terkait.</p>
            </section>
          </article>
        </template>

        <!-- Hasil pencarian -->
        <template v-else-if="activeQuery">
          <h2 class="text-[0.875rem] font-semibold text-v5-text">Hasil pencarian "{{ activeQuery }}"</h2>
          <p v-if="searchLoading" class="py-8 text-center text-[0.8125rem] text-v5-text-secondary">Mencari...</p>
          <p v-else-if="searchError" class="mt-3 rounded-v5-md bg-danger-soft px-3 py-2 text-[0.8125rem] text-danger-strong" role="alert">
            {{ searchError }}
          </p>
          <UiStateMessage v-else-if="results.length === 0" type="no-result" compact title="Tidak ada artikel yang cocok. Coba kata kunci lain." />
          <ul v-else class="mt-3 divide-y divide-v5-border-subtle" data-testid="faq-results">
            <li v-for="item in results" :key="item.id" class="py-3">
              <RouterLink :to="articleLink(item.id)" class="rounded-v5-sm font-medium text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary" :data-testid="`faq-result-${item.id}`">
                {{ item.title }}
              </RouterLink>
              <p class="text-[0.75rem] text-v5-text-secondary">{{ item.topic.nama }} › {{ item.sub_topic.nama }}</p>
              <p v-if="item.snippet" class="mt-1 text-[0.875rem] text-v5-text-secondary">{{ item.snippet }}</p>
            </li>
          </ul>
        </template>

        <p v-else class="text-[0.875rem] text-v5-text-secondary">Pilih pertanyaan di daftar topik, atau gunakan kolom pencarian.</p>
      </div>
    </div>
  </section>
</template>
