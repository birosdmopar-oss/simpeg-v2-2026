<script setup lang="ts">
/**
 * Stepper mendatar status layanan — kolom "Status Layanan" §4.1.4: lingkaran bercentang (selesai),
 * lingkaran cincin (sedang berjalan), lingkaran pudar (belum), dihubungkan garis.
 * Warna mengikuti jenis layanan pada mockup (biru/toska untuk proses normal, oranye untuk menunggu).
 *
 * Reusable.
 *
 * CR-245 (V5 Fase 4, Figma Flow 17 "Stepper Layanan" `2658:78252`): varian `chip` (aditif; bawaan `lingkaran` tidak
 * berubah). Tiap tahap = chip status berdot (selesai = hijau, aktif = kuning, belum = abu, ditolak = merah) dengan panah
 * chevron di antaranya. `size="besar"` (detail; lebar tahap 12,5rem, caption opsional `nama · waktu` di bawah chip) atau
 * `ringkas` (sel tabel Status Layanan; tanpa caption). Label & state dari server apa adanya (ADR-025); caption hanya
 * dari data yang dikirim (`nama`, `waktu`), FE tidak menyimpulkan (D-2). ARIA: `role="list"`/`listitem`,
 * `aria-current="step"` pada tahap aktif, status tahap dibacakan lewat teks sr-only.
 */
import { Check, ChevronRight } from 'lucide-vue-next'

import UiBadge from './UiBadge.vue'

export type Step = {
  label: string
  /** `rejected` hanya dipakai varian `chip` (tahap yang menolak); varian lingkaran memperlakukannya seperti `current`. */
  state: 'done' | 'current' | 'todo' | 'rejected'
  /** CR-245: caption varian chip Besar — nama pemroses / waktu, hanya bila dikirim server. */
  nama?: string | null
  waktu?: string | null
  /** CR-397: varian chip — tahap ini berwarna kuning walau `state` = `done` (keputusan menangguhkan). */
  nada?: 'warning'
}

withDefaults(
  defineProps<{
    steps: Step[]
    tone?: 'info' | 'primary' | 'warning'
    /** CR-245: `chip` = Stepper Layanan V5; bawaan `lingkaran` (tampilan lama). */
    variant?: 'lingkaran' | 'chip'
    size?: 'besar' | 'ringkas'
    /** Label aksesibel daftar tahap (varian chip). */
    ariaLabel?: string
  }>(),
  { tone: 'info', variant: 'lingkaran', size: 'besar', ariaLabel: 'Tahap layanan' },
)

const CHIP = { done: 'success', current: 'warning', todo: 'neutral', rejected: 'danger' } as const
const STATUS_SR = { done: 'selesai', current: 'sedang berjalan', todo: 'belum', rejected: 'ditolak' } as const

function caption(step: Step): string {
  return [step.nama, step.waktu].filter((v): v is string => typeof v === 'string' && v.trim() !== '').join(' · ')
}

const TONES = {
  // CR-195: teks status memakai *-strong / teks gelap agar >= 4,5:1.
  info: { done: 'bg-info-strong text-white', current: 'border-info text-info-strong', line: 'bg-info', faint: 'border-info/30' },
  primary: {
    done: 'bg-brand-tertiary text-white',
    current: 'border-brand-tertiary text-brand-tertiary',
    line: 'bg-brand-tertiary',
    faint: 'border-brand-tertiary/30',
  },
  warning: { done: 'bg-warning text-v5-text', current: 'border-warning text-warning-strong', line: 'bg-warning', faint: 'border-warning/30' },
} as const
</script>

<template>
  <ol
    v-if="variant === 'chip'"
    role="list"
    :aria-label="ariaLabel"
    class="flex items-start"
    :class="size === 'ringkas' ? 'flex-wrap gap-x-1 gap-y-1' : 'flex-wrap gap-y-3'"
    data-ui="stepper-chip"
    :data-size="size"
  >
    <li
      v-for="(step, index) in steps"
      :key="`${index}-${step.label}`"
      role="listitem"
      class="flex min-w-0 max-w-full items-start"
      :class="size === 'besar' && index < steps.length - 1 ? 'w-[12.5rem]' : ''"
      :aria-current="step.state === 'current' ? 'step' : undefined"
      :data-state="step.state"
    >
      <div class="flex min-w-0 flex-col items-start gap-1">
        <!-- CR-245 R1: label selalu boleh membungkus (juga Ringkas di sel tabel sempit), tidak pernah terpotong. -->
        <UiBadge :tone="step.nada ?? CHIP[step.state]" dot size="sm" wrap>
          {{ step.label }}<span class="sr-only">, {{ STATUS_SR[step.state] }}</span>
        </UiBadge>
        <span
          v-if="size === 'besar' && caption(step)"
          class="break-words text-[0.6875rem] leading-4"
          :class="step.state === 'rejected' ? 'text-danger-strong' : 'text-v5-text-muted'"
          data-ui="stepper-caption"
          >{{ caption(step) }}</span
        >
      </div>
      <ChevronRight
        v-if="index < steps.length - 1"
        class="mx-1 mt-[0.1875rem] h-3.5 w-3.5 shrink-0 text-v5-text-muted"
        :class="size === 'besar' ? 'ml-auto mr-3' : ''"
        aria-hidden="true"
      />
    </li>
  </ol>
  <ol v-else class="flex items-start">
    <li v-for="(step, index) in steps" :key="step.label" class="flex min-w-0 flex-1 items-start last:flex-none">
      <div class="flex w-24 flex-col items-center gap-1.5 text-center">
        <span
          class="flex h-6 w-6 items-center justify-center rounded-full border-2 transition"
          :class="[
            step.state === 'done'
              ? `border-transparent ${TONES[tone].done}`
              : (step.state === 'current' || step.state === 'rejected')
                ? `bg-white ${TONES[tone].current}`
                : `bg-white ${TONES[tone].faint} opacity-60`,
          ]"
        >
          <Check v-if="step.state === 'done'" class="h-3.5 w-3.5" stroke-width="3" aria-hidden="true" />
          <span v-else class="h-2 w-2 rounded-full" :class="step.state === 'current' || step.state === 'rejected' ? TONES[tone].line : 'bg-transparent'" />
        </span>
        <span class="text-caption leading-tight" :class="step.state === 'todo' ? 'text-slate-400' : 'text-slate-600'">
          {{ step.label }}
        </span>
      </div>

      <span
        v-if="index < steps.length - 1"
        class="mt-3 h-0.5 min-w-4 flex-1 rounded-full"
        :class="steps[index + 1].state === 'todo' ? 'bg-slate-200' : TONES[tone].line"
        aria-hidden="true"
      />
    </li>
  </ol>
</template>
