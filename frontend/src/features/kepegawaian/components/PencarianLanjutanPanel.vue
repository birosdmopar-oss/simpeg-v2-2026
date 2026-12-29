<script setup lang="ts">
/**
 * Panel pencarian lanjutan Daftar Pegawai (B-20 penutup, MAKE-014; legacy `views/hr/employee/form_advsearch.php`,
 * role 1, 3, 4, 5). Baris kriteria: penghubung (AND/OR, mulai baris ke-2) → Jenis Riwayat → Jenis Data (Data Terakhir /
 * Seluruh Riwayat) → Atribut → Operator → Nilai (pilihan master bila atribut berpilihan, selain itu teks; `IN`/`NOT IN`
 * dipisah koma). Katalog & whitelist dari server (`GET pegawai/pencarian/katalog`); galat 422 per `kriteria.<i>.<kunci>`.
 *
 * CR-215 (V5, visual saja): tiap kriteria berupa kartu "Kriteria N" (baris 1 Jenis Riwayat · Jenis Data; baris 2 Atribut ·
 * Operator · Nilai) dan penghubung berupa pil DAN/ATAU di antara kartu (`UiRadioGroup appearance="pill"`). Field, urutan,
 * nilai yang dikirim, teks, dan `data-testid`/`data-field` tidak berubah.
 *
 * CR-217: panel ini menjadi isi tab "Pencarian Lanjutan" pada panel samping. Tombol "Cari" dan "Reset" berada di kaki
 * panel samping (milik halaman): "Cari" mengirim form ini lewat atribut `form` (`formId`), "Reset" memanggil `reset()`
 * (expose) yang mengosongkan kriteria menjadi satu kartu kosong. `awal` = kriteria yang sedang berlaku, supaya "Ubah"
 * membuka panel dengan isi terakhir.
 */
import { Plus, Trash2 } from 'lucide-vue-next'
import { computed, onMounted, reactive, ref, watch } from 'vue'

import { masterService } from '@/features/master-data/services/master.service'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiNotice, UiRadioGroup, UiSelect, UiTextField, type RadioOption, type SelectOption } from '@/shared/ui'

import { describeApiError } from '../services/apiErrors'
import { pegawaiService } from '../services/pegawai.service'
import type { KatalogPencarian, KriteriaPencarian } from '../types'

const props = defineProps<{ errors?: Record<string, string>; formId?: string; awal?: KriteriaPencarian[] | null }>()
const emit = defineEmits<{ cari: [kriteria: KriteriaPencarian[]] }>()

type Baris = KriteriaPencarian & { _kunci: number }

const katalog = ref<KatalogPencarian | null>(null)
const galatKatalog = ref('')
const pilihanMaster = reactive<Record<string, SelectOption[]>>({})
let kunci = 0
const kosong = (): Baris => ({ _kunci: ++kunci, jenis_rwy: '', jenis_data: 'rwy', atribut: '', operator: '=', nilai: '', hubung: 'AND' })
const baris = ref<Baris[]>(props.awal?.length ? props.awal.map((k) => ({ ...k, _kunci: ++kunci })) : [kosong()])

const LABEL_DATA: Record<'last' | 'rwy', string> = { last: 'Data Terakhir', rwy: 'Seluruh Riwayat' }
const HUBUNG: RadioOption[] = [
  { value: 'AND', label: 'DAN (AND)' },
  { value: 'OR', label: 'ATAU (OR)' },
]

onMounted(async () => {
  try {
    katalog.value = await pegawaiService.katalogPencarian()
    // Kriteria awal ("Ubah"): muat pilihan master untuk atribut berpilihan yang sudah terisi.
    for (const b of baris.value) {
      const pilihan = atributDari(b)?.pilihan
      if (typeof pilihan === 'string') void muatPilihan(pilihan)
    }
  } catch (e) {
    galatKatalog.value = describeApiError(e).message
  }
})

const opsiJenis = computed<SelectOption[]>(() => (katalog.value?.jenis ?? []).map((j) => ({ value: j.key, label: j.label })))
const opsiOperator = computed<SelectOption[]>(() => (katalog.value?.operator ?? []).map((o) => ({ value: o, label: o })))
const jenisDari = (b: Baris) => katalog.value?.jenis.find((j) => j.key === b.jenis_rwy)
const atributDari = (b: Baris) => jenisDari(b)?.atribut.find((a) => a.field === b.atribut)

