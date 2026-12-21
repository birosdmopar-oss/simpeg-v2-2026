<script setup lang="ts">
/**
 * Detail berita (route `konten-berita-detail`, param `id`; PRD Fase 7 v2.0 §5.5). Isi HTML terbatas dibersihkan lagi
 * di FE (whitelist yang sama dengan editor) sebelum ditampilkan. 403/404 → pesan, dengan tautan kembali ke portal.
 *
 * CR-344 (Figma B-05 `3040:212371/213251/214126/215022`): kartu kaca, tombol kembali di kepala kartu, galat = `UiStateMessage`
 * dengan tombol kembali (navy). Teks tetap teks `main`.
 */
import { ArrowLeft, Paperclip } from 'lucide-vue-next'
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import { UiButton, UiCard, UiContentSkeleton, UiStateMessage } from '@/shared/ui'
import { bersihkanHtml } from '@/shared/ui/teksSederhana'

import { ROUTE_PORTAL_BERITA } from '../routes'
import { beritaPortalService } from '../services/konten.service'
import type { BeritaDetail } from '../types'

const route = useRoute()
const router = useRouter()
const kembali = (): void => void router.push({ name: ROUTE_PORTAL_BERITA })
const berita = ref<BeritaDetail | null>(null)
const isi = ref('')
const loading = ref(false)
const error = ref('')

const tanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' })
function fmt(v: string | null): string {
  const t = v ? Date.parse(v) : Number.NaN
  return Number.isNaN(t) ? '' : tanggal.format(t)
}

async function load(): Promise<void> {
  const id = String(route.params.id ?? '')
  if (id === '') return
  loading.value = true
  error.value = ''
  berita.value = null
  try {
    const b = await beritaPortalService.detail(id)
    berita.value = b
    isi.value = bersihkanHtml(b.isi)
  } catch (e) {
    if (isApiError(e) && (e.status === 403 || e.status === 404)) error.value = 'Berita tidak ditemukan atau tidak tersedia untuk Anda.'
    else error.value = isApiError(e) ? e.message : 'Gagal memuat berita.'
  } finally {
    loading.value = false
  }
}

const membukaLampiran = ref(false)
const galatLampiran = ref('')

/**
 * Lampiran dilindungi (cookie httpOnly) → diambil sebagai blob lewat klien api lalu dibuka di tab baru. Tab dibuka SINKRON di
 * dalam klik (agar tidak diblokir pop-up) lalu diarahkan ke object URL setelah berkas siap; URL dilepas setelah jeda.
 */
async function bukaLampiran(url: string): Promise<void> {
  membukaLampiran.value = true
  galatLampiran.value = ''
  const tab = window.open('', '_blank')
  try {
    const blob = await beritaPortalService.lampiranBlob(url)
    const objek = URL.createObjectURL(blob)
    if (tab) tab.location.href = objek
    else window.location.href = objek
    setTimeout(() => URL.revokeObjectURL(objek), 60_000)
  } catch (e) {
    tab?.close()
    galatLampiran.value = isApiError(e) ? e.message : 'Gagal membuka lampiran.'
  } finally {
    membukaLampiran.value = false
  }
}

watch(() => route.params.id, () => void load())
onMounted(() => void load())
</script>

<template>
  <article class="flex flex-col gap-4" data-testid="konten-berita-detail">
    <UiCard glass>
      <template #actions>
        <UiButton variant="secondary" size="sm" data-testid="berita-kembali" @click="kembali">
          <template #icon-left><ArrowLeft class="h-4 w-4" aria-hidden="true" /></template>
          Kembali ke berita
        </UiButton>
      </template>

      <UiContentSkeleton v-if="loading" varian="detail" />
      <div v-else-if="error" class="rounded-v5-lg bg-white/80 shadow-card" data-testid="berita-galat">
        <UiStateMessage type="error" :title="error">
          <template #actions>
            <UiButton variant="primary" size="sm" @click="kembali">
              <template #icon-left><ArrowLeft class="h-4 w-4" aria-hidden="true" /></template>
              Kembali ke berita
            </UiButton>
          </template>
        </UiStateMessage>
      </div>

      <div v-else-if="berita" class="flex max-w-4xl flex-col gap-4">
        <header class="flex flex-col gap-1.5">
          <h1 class="text-h4 font-semibold text-v5-text">{{ berita.judul }}</h1>
          <p class="text-body2 text-v5-text-muted">
            <span v-if="berita.kategori">{{ berita.kategori }}</span>
            <template v-if="fmt(berita.tanggal)"><span v-if="berita.kategori"> · </span><time :datetime="berita.tanggal ?? undefined">{{ fmt(berita.tanggal) }}</time></template>
            <span v-if="berita.penulis"> · {{ berita.penulis }}</span>
          </p>
        </header>
        <img v-if="berita.foto_url" :src="berita.foto_url" :alt="berita.judul" class="max-h-96 w-full rounded-v5-lg object-cover" />
        <!-- eslint-disable-next-line vue/no-v-html -- HTML sudah dibersihkan ke whitelist (bersihkanHtml) -->
        <div class="isi-berita text-body1 text-v5-text" data-testid="berita-isi" v-html="isi" />
        <div v-if="berita.lampiran" class="mt-2">
          <UiButton variant="secondary" appearance="outline" size="sm" :disabled="membukaLampiran" data-testid="berita-lihat-lampiran" @click="bukaLampiran(berita.lampiran.url)">
            <template #icon-left><Paperclip class="h-4 w-4" aria-hidden="true" /></template>
            {{ membukaLampiran ? "Membuka..." : "Lihat Lampiran" }}
          </UiButton>
          <p v-if="galatLampiran" class="mt-1 text-body2 text-danger" role="alert">{{ galatLampiran }}</p>
        </div>
      </div>
    </UiCard>
  </article>
</template>

<style scoped>
.isi-berita :deep(ul) {
  list-style: disc;
  padding-left: 1.25rem;
}
.isi-berita :deep(ol) {
  list-style: decimal;
  padding-left: 1.25rem;
}
.isi-berita :deep(p + p),
.isi-berita :deep(p + ul),
.isi-berita :deep(p + ol),
.isi-berita :deep(ul + p),
.isi-berita :deep(ol + p) {
  margin-top: 0.75rem;
}
.isi-berita :deep(a) {
  text-decoration: underline;
}
</style>
