<script setup lang="ts">
/**
 * Presensi Saya (D-02, PRD Fase 5A §7.8.1; role 2, 6, 7) — mobile-first, dirancang dari 390 px [K `dashboard_pns.php`
 * panel presensi]. Tanggal & jam lokal, jendela, dan `boleh_masuk`/`boleh_pulang` dari server (zonasi satker); jam
 * berjalan di layar hanya tampilan. Panel status lokasi sebelum submit: izin lokasi, koordinat & akurasi, putusan
 * `POST presensi/cek-lokasi` (CR-324: di dalam radius hanya bila bergeser > 15 m / akurasi berubah > 15 m / putusan > 60 detik / dipaksa; di luar radius tiap pembacaan) + indikator radius SVG. Bila `wajib_geofence` dan di luar
 * radius / lokasi belum terbaca → tombol dinonaktifkan dengan alasan (UX; server tetap penentu, ADR-025). Riwayat
 * pribadi per bulan + paginasi. CR-272: tampilan V5 mengikuti Figma Fase 5 A-01 (kartu kaca; riwayat = daftar di bawah md).
 */
import { CheckCircle2, Clock, XCircle } from 'lucide-vue-next'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiContentSkeleton, UiMonthPicker, UiNotice, UiPagination, UiStateMessage, UiTableSkeleton, useToast } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'

import IndikatorRadius from '../components/IndikatorRadius.vue'
import { AKURASI_BERUBAH_M, GESER_CEK_M, jarakMeter, UMUR_PUTUSAN_MS, useGeolokasi } from '../composables/useGeolokasi'
import { formatJam, formatTanggal, labelSumber, presensiService } from '../services/presensi.service'
import type { CekLokasi, PresensiHariIni, RiwayatPresensi } from '../types'

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: 'Presensi Saya' }]

const hariIni = ref<PresensiHariIni | null>(null)
const memuat = ref(true)
const failure = ref<string | null>(null)
const toast = useToast()
const merekam = ref<'masuk' | 'pulang' | null>(null)

// --- Jam tampilan (dari jam server + waktu berjalan; tidak dipakai menentukan apa pun) -----------------------------
const detikBerjalan = ref(0)
let dasarMs = 0
let tick: ReturnType<typeof setInterval> | undefined
const jamTampil = computed(() => {
  const j = hariIni.value?.jam_lokal
  const m = j ? /^(\d{2}):(\d{2}):(\d{2})$/.exec(j) : null
  if (!m) return j ?? '--:--:--'
  const total = (Number(m[1]) * 3600 + Number(m[2]) * 60 + Number(m[3]) + detikBerjalan.value) % 86400
  const p = (n: number) => String(n).padStart(2, '0')
  return `${p(Math.floor(total / 3600))}:${p(Math.floor((total % 3600) / 60))}:${p(total % 60)}`
})
const tanggalTampil = computed(() => (hariIni.value ? formatTanggal(hariIni.value.tanggal_lokal) : null))

// --- Geolokasi & putusan server ----------------------------------------------------------------------------------
const geo = useGeolokasi()
const cek = ref<CekLokasi | null>(null)
const mengecek = ref(false)
const galatCek = ref('')
let cekTerakhir = 0
/** Posisi yang dikirim pada putusan terakhir (pembanding perlu-tidaknya cek ulang). */
let posisiPutusan: { latitude: number; longitude: number; akurasi: number | null } | null = null

/**
 * CR-324: `POST presensi/cek-lokasi` hanya bila (a) dipaksa, (b) belum ada putusan, (c) posisi bergeser lebih dari
 * `GESER_CEK_M` dari posisi putusan terakhir, (d) akurasi berubah lebih dari `AKURASI_BERUBAH_M`, atau (e) putusan
 * terakhir lebih tua dari `UMUR_PUTUSAN_MS` (toleransi 500 ms terhadap timer). Jarak di sini hanya pergeseran perangkat;
 * dalam/luar radius tetap diputus server (ADR-025).
 * R1 (review): aturan hemat hanya bila putusan terakhir sah DAN tidak menahan tombol (di dalam radius, atau presensi tidak
 * terikat lokasi). Di luar radius → dicek di setiap pembacaan GPS (tiap 10 detik, pola lama) supaya pegawai yang berjalan
 * masuk area tidak menunggu 60 detik / 15 m.
 */
