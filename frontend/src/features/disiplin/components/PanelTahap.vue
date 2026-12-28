<script setup lang="ts">
/**
 * Panel tahap berjalan (prototipe v31 `stagePanel`): judul "Tahap n · nama" (mode koreksi: "Koreksi dan Pemulihan"), kotak
 * "Cara mengisi tahap ini", isian tahap, dokumen tahap, daftar "Lengkapi: …" dari `kelengkapan.kurang`, dan tombol selesaikan.
 * Tombol nonaktif selama `kurang` berisi (AC-D04.2); konfirmasi & request dipegang induk. MAKE-509: Tahap 6 (fase `ba`/`masa`),
 * 7, 8, 9, mode koreksi/pemulihan FD-21 (+ "Batalkan koreksi" selama DK.1 belum diunggah, keputusan 12), dan tautan "Keputusan
 * berubah? Ajukan koreksi/pemulihan" untuk kasus berefektif di Tahap ≥ 7.
 */
import { computed } from 'vue'

import { UiButton, UiNotice } from '@/shared/ui'

import {
  CARA_MENGISI,
  CARA_MENGISI_BA,
  CARA_MENGISI_KOREKSI,
  CARA_MENGISI_MASA,
  CATATAN_DK1_RIWAYAT,
  CATATAN_SK_RIWAYAT,
  CATATAN_SURAT_TUGAS,
  KODE_DK1,
  KODE_DK2,
  KODE_SK,
  JUDUL_PERINGATAN,
  KODE_SURAT_TUGAS,
  NAMA_TAHAP,
} from '../constants'
import { butirLengkapi, dokumenSesuaiHasil, kurangKosong, teksTenggat } from '../kasus'
import type { BarisDokumen, DetailKasus, KasusItem, ReferensiDisiplin } from '../types'

import DaftarDokumenTahap from './DaftarDokumenTahap.vue'
import IsianAnalisis from './IsianAnalisis.vue'
import IsianEksekusi from './IsianEksekusi.vue'
import IsianKeputusan from './IsianKeputusan.vue'
import IsianKoreksi from './IsianKoreksi.vue'
import IsianPemeriksaan from './IsianPemeriksaan.vue'
import IsianPenutupan from './IsianPenutupan.vue'
import IsianPenyampaian from './IsianPenyampaian.vue'
import IsianRegistrasiTahap1 from './IsianRegistrasiTahap1.vue'
import IsianVerifikasi from './IsianVerifikasi.vue'

const props = defineProps<{
  detail: DetailKasus
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  kandidatInduk: KasusItem[]
  menyimpan: boolean
  /** PATCH isian Tahap 1 dengan hasil (K-36): true bila tersimpan. */
  simpanTahap1: (patch: Record<string, unknown>) => Promise<boolean>
}>()

const emit = defineEmits<{
  simpan: [patch: Record<string, unknown>]
  selesaikan: []
  unggah: [baris: BarisDokumen]
  /** Buka dialog mulai koreksi/pemulihan FD-21 (induk). */
  koreksi: []
  /** Keputusan 12: batalkan koreksi aktif (induk meminta alasan + konfirmasi). */
  batalKoreksi: []
}>()

const kasus = computed(() => props.detail.kasus)
const isian = computed(() => props.detail.isian)
const koreksi = computed(() => (kasus.value.mode === 'koreksi' ? (isian.value?.koreksi ?? null) : null))
const penyampaian = computed(() => isian.value?.penyampaian ?? null)
const kurang = computed(() => props.detail.kelengkapan?.kurang ?? { isian: [], dokumen: [] })
const lengkapi = computed(() => butirLengkapi(kurang.value, kasus.value.tahap, koreksi.value !== null))
const lengkap = computed(() => kurangKosong(kurang.value))
/**
 * CR-409 (prinsip peringatan): peringatan server tidak menahan selesaikan. Peringatan Plt/Plh tampil di kolomnya (Tahap 5);
 * selebihnya di ringkasan dekat tombol selesaikan.
 */
