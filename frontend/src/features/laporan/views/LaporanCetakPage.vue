<script setup lang="ts">
/**
 * Halaman cetak laporan (CR-225, putusan Horii 08-12 K-1: cetak = halaman terpisah, bukan PDF). Padanan legacy
 * `views/hr/chart/print/<v>.php` (`format=print`), hanya untuk 8 tipe ber-cetak (`LAPORAN_CETAK`); dibuka di tab baru dari
 * tombol "Cetak" halaman laporan dengan lingkup yang sama (`?lingkup=&id=`). Tanpa layout aplikasi.
 *
 * Isi = legacy: kop (slot opsional, Q1 bertahap — endpoint CR-238 belum ada), judul + nama lingkup, "Periode: <tanggal>",
 * grafik batang (6 tipe, `CETAK_BERGRAFIK`), tabel NO | kategori | seri… | TOTAL dengan SUBTOTAL (Kinerja + PERSENTASE),
 * Detil JF = pohon + GRAND TOTAL. R1: teks tetap ditulis HURUF BESAR literal seperti legacy, header grup kolom per jenis
 * (`CETAK_HEADER_GRUP`), tanggal periode format `dateToUserFull_local2` ("08 Desember 2026"). A4 potret; Strata Pendidikan lanskap. Cetak otomatis sekali setelah data (dan grafik)
 * siap, kecuali Detil JF (Q2 ikut legacy). Bar "Cetak"/"Tutup" tidak ikut tercetak. Data dari `GET statistik/{jenis}`.
 *
 * CR-346 (Figma `3202:229749` potret, `3202:229894` lanskap): tampilan lembar V5 — judul rata kiri, lingkup & periode di
 * baris sendiri, tabel tanpa garis tegak (header & subtotal abu muda, angka rata kanan). Isi/kolom/teks tetap (R1, CR-238).
 */
import { Printer, RefreshCw, X } from 'lucide-vue-next'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { UiBarChart, UiButton, UiContentSkeleton } from '@/shared/ui'

import LaporanKop from '../components/LaporanKop.vue'
import { formatPersen, formatTanggalLegacy } from '../format'
import { isLaporanCetak, laporanService } from '../laporan.service'
import {
  CETAK_BERGRAFIK,
  CETAK_HEADER_GRUP,
  CETAK_LANSKAP,
  CETAK_TANPA_OTOMATIS,
  SERI_PALET,
  isDetailJf,
  type KopLaporan,
  type LaporanData,
  type LaporanTipeCetak,
  type LingkupPilihan,
} from '../types'

const route = useRoute()

const tipe = computed<LaporanTipeCetak>(() => (isLaporanCetak(route.params.tipe) ? route.params.tipe : 'unit-kerja'))
/** `?lingkup=&id=` (dari halaman laporan) → nilai pemilih lingkup. */
const pilihan = computed<LingkupPilihan>(() => {
  const l = route.query.lingkup
  const id = Number(route.query.id)
  if (l === 'kementerian') return 'kementerian'
  if ((l === 'unit' || l === 'satker') && Number.isInteger(id) && id > 0) return `${l}:${id}`
  return ''
})

const data = ref<LaporanData | null>(null)
const kop = ref<KopLaporan | null>(null)
const failure = ref<string | null>(null)
const memuat = ref(false)

const matriks = computed(() => (data.value && !isDetailJf(data.value) ? data.value : null))
const pohon = computed(() => (isDetailJf(data.value) ? data.value : null))
const bergrafik = computed(() => CETAK_BERGRAFIK.includes(tipe.value))
const lanskap = computed(() => CETAK_LANSKAP.includes(tipe.value))
const headerGrup = computed(() => CETAK_HEADER_GRUP[tipe.value] ?? null)
const nf = new Intl.NumberFormat('id-ID')
const warna = (i: number): string => SERI_PALET[i % SERI_PALET.length] ?? '#1e3a8a'
const barSeries = computed(() =>
  (matriks.value?.seri ?? []).map((s, i) => ({ label: s.label, color: warna(i), values: (matriks.value?.baris ?? []).map((b) => b.nilai[i] ?? 0) })),
)

let sudahCetak = false
let timer: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => clearTimeout(timer))

async function load(): Promise<void> {
  memuat.value = true
  failure.value = null
  try {
    // CR-238: kop gagal dimuat → halaman tetap dicetak tanpa kop (tanpa teks tambahan).
    const [hasil, kopHasil] = await Promise.all([laporanService.statistik(tipe.value, pilihan.value), laporanService.kop(pilihan.value).catch(() => null)])
    kop.value = kopHasil
    data.value = hasil
  } catch (error) {
    data.value = null
    failure.value = describeApiError(error).message
  } finally {
    memuat.value = false
  }
}

/** Logo kop (data-URI) selesai didekode sebelum dicetak; gagal dekode tidak menahan cetak. */
async function logoKopSiap(): Promise<void> {
  const logo = [...document.querySelectorAll<HTMLImageElement>('[data-testid="laporan-kop"] img')]
  await Promise.all(logo.map((img) => (typeof img.decode === 'function' ? img.decode().catch(() => undefined) : undefined)))
}

