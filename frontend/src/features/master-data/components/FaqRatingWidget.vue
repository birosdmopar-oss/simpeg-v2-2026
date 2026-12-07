<script setup lang="ts">
/**
 * G-10 — widget rating artikel FAQ (DBV-002/CR-003 §6, alur legacy detail.php:119-171).
 * Tampil hanya bila `rating.can_rate` (role 2/6/7 yang belum menilai); bila sudah menilai → ucapan terima kasih
 * tanpa tombol. Membantu = rate 1; Kurang Membantu = pilih alasan (4 teks baku legacy / "Lainnya" + teks bebas)
 * lalu kirim rate 2. Rating tidak bisa diubah/dihapus; hak menilai ditegakkan backend.
 *
 * CR-199 (V5): tetap Membantu / Kurang Membantu (bukan rating bintang Figma). Tombol pill + ikon, kartu bertint
 * brand-secondary, tombol Kirim/Batal UiButton, pesan terima kasih bernada sukses V5. Teks dan alur tetap main
 * (ucapan terima kasih tetap inline karena menggantikan tombol, bukan toast).
 */
import { CircleCheck, ThumbsDown, ThumbsUp } from 'lucide-vue-next'
import { computed, ref, useId } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiButton, UiRadioGroup, type RadioOption } from '@/shared/ui'

import { FAQ_RATE_REASONS, FAQ_REASON_OTHER, faqReasonSchema } from '../schemas/faq.schema'
import { faqService } from '../services/faq.service'
import type { FaqRate, FaqRating } from '../types'
import { vBatasKarakter } from '@/shared/ui/batasKarakter'

const props = defineProps<{ articleId: string; rating: FaqRating }>()
const emit = defineEmits<{ rated: [rate: FaqRate] }>()

const THANKS = 'Terima kasih atas penilaian Anda.'

type Step = 'ask' | 'reason' | 'done'

const step = ref<Step>(props.rating.rated ? 'done' : 'ask')
const visible = computed(() => props.rating.rated || props.rating.can_rate || step.value === 'done')
const doneMessage = ref(THANKS)

const choice = ref('')
const other = ref('')
const fieldErrors = ref<{ choice?: string; other?: string }>({})
const serverError = ref('')
const submitting = ref(false)

const radioName = `faq-rate-reason-${useId()}`

/** Alasan + "Lainnya" sebagai UiRadioGroup custom (AGENTS.md bagian 3); testid input lama dipertahankan. */
const reasonOptions: RadioOption[] = [
  ...FAQ_RATE_REASONS.map((reason) => ({ value: reason, label: reason })),
  { value: FAQ_REASON_OTHER, label: 'Lainnya', testid: 'faq-reason-other-radio' },
]

async function send(rate: FaqRate, reason?: string): Promise<void> {
  submitting.value = true
  serverError.value = ''
  try {
    const result = await faqService.rate(props.articleId, rate === 2 ? { rate, reason } : { rate })
    doneMessage.value = THANKS
    step.value = 'done'
    emit('rated', result.rate)
  } catch (err) {
    if (isApiError(err) && err.status === 422 && err.errors?.rate?.[0]) {
      // Nilai rate yang dikirim selalu 1/2, sehingga 422 pada `rate` berarti artikel sudah dinilai (mis. dari tab lain).
      doneMessage.value = err.errors.rate[0]
      step.value = 'done'
    } else if (isApiError(err)) {
      serverError.value = err.errors?.reason?.[0] ?? err.message
    } else {
      serverError.value = 'Penilaian gagal dikirim. Silakan coba lagi.'
    }
  } finally {
    submitting.value = false
  }
}

function openReason(): void {
  serverError.value = ''
  step.value = 'reason'
}

function cancelReason(): void {
  choice.value = ''
  other.value = ''
  fieldErrors.value = {}
  serverError.value = ''
  step.value = 'ask'
}

async function submitReason(): Promise<void> {
  const parsed = faqReasonSchema.safeParse({ choice: choice.value, other: other.value })
  if (!parsed.success) {
    const errors: { choice?: string; other?: string } = {}
    for (const issue of parsed.error.issues) {
      const key = issue.path[0] === 'other' ? 'other' : 'choice'
      errors[key] ??= issue.message
    }
    fieldErrors.value = errors
    return
  }
  fieldErrors.value = {}
  await send(2, parsed.data)
}
/**
 * CR-212 R2: batas keras alasan lainnya 255 code point (sebelumnya `maxlength="255"` native UTF-16). Catatan: BE
 * (`FaqService`) membatasi 255 BYTE, jadi teks multibyte yang lolos di sini tetap bisa ditolak BE (pesan BE tampil).
 */
