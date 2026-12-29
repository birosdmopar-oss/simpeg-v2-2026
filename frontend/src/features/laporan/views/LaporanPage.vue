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
 *
 * CR-346 (V5 Fase 7, section Figma Laporan `3181:230192`): satu kartu kaca berjudul laporan (aksi di kepala kartu) berisi
 * Jumlah Pegawai (lingkup + grafik) dan Komposisi Pegawai (2 kartu donat bertotal), lalu kartu "Rincian per …" (cari + tabel).
 * Keadaan memuat = skeleton; kosong/galat = `UiStateMessage` di dalam kartu (pemilih lingkup tetap tampil). Data/aksi tetap.
 */
import { FileSpreadsheet, Printer, RefreshCw } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBarChart, UiButton, UiCard, UiContentSkeleton, UiExportMenu, UiNotice, UiSearchInput, UiSelect, UiStateMessage } from '@/shared/ui'
import type { ExportFormat, SelectOption } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'

import { isLaporanCetak, isLaporanTipe, laporanService, lingkupKeQuery, punyaPdf } from '../laporan.service'
import {
  DONAT_PALET,
  LAPORAN_LABEL,
  isDetailJf,
  warnaSeri,
  type LaporanData,
  type LaporanTipe,
  type LingkupPilihan,
  type LingkupTersedia,
  type StatistikData,
} from '../types'
import LaporanKomposisi from '../components/LaporanKomposisi.vue'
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
const kosong = computed(() => data.value !== null && (data.value.baris.length === 0 || data.value.total === 0))
const persentase = computed(() => data.value?.persentase ?? null)
const seri = computed(() => data.value?.seri ?? [])
const barSeries = computed(() => seri.value.map((s, i) => ({ label: s.label, color: warnaSeri(s, i), values: (data.value?.baris ?? []).map((b) => b.nilai[i] ?? 0) })))
const donutBaris = computed(() => (data.value?.baris ?? []).map((b, i) => ({ label: b.label, value: b.total, color: DONAT_PALET[i % DONAT_PALET.length] ?? '#1e3a8a' })))
const donutSeri = computed(() => seri.value.map((s, i) => ({ label: s.label, value: data.value?.subtotal[i] ?? 0, color: warnaSeri(s, i) })))
/**
 * CR-386 (U-21): lebar kategori mengikuti jumlah seri (batang 8px + jarak 6px, tepi 16px). Dengan lebar bawaan 88px, jarak antar
 * 17 batang Golongan sudah menghabiskan tempat sehingga batangnya 0px di HP; grafik menggulir mendatar bila tidak muat.
 */
