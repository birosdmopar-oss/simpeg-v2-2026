<script setup lang="ts">
/**
 * Laporan statistik kepegawaian F-03 (MAKE-036; mockup §4.1.3 Gambar 15/16). Satu halaman untuk 7 tipe
 * (`/laporan/:tipe`): pemilih lingkup (dari `statistik/lingkup`), diagram batang, dua donat, tabel dengan bilah progres
 * + baris Subtotal (dari server), ekspor Excel (`statistik/{jenis}/xlsx`). Akses: role 1, 3, 4, 5, 8; role 3 hanya
 * lingkup miliknya (pilihan lain tidak ditawarkan; backend tetap 403). Data dari API, tidak ada data contoh.
 *
 * CR-225 (putusan Horii 08-12, K-1/K-4): 11 tipe urutan legacy (+ Fungsional, Detil JF, Agama, Kinerja). Tombol: "Unduh
 * semua (Excel)" (semua tipe, `statistik/semua/xlsx`), "Cetak" (8 tipe, halaman cetak terpisah di tab baru), menu Ekspor
 * Excel (semua) + PDF (8 tipe, `statistik/{jenis}/pdf`). Kinerja = bulan berjalan tanpa pemilih + baris Persentase
 * (periode BKN belum ada → tabel nol, ikut legacy). Detil JF = tabel pohon (kelompok → jabatan, Grand Total), tanpa grafik.
 */
import { FileSpreadsheet, Printer } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBarChart, UiButton, UiCard, UiDonutChart, UiExportMenu, UiNotice, UiProgressBar, UiSearchInput, UiSelect, UiContentSkeleton } from '@/shared/ui'
import type { ExportFormat, SelectOption } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'

import { isLaporanCetak, isLaporanTipe, laporanService, lingkupKeQuery, punyaPdf } from '../laporan.service'
import {
  DONAT_PALET,
  LAPORAN_LABEL,
  PROGRES_TONE,
  SERI_PALET,
  isDetailJf,
  type LaporanData,
  type LaporanTipe,
  type LingkupPilihan,
  type LingkupTersedia,
  type StatistikData,
} from '../types'
import { formatPersen } from '../format'

const route = useRoute()
const router = useRouter()
const mentah = ref<LaporanData | null>(null)
/** Bentuk matriks (10 tipe); null untuk Detil JF (pohon). */
const data = computed<StatistikData | null>(() => (mentah.value && !isDetailJf(mentah.value) ? mentah.value : null))
const pohon = computed(() => (isDetailJf(mentah.value) ? mentah.value : null))
const lingkupTersedia = ref<LingkupTersedia | null>(null)
const pilihan = ref<LingkupPilihan>('')
const search = ref('')
const notice = ref<string | null>(null)
const failure = ref<string | null>(null)
const memuat = ref(false)
const mengekspor = ref(false)
const mengunduhSemua = ref(false)
const nf = new Intl.NumberFormat('id-ID')
const tipe = computed<LaporanTipe>(() => (isLaporanTipe(route.params.tipe) ? route.params.tipe : 'unit-kerja'))
// CR-212: satu format → tombol langsung "Ekspor Excel"; CR-225 K-1: + PDF untuk 8 tipe legacy → menu Ekspor.
const FORMATS = computed<ExportFormat[]>(() => [
  { key: 'xlsx', isi: 'Jumlah pegawai sesuai lingkup' },
  ...(punyaPdf(tipe.value) ? [{ key: 'pdf' as const, isi: 'Jumlah pegawai sesuai lingkup' }] : []),
])
const bisaCetak = computed(() => isLaporanCetak(tipe.value))
/** Detil JF berbentuk pohon (tanpa grafik/donat); ditentukan dari tipe supaya tata letak tidak melompat saat memuat. */
const modePohon = computed(() => tipe.value === 'detail-jf')

/** Opsi pemilih lingkup: kementerian (bila boleh), tiap unit, lalu satker di bawahnya (indentasi). */
const lingkupOptions = computed<SelectOption[]>(() => {
  const l = lingkupTersedia.value
  if (!l) return []
  const opsi: SelectOption[] = []
  if (l.kementerian) opsi.push({ value: 'kementerian', label: `${l.kementerian.nama} (per unit)` })
  for (const u of l.unit) {
    if (u.pilih_unit !== false) opsi.push({ value: `unit:${u.id}`, label: u.nama })
    for (const s of u.satker) opsi.push({ value: `satker:${s.id}`, label: `— ${s.nama}` })
  }
  return opsi
})

async function muatLingkup(): Promise<void> {
  try {
    lingkupTersedia.value = await laporanService.lingkup()
  } catch (error) {
    failure.value = describeApiError(error).message
  }
}

