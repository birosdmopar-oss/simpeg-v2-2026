<script setup lang="ts">
/**
 * Detail Kasus (PRD §7.4/§7.8, prototipe v31 `vDetail`; tanpa frame Figma, PN-D7): kartu ringkas, langkah 1–9, panel tahap
 * berjalan (PIC; Tahap 1–9 + koreksi/pemulihan FD-21), panel tidak dilanjutkan + buka kembali, panel kasus selesai (+ mulai
 * koreksi), dan tab Dokumen / Riwayat / Pihak. Biro Keuangan: tampilan hanya baca tanpa tab Pihak/Riwayat (AC-D08.4).
 * - 409 `tahap_berubah` (PATCH isian, selesaikan, buka kembali) → kasus dimuat ulang + pesan (AC-D04.6).
 * - 422 `tahap_belum_lengkap` → daftar "Lengkapi" diperbarui dari `errors.kurang`; `isian_tidak_konsisten` → galat kolom.
 * - Selesaikan & buka kembali lewat ConfirmDialog (AGENTS.md §1.6).
 * - PATCH isian dijalankan berurutan (antrean) supaya respons lama tidak menimpa isian yang lebih baru.
 */
import { computed, onMounted, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import {
  UiButton,
  UiCard,
  UiContentSkeleton,
  UiFormDialog,
  UiNotice,
  UiSelect,
  UiStateMessage,
  UiStepper,
  UiTabs,
  UiTextarea,
  UiTextField,
  useToast,
} from '@/shared/ui'
import { isApiError } from '@/lib/axios'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'

import DokumenKasusTab from '../components/DokumenKasusTab.vue'
import KartuRingkas from '../components/KartuRingkas.vue'
import PanelSelesai from '../components/PanelSelesai.vue'
import PanelTahap from '../components/PanelTahap.vue'
import PanelTidakDilanjutkan from '../components/PanelTidakDilanjutkan.vue'
import PihakKasus from '../components/PihakKasus.vue'
import RiwayatKasus from '../components/RiwayatKasus.vue'
import TampilanKeuangan from '../components/TampilanKeuangan.vue'
import UnggahDokumenDialog from '../components/UnggahDokumenDialog.vue'
import {
  CATATAN_DK1_RIWAYAT,
  CATATAN_SK_RIWAYAT,
  KODE_DK1,
  KODE_SK,
  MAKS_ALASAN_BATAL_KOREKSI,
  MAKS_ALASAN_EFEKTIF,
  NAMA_TAHAP,
  OPSI_DASAR_KOREKSI,
  OPSI_HASIL_KOREKSI,
  PESAN_EFEKTIF_BERBEDA,
  PUTUSAN_BATAL,
} from '../constants'
import { formatTanggal, hariIniLokal, jalurBerikutnya, langkahKasus } from '../kasus'
import { disiplinService, galatKolom, kodeGalat, kurangDariGalat, pesanGalat } from '../services/disiplin.service'
import { muatReferensi, muatSaya, petugasPic } from '../stores/disiplin'
import type { BarisDokumen, DetailKasus, HasilKoreksi, KasusItem, ReferensiDisiplin } from '../types'

const props = defineProps<{ idKasus: number | null }>()

const toast = useToast()

const detail = ref<DetailKasus | null>(null)
const referensi = ref<ReferensiDisiplin | null>(null)
const memuat = ref(true)
const tidakDitemukan = ref(false)
const galatMuat = ref('')
const konflik = ref('')
const galatIsian = ref<Record<string, string>>({})
const menyimpan = ref(false)
const kandidatInduk = ref<KasusItem[]>([])
const tab = ref('dokumen')
let urutanMuat = 0

const PESAN_KONFLIK = 'Tahap kasus sudah berubah, kemungkinan oleh petugas lain. Data terbaru telah dimuat ulang; periksa kembali sebelum melanjutkan.'

const kasus = computed(() => detail.value?.kasus ?? null)
const pic = computed(() => petugasPic.value && detail.value?.isian !== undefined)
const langkah = computed(() => (kasus.value ? langkahKasus(kasus.value.tahap, kasus.value.keadaan) : []))
const galatGabungan = computed(() => ({ ...(detail.value?.kelengkapan?.galat ?? {}), ...galatIsian.value }))
/** Tab hanya untuk PIC; Biro Keuangan memakai tampilan hanya baca tanpa tab Pihak/Riwayat (AC-D08.4). */
const tabs = [
  { value: 'dokumen', label: 'Dokumen' },
  { value: 'riwayat', label: 'Riwayat' },
  { value: 'pihak', label: 'Pihak' },
]

async function muat(): Promise<void> {
  if (props.idKasus === null) {
    tidakDitemukan.value = true
    memuat.value = false
    return
  }
  const ke = ++urutanMuat
  galatMuat.value = ''
  try {
    const hasil = await disiplinService.detail(props.idKasus)
    if (ke !== urutanMuat) return
    detail.value = hasil
    tidakDitemukan.value = false
  } catch (err) {
    if (ke !== urutanMuat) return
    if (isApiError(err) && err.status === 404) tidakDitemukan.value = true
    else galatMuat.value = pesanGalat(err, 'Detail kasus gagal dimuat.')
  } finally {
    if (ke === urutanMuat) memuat.value = false
  }
}

/** Galat bersama aksi tahap; true bila sudah ditangani sebagai konflik (kasus dimuat ulang). */
async function tanganiGalat(err: unknown, cadangan: string): Promise<void> {
  const kode = kodeGalat(err)
  if (kode === 'tahap_berubah' || (isApiError(err) && err.status === 409)) {
    konflik.value = PESAN_KONFLIK
    galatIsian.value = {}
    await muat()
    return
  }
  if (kode === 'tahap_belum_lengkap' && detail.value) {
    const kurang = kurangDariGalat(err)
    if (kurang) detail.value = { ...detail.value, kelengkapan: { ...detail.value.kelengkapan, kurang, galat: detail.value.kelengkapan?.galat ?? {} } }
  }
  if (kode === 'isian_tidak_konsisten' || (isApiError(err) && err.status === 422)) galatIsian.value = galatKolom(err)
  toast.error(pesanGalat(err, cadangan))
}

let antrean: Promise<void> = Promise.resolve()

/** PATCH sebagian isian tahap berjalan (berurutan); true bila tersimpan. */
function simpanIsian(patch: Record<string, unknown>): Promise<boolean> {
  let berhasil = false
  antrean = antrean.then(async () => {
    const k = kasus.value
    if (!k || k.keadaan !== 'berjalan') return
    menyimpan.value = true
    try {
      detail.value = await disiplinService.isian(k.id, k.tahap, patch)
      for (const kolom of Object.keys(patch)) delete galatIsian.value[kolom]
      berhasil = true
    } catch (err) {
      await tanganiGalat(err, 'Isian gagal disimpan.')
    } finally {
      menyimpan.value = false
    }
  })
  return antrean.then(() => berhasil)
}

/** Ubah isian Tahap 1 (K-36): galat kolom lama dibersihkan dulu agar 422 baru tampil utuh. */
function simpanTahap1(patch: Record<string, unknown>): Promise<boolean> {
  galatIsian.value = {}
  return simpanIsian(patch).then((ok) => {
    if (ok) toast.success('Isian registrasi diperbarui.')
    return ok
  })
}

// Selesaikan tahap
const konfirmasiSelesai = ref(false)
const memproses = ref(false)

/**
 * CR-411 (K-58 butir F): "Tetapkan tanggal efektif" (Tahap 6 fase `masa`, bukan putusan Mencabut/Membatalkan) — isian tanggal
 * terisi hasil hitungan server (`efektif_hitungan`), dapat diubah sesuai dokumen; berbeda dari hitungan → peringatan + alasan wajib.
 */
const tetapkanEfektif = computed(() => {
  const k = kasus.value
  const put = detail.value?.isian?.upaya?.putusan ?? null
  return !!k && k.mode !== 'koreksi' && k.tahap === 6 && detail.value?.isian?.penyampaian?.fase === 'masa' && !(put && PUTUSAN_BATAL.includes(put))
})
const efektifHitungan = computed(() => detail.value?.isian?.penyampaian?.efektif_hitungan ?? '')
const tglEfektif = ref('')
const alasanEfektif = ref('')
const galatEfektif = ref<Record<string, string>>({})
const efektifBerbeda = computed(() => tetapkanEfektif.value && tglEfektif.value !== '' && tglEfektif.value !== efektifHitungan.value)
watch(konfirmasiSelesai, (buka) => {
  if (!buka) return
  tglEfektif.value = efektifHitungan.value
  alasanEfektif.value = ''
  galatEfektif.value = {}
})

function mintaSelesaikan(): void {
  if (tetapkanEfektif.value) {
    const galat: Record<string, string> = {}
    if (tglEfektif.value === '') galat.tgl_efektif = 'Tanggal efektif wajib diisi.'
    else if (efektifBerbeda.value && alasanEfektif.value.trim() === '') galat.alasan_tgl_efektif = 'Alasan wajib diisi karena tanggal berbeda dari hitungan.'
    galatEfektif.value = galat
    if (Object.keys(galat).length > 0) return
  }
  void selesaikan()
}

async function selesaikan(): Promise<void> {
  const k = kasus.value
  if (!k) return
  await antrean
  memproses.value = true
  try {
    const tahapLama = k.tahap
    const koreksiLama = k.mode === 'koreksi'
    const ekstra = tetapkanEfektif.value
      ? { tgl_efektif: tglEfektif.value, ...(efektifBerbeda.value ? { alasan_tgl_efektif: alasanEfektif.value.trim() } : {}) }
      : {}
    detail.value = await disiplinService.selesaikan(k.id, k.tahap, ekstra)
    galatIsian.value = {}
    konflik.value = ''
    const baru = detail.value.kasus
    toast.success(pesanSelesai(tahapLama, koreksiLama, baru))
    void muatSaya(true)
  } catch (err) {
    // CR-411: galat isian tanggal efektif (format/alasan) tetap di dialog.
    const kolom = galatKolom(err)
    const kurangAlasan = kurangDariGalat(err)?.isian.includes('alasan_tgl_efektif') ?? false
    if (tetapkanEfektif.value && (kolom.tgl_efektif || kolom.alasan_tgl_efektif || kurangAlasan)) {
      const g: Record<string, string> = {}
      if (kolom.tgl_efektif) g.tgl_efektif = kolom.tgl_efektif
      if (kolom.alasan_tgl_efektif) g.alasan_tgl_efektif = kolom.alasan_tgl_efektif
      else if (kurangAlasan) g.alasan_tgl_efektif = 'Alasan wajib diisi karena tanggal berbeda dari hitungan.'
      galatEfektif.value = g
      return
    }
    await tanganiGalat(err, 'Tahap gagal diselesaikan.')
  } finally {
    memproses.value = false
    if (Object.keys(galatEfektif.value).length === 0) konfirmasiSelesai.value = false
  }
}

function pesanSelesai(tahapLama: number, koreksiLama: boolean, baru: DetailKasus['kasus']): string {
  if (baru.keadaan === 'tidak_dilanjutkan') return `Kasus tidak dilanjutkan. Nomor arsip ${baru.nomor_arsip ?? '-'}.`
  if (baru.keadaan === 'selesai') return `Kasus ditutup. Nomor arsip ${baru.nomor_arsip ?? '-'}.`
  if (koreksiLama) return `Koreksi/pemulihan disimpan. Kasus masuk Tahap ${baru.tahap} · ${NAMA_TAHAP[baru.tahap] ?? ''}.`
  if (baru.tahap === tahapLama && tahapLama === 6) return 'Berita acara penyampaian disimpan. Keputusan tampil di Keputusan Saya dan masa upaya administratif berjalan.'
  return `Tahap ${tahapLama} selesai. Kasus masuk Tahap ${baru.tahap} · ${NAMA_TAHAP[baru.tahap] ?? ''}.`
}

const deskripsiSelesai = computed(() => {
  const k = kasus.value
  if (!k) return ''
  const isian = detail.value?.isian
  if (k.mode === 'koreksi') {
    const h = isian?.koreksi?.hasil
    if (h === 'batal') {
      return 'Keputusan semula ditandai tidak berlaku, seluruh blokir dibuka, dan riwayat hukuman disiplin modul dihapus (salinannya disimpan di jejak audit). Bila potongan keuangan sudah berjalan, kasus masuk Tahap 9 jalur pemulihan untuk konfirmasi pengembalian potongan; selain itu kasus langsung ditutup.'
    }
    return `${h === 'ubah' ? 'Jenis hukuman diganti hukuman pengganti' : 'Tanggal mulai berlaku dikoreksi'}; blokir dihitung ulang dan riwayat hukuman disiplin diperbarui dengan nomor, tanggal, dan berkas DK.1 (nilai lama disimpan di jejak audit). Kasus kembali ke Tahap 7.`
  }
  if (k.tahap === 6) {
    const py = isian?.penyampaian
    if (py?.fase === 'ba') {
      return isian?.keputusan?.hasil === 'tidak_terbukti'
        ? 'Berita acara penyampaian disimpan. Hasil tidak terbukti: kasus langsung masuk Tahap 9 · Penutupan untuk pemulihan nama baik.'
        : 'Berita acara penyampaian disimpan. Keputusan tampil di Keputusan Saya terlapor; batas upaya administratif dan rencana tanggal efektif dihitung dari tanggal diterima.'
    }
    const put = isian?.upaya?.putusan
    if (put && PUTUSAN_BATAL.includes(put)) return `Putusan ${put === 'mencabut' ? 'mencabut' : 'membatalkan'} keputusan: tanpa tanggal efektif, tanpa pemblokiran, dan kasus masuk Tahap 9 · Penutupan untuk pemulihan.`
    return `Tanggal efektif terisi hasil hitungan ${formatTanggal(py?.efektif_hitungan ?? null)} dan dapat diubah sesuai dokumen. Tanggal berakhir, pemblokiran, riwayat, dan periode potongan mengikuti tanggal yang ditetapkan; kasus masuk Tahap 7 · Eksekusi SDM.`
  }
  if (k.tahap === 7) {
    const keu = isian?.keputusan?.hukuman?.berdampak_keuangan ?? false
    return `Riwayat hukuman disiplin ditulis otomatis ke SIMPEG dengan lampiran SK. Kasus berlanjut ke ${keu ? 'Tahap 8 · Eksekusi Keuangan' : 'Tahap 9 · Penutupan'}.`
  }
  if (k.tahap === 8) return 'Eksekusi keuangan dicatat dan kasus berlanjut ke Tahap 9 · Penutupan.'
  if (k.tahap === 9) return 'Kasus ditutup dan diberi nomor arsip. Bila keputusan berubah kemudian, ajukan koreksi/pemulihan dari kasus yang sudah selesai.'
  if (k.tahap === 2 && detail.value?.isian?.verifikasi?.hasil && detail.value.isian.verifikasi.hasil !== 'lanjut') {
    return 'Hasil verifikasi menghentikan penanganan: kasus menjadi "Tidak dilanjutkan" dan diberi nomor arsip. Kasus dapat dibuka kembali bila ada bukti baru.'
  }
  const tutup = `Tahap ${k.tahap} · ${NAMA_TAHAP[k.tahap]} ditutup dan kasus berlanjut ke tahap berikutnya. Isian tahap ini tidak dapat diubah lagi.`
  if (k.tahap === 4) {
    const pejabat = detail.value?.isian?.analisis?.pejabat
    return `${tutup} Pejabat penetap${pejabat ? ` (${pejabat.penetap})` : ''} dan pemutus keberatan disalin ke keputusan Tahap 5; tenggat Tahap 5 mengikuti P02.`
  }
  if (k.tahap === 5) {
    const kp = detail.value?.isian?.keputusan
    if (kp?.hasil === 'tidak_terbukti') {
      return `Keputusan ${kp.nomor ?? ''} ditetapkan dengan hasil Tidak terbukti: isian hukuman dikosongkan${k.itikad_buruk ? ' dan laporan ditandai beritikad buruk' : ''}. Jalur berikutnya: ${jalurBerikutnya('tidak_terbukti', false)}. Isian tahap ini tidak dapat diubah lagi.`
    }
    const jenis = (referensi.value?.jenis_hukuman?.[k.terlapor.jenis_asn] ?? []).find((j) => j.id === kp?.id_jenis_hukuman)
    return `Keputusan ${kp?.nomor ?? ''} ditetapkan: ${jenis?.nama ?? 'jenis hukuman terpilih'}. Atribut jenis hukuman disalin sebagai snapshot dan isian tahap ini tidak dapat diubah lagi. Jalur berikutnya: ${jalurBerikutnya('terbukti', jenis?.berdampak_keuangan ?? false)}.`
  }
  return tutup
})

// Buka kembali
const konfirmasiBuka = ref(false)
const alasanBuka = ref('')
const galatBuka = ref('')

function mintaBukaKembali(alasan: string): void {
  alasanBuka.value = alasan
  konfirmasiBuka.value = true
}

async function bukaKembali(): Promise<void> {
  const k = kasus.value
  if (!k) return
  memproses.value = true
  galatBuka.value = ''
  try {
    detail.value = await disiplinService.bukaKembali(k.id, alasanBuka.value)
    konflik.value = ''
    toast.success('Kasus dibuka kembali ke Tahap 2 · Verifikasi.')
    void muatSaya(true)
  } catch (err) {
    galatBuka.value = galatKolom(err).alasan ?? ''
    await tanganiGalat(err, 'Kasus gagal dibuka kembali.')
  } finally {
    memproses.value = false
    konfirmasiBuka.value = false
  }
}

// Koreksi/pemulihan FD-21 (MAKE-516): mulai lewat dialog, batalkan selama DK.1 belum diunggah (keputusan 12).
const bolehKoreksiSelesai = computed(
  () => !!kasus.value && kasus.value.keadaan === 'selesai' && !kasus.value.dibatalkan && !!detail.value?.isian?.penyampaian?.tgl_efektif,
)
const dialogKoreksi = ref(false)
const isianKoreksi = ref<{ dasar: string; hasil: HasilKoreksi | ''; nomor_dasar: string; tgl_dasar: string }>({ dasar: '', hasil: '', nomor_dasar: '', tgl_dasar: '' })
const galatKoreksi = ref<Record<string, string>>({})

function bukaKoreksi(): void {
  isianKoreksi.value = { dasar: '', hasil: '', nomor_dasar: '', tgl_dasar: '' }
  galatKoreksi.value = {}
  dialogKoreksi.value = true
}

async function mulaiKoreksi(): Promise<void> {
  const k = kasus.value
  if (!k) return
  const g: Record<string, string> = {}
  if (isianKoreksi.value.dasar === '') g.dasar = 'Dasar koreksi wajib dipilih.'
  if (isianKoreksi.value.hasil === '') g.hasil = 'Hasil koreksi wajib dipilih.'
  galatKoreksi.value = g
  if (Object.keys(g).length > 0 || isianKoreksi.value.hasil === '') return
  memproses.value = true
  try {
    detail.value = await disiplinService.mulaiKoreksi(k.id, { ...isianKoreksi.value, hasil: isianKoreksi.value.hasil })
    konflik.value = ''
    galatIsian.value = {}
    dialogKoreksi.value = false
    toast.success('Koreksi/pemulihan dimulai. Lengkapi isian dan unggah DK.1 serta DK.2.')
    void muatSaya(true)
  } catch (err) {
    galatKoreksi.value = galatKolom(err)
    if (kodeGalat(err) === 'koreksi_berjalan' || kodeGalat(err) === 'koreksi_tidak_tersedia') {
      dialogKoreksi.value = false
      await muat()
    }
    toast.error(pesanGalat(err, 'Koreksi/pemulihan gagal dimulai.'))
  } finally {
    memproses.value = false
  }
}

const konfirmasiBatalKoreksi = ref(false)
const alasanBatalKoreksi = ref('')
const galatBatalKoreksi = ref('')

function mintaBatalKoreksi(): void {
  alasanBatalKoreksi.value = ''
  galatBatalKoreksi.value = ''
  konfirmasiBatalKoreksi.value = true
}

async function batalKoreksi(): Promise<void> {
  const k = kasus.value
  if (!k) return
  if (alasanBatalKoreksi.value.trim() === '') {
    galatBatalKoreksi.value = 'Alasan pembatalan wajib diisi.'
    return
  }
  memproses.value = true
  try {
    detail.value = await disiplinService.batalKoreksi(k.id, alasanBatalKoreksi.value)
    konflik.value = ''
    galatIsian.value = {}
    konfirmasiBatalKoreksi.value = false
    toast.success('Koreksi/pemulihan dibatalkan; kasus kembali ke keadaan sebelum koreksi.')
    void muatSaya(true)
  } catch (err) {
    galatBatalKoreksi.value = galatKolom(err).alasan ?? ''
    if (kodeGalat(err) === 'koreksi_dk1_diunggah' || kodeGalat(err) === 'koreksi_tidak_berjalan') {
      konfirmasiBatalKoreksi.value = false
      await muat()
    }
    toast.error(pesanGalat(err, 'Koreksi gagal dibatalkan.'))
  } finally {
    memproses.value = false
  }
}

/** Petunjuk dialog unggah: D5.1 (CR-266) dan DK.1 ubah/tanggal (keputusan 8 & 13) menjadi lampiran SK riwayat. */
const unggahDk1Riwayat = computed(() => barisUnggah.value?.kode === KODE_DK1 && detail.value?.isian?.koreksi?.hasil !== 'batal' && kasus.value?.mode === 'koreksi')
const catatanUnggah = computed(() => {
  if (unggahDk1Riwayat.value) return CATATAN_DK1_RIWAYAT
  if (barisUnggah.value?.kode === KODE_SK && kasus.value?.tahap === 5 && detail.value?.isian?.keputusan?.hasil !== 'tidak_terbukti') return CATATAN_SK_RIWAYAT
  return undefined
})

// Unggah dokumen
const dialogUnggah = ref(false)
const barisUnggah = ref<BarisDokumen | null>(null)

function bukaUnggah(baris: BarisDokumen): void {
  barisUnggah.value = baris
  dialogUnggah.value = true
}

async function galatUnggah(err: unknown): Promise<void> {
  if (kodeGalat(err) === 'kasus_tidak_berjalan' || (isApiError(err) && err.status === 409)) {
    dialogUnggah.value = false
    konflik.value = PESAN_KONFLIK
    await muat()
  }
}

// Kandidat kasus induk (hasil "gabung"): kasus berjalan lain, dimuat sekali saat dibutuhkan.
let kandidatTermuat = false
watch(
  () => detail.value?.isian?.verifikasi?.hasil,
  async (hasil) => {
    if (hasil !== 'gabung' || kandidatTermuat) return
    kandidatTermuat = true
    try {
      kandidatInduk.value = (await disiplinService.daftar({ saring: 'aktif', per_page: 100 })).items
    } catch {
      kandidatTermuat = false
    }
  },
  { immediate: true },
)

watch(
  () => props.idKasus,
  () => {
    memuat.value = true
    detail.value = null
    konflik.value = ''
    galatIsian.value = {}
    tab.value = 'dokumen'
    void muat()
  },
)

onMounted(async () => {
  const [, hasilReferensi] = await Promise.all([muat(), muatReferensi()])
  referensi.value = hasilReferensi
})
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-detail">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Detail Kasus</h1>
          <p class="text-sm text-v5-text-secondary">Penanganan dugaan pelanggaran disiplin pegawai.</p>
        </div>
        <UiButton variant="secondary" appearance="outline" :to="{ name: 'disiplin-kasus' }">Kembali ke Daftar Kasus</UiButton>
      </div>

      <UiContentSkeleton v-if="memuat" />
      <UiStateMessage v-else-if="tidakDitemukan" type="no-data" title="Kasus tidak ditemukan" description="Kasus tidak ada atau di luar cakupan akses Anda." />
      <UiNotice v-else-if="galatMuat && !detail" tone="danger">{{ galatMuat }}</UiNotice>

      <template v-else-if="detail && kasus">
        <UiNotice v-if="konflik" tone="warning" dismissible data-testid="disiplin-konflik" @dismiss="konflik = ''">{{ konflik }}</UiNotice>

        <TampilanKeuangan v-if="!pic" :detail="detail" />

        <template v-else>
          <KartuRingkas :kasus="kasus" :referensi="referensi" />

          <UiCard>
            <UiStepper :steps="langkah" variant="chip" size="ringkas" aria-label="Langkah penanganan kasus" data-testid="disiplin-langkah" />
          </UiCard>

          <UiNotice
            v-for="lain in detail.pemeriksaan_otomatis?.kasus_aktif_lain ?? []"
            :key="lain.id"
            tone="warning"
            data-testid="disiplin-kasus-lain"
          >
            Terlapor juga tercatat pada kasus aktif {{ lain.nomor }} (Tahap {{ lain.tahap }}).
          </UiNotice>

          <PanelTahap
            v-if="kasus.keadaan === 'berjalan'"
            :detail="detail"
            :referensi="referensi"
            :galat="galatGabungan"
            :kandidat-induk="kandidatInduk"
            :menyimpan="menyimpan || memproses"
            :simpan-tahap1="simpanTahap1"
            @simpan="simpanIsian"
            @selesaikan="konfirmasiSelesai = true"
            @unggah="bukaUnggah"
            @koreksi="bukaKoreksi"
            @batal-koreksi="mintaBatalKoreksi"
          />
          <PanelSelesai v-else-if="kasus.keadaan === 'selesai'" :detail="detail" :boleh-koreksi="bolehKoreksiSelesai" @koreksi="bukaKoreksi" />
          <UiCard v-else-if="kasus.keadaan === 'tidak_dilanjutkan'" title="Kasus tidak dilanjutkan">
            <PanelTidakDilanjutkan
              :kasus="kasus"
              :verifikasi="detail.isian?.verifikasi ?? null"
              :referensi="referensi"
              :boleh-buka="true"
              :galat="galatBuka"
              @buka-kembali="mintaBukaKembali"
            />
          </UiCard>

          <UiCard>
            <UiTabs v-model="tab" :items="tabs" variant="underline-v5" aria-label="Informasi kasus" class="mb-4" />
            <div role="tabpanel" :aria-label="tabs.find((t) => t.value === tab)?.label">
              <DokumenKasusTab v-if="tab === 'dokumen'" :id-kasus="kasus.id" :dokumen="detail.dokumen" />
              <RiwayatKasus v-else-if="tab === 'riwayat'" :id-kasus="kasus.id" />
              <PihakKasus v-else-if="tab === 'pihak'" :kasus="kasus" :boleh-lihat-pelapor="pic" />
            </div>
          </UiCard>
        </template>

        <UnggahDokumenDialog
          v-if="barisUnggah"
          v-model:open="dialogUnggah"
          :id-kasus="kasus.id"
          :kode="barisUnggah.kode"
          :nama="barisUnggah.nama"
          :aktif="barisUnggah.aktif"
          :kode-alasan="referensi?.kode_alasan ?? []"
          :alasan-diizinkan="barisUnggah.alasanVersi"
          :wajib-nomor-tanggal="unggahDk1Riwayat"
          :catatan="catatanUnggah"
          @terunggah="muat"
          @galat="galatUnggah"
        />

        <UiFormDialog v-model:open="dialogKoreksi" title="Ajukan koreksi/pemulihan" :description="`Kasus ${kasus.nomor}`" size="md" testid="disiplin-koreksi-dialog">
          <form id="disiplin-koreksi-form" class="flex flex-col gap-4" novalidate @submit.prevent="mulaiKoreksi">
            <p class="text-sm text-slate-600">
              Untuk keputusan yang berubah sesudah efektif (putusan keberatan/banding, putusan pengadilan, atau pembatalan oleh pejabat yang
              berwenang). Kasus dibuka sementara dengan tenggat pemulihan P04.
            </p>
            <UiSelect
              v-model="isianKoreksi.dasar"
              :options="OPSI_DASAR_KOREKSI"
              label="Dasar koreksi"
              placeholder="Pilih dasar koreksi"
              required
              :state="galatKoreksi.dasar ? 'error' : 'default'"
              :help-text="galatKoreksi.dasar"
              data-testid="disiplin-koreksi-dasar"
            />
            <UiSelect
              v-model="isianKoreksi.hasil"
              :options="OPSI_HASIL_KOREKSI"
              label="Hasil"
              placeholder="Pilih hasil koreksi"
              required
              :state="galatKoreksi.hasil ? 'error' : 'default'"
              :help-text="galatKoreksi.hasil"
              data-testid="disiplin-koreksi-hasil"
            />
            <div class="grid gap-4 sm:grid-cols-2">
              <UiTextField v-model="isianKoreksi.nomor_dasar" label="Nomor dasar (opsional)" :max-chars="100" :state="galatKoreksi.nomor_dasar ? 'error' : 'default'" :help-text="galatKoreksi.nomor_dasar" />
              <UiTextField
                v-model="isianKoreksi.tgl_dasar"
                type="date"
                label="Tanggal dasar (opsional)"
                :max="hariIniLokal()"
                :state="galatKoreksi.tgl_dasar ? 'error' : 'default'"
                :help-text="galatKoreksi.tgl_dasar"
              />
            </div>
          </form>
          <template #footer>
            <UiButton variant="secondary" appearance="outline" :disabled="memproses" @click="dialogKoreksi = false">Batal</UiButton>
            <UiButton type="submit" form="disiplin-koreksi-form" :loading="memproses" data-testid="disiplin-koreksi-mulai">Mulai koreksi/pemulihan</UiButton>
          </template>
        </UiFormDialog>

        <ConfirmDialog
          v-model:open="konfirmasiBatalKoreksi"
          title="Batalkan koreksi/pemulihan?"
          description="Koreksi yang belum diunggah DK.1-nya dibatalkan dan kasus kembali ke keadaan sebelum koreksi. Isian dan dokumen koreksi tetap tersimpan sebagai jejak."
          confirm-label="Ya, batalkan koreksi"
          danger
          :loading="memproses"
          keep-open
          @confirm="batalKoreksi"
        >
          <UiTextarea
            v-model="alasanBatalKoreksi"
            label="Alasan pembatalan"
            :max-chars="MAKS_ALASAN_BATAL_KOREKSI"
            :rows="3"
            required
            :error="galatBatalKoreksi"
            testid="disiplin-koreksi-batal-alasan"
          />
        </ConfirmDialog>

        <ConfirmDialog
          v-model:open="konfirmasiSelesai"
          :title="tetapkanEfektif ? 'Tetapkan tanggal efektif?' : `Selesaikan Tahap ${kasus.tahap}?`"
          :description="deskripsiSelesai"
          :confirm-label="tetapkanEfektif ? 'Ya, tetapkan' : 'Ya, selesaikan'"
          :loading="memproses"
          keep-open
          @confirm="mintaSelesaikan"
        >
          <div v-if="tetapkanEfektif" class="flex flex-col gap-3" data-testid="disiplin-tetapkan-efektif">
            <UiTextField
              v-model="tglEfektif"
              type="date"
              label="Tanggal efektif"
              required
              :state="galatEfektif.tgl_efektif ? 'error' : 'default'"
              :help-text="galatEfektif.tgl_efektif ?? `Hasil hitungan: ${formatTanggal(efektifHitungan || null)}. Ubah bila dokumen menetapkan tanggal lain.`"
              data-testid="disiplin-efektif-tgl"
            />
            <template v-if="efektifBerbeda">
              <UiNotice tone="warning" data-testid="disiplin-efektif-peringatan">{{ PESAN_EFEKTIF_BERBEDA.replace('%s', formatTanggal(efektifHitungan || null)) }}</UiNotice>
              <UiTextarea
                v-model="alasanEfektif"
                label="Alasan tanggal efektif berbeda dari hitungan"
                :max-chars="MAKS_ALASAN_EFEKTIF"
                :rows="3"
                required
                :error="galatEfektif.alasan_tgl_efektif"
                testid="disiplin-efektif-alasan"
              />
            </template>
          </div>
        </ConfirmDialog>
        <ConfirmDialog
          v-model:open="konfirmasiBuka"
          title="Buka kembali kasus?"
          description="Kasus kembali ke Tahap 2 · Verifikasi. Isian verifikasi dan nomor arsip dikosongkan; dokumen lama tetap tersimpan."
          confirm-label="Ya, buka kembali"
          tone="warning"
          :loading="memproses"
          keep-open
          @confirm="bukaKembali"
        />
      </template>
    </section>
  </RedesignShell>
</template>
