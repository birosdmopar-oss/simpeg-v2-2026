<script setup lang="ts">
/**
 * Portal berita (semua role; PRD Fase 7 v2.0 §5.5, route `konten-berita`): daftar kartu berita yang boleh dilihat aktor
 * (penargetan & jadwal terbit ditegakkan server), dengan pencarian, filter kategori, dan paginasi. Membuka portal
 * mereset penanda berita baru (Q7-09). Galat memuat → pesan, bukan halaman kosong.
 *
 * CR-398 (Figma Flow 49 B-09 `3315:314300`): berita terbaru tampil sebagai sorotan bergambar di halaman pertama tanpa
 * pencarian/kategori, sisanya daftar baris "Berita Terbaru" dengan pil kategori (nilainya sama dengan dropdown; di HP cukup
 * dropdown). Kotak "Terpopuler" di Figma belum ada datanya (jumlah pembaca tidak dicatat), jadi sorotan selebar kartu.
 */
import { Newspaper } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { isApiError } from '@/lib/axios'
import type { SelectOption } from '@/shared/ui'
import { UiCard, UiContentSkeleton, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage } from '@/shared/ui'

import { sediakanCacheGambar } from '../cacheGambar'
import BeritaHero from '../components/BeritaHero.vue'
import GambarKonten from '../components/GambarKonten.vue'
import { ROUTE_DETAIL_BERITA } from '../routes'
import { beritaPortalService } from '../services/konten.service'
import type { BeritaRingkas } from '../types'

const perPage = 9
/** CR-401: gambar yang sudah diunduh dipakai lagi saat ganti kategori, mencari, atau pindah halaman; dilepas saat portal ditutup. CR-403: paling banyak tiga halaman gambar terakhir. */
sediakanCacheGambar({ maks: perPage * 3 })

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

/** Kata kunci yang dipakai hasil yang sedang tampil (bukan yang baru diketik), supaya sorotan tidak berkedip saat mengetik. */
const qTampil = ref('')
const sorotan = computed(() => (page.value === 1 && qTampil.value === '' && kategori.value === '' ? (items.value[0] ?? null) : null))
const baris = computed(() => (sorotan.value ? items.value.slice(1) : items.value))
const pilKategori = computed<SelectOption[]>(() => [{ value: '', label: 'Semua' }, ...opsiKategori.value])

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  const cari = q.value.trim()
  loading.value = true
  error.value = ''
  try {
    const r = await beritaPortalService.list({ page: page.value, per_page: perPage, q: cari || undefined, kategori: kategori.value || undefined })
    if (saya !== token) return
    items.value = r.items
    qTampil.value = cari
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
          <UiSelect v-model="kategori" :options="opsiKategori" clearable size="sm" placeholder="Semua kategori" aria-label="Filter kategori" class="w-full sm:w-52" />
        </div>

        <RouterLink
          v-if="!loading && !error && sorotan"
          :to="{ name: ROUTE_DETAIL_BERITA, params: { id: sorotan.id } }"
          class="block rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
          data-testid="berita-sorotan"
        >
          <BeritaHero :judul="sorotan.judul" :kategori="sorotan.kategori" :ringkasan="sorotan.ringkasan" :info="[fmt(sorotan.tanggal), sorotan.penulis]" :foto-url="sorotan.foto_url" />
        </RouterLink>

        <div v-if="dimuat && !error && (loading || baris.length > 0 || kategori !== '')" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 pt-2">
          <h2 class="text-[1.0625rem] font-semibold leading-[1.625rem] text-v5-text">Berita Terbaru</h2>
          <div v-if="opsiKategori.length > 0" role="group" aria-label="Kategori berita" class="hidden flex-wrap gap-2 sm:flex" data-testid="berita-pil-kategori">
            <button
              v-for="k in pilKategori"
              :key="k.value"
              type="button"
              class="rounded-full border px-3.5 py-1.5 text-[0.8125rem] font-medium leading-5 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
              :class="kategori === k.value ? 'border-brand-primary bg-brand-primary text-white' : 'border-v5-border bg-white/90 text-v5-text-secondary hover:border-v5-border-hover hover:bg-white'"
              :aria-pressed="kategori === k.value"
              @click="kategori = String(k.value)"
            >
              {{ k.label }}
            </button>
          </div>
        </div>

        <UiNotice v-if="error" tone="danger">{{ error }}</UiNotice>
        <UiContentSkeleton v-else-if="loading" varian="daftar" />
        <div v-else-if="dimuat && items.length === 0" data-testid="berita-kosong">
          <UiStateMessage type="no-result" compact title="Belum ada berita yang cocok." />
        </div>

        <ul v-if="!loading && !error && baris.length > 0" class="border-t border-v5-border-subtle" data-testid="berita-daftar">
          <li v-for="b in baris" :key="b.id" class="border-b border-v5-border-subtle">
            <RouterLink :to="{ name: ROUTE_DETAIL_BERITA, params: { id: b.id } }" class="group flex items-start gap-4 rounded-v5-md py-5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary sm:gap-6">
              <span class="block h-[4.75rem] w-[6.5rem] shrink-0 overflow-hidden rounded-v5-md bg-brand-secondary sm:h-[9.375rem] sm:w-[15rem]">
                <GambarKonten v-if="b.foto_url" :path="b.foto_url" alt="" malas class="h-full w-full object-cover" />
                <span v-else class="flex h-full w-full items-center justify-center text-brand-primary/40" aria-hidden="true"><Newspaper class="h-8 w-8 sm:h-10 sm:w-10" /></span>
              </span>
              <span class="flex min-w-0 flex-1 flex-col gap-1.5 sm:gap-2">
                <span v-if="b.kategori" class="text-[0.75rem] font-semibold leading-4 text-brand-primary">{{ b.kategori }}</span>
                <span class="break-words text-[0.9375rem] font-semibold leading-[1.375rem] text-v5-text group-hover:text-brand-primary sm:text-[1.0625rem] sm:leading-[1.625rem]">{{ b.judul }}</span>
                <span v-if="b.ringkasan" class="line-clamp-3 break-words text-[0.875rem] leading-[1.375rem] text-v5-text-secondary">{{ b.ringkasan }}</span>
                <span class="text-[0.75rem] leading-4 text-v5-text-muted">{{ [fmt(b.tanggal), b.penulis].filter(Boolean).join('  ·  ') }}</span>
              </span>
            </RouterLink>
          </li>
        </ul>

        <UiPagination v-if="total > perPage" v-model:page="page" :per-page="perPage" :total="total" />
      </div>
    </UiCard>
  </section>
</template>
