<script setup lang="ts">
/**
 * CR-300: dialog kecil "Tambah Jabatan" di form riwayat jabatan untuk Group Jabatan Lain-lain (hanya Super Admin; BE
 * tetap menolak selain role 1). Nama Jabatan wajib; Group, Sub Group, dan Satuan Kerja (hanya bila sub group
 * `need_satker` = 1, seperti filter dropdown jabatan) terisi dari form induk dan hanya-baca. Kelas jabatan dan umur
 * pensiun opsional di master `jabatan`, jadi tidak dikirim. Simpan lewat `POST master/jabatan`; berhasil → `created`
 * membawa id jabatan baru supaya form induk memuat ulang opsi dan langsung memilihnya. Duplikat (nama sudah ada di
 * sub group + satker yang sama, 422) → galat di isian Nama.
 */
import { ref, useId, watch } from 'vue'

import { masterService } from '@/features/master-data/services/master.service'
import { UiButton, UiFormDialog, UiTextField } from '@/shared/ui'

import { describeApiError, splitValidationErrors } from '../services/apiErrors'

const props = defineProps<{
  open: boolean
  idGroup: string
  idSubGroup: string
  /** Kosong bila sub group tidak memakai satker. */
  idSatker: string
  labelGroup: string
  labelSubGroup: string
  labelSatker: string
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; created: [id: string] }>()

const nama = ref('')
const galatNama = ref('')
const galatUmum = ref('')
const sibuk = ref(false)
/** Tombol Simpan di footer UiFormDialog (di luar <form>) mengirim lewat atribut `form`. */
const formId = `tambah-jabatan-form-${useId()}`

watch(
  () => props.open,
  (buka) => {
    if (!buka) return
    nama.value = ''
    galatNama.value = ''
    galatUmum.value = ''
  },
)

watch(nama, () => (galatNama.value = ''), { flush: 'sync' })

async function simpan(): Promise<void> {
  if (sibuk.value) return
  const teks = nama.value.trim()
  galatNama.value = ''
  galatUmum.value = ''
  if (teks === '') {
    galatNama.value = 'Nama Jabatan wajib diisi.'
    return
  }
  const payload: Record<string, string> = { jabatan: teks, id_group_jabatan: props.idGroup, id_sub_group_jabatan: props.idSubGroup }
  if (props.idSatker !== '') payload.id_satker = props.idSatker
  sibuk.value = true
  try {
    const baris = await masterService.create('jabatan', payload)
    emit('created', String((baris as Record<string, unknown>).id_jabatan))
    emit('update:open', false)
  } catch (e) {
    const galat = splitValidationErrors(e, ['jabatan'])
    if (galat.fields.jabatan) galatNama.value = galat.fields.jabatan
    else galatUmum.value = galat.general[0] ?? describeApiError(e).message
  } finally {
    sibuk.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    title="Tambah Jabatan"
    description="Jabatan baru untuk Group Lain-lain; Group, Sub Group, dan Satuan Kerja mengikuti isian form."
    size="sm"
    testid="tambah-jabatan-dialog"
    :tahan="sibuk"
    @update:open="emit('update:open', $event)"
  >
    <form :id="formId" novalidate class="space-y-4" data-testid="tambah-jabatan-form" @submit.prevent="simpan">
      <UiTextField
        v-model="nama"
        label="Nama Jabatan"
        name="jabatan"
        required
        :max-chars="250"
        :disabled="sibuk"
        :state="galatNama ? 'error' : 'default'"
        :help-text="galatNama"
        data-testid="tambah-jabatan-nama"
      />
      <UiTextField :model-value="labelGroup" label="Group Jabatan" readonly data-testid="tambah-jabatan-group" />
      <UiTextField :model-value="labelSubGroup" label="Sub Group Jabatan" readonly data-testid="tambah-jabatan-subgroup" />
      <UiTextField v-if="idSatker !== ''" :model-value="labelSatker" label="Satuan Kerja" readonly data-testid="tambah-jabatan-satker" />
      <p v-if="galatUmum" role="alert" class="text-body2 text-danger" data-testid="tambah-jabatan-galat">{{ galatUmum }}</p>
    </form>

    <template #footer="{ tutup }">
      <UiButton variant="secondary" data-testid="tambah-jabatan-batal" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :loading="sibuk" data-testid="tambah-jabatan-simpan">Simpan</UiButton>
    </template>
  </UiFormDialog>
</template>