const FAQ_ALASAN_MAKS = 255
</script>

<template>
  <section v-if="visible" class="rounded-v5-lg border border-v5-border-subtle bg-brand-secondary/60 p-4" aria-live="polite" data-testid="faq-rating">
    <p v-if="step === 'done'" class="flex items-center gap-2 text-[0.875rem] font-medium text-success-strong" data-testid="faq-rating-done">
      <CircleCheck class="h-5 w-5 shrink-0" aria-hidden="true" /> {{ doneMessage }}
    </p>

    <div v-else-if="step === 'ask'">
      <p class="text-[0.875rem] font-medium text-v5-text">Apakah artikel ini membantu?</p>
      <p class="text-[0.8125rem] text-v5-text-secondary">Penilaian Anda membantu kami meningkatkan kualitas artikel ini.</p>
      <div class="mt-3 flex flex-wrap gap-2">
        <button
          type="button"
          class="inline-flex h-[2.375rem] items-center gap-1.5 rounded-full border border-success/40 bg-white px-4 text-[0.875rem] font-medium text-success-strong transition hover:bg-success-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="submitting"
          data-testid="faq-rate-yes"
          @click="send(1)"
        >
          <ThumbsUp class="h-4 w-4" aria-hidden="true" /> Membantu
        </button>
        <button
          type="button"
          class="inline-flex h-[2.375rem] items-center gap-1.5 rounded-full border border-v5-border bg-white px-4 text-[0.875rem] font-medium text-v5-text transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="submitting"
          data-testid="faq-rate-no"
          @click="openReason"
        >
          <ThumbsDown class="h-4 w-4" aria-hidden="true" /> Kurang Membantu
        </button>
      </div>
    </div>

    <form v-else class="space-y-3" novalidate data-testid="faq-reason-form" @submit.prevent="submitReason">
      <div class="space-y-2" :aria-describedby="fieldErrors.choice ? `${radioName}-error` : undefined">
        <UiRadioGroup
          v-model="choice"
          :name="radioName"
          label="Apa yang kurang dari artikel ini?"
          :options="reasonOptions"
          direction="column"
          :state="fieldErrors.choice ? 'error' : 'default'"
        />
        <div v-if="choice === FAQ_REASON_OTHER" class="pl-7">
          <input
            v-model="other"
            v-batas-karakter="FAQ_ALASAN_MAKS"
            type="text"
            placeholder="Tuliskan alasan Anda"
            aria-label="Alasan lainnya"
            class="block h-[2.375rem] w-full rounded-v5-md border px-3 text-[0.875rem] text-v5-text outline-none transition focus:border-brand-tertiary focus:ring-2 focus:ring-brand-tertiary focus:ring-offset-2"
            :class="fieldErrors.other ? 'border-danger bg-danger-soft' : 'border-v5-border bg-white'"
            :aria-invalid="Boolean(fieldErrors.other)"
            :aria-describedby="fieldErrors.other ? `${radioName}-other-error` : undefined"
            data-testid="faq-reason-other"
          />
          <p v-if="fieldErrors.other" :id="`${radioName}-other-error`" class="mt-1 text-[0.75rem] text-danger-strong" role="alert">{{ fieldErrors.other }}</p>
        </div>
        <p v-if="fieldErrors.choice" :id="`${radioName}-error`" class="text-[0.75rem] text-danger-strong" role="alert">{{ fieldErrors.choice }}</p>
      </div>
      <div class="flex gap-2">
        <UiButton type="submit" :loading="submitting" :disabled="submitting" data-testid="faq-reason-submit">
          {{ submitting ? 'Mengirim...' : 'Kirim' }}
        </UiButton>
        <UiButton variant="secondary" :disabled="submitting" @click="cancelReason">Batal</UiButton>
      </div>
    </form>

    <p v-if="serverError" class="mt-3 rounded-v5-md bg-danger-soft px-3 py-2 text-[0.8125rem] text-danger-strong" role="alert" data-testid="faq-rating-error">
      {{ serverError }}
    </p>
  </section>
</template>
