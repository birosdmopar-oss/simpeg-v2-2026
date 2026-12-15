<script setup lang="ts">
/**
 * Dialog Setujui/Tolak usulan atau riwayat (Modul B: proses riwayat, biodata B-04, Konket, LKH, Karpeg/Karis).
 * - `mode` = aksi yang dipilih dari menu ⋮ (item "Setujui" / "Tolak").
 * - Alasan (`reason_note`, kolom tinytext) WAJIB saat Tolak; opsional saat Setujui. Batas 255 byte.
 * - Slot `diff` untuk perbandingan data lama ↔ usulan (biodata B-04).
 * - Emit `confirm` dengan payload body `POST …/{id}/process`: `{ aksi, reason_note }`.
 * Dialog tidak menutup sendiri saat confirm: pemanggil menutup setelah request berhasil (pola ConfirmDialog).
 * `disabled` (aditif MAKE-011): tombol Setujui/Tolak nonaktif, mis. server menyatakan data tidak lagi bisa diproses.
 *
 * CR-232 (V5 Fase 3, Figma Flow 13 `2446:45963`/`2446:46199`/`2446:46453`): tampilan dialog V5 seperti `ConfirmDialog`
 * (CR-195) — lebar 440 (dengan slot `diff` dilebarkan agar tabel perbandingan terbaca), ikon dalam lingkaran (navy =
 * Setujui, merah = Tolak), judul + deskripsi rata tengah, dua tombol pill, overlay blur. Alasan memakai `UiTextarea` V5
 * (galat merah berikon; batas 255 byte tetap divalidasi, tanpa teks bantu penghitung — putusan Horii 08-12). API prop/emit dan
 * semua testid tidak berubah.
 *
 * CR-240 (aditif): `modeBisaGanti` menampilkan pilihan "Setujui | Tolak" (emit `update:mode`) untuk antrean terpadu, yang
 * punya satu tombol ikon "Proses" per baris; tanpa prop ini tampilan tidak berubah.
 * CR-245 (aditif): `reasonRequired` = alasan wajib untuk aksi apa pun (mis. proses atas nama, CR-246): label "Alasan"
 * tanpa "(opsional)", `aria-required`, kosong → galat validasi. Pesan galat kosong = `reasonRequiredMessage` (pemanggil
 * memberi pesan server, mis. "Alasan tindakan atas nama wajib diisi."); bawaan pesan Tolak yang sudah ada. Bawaan `false`.
 */
import { CircleAlert, CircleHelp } from 'lucide-vue-next'
import { DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { computed, ref, watch } from 'vue'

import { UiRadioGroup, UiSpinner, UiTextarea } from '@/shared/ui'

import type { ApprovalAksi, ApprovalPayload } from './approvalActions'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const REASON_MAX_BYTES = 255

const props = withDefaults(
  defineProps<{
    open: boolean
    mode: ApprovalAksi
    /** Nama data yang diproses, mis. "Riwayat Pendidikan S2 — Budi". */
    subject?: string
    description?: string
    loading?: boolean
    /** Galat dari server (mis. 409/422) untuk ditampilkan di dialog. */
    error?: string
    /** Konfirmasi dinonaktifkan (mis. `can_process` false). */
    disabled?: boolean
    /** CR-240 (aditif): pilihan "Setujui | Tolak" di dalam dialog (antrean terpadu: satu tombol ikon "Proses" per baris). */
    modeBisaGanti?: boolean
    /** CR-245: alasan wajib untuk semua aksi (bawaan hanya Tolak). */
    reasonRequired?: boolean
    /** CR-245: pesan galat alasan kosong saat `reasonRequired` (bawaan = pesan Tolak). */
    reasonRequiredMessage?: string
  }>(),
  { subject: '', description: '', loading: false, error: '', disabled: false, modeBisaGanti: false, reasonRequired: false, reasonRequiredMessage: '' },
)

const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [payload: ApprovalPayload]; 'update:mode': [value: ApprovalAksi] }>()

const OPSI_MODE = [
  { value: 'setujui', label: 'Setujui' },
  { value: 'tolak', label: 'Tolak' },
]

const reason = ref('')
const touched = ref(false)

