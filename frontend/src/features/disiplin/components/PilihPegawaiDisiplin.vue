<script setup lang="ts">
/**
 * Pemilih pegawai terlapor/pelapor (K-35, CR-260; prototipe v28 `ac()` + `empCard()`): kotak cari server `GET disiplin/pegawai`
 * (min. 3 huruf, maks 6 hasil, debounce `UiPencarianServer`) yang menampilkan jabatan · unit di baris kedua; sesudah memilih,
 * kotak diganti kartu pegawai (nama, NIP, jabatan, unit) dengan tombol "Ganti".
 * CR-262 (K-41): untuk terlapor, kartu juga memuat status kepegawaian, pangkat/golongan, dan atasan langsung dari
 * `GET disiplin/pegawai/{nip}` (snapshot yang sama dengan registrasi). Pencarian tetap empat kolom (K-35).
 * CR-412 (K-58 butir K): terlapor berstatus tidak aktif ikut tampil di pencarian dengan penanda "Tidak aktif di SIMPEG" dan tetap
 * dapat dipilih; kartunya memuat lencana yang sama dan peringatan (tidak menghalangi registrasi).
 */
import { computed, nextTick, ref, watch } from 'vue'

import { UiBadge, UiButton, UiNotice, UiPencarianServer, type SaranServer } from '@/shared/ui'

import { LABEL_TIDAK_AKTIF, PESAN_TERLAPOR_TIDAK_AKTIF } from '../constants'
import { disiplinService } from '../services/disiplin.service'
import { statusKepegawaian } from '../kasus'
import type { PegawaiRingkas, Terlapor } from '../types'

const props = withDefaults(
  defineProps<{
    pegawai: PegawaiRingkas | null
    label: string
    untuk: 'terlapor' | 'pelapor'
    error?: string
    hint?: string
    testid: string
    /** CR-412: tampilkan peringatan terlapor tidak aktif (Registrasi); Validasi hanya memakai lencana. */
    peringatanTidakAktif?: boolean
  }>(),
  { error: '', hint: '', peringatanTidakAktif: true },
)

const emit = defineEmits<{ 'update:pegawai': [pegawai: PegawaiRingkas | null] }>()

/** Hasil pencarian terakhir, untuk memetakan NIP pilihan ke data ringkasnya. */
let hasil: PegawaiRingkas[] = []
const akar = ref<HTMLElement | null>(null)

/** CR-262: rincian kartu terlapor; `null` = belum/gagal dimuat (baris tampil "—"). */
const rinci = ref<Terlapor | null>(null)
const memuatRinci = ref(false)
let tokenRinci = 0

watch(
  () => (props.untuk === 'terlapor' ? (props.pegawai?.nip ?? null) : null),
  async (nip) => {
    const saya = ++tokenRinci
    rinci.value = null
    memuatRinci.value = false
    if (!nip) return
    memuatRinci.value = true
    try {
      const r = await disiplinService.kartuTerlapor(nip)
      if (saya === tokenRinci) rinci.value = r
    } catch {
      // Kartu tetap tampil dengan "—"; snapshot lengkap tetap disalin backend saat registrasi.
    } finally {
      if (saya === tokenRinci) memuatRinci.value = false
    }
  },
  { immediate: true },
)

const nilaiRinci = (v: string | null | undefined): string => (memuatRinci.value ? 'Memuat...' : v || '—')

const keterangan = (p: PegawaiRingkas): string => [p.aktif === false ? LABEL_TIDAK_AKTIF : null, p.jabatan, p.unit].filter(Boolean).join(' · ')

/** CR-412: penanda dari hasil pencarian atau dari kartu `GET disiplin/pegawai/{nip}` (mis. saat mengubah Tahap 1). */
const tidakAktif = computed(() => props.untuk === 'terlapor' && (props.pegawai?.aktif === false || rinci.value?.aktif === false))

async function cari(kata: string): Promise<SaranServer[]> {
  hasil = await disiplinService.cariPegawai(kata, props.untuk)
  return hasil.map((p) => ({ value: p.nip, label: `${p.nama} · ${p.nip}`, keterangan: keterangan(p) || undefined }))
}

