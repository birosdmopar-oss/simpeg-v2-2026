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
 * CR-298: Unit Kerja dan Satuan Kerja bisa dicari (`searchable`). Satuan Kerja selalu aktif — tanpa Unit Kerja daftarnya
 * semua satker berlabel "Unit — Satker"; memilih satker mengisi unit induknya, dan mengganti unit ke unit lain mengosongkan
 * satker yang bukan miliknya. Tambahan filter Group Jabatan dan Sub Group Jabatan (master `group-jabatan`,
 * `sub-group-jabatan`) dengan pola yang sama (putusan Horii 15-12, "lebih dinamis"): Sub Group tidak terkunci — tanpa Group
 * daftarnya semua sub group berlabel "Group — Sub Group", memilih sub group mengisi group induknya, dan mengganti group ke
 * group lain mengosongkan sub group yang bukan miliknya. Semua tetap draf sampai "Terapkan".
 */
import { computed, onMounted, ref } from 'vue'

import { masterOptionsTersimpan } from '@/shared/services/masterOptions'
import { simpanSementara } from '@/shared/services/masterOptionsCache'
import { UiRadioGroup, UiSelect, type RadioOption, type SelectOption } from '@/shared/ui'

import { pegawaiService } from '../services/pegawai.service'

import type { PegawaiListQuery } from '../types'

export type PegawaiFilter = Required<Pick<PegawaiListQuery, 'status' | 'id_unit' | 'id_satker' | 'id_group_jabatan' | 'id_sub_group_jabatan' | 'id_jenis_pegawai' | 'periode_skp'>> & {
  sort: NonNullable<PegawaiListQuery['sort']>
  order: NonNullable<PegawaiListQuery['order']>
}
export type LabelFilter = { unit: string; satker: string; group: string; subGroup: string; jenis: string; periode: string }

const model = defineModel<PegawaiFilter>({ required: true })

const STATUS: RadioOption[] = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
  { value: '', label: 'Semua' },
]

type Opsi = { id: string; nama: string; parent?: string | null }

const unit = ref<SelectOption[]>([])
/** Semua satker (dengan unit induknya) — sumber daftar Satuan Kerja; disaring per unit bila Unit Kerja dipilih. */
const semuaSatker = ref<Opsi[]>([])
const group = ref<SelectOption[]>([])
/** Semua sub group (dengan group induknya) — sumber daftar Sub Group Jabatan; disaring per group bila Group dipilih. */
const semuaSubGroup = ref<Opsi[]>([])
const jenis = ref<SelectOption[]>([])
/** CR-308 R1: pilihan Periode SKP Periodik dari server (daftar `bkn_periode_ekinper`, seperti dropdown legacy). */
const periodeSkp = ref<SelectOption[]>([])

const keOpsi = (list: Opsi[]): SelectOption[] => list.map((o) => ({ value: o.id, label: o.nama }))

async function muat(entity: string, parent?: string): Promise<Opsi[]> {
  try {
    return await masterOptionsTersimpan(entity, parent)
  } catch {
    // Opsi gagal dimuat: filter itu kosong; daftar tetap bisa dipakai.
    return []
  }
}

const namaUnit = (id: string | null | undefined): string => unit.value.find((o) => String(o.value) === String(id ?? ''))?.label ?? ''
const indukSatker = (idSatker: string): string => {
  const induk = semuaSatker.value.find((o) => String(o.id) === idSatker)?.parent
  return induk === null || induk === undefined ? '' : String(induk)
}

/** Dengan Unit Kerja: satker unit itu saja; tanpa Unit Kerja: semua satker berlabel "Unit — Satker". */
const satker = computed<SelectOption[]>(() => {
  const idUnit = model.value.id_unit
  if (idUnit) return semuaSatker.value.filter((o) => String(o.parent ?? '') === idUnit).map((o) => ({ value: o.id, label: o.nama }))
  return semuaSatker.value.map((o) => ({ value: o.id, label: namaUnit(o.parent) ? `${namaUnit(o.parent)} — ${o.nama}` : o.nama }))
})

const namaGroup = (id: string | null | undefined): string => group.value.find((o) => String(o.value) === String(id ?? ''))?.label ?? ''
const indukSubGroup = (idSub: string): string => {
  const induk = semuaSubGroup.value.find((o) => String(o.id) === idSub)?.parent
  return induk === null || induk === undefined ? '' : String(induk)
}

/** CR-298 lanjutan: dengan Group Jabatan → sub group group itu saja; tanpa Group → semua sub group berlabel "Group — Sub Group". */
const subGroup = computed<SelectOption[]>(() => {
  const idGroup = model.value.id_group_jabatan
  if (idGroup) return semuaSubGroup.value.filter((o) => String(o.parent ?? '') === idGroup).map((o) => ({ value: o.id, label: o.nama }))
  return semuaSubGroup.value.map((o) => ({ value: o.id, label: namaGroup(o.parent) ? `${namaGroup(o.parent)} — ${o.nama}` : o.nama }))
})

