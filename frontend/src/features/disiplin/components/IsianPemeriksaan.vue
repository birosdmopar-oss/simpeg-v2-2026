<script setup lang="ts">
/**
 * Isian Tahap 3 · Pemeriksaan (PRD §7.6, prototipe v28 `fieldsHtml` t=3 + `ketHtml`). Setiap perubahan dikirim sebagai PATCH
 * sebagian lewat `simpan` (pilihan: segera; teks: saat blur bila berubah); konsistensi diperiksa server saat selesaikan.
 * - K-42: indikasi pidana wajib dijawab, tanpa pilihan bawaan.
 * - `tanpa` pemeriksaan → catatan; D3.3 tidak diwajibkan (AC-D05.3, dari `kurang.dokumen`).
 * - Ketentuan yang dilanggar lewat `EditorKetentuan` (saran Tabel 1 sesuai status terlapor, AC-D05.2; `angka` DBV-504).
 * - K-46: pola utama "Di luar Tabel 1 (lainnya)" (kode 0) wajib uraian perbuatan ≤ 200 karakter; keterkaitan terkunci
 *   "Tidak terkait Tabel 1" (diisi server); tanpa saran Tabel 1, ketentuan diisi manual. "Tidak terkait Tabel 1" tidak
 *   ditawarkan untuk pola 1..13.
 */
import { computed, ref, watch } from 'vue'

import { UiNotice, UiPilihBanyak, UiRadioGroup, UiSelect, UiTextarea } from '@/shared/ui'

import {
  CATATAN_TANPA_PERIKSA,
  DASAR_INDIKASI,
  DASAR_PELAKSANAAN,
  KETERKAITAN_TIDAK_TERKAIT,
  MAKS_URAIAN_POLA,
  OPSI_DAMPAK,
  OPSI_INDIKASI_PIDANA,
  OPSI_KETERKAITAN,
  OPSI_PELAKSANAAN,
  OPSI_REKOMENDASI,
  POLA_LAINNYA,
} from '../constants'
import { bodyKetentuan } from '../kasus'
import type { Kasus, Ketentuan, Pemeriksaan, ReferensiDisiplin } from '../types'

import EditorKetentuan from './EditorKetentuan.vue'

