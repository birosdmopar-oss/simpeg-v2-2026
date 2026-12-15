<script setup lang="ts">
/**
 * Dialog "Tangguhkan" cuti tahunan — pembungkus Modul C di samping `ApprovalDialog` (yang hanya Setujui/Tolak dan
 * tidak diubah, PRD §6.11.5). Alasan opsional kecuali `alasanWajib` (mis. proses atas nama), batas 255 byte.
 * Emit `confirm` = body `POST cuti/{id}/process`: `{ aksi: 'tangguhkan', reason_note }`. Pemanggil menutup dialog
 * setelah request berhasil (pola ApprovalDialog/ConfirmDialog).
 *
 * CR-249 (V5 Fase 4, Figma C-06 `2704:16396`): tampilan mengikuti `ApprovalDialog` V5 — lebar 440, ikon peringatan
 * oranye dalam lingkaran, judul rata tengah, `UiTextarea` V5, dua tombol pill, overlay blur, tanpa tombol X (Esc dan
 * Batal menutup). Tanpa kalimat tentang saldo (putusan K-1). `description` (aditif) dipakai untuk keterangan proses atas
 * nama; kosong = tanpa deskripsi. Prop/emit lama dan semua testid tidak berubah.
 */
import { TriangleAlert } from 'lucide-vue-next'
import { DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { computed, ref, watch } from 'vue'

import { UiSpinner, UiTextarea } from '@/shared/ui'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const REASON_MAX_BYTES = 255

const props = withDefaults(
  defineProps<{
    open: boolean
    subject?: string
    description?: string
    alasanWajib?: boolean
    loading?: boolean
    error?: string
    disabled?: boolean
  }>(),
  { subject: '', description: '', alasanWajib: false, loading: false, error: '', disabled: false },
)

const emit = defineEmits<{
  'update:open': [value: boolean]
  confirm: [payload: { aksi: 'tangguhkan'; reason_note: string }]
}>()

const reason = ref('')
const touched = ref(false)

watch(
  () => props.open,
  (open) => {
    if (open) {
      reason.value = ''
      touched.value = false
    }
  },
)

const reasonError = computed(() => {
  const value = reason.value.trim()
  if (props.alasanWajib && value === '') return 'Alasan penangguhan wajib diisi.'
  if (new TextEncoder().encode(value).length > REASON_MAX_BYTES) {
    return `Alasan terlalu panjang (maksimal ${REASON_MAX_BYTES} byte; huruf khusus dihitung lebih dari satu).`
  }
  return ''
})
const shownError = computed(() => (touched.value ? reasonError.value : ''))

const TOMBOL =
  'inline-flex h-[2.375rem] w-full min-w-0 shrink-0 items-center justify-center gap-2 rounded-full px-5 sm:w-auto sm:flex-1 text-[0.875rem] font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60'

function submit(): void {
  touched.value = true
  if (reasonError.value || props.loading || props.disabled) return
  emit('confirm', { aksi: 'tangguhkan', reason_note: reason.value.trim() })
}
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="loading" :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        v-bind="description ? {} : { 'aria-describedby': undefined }"
        class="fixed left-1/2 top-1/2 z-50 max-h-[90vh] w-[calc(100%-2rem)] max-w-[27.5rem] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        data-mode="tangguhkan"
        data-testid="tangguhkan-dialog"
      >
        <span class="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-full bg-warning-soft text-brand-accent" aria-hidden="true" data-ui="tangguhkan-icon">
          <TriangleAlert class="h-6 w-6" />
        </span>
        <div class="text-center">
          <DialogTitle class="text-[1.25rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">Tangguhkan{{ subject ? ` ${subject}` : '' }}</DialogTitle>
          <DialogDescription v-if="description" class="mt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary" data-testid="tangguhkan-deskripsi">
            {{ description }}
          </DialogDescription>
        </div>

        <form novalidate class="mt-4 text-left" @submit.prevent="submit">
          <UiTextarea
            v-model="reason"
            :label="alasanWajib ? 'Alasan' : 'Alasan (opsional)'"
            :required="alasanWajib"
            :aria-required="alasanWajib"
            :error="shownError"
            :rows="3"
            testid="tangguhkan-reason"
            @blur="touched = true"
          />
          <p v-if="error" role="alert" class="mt-3 rounded-v5-md bg-danger-soft px-3 py-2 text-body2 text-danger-strong" data-testid="tangguhkan-error">
            {{ error }}
          </p>

          <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row">
            <button type="button" :class="[TOMBOL, 'bg-v5-disabled text-v5-text hover:bg-v5-secondary-hover']" :disabled="loading" @click="mintaTutup">
              Batal
            </button>
            <button
              type="submit"
              :class="[TOMBOL, 'bg-brand-primary text-white shadow-v5-button hover:bg-brand-primary-hover active:bg-brand-primary-pressed']"
              :disabled="loading || disabled"
              :aria-busy="loading || undefined"
              data-testid="tangguhkan-confirm"
            >
              <UiSpinner v-if="loading" size="sm" tone="current" decorative />
              Tangguhkan
            </button>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