function perluCek(p: { latitude: number; longitude: number; akurasi: number | null }): boolean {
  if (!posisiPutusan || !cek.value) return true
  if (cek.value.wajib_geofence && !cek.value.dalam_radius) return true
  if (Date.now() - cekTerakhir >= UMUR_PUTUSAN_MS - 500) return true
  if (jarakMeter(posisiPutusan, p) > GESER_CEK_M) return true
  const a = posisiPutusan.akurasi
  const b = p.akurasi
  if ((a === null) !== (b === null)) return true
  return a !== null && b !== null && Math.abs(a - b) > AKURASI_BERUBAH_M
}

async function cekLokasi(paksa = false): Promise<void> {
  const p = geo.posisi.value
  if (!p || mengecek.value) return
  if (!paksa && !perluCek(p)) return
  cekTerakhir = Date.now()
  posisiPutusan = { latitude: p.latitude, longitude: p.longitude, akurasi: p.akurasi }
  mengecek.value = true
  galatCek.value = ''
  try {
    cek.value = await presensiService.cekLokasi({ latitude: p.latitude, longitude: p.longitude, akurasi: p.akurasi })
  } catch (err) {
    galatCek.value = isApiError(err) && err.status === 422 && err.message ? err.message : describeApiError(err).message
    // Gagal → pembacaan berikutnya mencoba lagi (tidak menunggu 60 detik).
    posisiPutusan = null
  } finally {
    mengecek.value = false
  }
}
watch(() => geo.posisi.value?.waktu, () => void cekLokasi())

const lokasiTerdekat = computed(() => {
  const h = hariIni.value
  if (!h || h.lokasi.length === 0) return null
  const id = cek.value?.lokasi_terdekat?.id
  const l = h.lokasi.find((x) => x.id_lokasi_presensi === id) ?? h.lokasi[0]
  return l ? { latitude: l.latitude, longitude: l.longitude, radius: l.radius, nama: l.nama_lokasi } : null
})

/** Alasan tombol nonaktif (teks, bukan warna saja). `null` = boleh ditekan. */
function alasan(jenis: 'masuk' | 'pulang'): string | null {
  const h = hariIni.value
  if (!h) return 'Memuat status presensi…'
  if (jenis === 'masuk' && !h.boleh_masuk) {
    return h.presensi?.jam_masuk ? `Presensi masuk hari ini sudah terekam pukul ${formatJam(h.presensi.jam_masuk)}.` : `Presensi masuk hanya dapat direkam pukul ${formatJam(h.jendela.masuk[0])}–${formatJam(h.jendela.masuk[1])} waktu setempat.`
  }
  if (jenis === 'pulang' && !h.boleh_pulang) return `Presensi pulang hanya dapat direkam pukul ${formatJam(h.jendela.pulang[0])}–${formatJam(h.jendela.pulang[1])} waktu setempat.`
  if (!h.wajib_geofence) return null
  if (geo.status.value === 'ditolak' || geo.status.value === 'tidak-tersedia') return 'Lokasi perangkat wajib terbaca untuk presensi Anda.'
  if (!geo.posisi.value) return 'Menunggu lokasi perangkat…'
  if (!cek.value) return 'Memeriksa lokasi Anda…'
  if (!cek.value.dalam_radius) return 'Anda berada di luar radius lokasi presensi.'
  return null
}
const alasanMasuk = computed(() => alasan('masuk'))
const alasanPulang = computed(() => alasan('pulang'))

async function muatHariIni(): Promise<void> {
  terakhirHariIni = Date.now()
  try {
    hariIni.value = await presensiService.hariIni()
    dasarMs = Date.now()
    detikBerjalan.value = 0
    failure.value = null
  } catch (err) {
    failure.value = describeApiError(err).message
  } finally {
    memuat.value = false
  }
}

/** CR-387: jam pulang yang sudah terekam saat Rekam Pulang ditekan lagi; terisi = dialog konfirmasi terbuka. */
const pulangLama = ref<string | null>(null)
function tekanPulang(): void {
  const sudah = hariIni.value?.presensi?.jam_pulang ?? null
  if (sudah) pulangLama.value = sudah
  else void rekam('pulang')
}

