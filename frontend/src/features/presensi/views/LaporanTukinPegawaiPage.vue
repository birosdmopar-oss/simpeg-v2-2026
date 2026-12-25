<script setup lang="ts">
/**
 * Laporan Tukin per pegawai (PRD 5C §7.3; `GET presensi/tukin/laporan/{nip}?bulan=`): kartu identitas, periode (+ catatan
 * "dihitung sampai" untuk periode berjalan), ringkasan kode, tabel harian ber-color-coding, rincian & total, penyesuaian,
 * keterangan, dan Unduh PDF. Varian "Saya" (role 2/6/7) memakai NIP akun tanpa input NIP; membuka NIP lain → 403 dari
 * server ditampilkan sebagai pesan. Halaman menggulir normal (bukan daftar ber-tabel, AGENTS.md §3.4).
 */
import { ChevronLeft, Download } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { onBeforeRouteUpdate, useRoute, useRouter, type LocationQuery } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { UiButton, UiCard, UiContentSkeleton, UiNotice, UiStateMessage, UiTextField, useToast } from '@/shared/ui'

import LegendaStatusPresensi from '../components/LegendaStatusPresensi.vue'
import TabelHarianTukin from '../components/TabelHarianTukin.vue'
import { bulanPeriodeTukinWib } from '../composables/useFilterLaporan'
import { persenId } from '../format'
import { laporanTukinService, pesanGalatLaporan } from '../services/laporanTukin.service'
import type { LaporanTukinPegawai } from '../types.laporan.tukin'

const props = withDefaults(defineProps<{ saya?: boolean }>(), { saya: false })

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const nip = computed(() => (props.saya ? (auth.user?.nip ?? '') : String(route.params.nip ?? '')))
const POLA_BULAN = /^\d{4}-(0[1-9]|1[0-2])$/
/** Bulan dari query URL bila sah; bawaan = periode Tukin berjalan (16–15, legacy `list_lt`). */
function bulanDariQuery(q: LocationQuery): string {
  return typeof q.bulan === 'string' && POLA_BULAN.test(q.bulan) ? q.bulan : bulanPeriodeTukinWib()
}
const bulan = ref(bulanDariQuery(route.query))
/** NIP halaman yang sedang tampil (ikut rute; diperbarui oleh guard saat rute yang sama dipakai ulang). */
let nipAktif = nip.value
/** true selama bulan diterapkan dari URL: penulisan balik ke URL dan muat ulang dilakukan oleh guard, bukan watcher. */
let dariUrl = false

const crumbs = computed(() => [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: props.saya ? 'Laporan Tukin Saya' : 'Laporan Tukin' }])

const data = ref<LaporanTukinPegawai | null>(null)
const memuat = ref(false)
const galat = ref('')
// CR-283 (keputusan Horii 14-12): hasil aksi unduh/ekspor lewat toast (pola CR-266); galat muat tetap di dalam halaman.
const toast = useToast()
const mengunduh = ref(false)
let token = 0

const KODE_JUMLAH = ['TL1', 'TL2', 'TL3', 'PSW1', 'PSW2', 'PSW3', 'TPM', 'TPP', 'TK', 'CS']
const KOLOM_RINCIAN: [string, string][] = [
  ['TL', 'Terlambat (TL)'],
  ['PSW', 'Pulang sebelum waktunya (PSW)'],
  ['TA', 'Tanpa absen (TA)'],
  ['TK', 'Tanpa keterangan (TK)'],
  ['CUTI', 'Cuti'],
]
const berjalan = computed(() => data.value !== null && data.value.periode.dihitung_sampai !== '' && data.value.periode.dihitung_sampai < data.value.periode.akhir)
/**
 * CR-397 (P-U): keterangan server diawali kalimat penyesuaian yang sudah tampil di kotak info; di halaman ini kalimat itu
 * cukup sekali, sisanya (cuti, TB/CLTN) tetap tampil. Teks server untuk PDF/Excel tidak berubah.
 */
const keterangan = computed(() => {
  const teks = data.value?.keterangan ?? ''
  const p = data.value?.penyesuaian
  const awalan = p ? `Penyesuaian Tukin ${p.alasan} ${p.persen}% (sebelum potongan lain).` : ''
  return awalan !== '' && teks.startsWith(awalan) ? teks.slice(awalan.length).trim() : teks
})

