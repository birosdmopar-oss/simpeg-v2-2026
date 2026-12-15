<script setup lang="ts">
/**
 * Panel tahap berjalan (prototipe v28 `stagePanel`): judul "Tahap n · nama", kotak "Cara mengisi tahap ini", isian tahap,
 * dokumen tahap, daftar "Lengkapi: …" dari `kelengkapan.kurang`, dan tombol selesaikan. Tombol nonaktif selama `kurang`
 * berisi (AC-D04.2); konfirmasi & request dipegang induk.
 */
import { computed } from 'vue'

import { UiButton, UiNotice } from '@/shared/ui'

import { ALASAN_SURAT_TUGAS, CARA_MENGISI, CATATAN_SK_RIWAYAT, CATATAN_SURAT_TUGAS, KODE_SK, KODE_SURAT_TUGAS, NAMA_TAHAP } from '../constants'
import { butirLengkapi, dokumenSesuaiHasil, kurangKosong, teksTenggat } from '../kasus'
import type { BarisDokumen, DetailKasus, KasusItem, ReferensiDisiplin } from '../types'

import DaftarDokumenTahap from './DaftarDokumenTahap.vue'
import IsianAnalisis from './IsianAnalisis.vue'
import IsianKeputusan from './IsianKeputusan.vue'
import IsianPemeriksaan from './IsianPemeriksaan.vue'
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

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>]; selesaikan: []; unggah: [baris: BarisDokumen] }>()

const kasus = computed(() => props.detail.kasus)
const kurang = computed(() => props.detail.kelengkapan?.kurang ?? { isian: [], dokumen: [] })
const lengkapi = computed(() => butirLengkapi(kurang.value, kasus.value.tahap))
const lengkap = computed(() => kurangKosong(kurang.value))
/** Galat konsistensi (`kelengkapan.galat` / 422) masih ada: selesaikan akan ditolak server. */
const adaGalat = computed(() => Object.keys(props.galat).length > 0)
const verifikasi = computed(() => props.detail.isian?.verifikasi ?? null)

/** Jenis dokumen tahap ini (aktif, jalur semua/jalur kasus) + dokumen wajib yang belum ada di katalog. */
const barisDokumen = computed<BarisDokumen[]>(() => {
  const jalur = kasus.value.jalur ?? 'disiplin'
  const jenis = (props.referensi?.jenis_dokumen ?? []).filter(
    (j) =>
      j.tahap === kasus.value.tahap &&
      j.status === 1 &&
      (j.jalur === 'semua' || j.jalur === jalur) &&
      // CR-262: dokumen Tahap 2 mengikuti hasil; dokumen yang sudah diunggah tetap tampil.
      (dokumenSesuaiHasil(j.tahap, j.kode, verifikasi.value?.hasil) || props.detail.dokumen.some((d) => d.kode === j.kode && d.aktif !== null)),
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
  // AC-D05.10 (K-43 6b): selama Tahap 3, D2.2 surat tugas dapat diganti versi baru dengan alasan K04 saja.
  const suratTugas = props.detail.dokumen.find((d) => d.kode === KODE_SURAT_TUGAS && d.aktif !== null)
  if (kasus.value.tahap === 3 && suratTugas) {
    baris.unshift({ kode: suratTugas.kode, nama: suratTugas.nama, aktif: suratTugas.aktif, alasanVersi: [ALASAN_SURAT_TUGAS], catatan: CATATAN_SURAT_TUGAS })
  }
  return baris
})

const labelSelesai = computed(() => {
  if (kasus.value.tahap === 1) return 'Registrasi selesai, lanjut ke verifikasi'
  if (kasus.value.tahap === 2 && verifikasi.value?.hasil && verifikasi.value.hasil !== 'lanjut') return 'Simpan hasil verifikasi'
  return 'Selesai, lanjut ke tahap berikutnya'
})

/** Isian tersedia sampai Tahap 5 (MAKE-507); Tahap 6–9 menyusul (MAKE-508). */
const tahapTersedia = computed(() => kasus.value.tahap <= 5)
</script>

<template>
  <section class="flex flex-col gap-5 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="disiplin-panel-judul" data-testid="disiplin-panel-tahap">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 id="disiplin-panel-judul" class="text-base font-semibold text-slate-900">Tahap {{ kasus.tahap }} · {{ NAMA_TAHAP[kasus.tahap] }}</h2>
      <p class="text-sm" :class="kasus.lewat_hari && kasus.lewat_hari > 0 ? 'font-medium text-red-700' : 'text-slate-500'">
        Tenggat: {{ teksTenggat(kasus.batas_tahap, kasus.lewat_hari, kasus.sisa_hari_kerja, kasus.menunggu_putusan) }}
      </p>
    </div>

    <template v-if="tahapTersedia">
      <UiNotice v-if="CARA_MENGISI[kasus.tahap]" tone="info" title="Cara mengisi tahap ini" data-testid="disiplin-cara-mengisi">
        {{ CARA_MENGISI[kasus.tahap] }}
      </UiNotice>

      <IsianRegistrasiTahap1
        v-if="kasus.tahap === 1"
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
        :pemeriksaan="detail.isian?.pemeriksaan ?? null"
        :referensi="referensi"
        :galat="galat"
        :menyimpan="menyimpan"
        @simpan="emit('simpan', $event)"
      />
      <IsianAnalisis
        v-else-if="kasus.tahap === 4"
        :kasus="kasus"
        :analisis="detail.isian?.analisis ?? null"
        :pemeriksaan="detail.isian?.pemeriksaan ?? null"
        :referensi="referensi"
        :galat="galat"
        :menyimpan="menyimpan"
        @simpan="emit('simpan', $event)"
      />
      <IsianKeputusan
        v-else-if="kasus.tahap === 5"
        :kasus="kasus"
        :keputusan="detail.isian?.keputusan ?? null"
        :referensi="referensi"
        :galat="galat"
        :menyimpan="menyimpan"
        @simpan="emit('simpan', $event)"
      />

      <div>
        <h3 class="mb-2 text-sm font-semibold text-slate-900">Dokumen tahap ini</h3>
        <p v-if="kasus.tahap === 4" class="mb-2 text-xs text-slate-500">Dokumen hasil analisis (D4.1) dapat diunggah bila ada; tidak wajib.</p>
        <DaftarDokumenTahap :id-kasus="kasus.id" :baris="barisDokumen" :kurang="kurang.dokumen" boleh-unggah @unggah="emit('unggah', $event)" />
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
        <p v-if="!lengkap" class="text-sm text-amber-800" role="status" data-testid="disiplin-lengkapi">Lengkapi: {{ lengkapi.join(', ') }}</p>
        <p v-else-if="adaGalat" class="text-sm text-red-700" role="status" data-testid="disiplin-periksa-galat">
          Isian dan dokumen wajib lengkap, tetapi ada isian bertanda merah yang perlu diperbaiki.
        </p>
        <p v-else class="text-sm text-emerald-700" role="status" data-testid="disiplin-lengkap">Semua isian dan dokumen wajib sudah lengkap.</p>
        <UiButton :disabled="!lengkap || menyimpan" data-testid="disiplin-selesaikan" @click="emit('selesaikan')">{{ labelSelesai }}</UiButton>
      </div>
    </template>
    <UiNotice v-else tone="info" data-testid="disiplin-tahap-menyusul">
      Isian tahap ini belum tersedia di aplikasi dan akan menyusul. Dokumen dan riwayat kasus tetap dapat dilihat.
    </UiNotice>
  </section>
</template>