/** R1: token permintaan — respons basi (tipe/lingkup sudah berganti, mis. matriks → pohon) diabaikan. */
let permintaan = 0
async function load(): Promise<void> {
  const ini = ++permintaan
  memuat.value = true
  failure.value = null
  try {
    const hasil = await laporanService.statistik(tipe.value, pilihan.value)
    if (ini === permintaan) mentah.value = hasil
  } catch (error) {
    if (ini === permintaan) {
      mentah.value = null
      failure.value = describeApiError(error).message
    }
  } finally {
    if (ini === permintaan) memuat.value = false
  }
}

void muatLingkup()
// CR-287: berganti sub menu (tipe) → data tipe lama dikosongkan supaya skeleton tampil sampai respons tipe baru tiba (tanpa isi
// laporan sebelumnya). Muat ulang tipe yang SAMA (lingkup/cari) tetap mempertahankan baris lama (CR-082, `watch(pilihan)`).
watch(
  tipe,
  (_baru, lama) => {
    search.value = ''
    if (lama !== undefined) mentah.value = null
    void load()
  },
  { immediate: true },
)
watch(pilihan, () => void load())

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return (data.value?.baris ?? []).filter((b) => b.label.toLowerCase().includes(q))
})
const mencari = computed(() => search.value.trim() !== '')
/** Subtotal mengikuti pencarian (CR-064): dijumlah dari baris yang tampil; tanpa pencarian = angka server. */
const subtotalTampil = computed(() => {
  const d = data.value
  if (!d) return { nilai: [] as number[], total: 0 }
  if (!mencari.value) return { nilai: d.subtotal, total: d.total }
  return {
    nilai: d.seri.map((_, i) => filtered.value.reduce((jumlah, b) => jumlah + (b.nilai[i] ?? 0), 0)),
    total: filtered.value.reduce((jumlah, b) => jumlah + b.total, 0),
  }
})
const kosong = computed(() => data.value !== null && data.value.baris.length === 0)
const persentase = computed(() => data.value?.persentase ?? null)
const seri = computed(() => data.value?.seri ?? [])
const warna = (i: number): string => SERI_PALET[i % SERI_PALET.length] ?? '#1e3a8a'
const tone = (i: number) => PROGRES_TONE[i % PROGRES_TONE.length] ?? 'primary'
const maksSeri = computed(() => seri.value.map((_, i) => Math.max(1, ...(data.value?.baris ?? []).map((b) => b.nilai[i] ?? 0))))
const barSeries = computed(() => seri.value.map((s, i) => ({ label: s.label, color: warna(i), values: (data.value?.baris ?? []).map((b) => b.nilai[i] ?? 0) })))
const donutBaris = computed(() => (data.value?.baris ?? []).map((b, i) => ({ label: b.label, value: b.total, color: DONAT_PALET[i % DONAT_PALET.length] ?? '#1e3a8a' })))
const donutSeri = computed(() => seri.value.map((s, i) => ({ label: s.label, value: data.value?.subtotal[i] ?? 0, color: warna(i) })))
const judul = computed(() => mentah.value?.judul ?? `Laporan ${LAPORAN_LABEL[tipe.value]}`)
const crumbs = computed(() => [{ label: 'Home', to: { name: 'home' } }, { label: 'Laporan' }, { label: judul.value }])
const periode = computed(() => (mentah.value ? new Date(`${mentah.value.periode}T00:00:00`).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : ''))

async function onExport(format: ExportFormat['key']): Promise<void> {
  if (mengekspor.value || (format !== 'xlsx' && !(format === 'pdf' && punyaPdf(tipe.value)))) return
  mengekspor.value = true
  try {
    simpanBerkas(await (format === 'pdf' ? laporanService.pdf(tipe.value, pilihan.value) : laporanService.xlsx(tipe.value, pilihan.value)))
  } catch (error) {
    notice.value = `Gagal mengekspor: ${describeApiError(error).message}`
  } finally {
    mengekspor.value = false
  }
}

/** Unduh semua (K-3): satu XLSX 11 sheet untuk lingkup yang sedang dipilih. */
async function unduhSemua(): Promise<void> {
  if (mengunduhSemua.value) return
  mengunduhSemua.value = true
  try {
    simpanBerkas(await laporanService.semuaXlsx(pilihan.value))
  } catch (error) {
    notice.value = `Gagal mengekspor: ${describeApiError(error).message}`
  } finally {
    mengunduhSemua.value = false
  }
}

