<script setup lang="ts">
/**
 * Form tambah/ubah DIBO (role 1; PRD Fase 7 v2.0 §5.6, Q7-11/12/14; legacy `L_dibo.php`): jenis (master `jenis_dibo` aktif), nomor,
 * tahun, tentang, keterangan, dan berkas 1–3 (PDF/XLS/XLSX/DOC/DOCX ≤ 5 MB). Berkas 1 wajib saat tambah; saat ubah, berkas yang
 * tidak dipilih dipertahankan, berkas 2/3 bisa dihapus lewat kotak centang (padanan `deleted_file[]` legacy). Validasi di sini
 * untuk UX; yang mengikat di server.
 *
 * CR-341 (V5 Fase 7, B-07 Dialog Tambah `3022:195926` / Ubah `3022:196138`): `UiFormDialog` satu kolom, footer Batal + Simpan.
 */
import { Save } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import type { SelectOption } from '@/shared/ui'
import { UiCheckbox, UiFileField } from '@/shared/ui'
import UiButton from '@/shared/ui/UiButton.vue'
import UiFormDialog from '@/shared/ui/UiFormDialog.vue'

import { diboKelolaService } from '../services/kelolaTeks.service'
import type { DiboBerkasInput, DiboForm, DiboRow } from '../types'

const props = defineProps<{ open: boolean; row: DiboRow | null; opsiJenis: SelectOption[] }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: DiboRow] }>()
const formId = `dibo-form-${useId()}`

const BERKAS_EKSTENSI = ['pdf', 'xls', 'xlsx', 'doc', 'docx']
const NOMOR_BERKAS = [1, 2, 3] as const

const isEdit = computed(() => props.row !== null)
const kosong = (): DiboForm => ({ id_jenis: '', nomor: '', tahun: '', tentang: '', keterangan: '' })
const form = reactive<DiboForm>(kosong())
const berkas = ref<DiboBerkasInput>({ 1: null, 2: null, 3: null, hapus2: false, hapus3: false })
const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const serverErrors = ref<Record<string, string>>({})

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({ galat: serverErrors, umum: formError, isian: () => ({ ...form, file_1: berkas.value[1], file_2: berkas.value[2], file_3: berkas.value[3] }) })

watch(
  () => [props.open, props.row] as const,
  ([open, row]) => {
    if (!open) return
    submitted.value = false
    formError.value = ''
    serverErrors.value = {}
    berkas.value = { 1: null, 2: null, 3: null, hapus2: false, hapus3: false }
    Object.assign(form, kosong(), row ? { id_jenis: row.id_jenis, nomor: row.nomor, tahun: row.tahun, tentang: row.tentang, keterangan: row.keterangan } : {})
  },
  { immediate: true },
)

const ada = (no: number): boolean => props.row?.berkas.includes(no) ?? false

const errors = computed(() => {
  const e: Record<string, string> = {}
  if (form.id_jenis === '') e.id_jenis = 'Jenis wajib dipilih.'
  if (form.nomor.trim() === '') e.nomor = 'Nomor wajib diisi.'
  if (!/^\d{4}$/.test(form.tahun.trim())) e.tahun = 'Tahun harus 4 digit.'
  if (form.tentang.trim() === '') e.tentang = 'Tentang wajib diisi.'
  if (!isEdit.value && !berkas.value[1]) e.file_1 = 'Berkas 1 wajib diunggah.'
  return e
})

function err(f: string): string | undefined {
  return serverErrors.value[f] ?? (submitted.value ? errors.value[f] : undefined)
}

function pilih(no: 1 | 2 | 3, f: File | null): void {
  berkas.value = { ...berkas.value, [no]: f }
}

async function onSubmit(): Promise<void> {
  submitted.value = true
  formError.value = ''
  serverErrors.value = {}
  if (Object.keys(errors.value).length > 0) return void fokusGalat()
  if (submitting.value) return
  submitting.value = true
  try {
    const saved = await diboKelolaService.simpan(props.row?.id ?? null, form, berkas.value)
    emit('saved', saved)
    emit('update:open', false)
  } catch (e) {
    if (isApiError(e) && e.errors) serverErrors.value = Object.fromEntries(Object.entries(e.errors).map(([f, m]) => [f, m[0]]))
    formError.value = isApiError(e) ? e.message : 'Terjadi kesalahan. Silakan coba lagi.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="isEdit ? 'Ubah Kamus Kepegawaian' : 'Tambah Kamus Kepegawaian'"
    description="Pegawai hanya melihat kamus kepegawaian berstatus Aktif."
    size="md"
    :tahan="submitting"
    testid="dibo-form-dialog"
    @update:open="emit('update:open', $event)"
  >
        <form :id="formId" class="flex flex-col gap-4" novalidate data-testid="dibo-form" @submit.prevent="onSubmit">
          <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ formError }}</p>

          <FormField
            v-model="form.id_jenis"
            name="id_jenis"
            label="Jenis"
            type="select"
            required
            placeholder="Pilih jenis"
           
            :options="opsiJenis.map((o) => ({ value: o.value, label: o.label }))"
            :error="err('id_jenis')"
          />
          <FormField v-model="form.nomor" name="nomor" label="Nomor" required :error="err('nomor')" />
          <FormField v-model="form.tahun" name="tahun" label="Tahun" required inputmode="numeric" :error="err('tahun')" />
          <FormField v-model="form.tentang" name="tentang" label="Tentang" type="textarea" required :error="err('tentang')" />
          <FormField v-model="form.keterangan" name="keterangan" label="Keterangan" type="textarea" :error="err('keterangan')" />

          <div v-for="no in NOMOR_BERKAS" :key="no" :data-testid="`dibo-berkas-${no}`">
            <UiFileField
              :label="`Berkas ${no}${no !== 1 ? ' (opsional)' : isEdit ? '' : ' *'}`"
              :allowed="BERKAS_EKSTENSI"
              :hint="isEdit && ada(no) ? 'Sudah ada berkas. Pilih berkas baru untuk menggantinya.' : 'PDF, XLS, XLSX, DOC, atau DOCX'"
              :disabled="submitting"
              @change="pilih(no, $event)"
            />
            <UiCheckbox
              v-if="isEdit && ada(no) && no !== 1"
              :model-value="no === 2 ? berkas.hapus2 : berkas.hapus3"
              :label="`Hapus berkas ${no}`"
              :disabled="submitting"
              @update:model-value="berkas = { ...berkas, [no === 2 ? 'hapus2' : 'hapus3']: $event === true }"
            />
            <p v-if="err(`file_${no}`)" class="mt-1 text-body2 text-danger" role="alert">{{ err(`file_${no}`) }}</p>
          </div>
        </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" data-testid="dibo-form-batal" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="submitting" data-testid="dibo-form-simpan"><Save class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Menyimpan...' : 'Simpan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
