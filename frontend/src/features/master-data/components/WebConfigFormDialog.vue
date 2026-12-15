<script setup lang="ts">
/**
 * Form ubah nilai Web Config (G-09, DBV-006/CR-030) — Radix Vue Dialog + Zod per tipe key (webConfigSchema). Input
 * mengikuti tipe katalog: teks satu baris, textarea (teks panjang/HTML/daftar email), angka sebagai teks (tanpa koersi
 * float). Error 422 backend dipetakan ke field; nilai kosong ditolak (kembali ke bawaan lewat aksi Hapus di tabel).
 */
import { computed, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import UiButton from '@/shared/ui/UiButton.vue'
import UiFormDialog from '@/shared/ui/UiFormDialog.vue'

import { webConfigSchema } from '../schemas/webConfig.schema'
import { webConfigService } from '../services/webConfig.service'
import { WEB_CONFIG_TYPE_LABELS, type WebConfigItem } from '../webConfig.types'
import { WEB_CONFIG_REMARK_MAX } from '../schemas/webConfig.schema'

const props = defineProps<{ open: boolean; item: WebConfigItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [item: WebConfigItem] }>()

const value = ref('')
const remark = ref('')
const errors = ref<{ config_value?: string; remark?: string }>({})
const formError = ref('')
const submitting = ref(false)
/** CR-199: tombol Simpan di footer UiFormDialog (di luar <form>) mengirim lewat atribut `form`. */
const formId = `web-config-form-${useId()}`

const multiline = computed(() => ['textarea', 'html', 'email_list', 'date_range_list'].includes(props.item?.type ?? ''))
const numeric = computed(() => ['integer', 'decimal', 'id_ref'].includes(props.item?.type ?? ''))
/** CR-212 R2: tipe text dibatasi keras `max_length` (bawaan 255, sama dengan webConfigValueError); tipe lain tidak. */
const batasNilai = computed(() => (props.item?.type === 'text' ? (props.item.constraints.max_length ?? 255) : undefined))

const hint = computed(() => {
  const item = props.item
  if (!item?.type) return ''
  const c = item.constraints
  const parts = [`Tipe: ${WEB_CONFIG_TYPE_LABELS[item.type]}.`]
  if (c.min !== undefined && c.max !== undefined) parts.push(`Rentang ${c.min}–${c.max}.`)
  if (c.scale !== undefined) parts.push(`Maksimal ${c.scale} digit desimal (pakai titik).`)
  if (c.max_length !== undefined) parts.push(`Maksimal ${c.max_length} karakter.`)
  if (c.ref) parts.push(`ID baris tabel ${c.ref}.`)
  if (item.type === 'html') parts.push('Tag di luar daftar aman dibuang saat disimpan.')
  if (item.default !== null && item.default !== '') parts.push(`Bawaan: ${item.default}.`)
  return parts.join(' ')
})

watch(
  () => [props.open, props.item] as const,
  ([open, item]) => {
    if (!open || !item) return
    value.value = item.config_value ?? item.default ?? ''
    remark.value = item.remark ?? ''
    errors.value = {}
    formError.value = ''
  },
  { immediate: true },
)

async function onSubmit(event: Event): Promise<void> {
  event.preventDefault()
  const item = props.item
  if (!item || submitting.value) return

  const parsed = webConfigSchema(item).safeParse({ config_value: value.value, remark: remark.value })
  if (!parsed.success) {
    const next: typeof errors.value = {}
    for (const issue of parsed.error.issues) {
      const field = issue.path[0] as 'config_value' | 'remark'
      next[field] ??= issue.message
    }
    errors.value = next
    return
  }

  submitting.value = true
  errors.value = {}
  formError.value = ''
  try {
    const saved = await webConfigService.save(item.config_name, { config_value: value.value, remark: remark.value.trim() })
    emit('saved', saved)
    emit('update:open', false)
  } catch (err) {
    if (isApiError(err) && err.errors) {
      errors.value = {
        config_value: err.errors.config_value?.[0],
        remark: err.errors.remark?.[0],
      }
    }
    formError.value = isApiError(err) ? err.message : 'Terjadi kesalahan. Silakan coba lagi.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="`Ubah ${item?.label ?? ''}`"
    :description="`${item?.config_name ?? ''} — ${item?.description ?? ''}`"
    :size="multiline ? 'lg' : 'md'"
    testid="web-config-form-dialog"
    @update:open="emit('update:open', $event)"
  >
        <form :id="formId" :class="FORM_INLINE_CLASS" novalidate data-testid="web-config-form" @submit="onSubmit">
          <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ formError }}</p>

          <FormField
            v-model="value"
            name="config_value"
            label="Nilai"
            :type="multiline ? 'textarea' : 'text'"
            :inputmode="numeric ? 'numeric' : undefined"
            :max-chars="batasNilai"
            required
            :hint="hint"
            :layout="multiline ? 'stacked' : 'inline'"
            :error="errors.config_value"
          />

          <FormField v-model="remark" name="remark" label="Keterangan" :max-chars="WEB_CONFIG_REMARK_MAX" hint="Opsional, maksimal 255 karakter." :layout="multiline ? 'stacked' : 'inline'" :error="errors.remark" />

        </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" data-testid="web-config-form-cancel" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :loading="submitting" :disabled="submitting" data-testid="web-config-form-submit">
        {{ submitting ? 'Menyimpan...' : 'Simpan' }}
      </UiButton>
    </template>
  </UiFormDialog>
</template>