const peringatan = computed(() => props.detail.kelengkapan?.peringatan ?? [])
const peringatanKolom = computed<Record<string, string>>(() =>
  Object.fromEntries(peringatan.value.map((p) => [p.kolom, p.pesan])),
)
const KOLOM_PERINGATAN_SEBARIS = ['penandatangan_sebagai']
const peringatanRingkas = computed(() => peringatan.value.filter((p) => !KOLOM_PERINGATAN_SEBARIS.includes(p.kolom)))
/** Galat konsistensi (`kelengkapan.galat` / 422) masih ada: selesaikan akan ditolak server. */
const adaGalat = computed(() => Object.keys(props.galat).length > 0)
const verifikasi = computed(() => props.detail.isian?.verifikasi ?? null)

/** Dokumen Tahap 6 per fase (prototipe v31 `req()`): `ba` → D6.1; `masa` dengan upaya → D6.2, D6.3, D6.5 (DBV-507). */
function dokumenTahap6(kode: string): boolean {
  const fase = penyampaian.value?.fase
  if (fase === 'ba') return kode === 'D6.1'
  return fase === 'masa' && !!isian.value?.upaya && ['D6.2', 'D6.3', 'D6.5'].includes(kode)
}

/** Mode koreksi: DK.1 (lampiran SK riwayat untuk ubah/tanggal; keputusan 8 & 13) dan DK.2. */
const barisKoreksi = computed<BarisDokumen[]>(() =>
  [KODE_DK1, KODE_DK2].map((kode) => {
    const katalog = props.referensi?.jenis_dokumen.find((j) => j.kode === kode)
    const ada = props.detail.dokumen.find((d) => d.kode === kode)
    const b: BarisDokumen = { kode, nama: ada?.nama ?? katalog?.nama ?? kode, aktif: ada?.aktif ?? null }
    if (kode === KODE_DK1 && koreksi.value?.hasil !== 'batal') Object.assign(b, { catatan: CATATAN_DK1_RIWAYAT, galat: props.galat[KODE_DK1] })
    return b
  }),
)

/** Jenis dokumen tahap ini (aktif, jalur semua/jalur kasus) + dokumen wajib yang belum ada di katalog. */
const barisDokumen = computed<BarisDokumen[]>(() => {
  if (koreksi.value) return barisKoreksi.value
  const jalur = kasus.value.jalur ?? 'disiplin'
  const jenis = (props.referensi?.jenis_dokumen ?? []).filter(
    (j) =>
      j.tahap === kasus.value.tahap &&
      j.status === 1 &&
      (j.jalur === 'semua' || j.jalur === jalur) &&
      // CR-262: dokumen Tahap 2 mengikuti hasil; dokumen yang sudah diunggah tetap tampil.
      (dokumenSesuaiHasil(j.tahap, j.kode, verifikasi.value?.hasil) || props.detail.dokumen.some((d) => d.kode === j.kode && d.aktif !== null)) &&
      (j.tahap !== 6 || dokumenTahap6(j.kode)),
  )
  const kode = new Set(jenis.map((j) => j.kode))
  const tambahan = kurang.value.dokumen.filter((k) => !kode.has(k)).map((k) => ({ kode: k, nama: k }))
  // CR-266: D5.1 disalin ke lampiran riwayat hukdis (Tahap 7) → petunjuk batas + galat server bila di luar batas.
  const skRiwayat = kasus.value.tahap === 5 && props.detail.isian?.keputusan?.hasil !== 'tidak_terbukti'
  const baris: BarisDokumen[] = [...jenis, ...tambahan].map((j) => {
    const ada = props.detail.dokumen.find((d) => d.kode === j.kode)
    const b: BarisDokumen = { kode: j.kode, nama: ada?.nama ?? j.nama, aktif: ada?.aktif ?? null }
    if (skRiwayat && j.kode === KODE_SK) Object.assign(b, { catatan: CATATAN_SK_RIWAYAT, galat: props.galat[KODE_SK] })
    return b
  })
  // AC-D05.10 (K-43 6b) + penyisiran 4 (CR-412): selama Tahap 3, D2.2 surat tugas dapat diganti versi baru; alasan selain K04 →
  // peringatan server (ringkasan), tidak ditolak.
  const suratTugas = props.detail.dokumen.find((d) => d.kode === KODE_SURAT_TUGAS && d.aktif !== null)
  if (kasus.value.tahap === 3 && suratTugas) {
    baris.unshift({ kode: suratTugas.kode, nama: suratTugas.nama, aktif: suratTugas.aktif, catatan: CATATAN_SURAT_TUGAS })
  }
  return baris
})

