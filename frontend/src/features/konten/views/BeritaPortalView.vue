<script setup lang="ts">
/**
 * Portal berita (semua role; PRD Fase 7 v2.0 §5.5, route `konten-berita`): daftar kartu berita yang boleh dilihat aktor
 * (penargetan & jadwal terbit ditegakkan server), dengan pencarian, filter kategori, dan paginasi. Membuka portal
 * mereset penanda berita baru (Q7-09). Galat memuat → pesan, bukan halaman kosong.
 *
 * CR-344: Figma belum ada untuk daftar Portal Berita → pola Fase 5 / B-06 (kartu kaca, `UiSearchInput`, kartu berita kaca,
 * kosong = `UiStateMessage`, galat = `UiNotice`). Teks tetap teks `main`.
 */
import { onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { isApiError } from '@/lib/axios'
import type { SelectOption } from '@/shared/ui'
import { UiCard, UiContentSkeleton, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage } from '@/shared/ui'

import { ROUTE_DETAIL_BERITA } from '../routes'
import { beritaPortalService } from '../services/konten.service'
import type { BeritaRingkas } from '../types'

const perPage = 9
const items = ref<BeritaRingkas[]>([])
const total = ref(0)
const page = ref(1)
const q = ref('')
const kategori = ref('')
const opsiKategori = ref<SelectOption[]>([])
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')

const tanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' })
function fmt(v: string | null): string {
  const t = v ? Date.parse(v) : Number.NaN
  return Number.isNaN(t) ? '' : tanggal.format(t)
}

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  try {
    const r = await beritaPortalService.list({ page: page.value, per_page: perPage, q: q.value.trim() || undefined, kategori: kategori.value || undefined })
    if (saya !== token) return
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (saya !== token) return
    dimuat.value = false
    error.value = isApiError(e) ? e.message : 'Gagal memuat berita.'
  } finally {
    if (saya === token) loading.value = false
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(q, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    if (page.value === 1) void load()
    else page.value = 1
  }, 300)
})
watch(kategori, () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch(page, () => void load())

onMounted(async () => {
  void load()
  void beritaPortalService.dibuka().catch(() => undefined)
  try {
    opsiKategori.value = (await beritaPortalService.kategori()).map((k) => ({ value: k.id, label: k.nama }))
  } catch {
    // filter kategori opsional: tanpa daftar, portal tetap jalan
  }
})
</script>

<template>
  <section class="flex flex-col gap-4" data-testid="konten-berita-portal">
    <UiCard glass flush>
      <template #header>
        <h1 class="text-h5 font-semibold text-v5-text">Berita</h1>
      </template>
      <div class="flex flex-col gap-4 border-t border-slate-200/70 px-5 pb-5 pt-4">
        <p class="text-body2 text-v5-text-secondary">Berita dan pengumuman terbaru untuk Anda.</p>

        <div class="flex flex-wrap items-end gap-3">
          <UiSearchInput v-model="q" class="min-w-[12.5rem] flex-1" placeholder="Cari berita" label="Cari berita" data-testid="berita-cari" />
          <UiSelect v-model="kategori" :options="opsiKategori" clearable size="sm" placeholder="Semua kategori" aria-label="Filter kategori" class="w-52" />
        </div>

        <UiNotice v-if="error" tone="danger">{{ error }}</UiNotice>
        <UiContentSkeleton v-else-if="loading" varian="daftar" />
        <div v-else-if="dimuat && items.length === 0" data-testid="berita-kosong">
          <UiStateMessage type="no-result" compact title="Belum ada berita yang cocok." />
        </div>

        <ul v-if="!loading && !error && items.length > 0" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" data-testid="berita-daftar">
          <li v-for="b in items" :key="b.id" class="overflow-hidden rounded-v5-lg border border-white/70 bg-white/80 shadow-card transition hover:bg-white">
            <RouterLink :to="{ name: ROUTE_DETAIL_BERITA, params: { id: b.id } }" class="flex h-full flex-col focus-visible:ring-2 focus-visible:ring-brand-tertiary/50">
              <img v-if="b.foto_url" :src="b.foto_url" :alt="b.judul" class="h-40 w-full object-cover" loading="lazy" />
              <div class="flex flex-1 flex-col gap-1 p-4">
                <span v-if="b.kategori" class="text-caption font-medium text-v5-text-muted">{{ b.kategori }}</span>
                <h2 class="text-body1 font-semibold text-v5-text">{{ b.judul }}</h2>
                <p v-if="b.ringkasan" class="line-clamp-3 text-body2 text-v5-text-secondary">{{ b.ringkasan }}</p>
                <time v-if="fmt(b.tanggal)" class="mt-auto pt-2 text-caption text-v5-text-muted" :datetime="b.tanggal ?? undefined">{{ fmt(b.tanggal) }}</time>
              </div>
            </RouterLink>
          </li>
        </ul>

        <UiPagination v-if="total > perPage" v-model:page="page" :per-page="perPage" :total="total" />
      </div>
    </UiCard>
  </section>
</template>
