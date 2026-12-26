<script setup lang="ts">
/**
 * Detail berita (route `konten-berita-detail`, param `id`; PRD Fase 7 v2.0 §5.5). Isi HTML terbatas dibersihkan lagi
 * di FE (whitelist yang sama dengan editor) sebelum ditampilkan. 403/404 → pesan, dengan tautan kembali ke portal.
 *
 * CR-344 (Figma B-05 `3040:212371/213251/214126/215022`): kartu kaca, tombol kembali di kepala kartu, galat = `UiStateMessage`
 * dengan tombol kembali (navy). Teks tetap teks `main`.
 *
 * CR-398 (Figma Flow 49 `3315:314388`): sorotan bergambar berisi kategori, judul, ringkasan, dan info; isi di kiri dengan gaya
 * subjudul/kutipan, "Berita lainnya" di kanan (turun ke bawah isi di layar sempit), kartu lampiran dengan nama dan ukuran.
 * CR-399: keterangan gambar di bawah sorotan. Lama baca dihitung dari jumlah kata (200 kata per menit).
 */
import { ArrowLeft, FileText, Paperclip } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import { UiButton, UiCard, UiContentSkeleton, UiStateMessage } from '@/shared/ui'
import { bersihkanHtml } from '@/shared/ui/teksSederhana'

import BeritaHero from '../components/BeritaHero.vue'
import { ROUTE_DETAIL_BERITA, ROUTE_PORTAL_BERITA } from '../routes'
import { beritaPortalService } from '../services/konten.service'
import type { BeritaDetail, BeritaRingkas } from '../types'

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

/** Hanya permintaan terbaru yang boleh menulis hasil (pindah berita lewat "Berita lainnya"). */
let token = 0

const LAINNYA = 3
const KATA_PER_MENIT = 200
const lainnya = ref<BeritaRingkas[]>([])

const lamaBaca = computed(() => {
  const kata = isi.value.replace(/<[^>]*>/g, ' ').split(/\s+/).filter(Boolean).length
  return `${Math.max(1, Math.round(kata / KATA_PER_MENIT))}\u00a0menit\u00a0baca`
})
const info = computed(() => {
  const b = berita.value
  return b ? [[b.penulis, b.asal].filter(Boolean).join(', '), fmt(b.tanggal), lamaBaca.value] : []
})

function ukuranBerkas(byte: number | null | undefined): string {
  if (byte == null) return ''
  return byte < 1024 * 1024 ? `${Math.max(1, Math.round(byte / 1024))} KB` : `${(byte / 1024 / 1024).toFixed(1).replace('.', ',')} MB`
}

/** Pelengkap halaman: gagal dimuat → kotaknya tidak tampil, isi berita tetap terbaca. */
async function muatLainnya(id: string): Promise<void> {
  lainnya.value = []
  try {
    const { items } = await beritaPortalService.list({ page: 1, per_page: LAINNYA + 1 })
    if (id === String(route.params.id ?? '')) lainnya.value = items.filter((b) => b.id !== id).slice(0, LAINNYA)
  } catch {
    // dibiarkan kosong
  }
}

