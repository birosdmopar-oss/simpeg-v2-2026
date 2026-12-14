<script setup lang="ts">
/**
 * Detail Kasus (PRD §7.4, prototipe v28 `vDetail`; tanpa frame Figma, PN-D7): kartu ringkas, langkah 1–9, panel tahap
 * berjalan (PIC), panel tidak dilanjutkan + buka kembali, dan tab Dokumen / Riwayat / Pihak. Biro Keuangan hanya melihat
 * DTO terbatas (kartu + dokumen D5.1/D8.1/D8.2).
 * - 409 `tahap_berubah` (PATCH isian, selesaikan, buka kembali) → kasus dimuat ulang + pesan (AC-D04.6).
 * - 422 `tahap_belum_lengkap` → daftar "Lengkapi" diperbarui dari `errors.kurang`; `isian_tidak_konsisten` → galat kolom.
 * - Selesaikan & buka kembali lewat ConfirmDialog (AGENTS.md §1.6).
 * - PATCH isian dijalankan berurutan (antrean) supaya respons lama tidak menimpa isian yang lebih baru.
 */
import { computed, onMounted, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiButton, UiCard, UiContentSkeleton, UiNotice, UiStateMessage, UiStepper, UiTabs, useToast } from '@/shared/ui'
import { isApiError } from '@/lib/axios'

import DokumenKasusTab from '../components/DokumenKasusTab.vue'
import KartuRingkas from '../components/KartuRingkas.vue'
import PanelTahap from '../components/PanelTahap.vue'
import PanelTidakDilanjutkan from '../components/PanelTidakDilanjutkan.vue'
import PihakKasus from '../components/PihakKasus.vue'
import RiwayatKasus from '../components/RiwayatKasus.vue'
import UnggahDokumenDialog from '../components/UnggahDokumenDialog.vue'
import { NAMA_TAHAP } from '../constants'
import { jalurBerikutnya, langkahKasus } from '../kasus'
import { disiplinService, galatKolom, kodeGalat, kurangDariGalat, pesanGalat } from '../services/disiplin.service'
import { muatReferensi, muatSaya, petugasPic } from '../stores/disiplin'
import type { BarisDokumen, DetailKasus, KasusItem, ReferensiDisiplin } from '../types'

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
const tabs = computed(() =>
  pic.value
    ? [
        { value: 'dokumen', label: 'Dokumen' },
        { value: 'riwayat', label: 'Riwayat' },
        { value: 'pihak', label: 'Pihak' },
      ]
    : [
        { value: 'dokumen', label: 'Dokumen' },
        { value: 'pihak', label: 'Pihak' },
      ],
)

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
    if (kurang) detail.value = { ...detail.value, kelengkapan: { kurang, galat: detail.value.kelengkapan?.galat ?? {} } }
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

async function selesaikan(): Promise<void> {
  const k = kasus.value
  if (!k) return
  await antrean
  memproses.value = true
  try {
    const tahapLama = k.tahap
    detail.value = await disiplinService.selesaikan(k.id, k.tahap)
    galatIsian.value = {}
    konflik.value = ''
    const baru = detail.value.kasus
    toast.success(
      baru.keadaan === 'tidak_dilanjutkan'
        ? `Kasus tidak dilanjutkan. Nomor arsip ${baru.nomor_arsip ?? '-'}.`
        : `Tahap ${tahapLama} selesai. Kasus masuk Tahap ${baru.tahap} · ${NAMA_TAHAP[baru.tahap] ?? ''}.`,
    )
    void muatSaya(true)
  } catch (err) {
    await tanganiGalat(err, 'Tahap gagal diselesaikan.')
  } finally {
    memproses.value = false
    konfirmasiSelesai.value = false
  }
}

const deskripsiSelesai = computed(() => {
  const k = kasus.value
  if (!k) return ''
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

      <KartuRingkas :kasus="kasus" :referensi="referensi" />

      <UiCard>
        <UiStepper :steps="langkah" variant="chip" size="ringkas" aria-label="Langkah penanganan kasus" data-testid="disiplin-langkah" />
      </UiCard>

      <template v-if="pic">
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
        />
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
      </template>

      <UiCard>
        <UiTabs v-model="tab" :items="tabs" variant="underline-v5" aria-label="Informasi kasus" class="mb-4" />
        <div role="tabpanel" :aria-label="tabs.find((t) => t.value === tab)?.label">
          <DokumenKasusTab v-if="tab === 'dokumen'" :id-kasus="kasus.id" :dokumen="detail.dokumen" />
          <RiwayatKasus v-else-if="tab === 'riwayat' && pic" :id-kasus="kasus.id" />
          <PihakKasus v-else-if="tab === 'pihak'" :kasus="kasus" :boleh-lihat-pelapor="pic" />
        </div>
      </UiCard>

      <UnggahDokumenDialog
        v-if="barisUnggah"
        v-model:open="dialogUnggah"
        :id-kasus="kasus.id"
        :kode="barisUnggah.kode"
        :nama="barisUnggah.nama"
        :aktif="barisUnggah.aktif"
        :kode-alasan="referensi?.kode_alasan ?? []"
        :alasan-diizinkan="barisUnggah.alasanVersi"
        @terunggah="muat"
        @galat="galatUnggah"
      />

      <ConfirmDialog
        v-model:open="konfirmasiSelesai"
        :title="`Selesaikan Tahap ${kasus.tahap}?`"
        :description="deskripsiSelesai"
        confirm-label="Ya, selesaikan"
        :loading="memproses"
        keep-open
        @confirm="selesaikan"
      />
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
</template>