async function muat(nipTuju: string = nipAktif, bulanTuju: string = bulan.value): Promise<void> {
  if (!POLA_BULAN.test(bulanTuju) || nipTuju === '') return
  const saya = ++token
  memuat.value = true
  // CR-363: laporan bulan/NIP lama tidak ditampilkan di bawah pilihan baru; Unduh PDF ikut nonaktif selama memuat.
  data.value = null
  galat.value = ''
  try {
    const hasil = await laporanTukinService.laporan(nipTuju, bulanTuju)
    if (saya === token) data.value = hasil
  } catch (e) {
    if (saya !== token) return
    data.value = null
    galat.value = pesanGalatLaporan(e)
  } finally {
    if (saya === token) memuat.value = false
  }
}

onMounted(() => void muat())
// Sinkron: perubahan dari URL (guard di bawah) melewati penulisan balik dengan `dariUrl`, sebelum navigasi selesai.
const namaRute = route.name
watch(
  bulan,
  () => {
    if (dariUrl || router.currentRoute.value.name !== namaRute) return
    void router.replace({ query: bulan.value === bulanPeriodeTukinWib() ? {} : { bulan: bulan.value } })
    void muat()
  },
  { flush: 'sync' },
)

// CR-078 (T-04): rute yang SAMA dipakai ulang (back/forward, menu ke NIP lain) → ikut NIP dan ?bulan tujuan, lalu muat
// sekali bila salah satunya berubah. Hook ini tidak terpicu saat halaman ditinggalkan ke rute lain.
onBeforeRouteUpdate((tujuan) => {
  const nipTuju = props.saya ? nip.value : String(tujuan.params.nip ?? '')
  const bulanTuju = bulanDariQuery(tujuan.query)
  const berubah = nipTuju !== nipAktif || bulanTuju !== bulan.value
  nipAktif = nipTuju
  dariUrl = true
  bulan.value = bulanTuju
  dariUrl = false
  if (berubah) void muat(nipTuju, bulanTuju)
})