const props = defineProps<{
  kasus: Kasus
  pemeriksaan: Pemeriksaan | null
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const p = computed(() => props.pemeriksaan)
const opsiPola = computed(() => (props.referensi?.pola ?? []).map((x) => ({ value: String(x.kode), label: x.kode === 0 ? x.label : `${x.kode} · ${x.label}` })))
const opsiPendukung = computed(() =>
  (props.referensi?.pola ?? []).filter((x) => x.kode !== 0 && x.kode !== p.value?.pola_utama).map((x) => ({ id: x.kode, label: `${x.kode} · ${x.label}` })),
)
const polaLainnya = computed(() => p.value?.pola_utama === POLA_LAINNYA)
/** CR-269 (v31 `polaPendHtml`): pola pendukung hanya untuk pola utama 1..13 (tersembunyi bila kosong atau di luar Tabel 1). */
const tampilPendukung = computed(() => p.value?.pola_utama !== null && p.value?.pola_utama !== undefined && !polaLainnya.value)
const opsiKeterkaitan = computed(() => {
  const semua = props.referensi?.keterkaitan?.length ? props.referensi.keterkaitan.map((k) => ({ value: k.kode, label: k.label })) : OPSI_KETERKAITAN
  // K-46: "Tidak terkait Tabel 1" hanya untuk pola lainnya (dan menjadi satu-satunya nilai di sana).
  return polaLainnya.value ? semua.filter((o) => o.value === KETERKAITAN_TIDAK_TERKAIT) : semua.filter((o) => o.value !== KETERKAITAN_TIDAK_TERKAIT)
})

function pilih(kolom: string, nilai: string): void {
  emit('simpan', { [kolom]: nilai === '' ? null : nilai })
}

function pilihPolaUtama(nilai: string): void {
  const pola = nilai === '' ? null : Number(nilai)
  const patch: Record<string, unknown> = { pola_utama: pola }
  // Pola pendukung tidak boleh sama dengan pola utama: buang dari daftar sekalian.
  if (pola !== null && p.value?.pola_pendukung.includes(pola)) patch.pola_pendukung = p.value.pola_pendukung.filter((x) => x !== pola)
  // CR-269: pola di luar Tabel 1 tanpa pola pendukung (server juga mengosongkannya).
  if (pola === POLA_LAINNYA && p.value?.pola_pendukung.length) patch.pola_pendukung = []
  emit('simpan', patch)
}

const memberatkan = ref('')
const meringankan = ref('')
const uraianPola = ref('')
watch(
  () => [p.value?.hal_memberatkan, p.value?.hal_meringankan, p.value?.pola_lainnya_uraian],
  () => {
    uraianPola.value = p.value?.pola_lainnya_uraian ?? ''
    memberatkan.value = p.value?.hal_memberatkan ?? ''
    meringankan.value = p.value?.hal_meringankan ?? ''
  },
  { immediate: true },
)

function simpanTeks(kolom: string, nilai: string, lama: string | null | undefined): void {
  if (nilai.trim() === (lama ?? '').trim()) return
  emit('simpan', { [kolom]: nilai.trim() === '' ? null : nilai.trim() })
}

function ubahKetentuan(daftar: Ketentuan[]): void {
  emit('simpan', { ketentuan: bodyKetentuan(daftar) })
}

const keadaan = (kolom: string) => (props.galat[kolom] ? 'error' : 'default')
</script>

<template>
  <fieldset class="flex flex-col gap-5" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-pemeriksaan">
    <legend class="sr-only">Isian pemeriksaan</legend>

    <div class="grid gap-5 lg:grid-cols-2">
      <UiRadioGroup
        :model-value="p?.pelaksanaan ?? ''"
        :options="OPSI_PELAKSANAAN"
        label="Pelaksanaan pemeriksaan"
        direction="column"
        required
        :state="keadaan('pelaksanaan')"
        :help-text="galat.pelaksanaan ?? DASAR_PELAKSANAAN"
        data-testid="disiplin-p-pelaksanaan"
        @update:model-value="pilih('pelaksanaan', $event)"
      />
      <UiRadioGroup
        :model-value="p?.indikasi_pidana ?? ''"
        :options="OPSI_INDIKASI_PIDANA"
        label="Indikasi pidana"
        direction="column"
        required
        :state="keadaan('indikasi_pidana')"
        :help-text="galat.indikasi_pidana ?? (p?.indikasi_pidana ? DASAR_INDIKASI : `Wajib dijawab; tidak ada pilihan bawaan. ${DASAR_INDIKASI}`)"
        data-testid="disiplin-p-pidana"
        @update:model-value="pilih('indikasi_pidana', $event)"
      />
    </div>
    <UiNotice v-if="p?.pelaksanaan === 'tanpa'" tone="warning" data-testid="disiplin-p-tanpa">{{ CATATAN_TANPA_PERIKSA }}</UiNotice>

    <h3 class="text-sm font-semibold text-slate-900">Hasil pemeriksaan · SK Sesmen 116/2026 Lampiran huruf C angka 3 huruf h</h3>
    <div class="grid gap-4 sm:grid-cols-2">
      <UiSelect
        :model-value="p?.pola_utama === null || p?.pola_utama === undefined ? '' : String(p.pola_utama)"
        :options="opsiPola"
        label="Pola perbuatan utama"
        placeholder="Pilih pola perbuatan"
        searchable
        required
        :state="keadaan('pola_utama')"
        :help-text="galat.pola_utama"
        data-testid="disiplin-p-pola"
        @update:model-value="pilihPolaUtama"
      />
      <UiSelect
        :model-value="p?.keterkaitan ?? ''"
        :options="opsiKeterkaitan"
        label="Kategori keterkaitan"
        placeholder="Pilih kategori"
        required
        :disabled="polaLainnya"
        :state="keadaan('keterkaitan')"
        :help-text="galat.keterkaitan ?? (polaLainnya ? 'Mengikuti pola di luar Tabel 1.' : undefined)"
        data-testid="disiplin-p-keterkaitan"
        @update:model-value="pilih('keterkaitan', $event)"
      />
      <UiTextarea
        v-if="polaLainnya"
        v-model="uraianPola"
        class="sm:col-span-2"
        label="Uraian perbuatan (di luar Tabel 1)"
        :max-chars="MAKS_URAIAN_POLA"
        :rows="2"
        required
        :error="galat.pola_lainnya_uraian"
        testid="disiplin-p-pola-uraian"
        @blur="simpanTeks('pola_lainnya_uraian', uraianPola, p?.pola_lainnya_uraian)"
      />
      <UiRadioGroup
        :model-value="p?.rekomendasi ?? ''"
        :options="OPSI_REKOMENDASI"
        label="Rekomendasi"
        required
        :state="keadaan('rekomendasi')"
        :help-text="galat.rekomendasi"
        data-testid="disiplin-p-rekomendasi"
        @update:model-value="pilih('rekomendasi', $event)"
      />
      <UiSelect
        :model-value="p?.dampak ?? ''"
        :options="OPSI_DAMPAK"
        label="Dampak"
        placeholder="Pilih dampak"
        required
        :state="keadaan('dampak')"
        :help-text="galat.dampak"
        data-testid="disiplin-p-dampak"
        @update:model-value="pilih('dampak', $event)"
      />
    </div>

    <UiPilihBanyak
      v-if="tampilPendukung"
      :model-value="p?.pola_pendukung ?? []"
      :opsi="opsiPendukung"
      legend="Pola pendukung (opsional)"
      label-cari="Cari pola pendukung"
      teks-kosong="Tidak ada pola yang cocok."
      petunjuk="Tidak boleh sama dengan pola utama."
      :error="galat.pola_pendukung"
      testid="disiplin-p-pendukung"
      @update:model-value="emit('simpan', { pola_pendukung: $event })"
    />

    <div class="grid gap-4 sm:grid-cols-2">
      <UiTextarea
        v-model="memberatkan"
        label="Hal yang memberatkan"
        :max-chars="2000"
        :rows="2"
        :error="galat.hal_memberatkan"
        testid="disiplin-p-memberatkan"
        @blur="simpanTeks('hal_memberatkan', memberatkan, p?.hal_memberatkan)"
      />
      <UiTextarea
        v-model="meringankan"
        label="Hal yang meringankan"
        :max-chars="2000"
        :rows="2"
        :error="galat.hal_meringankan"
        testid="disiplin-p-meringankan"
        @blur="simpanTeks('hal_meringankan', meringankan, p?.hal_meringankan)"
      />
    </div>

    <EditorKetentuan
      :ketentuan="p?.ketentuan ?? []"
      :saran="p?.saran_ketentuan ?? []"
      :jenis-asn="kasus.terlapor.jenis_asn"
      :pola-utama="p?.pola_utama ?? null"
      :catatan-tabel="p?.catatan_tabel ?? null"
      :galat="galat.ketentuan"
      @ubah="ubahKetentuan"
    />
  </fieldset>
</template>