function opsiData(b: Baris): SelectOption[] {
  return (jenisDari(b)?.jenis_data ?? []).map((d) => ({ value: d, label: LABEL_DATA[d] }))
}

function opsiAtribut(b: Baris): SelectOption[] {
  return (jenisDari(b)?.atribut ?? []).filter((a) => b.jenis_data === 'rwy' || !a.hanya_rwy).map((a) => ({ value: a.field, label: a.label }))
}

/** Pilihan nilai atribut berpilihan; `null` = isian teks (juga untuk IN/NOT IN/LIKE). */
function opsiNilai(b: Baris): SelectOption[] | null {
  const pilihan = atributDari(b)?.pilihan
  if (!pilihan || ['IN', 'NOT IN', 'LIKE'].includes(b.operator)) return null
  if (Array.isArray(pilihan)) return pilihan.map((p) => ({ value: p.id, label: p.nama }))
  return pilihanMaster[pilihan] ?? []
}

async function muatPilihan(entity: string): Promise<void> {
  if (pilihanMaster[entity]) return
  pilihanMaster[entity] = []
  try {
    pilihanMaster[entity] = (await masterService.options(entity)).map((o) => ({ value: o.id, label: o.nama }))
  } catch {
    // Pilihan gagal dimuat: daftar kosong; pengguna bisa memakai operator IN dengan ID.
  }
}

function setJenis(b: Baris, jenis: string): void {
  b.jenis_rwy = jenis
  const data = jenisDari(b)?.jenis_data ?? ['rwy']
  b.jenis_data = data.includes('last') ? 'last' : 'rwy'
  b.atribut = ''
  b.nilai = ''
}

function setData(b: Baris, data: string): void {
  b.jenis_data = data === 'last' ? 'last' : 'rwy'
  if (!opsiAtribut(b).some((o) => o.value === b.atribut)) b.atribut = ''
}

function setAtribut(b: Baris, atribut: string): void {
  b.atribut = atribut
  b.nilai = ''
  const pilihan = atributDari(b)?.pilihan
  if (typeof pilihan === 'string') void muatPilihan(pilihan)
}

/** Batas server (`PencarianLanjutan::MAKS_KRITERIA`). */
const MAKS_KRITERIA = 10
const tambah = (): void => {
  if (baris.value.length < MAKS_KRITERIA) baris.value.push(kosong())
}
function hapus(i: number): void {
  baris.value.splice(i, 1)
  if (baris.value.length === 0) baris.value.push(kosong())
}

function cari(): void {
  emit('cari', baris.value.map(({ jenis_rwy, jenis_data, atribut, operator, nilai, hubung }) => ({ jenis_rwy, jenis_data, atribut, operator, nilai, hubung })))
}

function reset(): void {
  baris.value = [kosong()]
}

defineExpose({ reset })

/** Salinan galat server: tanda sebuah isian hilang saat isian itu diubah, isian lain tetap bertanda (CR-389). */
const galatIsian = ref<Record<string, string>>({ ...props.errors })
useGalatForm({
  galat: galatIsian,
  isian: () =>
    Object.fromEntries([
      ['kriteria', baris.value.length],
      ...baris.value.flatMap((b, i) => (['hubung', 'jenis_rwy', 'jenis_data', 'atribut', 'operator', 'nilai'] as const).map((k) => [`kriteria.${i}.${k}`, b[k]])),
    ]),
})
watch(
  () => props.errors,
  (e) => (galatIsian.value = { ...e }),
)

const galat = (i: number, k: string): string => galatIsian.value[`kriteria.${i}.${k}`] ?? ''
const galatUmum = computed(() => galatIsian.value.kriteria ?? '')
</script>