/**
 * Cetak otomatis sekali setelah kop + data tampil (kop dimuat bersama data; logonya didekode dulu); grafik diberi waktu
 * menyelesaikan animasi batangnya (≤ 500 ms).
 */
watch(data, async (d) => {
  if (!d || sudahCetak || CETAK_TANPA_OTOMATIS.includes(tipe.value)) return
  sudahCetak = true
  await nextTick()
  await logoKopSiap()
  timer = setTimeout(() => window.print(), bergrafik.value ? 700 : 100)
})

watch([tipe, pilihan], () => void load(), { immediate: true })

function cetak(): void {
  window.print()
}

function tutup(): void {
  window.close()
}
</script>

<template>
  <div class="halaman-cetak" data-testid="laporan-cetak-page" :aria-busy="memuat">
    <div class="no-print bar-cetak" data-testid="laporan-cetak-bar">
      <UiButton :disabled="!data" data-testid="laporan-cetak-cetak" @click="cetak">
        <template #icon-left><Printer class="h-4 w-4" aria-hidden="true" /></template>
        Cetak
      </UiButton>
      <UiButton variant="secondary" appearance="outline" data-testid="laporan-cetak-tutup" @click="tutup">
        <template #icon-left><X class="h-4 w-4" aria-hidden="true" /></template>
        Tutup
      </UiButton>
    </div>

    <section class="kertas" :class="lanskap ? 'kertas-lanskap' : 'kertas-potret'" :data-orientasi="lanskap ? 'lanskap' : 'potret'">
      <LaporanKop :kop="kop" :lanskap="lanskap" />

      <div v-if="failure" class="no-print galat" role="alert" data-testid="laporan-cetak-failure">
        <p>{{ failure }}</p>
        <UiButton variant="primary" data-testid="laporan-cetak-coba-lagi" @click="load">
          <template #icon-left><RefreshCw class="h-4 w-4" aria-hidden="true" /></template>
          Coba lagi
        </UiButton>
      </div>
      <UiContentSkeleton v-else-if="!data" varian="baris" :jumlah="8" />

      <template v-else>
        <h1 class="judul" data-testid="laporan-cetak-judul">{{ data.judul }}<span class="lingkup">{{ data.lingkup.nama }}</span></h1>
        <p class="periode" data-testid="laporan-cetak-periode">Periode: {{ formatTanggalLegacy(data.periode) }}</p>

        <div v-if="matriks && bergrafik" class="grafik" data-testid="laporan-cetak-grafik">
          <UiBarChart :categories="matriks.baris.map((b) => b.label)" :series="barSeries" :caption="matriks.judul" />
        </div>

        <div v-if="matriks" class="wadah-tabel scrollbar-slim">
          <table class="tabel" data-testid="laporan-cetak-tabel">
            <thead>
              <!-- Legacy print/<v>.php:190-200: NO & kategori rowspan 2, header grup di atas seri + TOTAL. -->
              <tr v-if="headerGrup" data-testid="laporan-cetak-header-grup">
                <th rowspan="2" class="kanan kolom-no">NO</th>
                <th rowspan="2">{{ matriks.label_kategori }}</th>
                <th :colspan="matriks.seri.length + 1" class="tengah">{{ headerGrup }}</th>
              </tr>
              <tr>
                <template v-if="!headerGrup">
                  <th class="kanan kolom-no">NO</th>
                  <th>{{ matriks.label_kategori }}</th>
                </template>
                <th v-for="s in matriks.seri" :key="s.key" class="tengah">{{ s.label }}</th>
                <th class="tengah">TOTAL</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(b, i) in matriks.baris" :key="b.kategori_id">
                <td class="kanan">{{ i + 1 }}</td>
                <td>{{ b.label }}</td>
                <td v-for="(s, n) in matriks.seri" :key="s.key" class="tengah">{{ nf.format(b.nilai[n] ?? 0) }}</td>
                <td class="tengah">{{ nf.format(b.total) }}</td>
              </tr>
            </tbody>
            <tfoot>
              <tr data-testid="laporan-cetak-subtotal">
                <th colspan="2" class="kanan">SUBTOTAL</th>
                <th v-for="(s, n) in matriks.seri" :key="s.key" class="tengah">{{ nf.format(matriks.subtotal[n] ?? 0) }}</th>
                <th class="tengah">{{ nf.format(matriks.total) }}</th>
              </tr>
              <tr v-if="matriks.persentase" data-testid="laporan-cetak-persentase">
                <th colspan="2" class="kanan">PERSENTASE</th>
                <th v-for="(s, n) in matriks.seri" :key="s.key" class="tengah">{{ formatPersen(matriks.persentase[n] ?? 0) }}</th>
                <th class="tengah">{{ formatPersen(matriks.persentase[matriks.seri.length] ?? 0) }}</th>
              </tr>
            </tfoot>
          </table>
        </div>

        <div v-if="pohon" class="wadah-tabel scrollbar-slim">
          <table class="tabel" data-testid="laporan-cetak-pohon">
            <thead>
              <tr>
                <!-- Legacy print/detail_jf.php:210-214 (kolom ketiga = "Grand Total"). -->
                <th class="kanan kolom-no">NO</th>
                <th>JABATAN FUNGSIONAL</th>
                <th class="tengah kolom-angka">PNS</th>
                <th class="tengah kolom-angka">PPPK</th>
                <th class="tengah kolom-angka">GRAND TOTAL</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(k, i) in pohon.kelompok" :key="`k-${i}`">
                <tr class="baris-kelompok">
                  <td class="kanan">{{ i + 1 }}</td>
                  <td>{{ k.label }}</td>
                  <td class="tengah">{{ nf.format(k.pns) }}</td>
                  <td class="tengah">{{ nf.format(k.pppk) }}</td>
                  <td class="tengah">{{ nf.format(k.total) }}</td>
                </tr>
                <tr v-for="(j, n) in k.jabatan" :key="`k-${i}-${n}`">
                  <td colspan="2" class="menjorok">{{ j.label }}</td>
                  <td class="tengah">{{ nf.format(j.pns) }}</td>
                  <td class="tengah">{{ nf.format(j.pppk) }}</td>
                  <td class="tengah">{{ nf.format(j.total) }}</td>
                </tr>
              </template>
            </tbody>
            <tfoot>
              <tr data-testid="laporan-cetak-grand-total">
                <th colspan="2" class="kanan">GRAND TOTAL</th>
                <th class="tengah">{{ nf.format(pohon.grand_total.pns) }}</th>
                <th class="tengah">{{ nf.format(pohon.grand_total.pppk) }}</th>
                <th class="tengah">{{ nf.format(pohon.grand_total.total) }}</th>
              </tr>
            </tfoot>
          </table>
        </div>
      </template>
    </section>
  </div>