async function unduhPdf(): Promise<void> {
  mengunduh.value = true
  try {
    const berkas = await laporanTukinService.pdf(nip.value, bulan.value)
    simpanBerkas(berkas)
    toast.success(`Berkas ${berkas.nama} diunduh.`)
  } catch (e) {
    toast.error(`Gagal mengunduh PDF: ${pesanGalatLaporan(e)}`)
  } finally {
    mengunduh.value = false
  }
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-276: tampilan V5 (Figma Fase 5 D-02) — satu kartu kaca berjudul halaman dengan Kembali / Unduh PDF di header, lalu
         panel putih Identitas, Rekap Harian, dan Ringkasan di dalamnya. Isi, perhitungan, dan API tidak berubah. -->
    <div data-testid="tukin-laporan-page">
      <h1 class="sr-only">{{ saya ? 'Laporan Tukin Saya' : 'Laporan Tukin' }}</h1>
      <UiCard glass :title="saya ? 'Laporan Tukin Saya' : 'Laporan Tukin'" data-testid="tukin-laporan-panel">
        <template #actions>
          <UiButton v-if="!saya" variant="secondary" appearance="v5" data-testid="tukin-kembali" @click="router.back()">
            <ChevronLeft class="h-4 w-4" aria-hidden="true" /> Kembali
          </UiButton>
          <UiButton appearance="v5" :disabled="mengunduh || data === null" data-testid="tukin-unduh-pdf" @click="unduhPdf">
            <Download class="h-4 w-4" aria-hidden="true" /> Unduh PDF
          </UiButton>
        </template>

        <div class="flex flex-col gap-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Rincian kehadiran dan potongan tunjangan kinerja per bulan.</p>
          <div class="w-full sm:max-w-xs"><UiTextField v-model="bulan" type="month" label="Bulan" placeholder="bb/tttt" required /></div>

          <div v-if="galat" data-testid="tukin-laporan-galat"><UiStateMessage type="error" :title="galat" compact /></div>
          <UiContentSkeleton v-if="memuat && data === null" varian="detail" data-testid="tukin-memuat" />

          <template v-if="data">
            <section class="rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="tukin-judul-identitas">
              <h2 id="tukin-judul-identitas" class="mb-3 text-[1rem] font-semibold leading-6 text-v5-text">Identitas</h2>
              <dl class="grid gap-x-8 gap-y-2 text-body2 sm:grid-cols-2 xl:grid-cols-3" data-testid="tukin-identitas">
                <div><dt class="text-v5-text-secondary">Nama</dt><dd class="font-medium text-v5-text">{{ data.identitas.nama }}</dd></div>
                <div><dt class="text-v5-text-secondary">NIP</dt><dd class="font-medium text-v5-text">{{ data.identitas.nip }}</dd></div>
                <div v-if="data.identitas.gol_ruang"><dt class="text-v5-text-secondary">Gol/Ruang</dt><dd class="font-medium text-v5-text">{{ data.identitas.gol_ruang }}</dd></div>
                <div><dt class="text-v5-text-secondary">Jabatan</dt><dd class="font-medium text-v5-text">{{ data.identitas.jabatan || '-' }}</dd></div>
                <div><dt class="text-v5-text-secondary">Satker</dt><dd class="font-medium text-v5-text">{{ data.identitas.satker || '-' }}</dd></div>
                <div v-if="data.identitas.kelas_jabatan !== null"><dt class="text-v5-text-secondary">Kelas Jabatan</dt><dd class="font-medium text-v5-text">{{ data.identitas.kelas_jabatan }}</dd></div>
                <div><dt class="text-v5-text-secondary">Predikat SKP</dt><dd class="font-medium text-v5-text" data-testid="tukin-predikat-skp">{{ data.identitas.predikat_skp || '-' }}</dd></div>
                <div>
                  <dt class="text-v5-text-secondary">Periode</dt>
                  <dd class="font-medium text-v5-text" data-testid="tukin-periode">
                    {{ tgl(data.periode.awal) }} s.d. {{ tgl(data.periode.akhir) }}
                    <span class="font-normal text-v5-text-secondary">({{ data.periode.sumber === 'bkn' ? 'ketetapan BKN' : 'periode bawaan' }})</span>
                  </dd>
                </div>
              </dl>
              <p v-if="berjalan" class="mt-3 text-body2 text-v5-text-secondary" data-testid="tukin-berjalan">Periode berjalan: dihitung sampai {{ tgl(data.periode.dihitung_sampai) }}.</p>
            </section>

            <section class="rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="tukin-judul-harian">
              <h2 id="tukin-judul-harian" class="text-[1rem] font-semibold leading-6 text-v5-text">Rekap Harian</h2>
              <p class="mb-3 mt-0.5 text-[0.8125rem] leading-5 text-v5-text-muted">Warna baris mengikuti jenis hari; kode kejadian ada di kolom Status.</p>
              <TabelHarianTukin :harian="data.harian" />
              <div class="mt-4"><LegendaStatusPresensi /></div>
            </section>

            <section class="rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="tukin-judul-ringkasan">
              <h2 id="tukin-judul-ringkasan" class="mb-3 text-[1rem] font-semibold leading-6 text-v5-text">Ringkasan</h2>
              <ul class="mb-4 flex flex-wrap gap-2" data-testid="tukin-jumlah">
                <li v-for="k in KODE_JUMLAH" :key="k" class="rounded-v5-md border border-v5-border-subtle px-3 py-1.5 text-[0.875rem] leading-5" :data-kode="k">
                  <span class="font-semibold text-v5-text">{{ k }}</span> <span class="text-v5-text-secondary">{{ data.jumlah[k] ?? 0 }}</span>
                </li>
              </ul>
              <dl class="grid gap-x-8 gap-y-2 text-body2 sm:grid-cols-2 xl:grid-cols-3" data-testid="tukin-rincian">
                <div v-for="[kunci, label] in KOLOM_RINCIAN" :key="kunci">
                  <dt class="text-v5-text-secondary">Potongan {{ label }}</dt>
                  <dd class="font-medium text-v5-text" :data-kolom="kunci">{{ persenId(data.rincian[kunci] ?? '0') }}</dd>
                </div>
                <div><dt class="text-v5-text-secondary">Total presensi</dt><dd class="font-medium text-v5-text" data-testid="tukin-total-presensi">{{ persenId(data.total_presensi) }}</dd></div>
                <div><dt class="text-v5-text-secondary">Total SKP</dt><dd class="font-medium text-v5-text" data-testid="tukin-total-skp">{{ persenId(data.total_skp) }}</dd></div>
                <div><dt class="text-v5-text-secondary">Total potongan</dt><dd class="text-h6 font-semibold text-v5-text" data-testid="tukin-total-potongan">{{ persenId(data.total_potongan) }}</dd></div>
              </dl>
              <UiNotice v-if="data.penyesuaian" appearance="v5" tone="info" class="mt-4" data-testid="tukin-penyesuaian">
                Penyesuaian Tukin {{ persenId(data.penyesuaian.persen) }} (sebelum potongan lain): {{ data.penyesuaian.alasan }}
              </UiNotice>
              <p v-if="keterangan" class="mt-4 whitespace-pre-line text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="tukin-keterangan">{{ keterangan }}</p>
            </section>
          </template>
        </div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