function pilih(nip: string): void {
  const p = hasil.find((h) => h.nip === nip)
  if (p) emit('update:pegawai', p)
}

async function ganti(): Promise<void> {
  emit('update:pegawai', null)
  await nextTick()
  akar.value?.querySelector<HTMLInputElement>('input[role="combobox"]')?.focus()
}
</script>

<template>
  <div ref="akar" :data-testid="testid">
    <div
      v-if="pegawai"
      class="rounded-lg border bg-slate-50 p-3 text-sm"
      :data-testid="`${testid}-kartu`"
      role="group"
      :aria-label="`${label}: ${pegawai.nama}`"
      :class="error ? 'border-v5-error' : 'border-slate-200'"
    >
      <p class="mb-1 text-[0.8125rem] text-v5-text">{{ label }}</p>
      <div class="flex flex-wrap items-start justify-between gap-2">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
          <span class="font-semibold text-slate-900">{{ pegawai.nama }}</span>
          <span class="font-mono text-xs text-slate-500">{{ pegawai.nip }}</span>
          <UiBadge v-if="tidakAktif" tone="warning" :data-testid="`${testid}-status-aktif`">{{ LABEL_TIDAK_AKTIF }}</UiBadge>
        </p>
        <UiButton variant="secondary" appearance="outline" size="sm" :aria-label="`Ganti ${label.toLowerCase()}`" :data-testid="`${testid}-ganti`" @click="ganti">
          Ganti
        </UiButton>
      </div>
      <dl class="mt-2 grid gap-1 sm:grid-cols-[9.5rem_1fr]">
        <dt class="text-slate-500">Jabatan</dt>
        <dd class="text-slate-900">{{ pegawai.jabatan || '—' }}</dd>
        <dt class="text-slate-500">Unit kerja</dt>
        <dd class="text-slate-900">{{ pegawai.unit || '—' }}</dd>
        <template v-if="untuk === 'terlapor'">
          <dt class="text-slate-500">Status kepegawaian</dt>
          <dd class="text-slate-900" :data-testid="`${testid}-status`">{{ nilaiRinci(rinci ? statusKepegawaian(rinci) : null) }}</dd>
          <dt class="text-slate-500">Pangkat/golongan</dt>
          <dd class="text-slate-900" :data-testid="`${testid}-pangkat`">{{ nilaiRinci(rinci?.pangkat_gol) }}</dd>
          <dt class="text-slate-500">Atasan langsung</dt>
          <dd class="text-slate-900" :data-testid="`${testid}-atasan`">{{ nilaiRinci(rinci?.nama_atasan) }}</dd>
        </template>
      </dl>
      <UiNotice v-if="tidakAktif && peringatanTidakAktif" tone="warning" class="mt-2" :data-testid="`${testid}-tidak-aktif`">{{ PESAN_TERLAPOR_TIDAK_AKTIF }}</UiNotice>
      <p class="mt-2 text-xs text-slate-500">Diambil otomatis dari SIMPEG; tidak dapat diubah di sini.</p>
      <p v-if="error" role="alert" class="mt-1 text-caption text-danger" :data-testid="`${testid}-galat`">{{ error }}</p>
    </div>
    <template v-else>
      <UiPencarianServer
        :cari="cari"
        :label="label"
        label-terlihat
        required
        :invalid="!!error"
        placeholder="Ketik minimal 3 huruf nama atau NIP"
        teks-petunjuk="Ketik minimal 3 huruf nama atau NIP pegawai."
        teks-memuat="Mencari pegawai di SIMPEG..."
        teks-kosong="Tidak ada pegawai yang cocok."
        teks-galat="Pencarian pegawai gagal. Coba lagi."
        :testid="`${testid}-cari`"
        tetap-di-bawah
        @pilih="pilih"
      />
      <span v-if="error" role="alert" class="block text-caption text-danger" :data-testid="`${testid}-galat`">{{ error }}</span>
      <span v-else-if="hint" class="block text-caption text-v5-text-muted">{{ hint }}</span>
    </template>
  </div>
</template>
