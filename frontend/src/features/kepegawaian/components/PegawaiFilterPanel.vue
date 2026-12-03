<script setup lang="ts">
/**
 * Isi tab "Filter Cepat" pada panel samping Daftar Pegawai (B-20 penutup, MAKE-014; legacy
 * `views/hr/employee/list.php` :86-157): status pegawai, unit → satuan kerja (bertingkat), dan jenis pegawai.
 * Opsi dari master options (G-02/G-03, entri aktif). Hanya UX — lingkup pemanggil (PegawaiScope) tetap ditegakkan
 * server, jadi role 3 hanya mendapat pegawai dalam lingkupnya meski memilih unit lain.
 *
 * CR-217 (V5): `v-model` di sini adalah DRAF — baru berlaku ke daftar setelah halaman menekan "Terapkan". Status berupa
 * radio Aktif / Tidak Aktif / Semua (pilihan "Semua" dipertahankan, putusan H3). `labels()` (expose) memberi nama opsi
 * yang sedang dipilih untuk teks chip filter aktif.
 * CR-218 (H4): dropdown Urutkan/Arah dihapus; urut lewat judul kolom tabel (nilai `sort`/`order` tetap bagian dari model
 * supaya ikut terkirim, tetapi tidak diubah di panel ini).
 */
import { onMounted, ref, watch } from 'vue'

import { masterService } from '@/features/master-data/services/master.service'
import { UiRadioGroup, UiSelect, type RadioOption, type SelectOption } from '@/shared/ui'

import type { PegawaiListQuery } from '../types'

export type PegawaiFilter = Required<Pick<PegawaiListQuery, 'status' | 'id_unit' | 'id_satker' | 'id_jenis_pegawai'>> & {
  sort: NonNullable<PegawaiListQuery['sort']>
  order: NonNullable<PegawaiListQuery['order']>
}
export type LabelFilter = { unit: string; satker: string; jenis: string }

const model = defineModel<PegawaiFilter>({ required: true })

const STATUS: RadioOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
  { value: '', label: 'Semua' },
]

const unit = ref<SelectOption[]>([])
const satker = ref<SelectOption[]>([])
const jenis = ref<SelectOption[]>([])

const keOpsi = (list: { id: string; nama: string }[]): SelectOption[] => list.map((o) => ({ value: o.id, label: o.nama }))

async function muat(entity: string, parent?: string): Promise<SelectOption[]> {
  try {
    return keOpsi(await masterService.options(entity, parent))
  } catch {
    // Opsi gagal dimuat: filter itu kosong; daftar tetap bisa dipakai.
    return []
  }
}

onMounted(async () => {
  ;[unit.value, jenis.value] = await Promise.all([muat('unit'), muat('jenis-pegawai')])
  if (model.value.id_unit) satker.value = await muat('satker', model.value.id_unit)
})

let urutSatker = 0
watch(
  () => model.value.id_unit,
  async (idUnit, lama) => {
    if (idUnit === lama) return
    // Opsi lama dibuang dulu supaya satker unit sebelumnya tidak bisa dipilih selagi opsi baru dimuat.
    const ini = ++urutSatker
    satker.value = []
    const hasil = idUnit ? await muat('satker', idUnit) : []
    // Penjaga urutan (A → B → A): respons yang datang terlambat untuk unit lama tidak menimpa opsi unit terakhir.
    if (ini === urutSatker) satker.value = hasil
  },
)

function set<K extends keyof PegawaiFilter>(key: K, value: PegawaiFilter[K]): void {
  // R1 (S3): ganti Unit Kerja langsung (sinkron) mengosongkan Satuan Kerja di draf — tidak menunggu opsi satker termuat,
  // supaya "Terapkan" yang ditekan cepat tidak mengirim satker milik unit sebelumnya.
  const kosongkanSatker = key === 'id_unit' && value !== model.value.id_unit
  model.value = { ...model.value, [key]: value, ...(kosongkanSatker ? { id_satker: '' } : {}) }
}

const namaOpsi = (opsi: SelectOption[], nilai: string): string => opsi.find((o) => String(o.value) === nilai)?.label ?? ''

/** Nama opsi yang sedang dipilih (untuk teks chip); kosong bila tidak dipilih atau opsinya belum termuat. */
function labels(): LabelFilter {
  return {
    unit: namaOpsi(unit.value, model.value.id_unit),
    satker: namaOpsi(satker.value, model.value.id_satker),
    jenis: namaOpsi(jenis.value, model.value.id_jenis_pegawai),
  }
}

defineExpose({ labels })
</script>

<template>
  <div class="grid gap-4" data-testid="pegawai-filter">
    <UiRadioGroup
      :model-value="model.status"
      label="Status Pegawai"
      :options="STATUS"
      data-testid="pegawai-filter-status"
      @update:model-value="(v) => set('status', v)"
    />
    <UiSelect
      :model-value="model.id_unit"
      label="Unit Kerja"
      placeholder="Semua unit"
      clearable
      :options="unit"
      data-testid="pegawai-filter-unit"
      @update:model-value="(v) => set('id_unit', v)"
    />
    <UiSelect
      :model-value="model.id_satker"
      label="Satuan Kerja"
      :placeholder="model.id_unit ? 'Semua satker' : 'Pilih unit dulu'"
      clearable
      :disabled="!model.id_unit"
      :options="satker"
      data-testid="pegawai-filter-satker"
      @update:model-value="(v) => set('id_satker', v)"
    />
    <UiSelect
      :model-value="model.id_jenis_pegawai"
      label="Jenis Pegawai"
      placeholder="Semua"
      clearable
      :options="jenis"
      data-testid="pegawai-filter-jenis"
      @update:model-value="(v) => set('id_jenis_pegawai', v)"
    />
  </div>
</template>