/** CR-308 R1: daftar periode dimuat terpisah — gagal/lambatnya opsi master tidak menahan pilihan periode. */
async function muatPeriodeSkp(): Promise<void> {
  try {
    periodeSkp.value = (await simpanSementara('pegawai:periode-skp', () => pegawaiService.periodeSkp())).map((o) => ({ value: o.id, label: o.label }))
  } catch {
    periodeSkp.value = []
  }
}

onMounted(async () => {
  void muatPeriodeSkp()
  const [u, s, g, sg, j] = await Promise.all([muat('unit'), muat('satker'), muat('group-jabatan'), muat('sub-group-jabatan'), muat('jenis-pegawai')])
  unit.value = keOpsi(u)
  semuaSatker.value = s
  group.value = keOpsi(g)
  semuaSubGroup.value = sg
  jenis.value = keOpsi(j)
})

function set<K extends keyof PegawaiFilter>(key: K, value: PegawaiFilter[K]): void {
  const lanjut: Partial<PegawaiFilter> = {}
  if (key === 'id_unit' && value !== model.value.id_unit) {
    // Ganti Unit Kerja langsung (sinkron, R1 S3) mengosongkan Satuan Kerja yang bukan milik unit baru — supaya "Terapkan"
    // yang ditekan cepat tidak mengirim satker milik unit sebelumnya. Satker milik unit baru dipertahankan.
    if (model.value.id_satker && indukSatker(model.value.id_satker) !== value) lanjut.id_satker = ''
  }
  if (key === 'id_satker' && value) {
    // Memilih Satuan Kerja mengisi Unit Kerja induknya.
    const induk = indukSatker(String(value))
    if (induk && induk !== model.value.id_unit) lanjut.id_unit = induk
  }
  if (key === 'id_group_jabatan' && value !== model.value.id_group_jabatan) {
    // Ganti Group Jabatan mengosongkan Sub Group yang bukan milik group baru (sinkron, sama seperti Unit → Satker).
    if (model.value.id_sub_group_jabatan && indukSubGroup(model.value.id_sub_group_jabatan) !== value) lanjut.id_sub_group_jabatan = ''
  }
  if (key === 'id_sub_group_jabatan' && value) {
    // Memilih Sub Group Jabatan mengisi Group Jabatan induknya.
    const induk = indukSubGroup(String(value))
    if (induk && induk !== model.value.id_group_jabatan) lanjut.id_group_jabatan = induk
  }
  model.value = { ...model.value, [key]: value, ...lanjut }
}

const namaOpsi = (opsi: SelectOption[], nilai: string): string => opsi.find((o) => String(o.value) === nilai)?.label ?? ''

/** Nama opsi yang sedang dipilih (untuk teks chip); kosong bila tidak dipilih atau opsinya belum termuat. */
function labels(): LabelFilter {
  return {
    unit: namaOpsi(unit.value, model.value.id_unit),
    satker: semuaSatker.value.find((o) => String(o.id) === model.value.id_satker)?.nama ?? '',
    group: namaOpsi(group.value, model.value.id_group_jabatan),
    subGroup: semuaSubGroup.value.find((o) => String(o.id) === model.value.id_sub_group_jabatan)?.nama ?? '',
    jenis: namaOpsi(jenis.value, model.value.id_jenis_pegawai),
    periode: namaOpsi(periodeSkp.value, model.value.periode_skp),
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
      searchable
      :options="unit"
      data-testid="pegawai-filter-unit"
      @update:model-value="(v) => set('id_unit', v)"
    />
    <UiSelect
      :model-value="model.id_satker"
      label="Satuan Kerja"
      placeholder="Semua satker"
      clearable
      searchable
      :options="satker"
      data-testid="pegawai-filter-satker"
      @update:model-value="(v) => set('id_satker', v)"
    />
    <UiSelect
      :model-value="model.id_group_jabatan"
      label="Group Jabatan"
      placeholder="Semua"
      clearable
      searchable
      :options="group"
      data-testid="pegawai-filter-group"
      @update:model-value="(v) => set('id_group_jabatan', v)"
    />
    <UiSelect
      :model-value="model.id_sub_group_jabatan"
      label="Sub Group Jabatan"
      placeholder="Semua"
      clearable
      searchable
      :options="subGroup"
      data-testid="pegawai-filter-sub-group"
      @update:model-value="(v) => set('id_sub_group_jabatan', v)"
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
    <!-- CR-308 (K-5, legacy list.php:63-81 "SKP Periodik") R1: daftar periode dari server (semua jenis periode);
         diisi = kolom SKP Periodik periode itu tampil. -->
    <UiSelect
      :model-value="model.periode_skp"
      label="SKP Periodik"
      placeholder="Pilih periode"
      clearable
      searchable
      :options="periodeSkp"
      data-testid="pegawai-filter-periode-skp"
      @update:model-value="(v) => set('periode_skp', String(v ?? ''))"
    />
  </div>
</template>