const labelSelesai = computed(() => {
  if (koreksi.value) return 'Simpan koreksi/pemulihan'
  if (kasus.value.tahap === 1) return 'Registrasi selesai, lanjut ke verifikasi'
  if (kasus.value.tahap === 2 && verifikasi.value?.hasil && verifikasi.value.hasil !== 'lanjut') return 'Simpan hasil verifikasi'
  if (kasus.value.tahap === 6 && penyampaian.value?.fase === 'masa') return 'Tetapkan tanggal efektif'
  if (kasus.value.tahap === 9) return 'Tutup kasus'
  return 'Selesai, lanjut ke tahap berikutnya'
})

const judul = computed(() => (koreksi.value ? 'Koreksi dan Pemulihan' : `Tahap ${kasus.value.tahap} · ${NAMA_TAHAP[kasus.value.tahap]}`))
const caraMengisi = computed(() => {
  if (koreksi.value) return CARA_MENGISI_KOREKSI
  if (kasus.value.tahap === 6) return penyampaian.value?.fase === 'masa' ? CARA_MENGISI_MASA : CARA_MENGISI_BA
  return CARA_MENGISI[kasus.value.tahap]
})
/** Prototipe v31: "Keputusan berubah? Ajukan koreksi/pemulihan" untuk kasus berefektif di Tahap ≥ 7 (tidak dibatalkan). */
const bolehKoreksi = computed(
  () => !koreksi.value && kasus.value.tahap >= 7 && !!penyampaian.value?.tgl_efektif && !kasus.value.dibatalkan && kasus.value.mode === 'normal',
)
const tenggat = computed(() => teksTenggat(kasus.value.batas_tahap, kasus.value.lewat_hari, kasus.value.sisa_hari_kerja, kasus.value.menunggu_putusan))
</script>

