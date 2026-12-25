<script setup lang="ts">
/**
 * Form Tambah/Edit master Kategori atau Kontak Halo Simpeg (B3, E-02/E-07; role 1). Edit memakai baris daftar (S9, tanpa GET
 * detail). Status (Aktif/Tidak Aktif) di Tambah dan Edit, bawaan Aktif
 * (CR-367, Figma `3207:231999` / `3207:232884`; tampilan dialog V5 `UiFormDialog`, label kiri). Validasi klien = batas & teks BE
 * (`kategoriFormSchema` / `kontakFormSchema`); 422 BE per kolom (`question_category`, `name`, `contact`, `email`) dan
 * duplikat (`kategori_duplikat`, `kontak_duplikat`) tampil di kolom, tanpa notice ganda (pola CR-134 T-02).
 */
import { Save } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFormDialog, UiRadioGroup } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { kategoriFormSchema, kontakFormSchema } from '../../schemas'
import { kategoriHaloService, kontakHaloService } from '../../services/master.service'
import { BARIS_FORM_CLASS as BARIS_CLASS } from '../../tampilan'
import type { Kategori, Kontak, StatusMaster } from '../../types'
import { BATAS_MASTER } from '../../constants'

export type JenisMasterHalo = 'kategori' | 'kontak'

const props = defineProps<{ open: boolean; jenis: JenisMasterHalo; row: Kategori | Kontak | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const STATUS = [
  { value: '1', label: 'Aktif' },
  { value: '0', label: 'Tidak Aktif' },
]
const JUDUL = { kategori: 'Kategori', kontak: 'Kontak' } as const

const formId = `${useId()}-form`
const isEdit = computed(() => props.row !== null)
const form = reactive({ nama: '', kontak: '', email: '', status: '1' })
const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const serverErrors = ref<Record<string, string>>({})

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({ galat: serverErrors, umum: formError, isian: () => ({ ...form }) })

watch(
  () => [props.open, props.row] as const,
  ([open, row]) => {
    if (!open) return
    submitted.value = false
    formError.value = ''
    serverErrors.value = {}
    form.nama = row?.nama ?? ''
    form.kontak = row && 'kontak' in row ? row.kontak : ''
    form.email = row && 'email' in row ? (row.email ?? '') : ''
    form.status = row?.status === 0 ? '0' : '1'
  },
  { immediate: true },
)

const isian = computed(() => {
  const status = Number(form.status) as StatusMaster
  return props.jenis === 'kategori' ? { nama: form.nama, status } : { nama: form.nama, kontak: form.kontak, email: form.email, status }
})

const galatKlien = computed<Record<string, string>>(() => {
  const r = (props.jenis === 'kategori' ? kategoriFormSchema : kontakFormSchema).safeParse(isian.value)
  if (r.success) return {}
  const e: Record<string, string> = {}
  for (const i of r.error.issues) e[String(i.path[0] ?? '')] ??= i.message
  return e
})

/** Nama kolom BE → field form. */
const PETA: Record<string, string> = { question_category: 'nama', name: 'nama', contact: 'kontak', email: 'email', status: 'status' }
const err = (f: string): string | undefined => serverErrors.value[f] ?? (submitted.value ? galatKlien.value[f] : undefined)

async function onSubmit(): Promise<void> {
  submitted.value = true
  formError.value = ''
  serverErrors.value = {}
  if (Object.keys(galatKlien.value).length > 0) return void fokusGalat()
  if (submitting.value) return
  submitting.value = true
  try {
    const id = props.row?.id ?? null
    if (props.jenis === 'kategori') {
      const f = { nama: form.nama, status: Number(form.status) as StatusMaster }
      if (id === null) await kategoriHaloService.tambah(f)
      else await kategoriHaloService.ubah(id, f)
    } else {
      const f = { nama: form.nama, kontak: form.kontak, email: form.email, status: Number(form.status) as StatusMaster }
      if (id === null) await kontakHaloService.tambah(f)
      else await kontakHaloService.ubah(id, f)
    }
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    serverErrors.value = galatPerKolom(e, (k) => PETA[k] ?? k)
    const pesan = isApiError(e) ? e.message : 'Terjadi kesalahan. Silakan coba lagi.'
    formError.value = Object.values(serverErrors.value).includes(pesan) ? '' : pesan
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="`${isEdit ? 'Edit' : 'Tambah'} ${JUDUL[jenis]}`"
    size="md"
    :tahan="submitting"
    :testid="`halo-${jenis}-dialog`"
    @update:open="emit('update:open', $event)"
  >
    <form :id="formId" :class="FORM_INLINE_CLASS" novalidate :data-testid="`halo-${jenis}-form`" @submit.prevent="onSubmit">
      <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert" :data-testid="`halo-${jenis}-form-galat`">{{ formError }}</p>
      <FormField
        v-model="form.nama"
        layout="inline"
        name="nama"
        :label="jenis === 'kategori' ? 'Nama Kategori' : 'Nama'"
        :placeholder="jenis === 'kategori' ? 'Masukkan nama kategori' : 'Masukkan nama kontak'"
        required
        :max-chars="jenis === 'kategori' ? BATAS_MASTER.namaKategori : BATAS_MASTER.namaKontak"
        :error="err('nama')"
      />
      <template v-if="jenis === 'kontak'">
        <FormField v-model="form.kontak" layout="inline" name="kontak" label="Nomor Kontak" placeholder="Masukkan nomor kontak" required :max-chars="BATAS_MASTER.nomorKontak" :error="err('kontak')" />
        <FormField v-model="form.email" layout="inline" name="email" label="Email" placeholder="Masukkan email" :max-chars="BATAS_MASTER.emailKontak" :error="err('email')" />
      </template>
      <div :class="BARIS_CLASS">
        <span class="mb-1 text-[0.8125rem] font-medium leading-5 text-v5-text sm:mb-0" aria-hidden="true">Status<span class="text-danger-strong"> *</span></span>
        <UiRadioGroup v-model="form.status" name="status" label="Status" label-hidden required :options="STATUS" />
      </div>
    </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="submitting" :data-testid="`halo-${jenis}-simpan`"><Save class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Menyimpan...' : 'Simpan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