const lebarKategori = computed(() => Math.max(88, seri.value.length * 14 + 16))
const judul = computed(() => mentah.value?.judul ?? `Laporan ${LAPORAN_LABEL[tipe.value]}`)
const crumbs = computed(() => [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Laporan' }, { label: judul.value }])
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

    <!-- Berisi grafik dan kartu komposisi: menggulir normal, bukan `page-fill` (AGENTS §3.4, CR-069). CR-225: Detil JF
         hanya tabel pohon → `page-fill` + kartu `fill` + `table-fill` (hanya badan tabel yang menggulir). -->
    <div :class="modePohon ? 'page-fill flex flex-col gap-5' : 'flex flex-col gap-5'" data-testid="laporan-page" :aria-busy="memuat">
      <UiCard glass :fill="modePohon" flush>
        <template #header>
          <h1 class="text-h5 font-semibold text-v5-text">{{ judul }}</h1>
        </template>
        <!-- Urutan legacy (`views/hr/chart/<v>.php:12-16`): Unduh semua, lalu Cetak · Ekspor. -->
        <template #actions>
          <UiButton variant="secondary" appearance="outline" :disabled="!mentah" :loading="mengunduhSemua" data-testid="laporan-unduh-semua" @click="unduhSemua">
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
        </template>

        <div class="flex min-h-0 flex-1 flex-col gap-5 border-t border-slate-200/70 pt-4" :class="modePohon ? '' : 'px-5 pb-5'">
          <p v-if="mentah" class="text-body2 text-v5-text-secondary" :class="modePohon ? 'px-5' : ''">{{ mentah.lingkup.nama }} · Data per {{ periode }}</p>
          <p v-if="mentah && tipe === 'unit-kerja'" class="-mt-3 text-caption text-v5-text-muted" data-testid="laporan-cakupan">Hanya PNS dan PPPK yang memiliki unit kerja.</p>

          <section v-if="!modePohon" class="flex flex-col gap-3">
            <div>
              <h2 class="text-body1 font-semibold text-v5-text">Jumlah Pegawai</h2>
              <p v-if="data" class="text-caption text-v5-text-muted">Per {{ data.label_kategori }}</p>
            </div>
            <div v-if="lingkupOptions.length" class="max-w-md" data-testid="laporan-lingkup">
              <UiSelect v-model="pilihan" label="Lingkup" :options="lingkupOptions" placeholder="Lingkup bawaan akun" clearable />
            </div>
          </section>
          <div v-else-if="lingkupOptions.length" class="max-w-md px-5" data-testid="laporan-lingkup">
            <UiSelect v-model="pilihan" label="Lingkup" :options="lingkupOptions" placeholder="Lingkup bawaan akun" clearable />
          </div>

          <div v-if="failure" class="mx-auto w-full max-w-lg rounded-v5-lg bg-white/80 shadow-card" data-testid="laporan-failure">
            <UiStateMessage type="error" title="Laporan gagal dimuat" :description="failure">
              <template #actions>
                <UiButton variant="primary" size="sm" data-testid="laporan-muat-ulang" @click="load">
                  <template #icon-left><RefreshCw class="h-4 w-4" aria-hidden="true" /></template>
                  Muat Ulang
                </UiButton>
              </template>
            </UiStateMessage>
          </div>

          <!-- CR-225: Detil JF = tabel pohon tanpa grafik (legacy `print/detail_jf.php`). -->
          <template v-else-if="modePohon">
            <UiContentSkeleton v-if="!pohon" varian="baris" class="px-5 pb-5" />
            <div v-else class="table-fill scrollbar-slim overflow-x-auto pb-2" data-testid="laporan-detail-jf">
              <table class="tabel-rapat w-full border-collapse sm:min-w-[36rem] text-left text-body2" data-testid="laporan-pohon">
                <thead>
                  <tr class="bg-slate-100/80 text-caption font-medium text-v5-text-muted">
                    <th scope="col" class="w-12 px-5 py-3 text-right">No</th>
                    <th scope="col" class="px-5 py-3">Jabatan Fungsional</th>
                    <th v-for="k in pohon.kolom" :key="k" scope="col" class="px-5 py-3 text-right">{{ k }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70">
                  <template v-for="(k, i) in pohon.kelompok" :key="`k-${i}`">
                    <tr class="bg-slate-100/60 font-semibold text-v5-text" :data-testid="`laporan-kelompok-${i}`">
                      <td class="px-5 py-3 text-right tabular-nums">{{ i + 1 }}</td>
                      <td class="px-5 py-3">{{ k.label }}</td>
                      <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(k.pns) }}</td>
                      <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(k.pppk) }}</td>
                      <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(k.total) }}</td>
                    </tr>
                    <tr v-for="(j, n) in k.jabatan" :key="`k-${i}-${n}`" class="text-v5-text" :data-testid="`laporan-jabatan-${i}-${n}`">
                      <td />
                      <td class="py-3 !pl-11 pr-5 max-sm:!pl-4">{{ j.label }}</td>
                      <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(j.pns) }}</td>
                      <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(j.pppk) }}</td>
                      <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(j.total) }}</td>
                    </tr>
                  </template>
                  <tr v-if="pohon.kelompok.length === 0">
                    <td colspan="5" class="p-0" data-testid="laporan-kosong"><div class="isi-kosong px-5 py-10 text-center text-v5-text-muted">Tidak ada data pada lingkup ini</div></td>
                  </tr>
                  <tr class="bg-slate-100/80 text-v5-text" data-testid="laporan-grand-total">
                    <td colspan="2" class="px-5 py-3 text-right">Grand Total</td>
                    <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(pohon.grand_total.pns) }}</td>
                    <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(pohon.grand_total.pppk) }}</td>
                    <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(pohon.grand_total.total) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <div v-else-if="kosong" class="mx-auto w-full max-w-lg rounded-v5-lg bg-white/80 shadow-card" data-testid="laporan-kosong">
            <UiStateMessage type="no-data" title="Tidak ada data pada lingkup ini" description="Ubah lingkup untuk melihat laporan unit lain." />
          </div>

          <template v-else-if="data">
            <UiBarChart :categories="data.baris.map((b) => b.label)" :series="barSeries" :caption="judul" :min-category-width="lebarKategori" />
            <section class="flex flex-col gap-3">
              <h2 class="text-body1 font-semibold text-v5-text">Komposisi Pegawai</h2>
              <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                <LaporanKomposisi :judul="`Komposisi per ${data.label_kategori}`" :keterangan="`Total pegawai ${nf.format(data.total)}`" :slices="donutBaris" />
                <LaporanKomposisi judul="Komposisi per Seri" keterangan="Lingkup terpilih" :slices="donutSeri" />
              </div>
            </section>
          </template>

          <template v-else>
            <UiContentSkeleton varian="grafik" />
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
              <UiContentSkeleton varian="statistik" />
              <UiContentSkeleton varian="statistik" />
            </div>
          </template>
        </div>
      </UiCard>

      <UiCard v-if="data && !kosong && !failure" glass flush fill :title="`Rincian per ${data.label_kategori}`" :subtitle="`Jumlah pegawai menurut ${data.label_kategori} · Data per ${periode}`">
        <div class="flex min-h-0 flex-1 flex-col gap-4 pb-5">
          <div class="w-64 max-w-full px-5"><UiSearchInput v-model="search" placeholder="Cari baris" label="Cari baris laporan" /></div>
          <div class="table-fill tabel-isi scrollbar-slim overflow-x-auto">
            <table class="tabel-rapat w-full border-collapse sm:min-w-[40rem] text-left text-body2" data-testid="laporan-table">
              <thead>
                <tr class="bg-slate-100/80 text-caption font-medium text-v5-text-muted">
                  <th scope="col" class="px-5 py-3">{{ data.label_kategori }}</th>
                  <th v-for="s in seri" :key="s.key" scope="col" class="px-5 py-3">{{ s.label }}</th>
                  <th scope="col" class="px-5 py-3 text-right">Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200/70">
                <tr v-for="b in filtered" :key="b.kategori_id" class="font-medium text-v5-text" :data-testid="`laporan-row-${b.kategori_id}`">
                  <td class="px-5 py-3.5">{{ b.label }}</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3.5 tabular-nums">{{ nf.format(b.nilai[i] ?? 0) }}</td>
                  <td class="px-5 py-3.5 text-right tabular-nums">{{ nf.format(b.total) }}</td>
                </tr>
                <tr v-if="filtered.length === 0">
                  <td :colspan="seri.length + 2" class="p-0" data-testid="laporan-empty">
                    <div class="isi-kosong px-5 py-10 text-center text-v5-text-muted">
                      Tidak ada baris yang cocok
                    </div>
                  </td>
                </tr>
                <tr class="font-semibold text-v5-text" data-testid="laporan-subtotal">
                  <td class="px-5 py-3.5">{{ mencari ? `Subtotal hasil pencarian (${filtered.length} baris)` : 'Subtotal' }}</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3.5 tabular-nums">{{ nf.format(subtotalTampil.nilai[i] ?? 0) }}</td>
                  <td class="px-5 py-3.5 text-right tabular-nums">{{ nf.format(subtotalTampil.total) }}</td>
                </tr>
                <tr v-if="persentase && !mencari" class="font-semibold text-v5-text" data-testid="laporan-persentase">
                  <td class="px-5 py-3.5">Persentase</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3.5 tabular-nums">{{ formatPersen(persentase[i] ?? 0) }}</td>
                  <td class="px-5 py-3.5 text-right tabular-nums">{{ formatPersen(persentase[seri.length] ?? 0) }}</td>
                </tr>
                <tr v-if="mencari" class="text-v5-text-secondary" data-testid="laporan-total-keseluruhan">
                  <td class="px-5 py-3.5">Total keseluruhan lingkup</td>
                  <td v-for="(s, i) in seri" :key="s.key" class="px-5 py-3.5 tabular-nums">{{ nf.format(data.subtotal[i] ?? 0) }}</td>
                  <td class="px-5 py-3.5 text-right tabular-nums">{{ nf.format(data.total) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
