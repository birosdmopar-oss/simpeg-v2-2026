<script setup lang="ts">
/**
 * Form tambah/ubah kategori atau tag chatbot (PRD Fase 8 v1.1 §7.10.4, `dev:V/form_kategori.php:41-50`): judul wajib; kategori
 * punya "Bubble Vanya" Ya/Tidak; status 1/2 hanya saat ubah (status awal 1). Keunikan judul ditegakkan BE (422, F8-40).
 * CR-371: dialog V5 (`UiFormDialog`, label kiri).
 */
import { Save } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFormDialog, UiRadioGroup } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { BARIS_FORM_CLASS } from '../../../tampilan'
import { kategoriChatbotService, tagChatbotService } from '../../services/chatbot.service'
import type { KategoriRow, StatusUbah, TagRow } from '../../types'

export type JenisMasterChatbot = 'kategori' | 'tag'

const props = defineProps<{ open: boolean; jenis: JenisMasterChatbot; row: KategoriRow | TagRow | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const NAMA = { kategori: 'Kategori', tag: 'Tag' } as const
const MAKS = { kategori: 150, tag: 100 } as const
const YA_TIDAK = [
  { value: '0', label: 'Tidak' },
  { value: '1', label: 'Ya' },
]
const STATUS = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
]

const isEdit = computed(() => props.row !== null)
const formId = `${useId()}-form`
const form = reactive({ judul: '', bubble: '0', status: '1' })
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
    form.judul = row?.judul ?? ''
    form.bubble = row && 'tampil_bubble' in row && row.tampil_bubble ? '1' : '0'
    form.status = row?.status === 2 ? '2' : '1'
  },
  { immediate: true },
)

const errors = computed(() => {
  const e: Record<string, string> = {}
  const judul = form.judul.trim()
  if (judul === '') e.judul = `Judul ${props.jenis} tidak boleh kosong!`
  else if ([...judul].length > MAKS[props.jenis]) e.judul = `Judul ${props.jenis} maksimal ${MAKS[props.jenis]} karakter.`
  return e
})

function err(f: string): string | undefined {
  return serverErrors.value[f] ?? (submitted.value ? errors.value[f] : undefined)
}

async function onSubmit(): Promise<void> {
  submitted.value = true
  formError.value = ''
  serverErrors.value = {}
  if (Object.keys(errors.value).length > 0) return void fokusGalat()
  if (submitting.value) return
  submitting.value = true
  const id = props.row?.id ?? null
  const status = Number(form.status) as StatusUbah
  try {
    if (props.jenis === 'kategori') await kategoriChatbotService.simpan(id, { judul: form.judul, tampil_bubble: form.bubble === '1', status })
    else await tagChatbotService.simpan(id, { judul: form.judul, status })
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    serverErrors.value = galatPerKolom(e, (f) => (f === 'judul_kategori' || f === 'judul_tag' ? 'judul' : f))
    formError.value = isApiError(e) ? e.message : 'Terjadi kesalahan. Silakan coba lagi.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="`${isEdit ? 'Edit' : 'Tambah'} ${NAMA[jenis]}`"
    :description="jenis === 'kategori' ? 'Kategori mengelompokkan QnA Vanya.' : 'Tag membantu Vanya mencocokkan pertanyaan.'"
    size="md"
    :tahan="submitting"
    :testid="`chatbot-${jenis}-dialog`"
    @update:open="emit('update:open', $event)"
  >
    <form :id="formId" :class="FORM_INLINE_CLASS" novalidate :data-testid="`chatbot-${jenis}-form`" @submit.prevent="onSubmit">
      <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ formError }}</p>
      <FormField v-model="form.judul" layout="inline" name="judul" :label="NAMA[jenis]" :placeholder="`Masukkan judul ${jenis}`" required :max-chars="MAKS[jenis]" :error="err('judul')" />
      <div v-if="jenis === 'kategori'" :class="BARIS_FORM_CLASS" data-testid="chatbot-kategori-bubble">
        <span class="mb-1 text-[0.8125rem] font-medium leading-5 text-v5-text sm:mb-0" aria-hidden="true">Bubble Vanya</span>
        <div>
          <UiRadioGroup v-model="form.bubble" name="tampil_bubble" label="Bubble Vanya" label-hidden :options="YA_TIDAK" />
          <p class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted">Jika "Ya", kategori ini tampil sebagai bubble topik di chat Vanya (mis. Cuti, SIMPEG, Kinerja, MT).</p>
          <p v-if="err('tampil_bubble')" class="mt-1 text-body2 text-danger" role="alert">{{ err('tampil_bubble') }}</p>
        </div>
      </div>
      <div v-if="isEdit" :class="BARIS_FORM_CLASS" :data-testid="`chatbot-${jenis}-status`">
        <span class="mb-1 text-[0.8125rem] font-medium leading-5 text-v5-text sm:mb-0" aria-hidden="true">Status</span>
        <div>
          <UiRadioGroup v-model="form.status" name="status" label="Status" label-hidden :options="STATUS" />
          <p v-if="err('status')" class="mt-1 text-body2 text-danger" role="alert">{{ err('status') }}</p>
        </div>
      </div>
    </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="submitting"><Save class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Menyimpan...' : 'Simpan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