<template>
  <section class="flex flex-col gap-5 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="disiplin-panel-judul" data-testid="disiplin-panel-tahap">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 id="disiplin-panel-judul" class="text-base font-semibold text-slate-900">{{ judul }}</h2>
      <p class="text-sm" :class="kasus.lewat_hari && kasus.lewat_hari > 0 ? 'font-medium text-red-700' : 'text-slate-500'" data-testid="disiplin-panel-tenggat">
        Tenggat: {{ tenggat }}
      </p>
    </div>

    <UiNotice v-if="caraMengisi" tone="info" title="Cara mengisi tahap ini" data-testid="disiplin-cara-mengisi">
      {{ caraMengisi }}
    </UiNotice>

    <IsianKoreksi
      v-if="koreksi"
      :kasus="kasus"
      :koreksi="koreksi"
      :referensi="referensi"
      :galat="galat"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianRegistrasiTahap1
      v-else-if="kasus.tahap === 1"
      :kasus="kasus"
      :referensi="referensi"
      :galat="galat"
      :menyimpan="menyimpan"
      :simpan="simpanTahap1"
    />
    <IsianVerifikasi
      v-else-if="kasus.tahap === 2"
      :kasus="kasus"
      :verifikasi="verifikasi"
      :referensi="referensi"
      :galat="galat"
      :kandidat-induk="kandidatInduk"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianPemeriksaan
      v-else-if="kasus.tahap === 3"
      :kasus="kasus"
      :pemeriksaan="isian?.pemeriksaan ?? null"
      :referensi="referensi"
      :galat="galat"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianAnalisis
      v-else-if="kasus.tahap === 4"
      :kasus="kasus"
      :analisis="isian?.analisis ?? null"
      :pemeriksaan="isian?.pemeriksaan ?? null"
      :referensi="referensi"
      :galat="galat"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianKeputusan
      v-else-if="kasus.tahap === 5"
      :kasus="kasus"
      :keputusan="isian?.keputusan ?? null"
      :referensi="referensi"
      :galat="galat"
      :peringatan="peringatanKolom"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianPenyampaian
      v-else-if="kasus.tahap === 6 && penyampaian"
      :kasus="kasus"
      :penyampaian="penyampaian"
      :upaya="isian?.upaya ?? null"
      :keputusan="isian?.keputusan ?? null"
      :dokumen="detail.dokumen"
      :referensi="referensi"
      :galat="galat"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianEksekusi
      v-else-if="kasus.tahap === 7 || kasus.tahap === 8"
      :kasus="kasus"
      :eksekusi="isian?.eksekusi ?? null"
      :penyampaian="penyampaian"
      :keputusan="isian?.keputusan ?? null"
      :galat="galat"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />
    <IsianPenutupan
      v-else-if="kasus.tahap === 9 && isian?.penutupan"
      :kasus="kasus"
      :penutupan="isian.penutupan"
      :keputusan="isian?.keputusan ?? null"
      :upaya="isian?.upaya ?? null"
      :galat="galat"
      :menyimpan="menyimpan"
      @simpan="emit('simpan', $event)"
    />

    <div>
      <h3 class="mb-2 text-sm font-semibold text-slate-900">Dokumen tahap ini</h3>
      <p v-if="kasus.tahap === 4 && !koreksi" class="mb-2 text-xs text-slate-500">Dokumen hasil analisis (D4.1) dapat diunggah bila ada; tidak wajib.</p>
      <DaftarDokumenTahap :id-kasus="kasus.id" :baris="barisDokumen" :kurang="kurang.dokumen" boleh-unggah @unggah="emit('unggah', $event)" />
    </div>

    <UiNotice v-if="peringatanRingkas.length > 0" tone="warning" :title="JUDUL_PERINGATAN" data-testid="disiplin-peringatan">
      <ul class="list-disc pl-5">
        <li v-for="p in peringatanRingkas" :key="`${p.kolom}-${p.pesan}`" :data-kolom="p.kolom">{{ p.pesan }}</li>
      </ul>
    </UiNotice>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
      <p v-if="!lengkap" class="text-sm text-amber-800" role="status" data-testid="disiplin-lengkapi">Lengkapi: {{ lengkapi.join(', ') }}</p>
      <p v-else-if="adaGalat" class="text-sm text-red-700" role="status" data-testid="disiplin-periksa-galat">
        Isian dan dokumen wajib lengkap, tetapi ada isian bertanda merah yang perlu diperbaiki.
      </p>
      <p v-else class="text-sm text-emerald-700" role="status" data-testid="disiplin-lengkap">Semua isian dan dokumen wajib sudah lengkap.</p>
      <div class="flex flex-wrap items-center gap-2">
        <UiButton
          v-if="koreksi?.bisa_dibatalkan"
          variant="error"
          appearance="outline"
          :disabled="menyimpan"
          data-testid="disiplin-koreksi-batal"
          @click="emit('batalKoreksi')"
        >
          Batalkan koreksi
        </UiButton>
        <span v-else-if="koreksi" class="text-xs text-slate-500" data-testid="disiplin-koreksi-tidak-batal">
          Koreksi tidak dapat dibatalkan setelah DK.1 diunggah.
        </span>
        <UiButton :disabled="!lengkap || menyimpan" data-testid="disiplin-selesaikan" @click="emit('selesaikan')">{{ labelSelesai }}</UiButton>
      </div>
    </div>
    <div v-if="bolehKoreksi">
      <UiButton variant="secondary" appearance="ghost" size="sm" data-testid="disiplin-ajukan-koreksi" @click="emit('koreksi')">
        Keputusan berubah? Ajukan koreksi/pemulihan
      </UiButton>
    </div>
  </section>
</template>