</template>

<style scoped>
/* Tata letak cetak ikut legacy `print/<v>.php` (paper-css A4, padding 10 mm, tabel bergaris, header abu). Ukuran memakai
   mm/pt (kertas), di luar penjaga skala px (blok <style>). */
.halaman-cetak {
  min-height: 100vh;
  background: #e5e7eb;
  padding: 6mm 0;
  color: #333;
}
.bar-cetak {
  display: flex;
  justify-content: center;
  gap: 3mm;
  margin-bottom: 5mm;
}
.kertas {
  margin: 0 auto;
  background: #fff;
  padding: 10mm;
  box-shadow: 0 1mm 4mm rgb(0 0 0 / 0.15);
}
.kertas-potret {
  width: 210mm;
  min-height: 297mm;
}
.kertas-lanskap {
  width: 297mm;
  min-height: 210mm;
  page: lanskap;
}
.judul {
  margin: 5mm 0 0;
  font-size: 15pt;
  font-weight: 600;
  text-transform: uppercase;
  color: #1f2937;
}
.judul .lingkup {
  display: block;
  margin-top: 1.5mm;
  font-size: 9.5pt;
  font-weight: 400;
  text-transform: none;
  color: #4b5563;
}
.periode {
  margin: 1.5mm 0 5mm;
  font-size: 9.5pt;
  color: #4b5563;
}
.grafik {
  margin: 0 0 5mm;
  break-inside: avoid;
}
.galat {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3mm;
  padding: 10mm 0;
}
.tabel {
  width: 100%;
  border-collapse: collapse;
  font-size: 9pt;
  color: #1f2937;
}
.tabel th,
.tabel td {
  border-bottom: 1px solid #e5e7eb;
  padding: 1.8mm 2mm;
  vertical-align: top;
}
.tabel thead th,
.tabel tfoot th {
  background: #eeeeef;
  font-weight: 600;
  text-transform: uppercase;
  text-align: left;
}
.tabel tr {
  break-inside: avoid;
}
.tabel .kanan,
.tabel .tengah {
  text-align: right;
}
.tabel thead .tengah[colspan] {
  text-align: center;
}
.kolom-no {
  width: 10mm;
}
.kolom-angka {
  width: 26mm;
}
.baris-kelompok td {
  font-weight: 600;
  background: #f6f6f7;
}
.menjorok {
  padding-left: 17mm !important;
}

/* CR-385 (U-34): di layar yang lebih sempit dari kertas (HP, tablet) lembar mengikuti lebar layar dan tabel menggulir di
   dalam lembar. Hanya `screen`: hasil cetak tetap A4. */
@media screen {
  .kertas {
    max-width: 100%;
  }
  .wadah-tabel {
    overflow-x: auto;
  }
}
@media screen and (max-width: 640px) {
  .halaman-cetak {
    padding: 4mm 3mm;
  }
  .kertas {
    min-height: 0;
    padding: 4mm;
  }
}

@page {
  size: A4;
  margin: 0;
}
@page lanskap {
  size: A4 landscape;
}
@media print {
  .no-print {
    display: none !important;
  }
  .halaman-cetak {
    background: #fff;
    padding: 0;
    min-height: 0;
  }
  .kertas {
    box-shadow: none;
    margin: 0;
  }
  .kertas-potret,
  .kertas-lanskap {
    min-height: 0;
  }
}
</style>
