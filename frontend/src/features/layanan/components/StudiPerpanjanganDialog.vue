<script setup lang="ts">
/**
 * Perpanjangan Tugas Belajar (role 1; `POST tb/{id}/perpanjangan`, `PUT|DELETE tb/perpanjangan/{id}`). Tanggal mulai
 * kosong saat tambah → server memberi bawaan (akhir efektif + 1 hari); FE tidak menghitungnya. Ubah hanya dua tanggal
 * (berkas tidak diubah di sini). Galat 422 per kolom ditampilkan di field masing-masing.
 *
 * CR-251 (V5 Fase 4, Figma F-10): kerangka `UiFormDialog`, surat perpanjangan memakai `UiFileField appearance="dropzone"`.
 * Dialog yang sama dibuka dari ⋮ "Perpanjangan" di daftar (D-14 b2) dan dari kartu Perpanjangan di detail; isian tetap main.
 */
import { computed, reactive, ref, watch } from 'vue'

import { describeApiError, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { FORM_ALERT_CLASS, FORM_GRID_CLASS, FORM_WIDE_CLASS } from '@/shared/components/formLayout'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFileField, UiFormDialog, UiNotice, UiTextField } from '@/shared/ui'

import type { PerpanjanganStudi, StudiItem, StudiService } from '../services/studi.service'

const props = defineProps<{ open: boolean; induk: StudiItem; row: PerpanjanganStudi | null; service: StudiService }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const KOLOM = ['tgl_mulai_perpan', 'tgl_akhir_perpan', 'file_sperpan']
const edit = computed(() => props.row !== null)
const berkas = ref<File | undefined>(undefined)
const kunciBerkas = ref(0)
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)
const isian = reactive({ tgl_mulai_perpan: '', tgl_akhir_perpan: '' })

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => ({ ...isian, file_sperpan: berkas.value }),
  ikut: { tgl_mulai_perpan: ['tgl_akhir_perpan'], tgl_akhir_perpan: ['tgl_mulai_perpan'] },
})

watch(
  () => props.open,
  (open) => {
    if (!open) return
    errors.value = {}
    umum.value = ''
    berkas.value = undefined
    kunciBerkas.value++
    Object.assign(isian, { tgl_mulai_perpan: props.row?.tgl_mulai_perpan ?? '', tgl_akhir_perpan: props.row?.tgl_akhir_perpan ?? '' })
  },
  { immediate: true },
)

async function simpan(): Promise<void> {
  busy.value = true
  errors.value = {}
  umum.value = ''
  try {
    if (props.row) {
      await props.service.ubahPerpanjangan(props.row.id, { tgl_mulai_perpan: isian.tgl_mulai_perpan, tgl_akhir_perpan: isian.tgl_akhir_perpan })
    } else {
      const berkasForm = berkas.value ? { file_sperpan: berkas.value } : {}
      await props.service.tambahPerpanjangan(props.induk.id, { tgl_mulai_perpan: isian.tgl_mulai_perpan, tgl_akhir_perpan: isian.tgl_akhir_perpan }, berkasForm)
    }
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    const v = splitValidationErrors(e, KOLOM)
    errors.value = v.fields
    umum.value = v.general.length ? v.general.join(' ') : Object.keys(v.fields).length ? '' : describeApiError(e).message
  } finally {
    busy.value = false
  }
}

function tutup(): void {
  if (!busy.value) emit('update:open', false)
}

const state = (k: string): 'default' | 'error' => (errors.value[k] ? 'error' : 'default')
const pesan = (k: string): string | undefined => errors.value[k] || undefined
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    :title="`${edit ? 'Ubah' : 'Tambah'} Perpanjangan`"
    :description="`Perpanjangan untuk Tugas Belajar ${induk.nama ?? induk.nip}`.replace(/\.?$/, '.')"
    testid="tb-perpanjangan-dialog"
    @update:open="(v) => (v ? emit('update:open', true) : tutup())"
  >
    <form id="tb-perpanjangan-form" :class="FORM_GRID_CLASS" novalidate data-testid="tb-perpanjangan-form" @submit.prevent="simpan">
      <p v-if="umum" role="alert" :class="FORM_ALERT_CLASS" data-testid="tb-perpanjangan-error">{{ umum }}</p>
      <UiNotice v-if="!edit" appearance="v5" tone="info" :class="FORM_WIDE_CLASS">Tanggal mulai kosong akan diisi otomatis oleh sistem (akhir masa berlaku + 1 hari).</UiNotice>

      <UiTextField v-model="isian.tgl_mulai_perpan" appearance="v5" type="date" label="Tanggal Mulai Perpanjangan" :state="state('tgl_mulai_perpan')" :help-text="pesan('tgl_mulai_perpan')" />
      <UiTextField v-model="isian.tgl_akhir_perpan" appearance="v5" type="date" label="Tanggal Akhir Perpanjangan" required :state="state('tgl_akhir_perpan')" :help-text="pesan('tgl_akhir_perpan')" />

      <div v-if="!edit" :class="FORM_WIDE_CLASS">
        <UiFileField
          :key="kunciBerkas"
          appearance="dropzone"
          label="Surat Perpanjangan *"
          :allowed="['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx']"
          hint="Wajib diunggah."
          @change="(f: File | null) => (berkas = f ?? undefined)"
        />
        <p v-if="pesan('file_sperpan')" role="alert" class="mt-1 text-caption text-danger">{{ pesan('file_sperpan') }}</p>
      </div>
    </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="tb-perpanjangan-form" :disabled="busy" data-testid="tb-perpanjangan-simpan">{{ busy ? 'Menyimpan…' : 'Simpan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