/** Cetak (K-1, ikut legacy `target=_BLANK`): halaman cetak terpisah di tab baru dengan lingkup yang sama. */
function cetak(): void {
  const href = router.resolve({ name: 'laporan-cetak', params: { tipe: tipe.value }, query: { ...lingkupKeQuery(pilihan.value) } }).href
  window.open(href, '_blank', 'noopener')
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiNotice v-if="notice" tone="info" dismissible class="mb-4" @dismiss="notice = null">{{ notice }}</UiNotice>
    <UiNotice v-if="failure" tone="danger" class="mb-4" data-testid="laporan-failure">{{ failure }}</UiNotice>

    <!-- Berisi grafik dan kartu komposisi: menggulir normal, bukan `page-fill` (AGENTS §3.4, CR-069). CR-225: Detil JF
         hanya tabel pohon → `page-fill` + kartu `fill` + `table-fill` (hanya badan tabel yang menggulir). -->
    <div :class="modePohon ? 'page-fill flex flex-col gap-5' : 'flex flex-col gap-5'" data-testid="laporan-page" :aria-busy="memuat">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-h2 font-semibold text-slate-900">{{ judul }}</h1>
          <p v-if="mentah" class="text-body2 text-v5-text-secondary">{{ mentah.lingkup.nama }} · Data per {{ periode }}</p>
        </div>
        <!-- Urutan legacy (`views/hr/chart/<v>.php:12-16`): Unduh semua, lalu Cetak · Ekspor. -->
        <div class="flex flex-wrap items-center gap-2">
          <UiButton variant="primary" appearance="outline" :disabled="!mentah" :loading="mengunduhSemua" data-testid="laporan-unduh-semua" @click="unduhSemua">
            <template #icon-left><FileSpreadsheet class="h-4 w-4" aria-hidden="true" /></template>
            Unduh semua (Excel)
          </UiButton>
          <UiButton v-if="bisaCetak" variant="secondary" appearance="outline" :disabled="!mentah" data-testid="laporan-cetak" @click="cetak">
            <template #icon-left><Printer class="h-4 w-4" aria-hidden="true" /></template>
            Cetak
          </UiButton>
          <div data-testid="laporan-export">
            <UiExportMenu :formats="FORMATS" :disabled="!mentah" :loading="mengekspor" @select="onExport" />
          </div>
        </div>
      </div>

      <!-- CR-225: Detil JF = tabel pohon tanpa grafik (legacy `print/detail_jf.php`). -->
      <UiCard v-if="modePohon" :title="`Tabel ${judul}`" flush fill data-testid="laporan-detail-jf">
        <div v-if="lingkupOptions.length" class="mb-4 max-w-md px-5" data-testid="laporan-lingkup">
          <UiSelect v-model="pilihan" label="Lingkup" :options="lingkupOptions" placeholder="Lingkup bawaan akun" clearable />
        </div>
        <UiContentSkeleton v-if="!pohon && !failure" varian="baris" class="px-5 pb-5" />
        <div v-if="pohon" class="table-fill scrollbar-slim overflow-x-auto pb-2">
          <table class="w-full min-w-[36rem] border-collapse text-left text-body1" data-testid="laporan-pohon">
            <thead>
              <tr class="border-y border-slate-200 text-body2 font-semibold text-slate-900">
                <th scope="col" class="w-12 px-5 py-3 text-right">No</th>
                <th scope="col" class="px-5 py-3">Jabatan Fungsional</th>
                <th v-for="k in pohon.kolom" :key="k" scope="col" class="px-5 py-3 text-right">{{ k }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <template v-for="(k, i) in pohon.kelompok" :key="`k-${i}`">
                <tr class="bg-slate-50/70 font-semibold text-slate-900" :data-testid="`laporan-kelompok-${i}`">
                  <td class="px-5 py-3 text-right tabular-nums">{{ i + 1 }}</td>
                  <td class="px-5 py-3">{{ k.label }}</td>
                  <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(k.pns) }}</td>
                  <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(k.pppk) }}</td>
                  <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(k.total) }}</td>
                </tr>
                <tr v-for="(j, n) in k.jabatan" :key="`k-${i}-${n}`" class="text-slate-700" :data-testid="`laporan-jabatan-${i}-${n}`">
                  <td />
                  <td class="py-2.5 pl-11 pr-5">{{ j.label }}</td>
                  <td class="px-5 py-2.5 text-right tabular-nums">{{ nf.format(j.pns) }}</td>
                  <td class="px-5 py-2.5 text-right tabular-nums">{{ nf.format(j.pppk) }}</td>
                  <td class="px-5 py-2.5 text-right tabular-nums">{{ nf.format(j.total) }}</td>
                </tr>
              </template>
              <tr v-if="pohon.kelompok.length === 0">
                <td colspan="5" class="px-5 py-10 text-center text-slate-500" data-testid="laporan-kosong">Tidak ada data pada lingkup ini</td>
              </tr>
              <tr class="bg-brand-primary/5 font-semibold text-slate-900" data-testid="laporan-grand-total">
                <td colspan="2" class="px-5 py-3 text-right">Grand Total</td>
                <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(pohon.grand_total.pns) }}</td>
                <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(pohon.grand_total.pppk) }}</td>
                <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(pohon.grand_total.total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </UiCard>

      <UiCard v-if="!modePohon" title="Jumlah Pegawai" :subtitle="data ? `Per ${data.label_kategori}` : ''">
        <div v-if="lingkupOptions.length" class="mb-4 max-w-md" data-testid="laporan-lingkup">
          <UiSelect v-model="pilihan" label="Lingkup" :options="lingkupOptions" placeholder="Lingkup bawaan akun" clearable />
        </div>
        <p v-if="kosong" class="py-10 text-center text-slate-500" data-testid="laporan-kosong">Tidak ada data pada lingkup ini</p>
        <UiBarChart v-else-if="data" :categories="data.baris.map((b) => b.label)" :series="barSeries" :caption="judul" />
        <UiContentSkeleton v-else-if="!failure" varian="grafik" />
      </UiCard>

      <div v-if="data && !kosong" class="grid gap-5 lg:grid-cols-2">
        <UiCard :title="`Komposisi per ${data.label_kategori}`" subtitle="Total pegawai per baris">
          <UiDonutChart :slices="donutBaris" legend="bottom" :caption="`Komposisi per ${data.label_kategori}`" />
        </UiCard>
        <UiCard title="Komposisi per Seri" subtitle="Subtotal tiap seri">
          <UiDonutChart :slices="donutSeri" legend="bottom" caption="Komposisi per seri" />
        </UiCard>
      </div>

      <UiCard v-if="data && !kosong" :title="`Tabel ${judul}`" flush fill>
        <div class="flex min-h-0 flex-1 flex-col gap-4 pb-5">
          <div class="w-64 max-w-full px-5"><UiSearchInput v-model="search" placeholder="Cari baris" label="Cari baris laporan" /></div>
          <div class="table-fill scrollbar-slim overflow-x-auto">
            <table class="w-full min-w-[40rem] border-collapse text-left text-body1" data-testid="laporan-table">
              <thead>
                <tr class="border-y border-slate-200 text-body2 font-semibold text-slate-900">
                  <th scope="col" class="px-5 py-3">{{ data.label_kategori }}</th>
                  <th v-for="s in seri" :key="s.key" scope="col" class="px-5 py-3">{{ s.label }}</th>
                  <th scope="col" class="px-5 py-3 text-right">Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200">
                <tr v-for="b in filtered" :key="b.kategori_id" :data-testid="`laporan-row-${b.kategori_id}`">
                  <td class="px-5 py-3 text-slate-800">{{ b.label }}</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3">
                    <div class="flex items-center gap-3">
                      <span class="w-12 tabular-nums">{{ nf.format(b.nilai[i] ?? 0) }}</span>
                      <UiProgressBar class="w-28" :value="b.nilai[i] ?? 0" :max="maksSeri[i] ?? 1" :tone="tone(i)" :label="`${s.label} ${b.label}`" />
                    </div>
                  </td>
                  <td class="px-5 py-3 text-right font-medium tabular-nums">{{ nf.format(b.total) }}</td>
                </tr>
                <tr v-if="filtered.length === 0">
                  <td :colspan="seri.length + 2" class="px-5 py-10 text-center text-slate-500" data-testid="laporan-empty">
                    Tidak ada baris yang cocok
                  </td>
                </tr>
                <tr class="bg-brand-primary/5 font-semibold text-slate-900" data-testid="laporan-subtotal">
                  <td class="px-5 py-3">{{ mencari ? `Subtotal hasil pencarian (${filtered.length} baris)` : 'Subtotal' }}</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3 tabular-nums">{{ nf.format(subtotalTampil.nilai[i] ?? 0) }}</td>
                  <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(subtotalTampil.total) }}</td>
                </tr>
                <tr v-if="persentase && !mencari" class="font-semibold text-slate-900" data-testid="laporan-persentase">
                  <td class="px-5 py-3">Persentase</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3 tabular-nums">{{ formatPersen(persentase[i] ?? 0) }}</td>
                  <td class="px-5 py-3 text-right tabular-nums">{{ formatPersen(persentase[seri.length] ?? 0) }}</td>
                </tr>
                <tr v-if="mencari" class="text-body2 text-slate-600" data-testid="laporan-total-keseluruhan">
                  <td class="px-5 py-3">Total keseluruhan lingkup</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3 tabular-nums">{{ nf.format(data.subtotal[i] ?? 0) }}</td>
                  <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(data.total) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
