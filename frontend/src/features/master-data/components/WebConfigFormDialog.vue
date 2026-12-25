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
import { useGalatForm } from '@/shared/composables/useGalatForm'
import UiButton from '@/shared/ui/UiButton.vue'
import UiFormDialog from '@/shared/ui/UiFormDialog.vue'
import UiSelect from '@/shared/ui/UiSelect.vue'

import { webConfigSchema } from '../schemas/webConfig.schema'
import { masterService } from '../services/master.service'
import { webConfigService } from '../services/webConfig.service'
import { WEB_CONFIG_TYPE_LABELS, type WebConfigItem } from '../webConfig.types'
import type { MasterOption } from '../types'
import { WEB_CONFIG_REMARK_MAX } from '../schemas/webConfig.schema'

const props = defineProps<{ open: boolean; item: WebConfigItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [item: WebConfigItem] }>()

const value = ref('')
const remark = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref('')
const submitting = ref(false)
useGalatForm({ galat: errors, umum: formError, isian: () => ({ config_value: value.value, remark: remark.value }) })
/** CR-199: tombol Simpan di footer UiFormDialog (di luar <form>) mengirim lewat atribut `form`. */
const formId = `web-config-form-${useId()}`

const multiline = computed(() => ['textarea', 'html', 'email_list', 'date_range_list'].includes(props.item?.type ?? ''))
const numeric = computed(() => ['integer', 'decimal'].includes(props.item?.type ?? ''))
/** CR-212 R2: tipe text dibatasi keras `max_length` (bawaan 255, sama dengan webConfigValueError); tipe lain tidak. */
const batasNilai = computed(() => (props.item?.type === 'text' ? (props.item.constraints.max_length ?? 255) : undefined))

/** CR-365: key id_ref dipilih lewat nama unit/satker/jabatan aktif, bukan mengetik ID. */
const rujukan = computed(() => (props.item?.type === 'id_ref' ? (props.item.constraints.ref ?? '') : ''))
const pilihanRujukan = ref<MasterOption[]>([])
const memuatRujukan = ref(false)
const rujukanGagal = ref(false)
let tokenRujukan = 0

const opsiRujukan = computed(() => {
  const opsi = pilihanRujukan.value.map((o) => ({ value: o.id, label: `${o.nama} (${o.id})` }))
  const kini = value.value
  if (kini !== '' && !opsi.some((o) => o.value === kini)) {
    opsi.unshift({ value: kini, label: memuatRujukan.value || rujukanGagal.value ? `ID ${kini}` : `ID ${kini} — tidak aktif atau tidak ditemukan` })
  }
  return opsi
})

async function muatRujukan(): Promise<void> {
  const token = ++tokenRujukan
  pilihanRujukan.value = []
  rujukanGagal.value = false
  memuatRujukan.value = false
  if (!rujukan.value) return
  memuatRujukan.value = true
  try {
    const opsi = await masterService.options(rujukan.value)
    if (token === tokenRujukan) pilihanRujukan.value = opsi
  } catch (err) {
    if (token !== tokenRujukan) return
    rujukanGagal.value = true
    formError.value = `Gagal memuat pilihan. ${isApiError(err) ? err.message : ''}`.trim()
  } finally {
    if (token === tokenRujukan) memuatRujukan.value = false
  }
}

const hint = computed(() => {
  const item = props.item
  if (!item?.type) return ''
  const c = item.constraints
  const parts = [`Tipe: ${WEB_CONFIG_TYPE_LABELS[item.type]}.`]
  if (c.min !== undefined && c.max !== undefined) parts.push(`Rentang ${c.min}–${c.max}.`)
  if (c.scale !== undefined) parts.push(`Maksimal ${c.scale} digit desimal (pakai titik).`)
  if (c.max_length !== undefined) parts.push(`Maksimal ${c.max_length} karakter.`)
  if (c.ref) parts.push(`Hanya ${c.ref} aktif.`)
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
    void muatRujukan()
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
      errors.value = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0]]))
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

          <UiSelect
            v-if="rujukan"
            v-model="value"
            name="config_value"
            label="Nilai"
            searchable
            required
            layout="inline"
            :options="opsiRujukan"
            :placeholder="memuatRujukan ? 'Memuat...' : `Pilih ${rujukan}`"
            :disabled="memuatRujukan"
            :state="errors.config_value ? 'error' : 'default'"
            :help-text="errors.config_value || hint"
          />
          <FormField
            v-else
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