async function load(): Promise<void> {
  const id = String(route.params.id ?? '')
  if (id === '') return
  const saya = ++token
  loading.value = true
  error.value = ''
  galatLampiran.value = ''
  berita.value = null
  void muatLainnya(id)
  try {
    const b = await beritaPortalService.detail(id)
    if (saya !== token) return
    berita.value = b
    isi.value = bersihkanHtml(b.isi)
  } catch (e) {
    if (saya !== token) return
    if (isApiError(e) && (e.status === 403 || e.status === 404)) error.value = 'Berita tidak ditemukan atau tidak tersedia untuk Anda.'
    else error.value = isApiError(e) ? e.message : 'Gagal memuat berita.'
  } finally {
    if (saya === token) loading.value = false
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
    <UiCard glass flush>
      <template #header>
        <p class="text-[1.0625rem] font-semibold leading-9 text-v5-text">Detail Berita</p>
      </template>
      <template #actions>
        <UiButton variant="secondary" size="sm" data-testid="berita-kembali" @click="kembali">
          <template #icon-left><ArrowLeft class="h-4 w-4" aria-hidden="true" /></template>
          Kembali ke berita
        </UiButton>
      </template>

      <div class="border-t border-v5-border-subtle px-5 pb-6 pt-5 sm:pb-10">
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

        <template v-else-if="berita">
          <BeritaHero besar :judul="berita.judul" :kategori="berita.kategori" :ringkasan="berita.ringkasan" :info="info" :foto-url="berita.foto_url" />
          <p v-if="berita.foto_url && berita.keterangan_gambar" class="mt-3 break-words text-[0.75rem] leading-4 text-v5-text-muted" data-testid="berita-keterangan-gambar">{{ berita.keterangan_gambar }}</p>

          <div class="mt-6 flex flex-col gap-8 sm:mt-8 xl:flex-row xl:items-start xl:gap-12">
            <div class="flex min-w-0 flex-1 flex-col gap-6">
              <!-- eslint-disable-next-line vue/no-v-html -- HTML sudah dibersihkan ke whitelist (bersihkanHtml) -->
              <div class="isi-berita break-words" data-testid="berita-isi" v-html="isi" />

              <div v-if="berita.lampiran" class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-3 rounded-v5-md border border-v5-border bg-white/80 px-4 py-4" data-testid="berita-lampiran">
                  <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-v5-sm bg-brand-secondary text-brand-primary" aria-hidden="true"><FileText class="h-[1.375rem] w-[1.375rem]" /></span>
                  <div class="min-w-0 flex-1 basis-40">
                    <p class="break-all text-[0.875rem] font-semibold leading-[1.125rem] text-v5-text">{{ berita.lampiran.nama }}</p>
                    <p class="mt-0.5 text-[0.75rem] leading-4 text-v5-text-muted">{{ ['Lampiran', ukuranBerkas(berita.lampiran.ukuran)].filter(Boolean).join('  ·  ') }}</p>
                  </div>
                  <UiButton variant="secondary" appearance="outline" size="sm" :disabled="membukaLampiran" data-testid="berita-lihat-lampiran" @click="bukaLampiran(berita.lampiran.url)">
                    <template #icon-left><Paperclip class="h-4 w-4" aria-hidden="true" /></template>
                    {{ membukaLampiran ? 'Membuka...' : 'Lihat Lampiran' }}
                  </UiButton>
                </div>
                <p v-if="galatLampiran" class="text-body2 text-danger" role="alert">{{ galatLampiran }}</p>
              </div>
            </div>

            <aside v-if="lainnya.length > 0" class="w-full shrink-0 rounded-2xl border border-v5-border-subtle bg-white/90 px-5 pb-2 pt-5 xl:w-[18.75rem]" aria-labelledby="berita-lainnya-judul" data-testid="berita-lainnya">
              <h2 id="berita-lainnya-judul" class="pb-3 text-[0.6875rem] font-bold uppercase leading-4 tracking-[0.08em] text-brand-primary">Berita lainnya</h2>
              <ul>
                <li v-for="b in lainnya" :key="b.id" class="border-t border-v5-border-subtle">
                  <RouterLink :to="{ name: ROUTE_DETAIL_BERITA, params: { id: b.id } }" class="group block rounded-md py-3 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary">
                    <span class="block break-words text-[0.875rem] font-medium leading-[1.375rem] text-v5-text group-hover:text-brand-primary">{{ b.judul }}</span>
                    <time v-if="fmt(b.tanggal)" class="mt-1 block text-[0.75rem] leading-4 text-v5-text-muted" :datetime="b.tanggal ?? undefined">{{ fmt(b.tanggal) }}</time>
                  </RouterLink>
                </li>
              </ul>
            </aside>
          </div>
        </template>
      </div>
    </UiCard>
  </article>
</template>

<style scoped>
.isi-berita {
  font-size: 1rem;
  line-height: 1.6;
  color: theme('colors.v5.text.secondary');
}
@media (min-width: 640px) {
  .isi-berita {
    font-size: 1.1875rem;
    line-height: 1.5;
  }
}
.isi-berita :deep(* + p),
.isi-berita :deep(* + ul),
.isi-berita :deep(* + ol),
.isi-berita :deep(* + h2),
.isi-berita :deep(* + blockquote) {
  margin-top: 1.375rem;
}
.isi-berita :deep(ul) {
  list-style: disc;
  padding-left: 1.25rem;
}
.isi-berita :deep(ol) {
  list-style: decimal;
  padding-left: 1.5rem;
}
.isi-berita :deep(h2) {
  font-size: 1.37em;
  font-weight: 600;
  line-height: 1.3;
  letter-spacing: -0.01em;
  color: theme('colors.v5.text.DEFAULT');
}
.isi-berita :deep(blockquote) {
  border-left: 4px solid theme('colors.brand.primary.DEFAULT');
  padding: 0.25rem 0 0.25rem 1.25rem;
  font-size: 1.26em;
  font-weight: 600;
  line-height: 1.3;
  letter-spacing: -0.01em;
  color: theme('colors.v5.text.DEFAULT');
}
.isi-berita :deep(a) {
  color: theme('colors.brand.link');
  text-decoration: underline;
}
</style>