async function rekam(jenis: 'masuk' | 'pulang'): Promise<void> {
  if (merekam.value) return
  merekam.value = jenis
  const p = geo.posisi.value
  try {
    const hasil = await presensiService.rekam(jenis, p ? { latitude: p.latitude, longitude: p.longitude, akurasi: p.akurasi } : null)
    const jam = jenis === 'masuk' ? hasil.jam_masuk : hasil.jam_pulang
    toast.success(`Presensi ${jenis} tanggal ${formatTanggal(hasil.tgl).tanggal} terekam pukul ${formatJam(jam)}.`)
    await Promise.all([muatHariIni(), muatRiwayat()])
  } catch (err) {
    toast.error(isApiError(err) && err.status === 422 && err.message ? err.message : describeApiError(err).message)
    // CR-387: ditolak karena sudah terekam di tab/perangkat lain → riwayat ikut disegarkan, bukan hanya kartu jam.
    await Promise.all([muatHariIni(), muatRiwayat()])
    void cekLokasi(true)
  } finally {
    merekam.value = null
  }
}

// --- Riwayat ------------------------------------------------------------------------------------------------------
const bulan = ref('')
const page = ref(1)
const perPage = 20
const riwayat = ref<RiwayatPresensi | null>(null)
/**
 * CR-200 R2 (pola B2): `true` sejak awal — riwayat baru diminta sesudah status hari ini dimuat, jadi tanpa ini tabel
 * sempat menampilkan "Belum ada data" sebelum respons. Respons yang sudah digantikan (ganti bulan/halaman) dibuang.
 */
const memuatRiwayat = ref(true)
const galatRiwayat = ref<string | null>(null)
let urutanRiwayat = 0

async function muatRiwayat(): Promise<void> {
  const saya = ++urutanRiwayat
  memuatRiwayat.value = true
  galatRiwayat.value = null
  try {
    const hasil = await presensiService.riwayatSaya(bulan.value, page.value, perPage)
    if (saya !== urutanRiwayat) return
    riwayat.value = hasil
    if (!bulan.value) bulan.value = hasil.bulan
  } catch (err) {
    if (saya !== urutanRiwayat) return
    galatRiwayat.value = describeApiError(err).message
  }
  memuatRiwayat.value = false
}
// CR-323 (audit #12): ganti bulan dari halaman > 1 dulu = 2 request (watch bulan + watch page); kini halaman direset
// sinkron dan satu pemantau gabungan memuat sekali. Bulan awal yang diisi dari respons pertama tidak memuat ulang.
watch(
  bulan,
  (_baru, lama) => {
    if (lama !== '' && page.value !== 1) page.value = 1
  },
  { flush: 'sync' },
)
watch([bulan, page], ([b], [lamaBulan]) => {
  if (lamaBulan === '' && b !== lamaBulan) return
  void muatRiwayat()
})

let segar: ReturnType<typeof setInterval> | undefined
/** CR-323 (audit #12): waktu muat "hari ini" terakhir — tab tersembunyi tidak polling; kembali terlihat → segarkan bila basi. */
let terakhirHariIni = 0
const SEGAR_MS = 60_000
function segarkanHariIni(): void {
  if (document.visibilityState === 'hidden') return
  if (Date.now() - terakhirHariIni < SEGAR_MS - 1000) return
  void muatHariIni()
}
function saatTerlihat(): void {
  if (document.visibilityState === 'visible') segarkanHariIni()
}
onMounted(async () => {
  await muatHariIni()
  void muatRiwayat()
  geo.mulai()
  tick = setInterval(() => {
    detikBerjalan.value = Math.floor((Date.now() - dasarMs) / 1000)
  }, 1000)
  // `boleh_*` bisa berubah saat jendela terlewati; disegarkan dari server tiap menit.
  segar = setInterval(segarkanHariIni, SEGAR_MS)
  document.addEventListener('visibilitychange', saatTerlihat)
})
onBeforeUnmount(() => {
  clearInterval(tick)
  clearInterval(segar)
  document.removeEventListener('visibilitychange', saatTerlihat)
})