<template>
  <form :id="formId" class="space-y-3" data-testid="pencarian-lanjutan" @submit.prevent="cari">
    <UiNotice v-if="galatKatalog" tone="danger">{{ galatKatalog }}</UiNotice>
    <div v-for="(b, i) in baris" :key="b._kunci" class="space-y-3" :data-testid="`pencarian-baris-${i}`">
      <div v-if="i > 0" class="flex justify-center">
        <UiRadioGroup
          :model-value="b.hubung"
          :label="`Penghubung kriteria ${i} dan ${i + 1}`"
          label-hidden
          appearance="pill"
          :options="HUBUNG"
          data-field="hubung"
          :state="galat(i, 'hubung') ? 'error' : 'default'"
          :help-text="galat(i, 'hubung')"
          @update:model-value="(v) => (b.hubung = v === 'OR' ? 'OR' : 'AND')"
        />
      </div>
      <section class="rounded-v5-md border border-v5-border-subtle bg-white p-4" :aria-label="`Kriteria ${i + 1}`">
        <div class="mb-3 flex items-center justify-between gap-3">
          <p class="text-[0.8125rem] font-semibold leading-5 text-v5-text">Kriteria {{ i + 1 }}</p>
          <button
            type="button"
            class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-danger focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
            :aria-label="`Hapus kriteria ${i + 1}`"
            @click="hapus(i)"
          >
            <Trash2 class="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
        <div class="grid items-start gap-3 md:grid-cols-2">
          <UiSelect
            :model-value="b.jenis_rwy"
            label="Jenis Riwayat"
            placeholder="Pilih"
            searchable
            :options="opsiJenis"
            data-field="jenis_rwy"
            :state="galat(i, 'jenis_rwy') ? 'error' : 'default'"
            :help-text="galat(i, 'jenis_rwy')"
            @update:model-value="(v) => setJenis(b, v)"
          />
          <UiSelect
            :model-value="b.jenis_data"
            label="Jenis Data"
            searchable
            :options="opsiData(b)"
            :disabled="!b.jenis_rwy"
            data-field="jenis_data"
            :state="galat(i, 'jenis_data') ? 'error' : 'default'"
            :help-text="galat(i, 'jenis_data')"
            @update:model-value="(v) => setData(b, v)"
          />
        </div>
        <div class="mt-3 grid items-start gap-3 md:grid-cols-[1.3fr_8rem_1.5fr]">
          <UiSelect
            :model-value="b.atribut"
            label="Atribut"
            placeholder="Pilih"
            searchable
            :options="opsiAtribut(b)"
            :disabled="!b.jenis_rwy"
            data-field="atribut"
            :state="galat(i, 'atribut') ? 'error' : 'default'"
            :help-text="galat(i, 'atribut')"
            @update:model-value="(v) => setAtribut(b, v)"
          />
          <UiSelect
            :model-value="b.operator"
            label="Operator"
            :options="opsiOperator"
            data-field="operator"
            :state="galat(i, 'operator') ? 'error' : 'default'"
            :help-text="galat(i, 'operator')"
            @update:model-value="(v) => (b.operator = v)"
          />
          <UiSelect
            v-if="opsiNilai(b)"
            :model-value="b.nilai"
            label="Nilai"
            placeholder="Pilih"
            :options="opsiNilai(b) ?? []"
            data-field="nilai"
            :state="galat(i, 'nilai') ? 'error' : 'default'"
            :help-text="galat(i, 'nilai')"
            @update:model-value="(v) => (b.nilai = v)"
          />
          <UiTextField
            v-else
            v-model="b.nilai"
            label="Nilai"
            :placeholder="['IN', 'NOT IN'].includes(b.operator) ? 'Pisahkan dengan koma' : 'Kata kunci'"
            data-field="nilai"
            :state="galat(i, 'nilai') ? 'error' : 'default'"
            :help-text="galat(i, 'nilai')"
          />
        </div>
      </section>
    </div>
    <p v-if="galatUmum" role="alert" class="text-caption text-danger">{{ galatUmum }}</p>
    <div class="flex flex-wrap items-center gap-3">
      <UiButton type="button" variant="secondary" :disabled="baris.length >= MAKS_KRITERIA" data-testid="pencarian-tambah" @click="tambah"><Plus class="h-4 w-4" aria-hidden="true" /> Tambah kriteria</UiButton>
      <p class="text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="pencarian-maks">Maksimal {{ MAKS_KRITERIA }} kriteria.</p>
    </div>
  </form>
</template>