// Setiap kali dialog dibuka, mulai dari alasan kosong. CR-240 R1: mengganti Setujui ↔ Tolak di dalam dialog
// (`modeBisaGanti`) mempertahankan alasan yang sudah diketik; hanya status "disentuh" yang dikembalikan supaya galat
// "wajib diisi" tidak muncul sebelum pengguna sempat mengetik.
watch(
  () => props.open,
  (open) => {
    if (open) {
      reason.value = ''
      touched.value = false
    }
  },
)
watch(
  () => props.mode,
  () => {
    touched.value = false
  },
)

const isTolak = computed(() => props.mode === 'tolak')
const title = computed(() => (isTolak.value ? 'Tolak' : 'Setujui') + (props.subject ? ` ${props.subject}` : ''))
const wajibAlasan = computed(() => isTolak.value || props.reasonRequired)
const confirmLabel = computed(() => (isTolak.value ? 'Tolak' : 'Setujui'))

const reasonError = computed(() => {
  const value = reason.value.trim()
  // CR-245 R1: saat `reasonRequired`, pesan pemanggil dipakai di semua mode (atas nama bisa Tolak juga).
  if (props.reasonRequired && value === '') return props.reasonRequiredMessage || 'Alasan penolakan wajib diisi.'
  if (isTolak.value && value === '') return 'Alasan penolakan wajib diisi.'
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
  emit('confirm', { aksi: props.mode, reason_note: reason.value.trim() })
}
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 max-h-[90vh] w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        :class="$slots.diff ? 'max-w-[36rem]' : 'max-w-[27.5rem]'"
        :data-mode="mode"
        data-testid="approval-dialog"
      >
        <span
          class="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-full"
          :class="isTolak ? 'bg-danger-soft text-danger' : 'bg-brand-secondary text-brand-primary'"
          aria-hidden="true"
          data-ui="approval-icon"
        >
          <CircleAlert v-if="isTolak" class="h-6 w-6" />
          <CircleHelp v-else class="h-6 w-6" />
        </span>
        <div class="text-center">
          <DialogTitle class="text-[1.25rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">{{ title }}</DialogTitle>
          <DialogDescription class="mt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary">
            {{ description || (isTolak ? 'Tuliskan alasan penolakan; alasan dikirim ke pengusul.' : 'Periksa data sebelum menyetujui.') }}
          </DialogDescription>
        </div>

        <div v-if="$slots.diff" class="mt-4 text-left" data-testid="approval-diff">
          <slot name="diff" />
        </div>

        <form novalidate class="mt-4 text-left" @submit.prevent="submit">
          <UiRadioGroup
            v-if="modeBisaGanti"
            :model-value="mode"
            label="Aksi"
            label-hidden
            appearance="pill"
            :options="OPSI_MODE"
            :disabled="loading"
            class="mb-4"
            data-testid="approval-mode"
            @update:model-value="(v) => emit('update:mode', v as ApprovalAksi)"
          />
          <UiTextarea
            v-model="reason"
            :label="wajibAlasan ? 'Alasan' : 'Alasan (opsional)'"
            :required="wajibAlasan"
            :aria-required="wajibAlasan"
            :error="shownError"
            :rows="3"
            testid="approval-reason"
            @blur="touched = true"
          />
          <p v-if="error" role="alert" class="mt-3 rounded-v5-md bg-danger-soft px-3 py-2 text-body2 text-danger-strong" data-testid="approval-error">
            {{ error }}
          </p>

          <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row">
            <button type="button" :class="[TOMBOL, 'bg-v5-disabled text-v5-text hover:bg-v5-secondary-hover']" :disabled="loading" @click="mintaTutup">
              Batal
            </button>
            <button
              type="submit"
              :class="[
                TOMBOL,
                isTolak
                  ? 'bg-danger text-white hover:bg-danger-strong active:bg-danger-strong'
                  : 'bg-brand-primary text-white shadow-v5-button hover:bg-brand-primary-hover active:bg-brand-primary-pressed',
              ]"
              :disabled="loading || disabled"
              :aria-busy="loading || undefined"
              data-testid="approval-confirm"
            >
              <UiSpinner v-if="loading" size="sm" tone="current" decorative />
              {{ confirmLabel }}
            </button>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