const statusIzin = computed(() => {
  switch (geo.status.value) {
    case 'diizinkan':
      return { label: 'Diizinkan', tone: 'success' as const }
    case 'ditolak':
      return { label: 'Ditolak', tone: 'danger' as const }
    case 'tidak-tersedia':
      return { label: 'Tidak tersedia', tone: 'danger' as const }
    case 'galat':
      return { label: 'Gagal membaca', tone: 'warning' as const }
    default:
      return { label: 'Meminta izin…', tone: 'neutral' as const }
  }
})

// CR-272: sel tabel V5 (sama dengan tabel V5 lain, mis. Saldo Cuti).
const TH = 'whitespace-nowrap border-y border-v5-border-subtle bg-slate-50 px-5 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'border-b border-v5-border-subtle px-5 py-4 text-[0.875rem] leading-5 text-v5-text'
const toneSumber = (sumber: number | null) => (sumber === 2 ? ('warning' as const) : sumber === 1 ? ('info' as const) : ('neutral' as const))
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-272: tampilan V5 (Figma Fase 5 A-01) — kartu kaca "Presensi Saya" / "Status Lokasi" / "Riwayat Presensi"; alur,
         aturan tombol, dan API tidak berubah. Di bawah lg kedua kartu atas ditumpuk; di bawah md riwayat berupa daftar. -->
    <div class="space-y-4" data-testid="presensi-page" :aria-busy="memuat">
      <h1 class="sr-only">Presensi Saya</h1>

      <UiNotice v-if="failure" tone="danger" data-testid="presensi-failure">{{ failure }}</UiNotice>

      <div v-if="hariIni" class="grid gap-4 lg:grid-cols-2">
        <!-- Rekam -->
        <UiCard glass title="Presensi Saya" data-testid="presensi-panel-rekam">
          <div class="space-y-4">
            <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Rekam presensi masuk dan pulang dari perangkat Anda.</p>
            <div class="text-center" data-testid="presensi-waktu">
              <p class="text-[0.875rem] leading-5 text-v5-text-secondary">{{ tanggalTampil?.hari }}, {{ tanggalTampil?.tanggal }}</p>
              <p class="text-[1.5rem] font-semibold leading-8 tabular-nums text-v5-text" aria-live="off">{{ jamTampil }}</p>
              <p v-if="hariIni.zonasi_menit > 0" class="text-[0.75rem] leading-4 text-v5-text-muted">Waktu setempat (WIB + {{ hariIni.zonasi_menit }} menit)</p>
            </div>

            <dl class="grid grid-cols-2 gap-3 text-center" data-testid="presensi-status-hari-ini">
              <div class="rounded-v5-lg border border-v5-border-subtle bg-white px-3 py-3">
                <dt class="text-[0.75rem] leading-4 text-v5-text-muted">Jam Masuk</dt>
                <dd class="text-[1.125rem] font-semibold leading-7 tabular-nums text-v5-text">{{ formatJam(hariIni.presensi?.jam_masuk ?? null) }}</dd>
              </div>
              <div class="rounded-v5-lg border border-v5-border-subtle bg-white px-3 py-3">
                <dt class="text-[0.75rem] leading-4 text-v5-text-muted">Jam Pulang</dt>
                <dd class="text-[1.125rem] font-semibold leading-7 tabular-nums text-v5-text">{{ formatJam(hariIni.presensi?.jam_pulang ?? null) }}</dd>
              </div>
            </dl>

            <div class="space-y-2">
              <UiButton
                appearance="v5"
                class="w-full justify-center"
                :disabled="alasanMasuk !== null || merekam !== null"
                :loading="merekam === 'masuk'"
                :aria-describedby="alasanMasuk ? 'alasan-masuk' : undefined"
                data-testid="presensi-masuk"
                @click="rekam('masuk')"
              >
                Rekam Masuk
              </UiButton>
              <p v-if="alasanMasuk" id="alasan-masuk" class="text-center text-[0.75rem] leading-4 text-v5-text-secondary" data-testid="presensi-alasan-masuk">{{ alasanMasuk }}</p>
              <!-- CR-272 R1: Rekam Pulang yang bisa ditekan = merah (Figma A-01 "Siap rekam pulang"); saat tidak boleh = abu V5. -->
              <UiButton
                variant="error"
                :appearance="alasanPulang !== null ? 'v5' : 'solid'"
                class="w-full justify-center"
                :disabled="alasanPulang !== null || merekam !== null"
                :loading="merekam === 'pulang'"
                :aria-describedby="alasanPulang ? 'alasan-pulang' : undefined"
                data-testid="presensi-pulang"
                @click="tekanPulang"
              >
                Rekam Pulang
              </UiButton>
              <p v-if="alasanPulang" id="alasan-pulang" class="text-center text-[0.75rem] leading-4 text-v5-text-secondary" data-testid="presensi-alasan-pulang">{{ alasanPulang }}</p>
            </div>
          </div>
        </UiCard>

        <!-- Status lokasi -->
        <UiCard glass title="Status Lokasi" data-testid="presensi-panel-lokasi">
          <div class="space-y-3">
            <p class="text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="presensi-wajib-geofence">
              {{ hariIni.wajib_geofence ? 'Presensi Anda wajib dilakukan di dalam radius lokasi yang ditetapkan.' : 'Presensi Anda tidak terikat lokasi; koordinat tetap dikirim bila tersedia.' }}
            </p>
            <dl class="space-y-1.5 text-[0.875rem] leading-5">
              <div class="flex items-center justify-between gap-3">
                <dt class="text-v5-text-secondary">Izin lokasi</dt>
                <dd data-testid="presensi-izin"><UiBadge :tone="statusIzin.tone" size="sm" dot>{{ statusIzin.label }}</UiBadge></dd>
              </div>
              <div v-if="geo.posisi.value" class="flex justify-between gap-3">
                <dt class="text-v5-text-secondary">Koordinat</dt>
                <dd class="tabular-nums text-v5-text" data-testid="presensi-koordinat">{{ geo.posisi.value.latitude.toFixed(6) }}, {{ geo.posisi.value.longitude.toFixed(6) }}</dd>
              </div>
              <div v-if="geo.posisi.value" class="flex justify-between gap-3">
                <dt class="text-v5-text-secondary">Akurasi</dt>
                <dd class="tabular-nums text-v5-text">{{ geo.posisi.value.akurasi === null ? '-' : `±${Math.round(geo.posisi.value.akurasi)} m` }}</dd>
              </div>
            </dl>
            <p v-if="geo.pesan.value" class="text-[0.75rem] leading-4 text-warning-strong" role="status" data-testid="presensi-pesan-geo">{{ geo.pesan.value }}</p>

            <div
              v-if="cek && cek.lokasi_terdekat && hariIni.wajib_geofence"
              class="flex items-start gap-2 rounded-v5-md px-3 py-2.5 text-[0.875rem] leading-5"
              :class="cek.dalam_radius ? 'bg-success-soft text-success-strong' : 'bg-danger-soft text-danger-strong'"
              role="status"
              data-testid="presensi-hasil-cek"
            >
              <CheckCircle2 v-if="cek.dalam_radius" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
              <XCircle v-else class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
              <span>
                {{ cek.dalam_radius ? 'Di dalam radius' : 'Di luar radius' }} {{ cek.lokasi_terdekat.nama }} — jarak ±{{ cek.lokasi_terdekat.jarak_m }} m,
                radius {{ cek.lokasi_terdekat.radius }} m.
              </span>
            </div>
            <p v-else-if="mengecek" class="flex items-center gap-1 text-[0.75rem] leading-4 text-v5-text-muted"><Clock class="h-3.5 w-3.5" aria-hidden="true" /> Memeriksa lokasi…</p>
            <p v-if="galatCek" class="text-[0.75rem] leading-4 text-danger-strong" role="alert" data-testid="presensi-galat-cek">{{ galatCek }}</p>

            <IndikatorRadius
              v-if="hariIni.wajib_geofence && lokasiTerdekat"
              :lokasi="lokasiTerdekat"
              :posisi="geo.posisi.value"
              :dalam-radius="cek ? cek.dalam_radius : null"
            />
          </div>
        </UiCard>
      </div>
      <UiContentSkeleton v-else-if="memuat" varian="kartu-aksi" label="Memuat status presensi" />

      <!-- Riwayat -->
      <UiCard glass title="Riwayat Presensi" flush actions-full data-testid="presensi-panel-riwayat">
        <template #actions>
          <div class="w-full sm:w-44" data-testid="presensi-bulan-wadah">
            <UiMonthPicker v-model="bulan" aria-label="Bulan riwayat presensi" data-testid="presensi-bulan" />
          </div>
        </template>

        <div v-if="galatRiwayat" class="border-t border-v5-border-subtle p-5">
          <UiNotice tone="danger" data-testid="presensi-riwayat-galat">{{ galatRiwayat }}</UiNotice>
        </div>
        <div v-else-if="memuatRiwayat" class="border-t border-v5-border-subtle"><UiTableSkeleton :rows="6" :cols="5" /></div>
        <div v-else-if="riwayat && riwayat.items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="presensi-riwayat-kosong">
          <UiStateMessage type="no-data" title="Belum ada data presensi pada bulan ini." compact />
        </div>
        <template v-else-if="riwayat">
          <!-- Di bawah md: daftar ringkas (Figma A-01 390). -->
          <ul class="divide-y divide-v5-border-subtle border-t border-v5-border-subtle md:hidden" data-testid="presensi-riwayat-daftar">
            <li v-for="r in riwayat.items" :key="r.tgl" class="flex items-center justify-between gap-3 px-5 py-3" :data-testid="`presensi-riwayat-item-${r.tgl}`">
              <div class="min-w-0">
                <p class="text-[0.875rem] font-medium leading-5 text-v5-text">{{ formatTanggal(r.tgl).hari }}, {{ formatTanggal(r.tgl).tanggal }}</p>
                <p class="text-[0.8125rem] leading-5 tabular-nums text-v5-text-secondary">Jam Masuk {{ formatJam(r.jam_masuk) }} · Jam Pulang {{ formatJam(r.jam_pulang) }}</p>
              </div>
              <UiBadge :tone="toneSumber(r.sumber)" size="sm" dot class="shrink-0">{{ labelSumber(r.sumber) }}</UiBadge>
            </li>
          </ul>
          <div class="scrollbar-slim hidden overflow-x-auto md:block">
            <table class="w-full border-collapse text-left" data-testid="presensi-riwayat-tabel">
              <thead>
                <tr>
                  <th scope="col" :class="TH">Hari</th>
                  <th scope="col" :class="TH">Tanggal</th>
                  <th scope="col" :class="TH">Jam Masuk</th>
                  <th scope="col" :class="TH">Jam Pulang</th>
                  <th scope="col" :class="TH">Sumber</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in riwayat.items" :key="r.tgl" class="hover:bg-slate-50/70" :data-testid="`presensi-riwayat-${r.tgl}`">
                  <td :class="TD">{{ formatTanggal(r.tgl).hari }}</td>
                  <td :class="[TD, 'whitespace-nowrap']">{{ formatTanggal(r.tgl).tanggal }}</td>
                  <td :class="[TD, 'tabular-nums']">{{ formatJam(r.jam_masuk) }}</td>
                  <td :class="[TD, 'tabular-nums']">{{ formatJam(r.jam_pulang) }}</td>
                  <td :class="TD"><UiBadge :tone="toneSumber(r.sumber)" size="sm" dot>{{ labelSumber(r.sumber) }}</UiBadge></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        <div v-if="riwayat && riwayat.total > perPage" class="border-t border-v5-border-subtle p-4">
          <UiPagination v-model:page="page" :per-page="perPage" :total="riwayat.total" />
        </div>
      </UiCard>
    </div>

    <ConfirmDialog
      :open="pulangLama !== null"
      tone="warning"
      title="Rekam pulang lagi?"
      :description="`Presensi pulang hari ini sudah terekam pukul ${formatJam(pulangLama)}. Bila dilanjutkan, jam itu diganti dengan jam sekarang.`"
      confirm-label="Ya, rekam lagi"
      @update:open="(v: boolean) => { if (!v) pulangLama = null }"
      @confirm="rekam('pulang')"
    />
  </RedesignShell>
</template>
