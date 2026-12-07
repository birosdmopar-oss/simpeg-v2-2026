<script setup lang="ts">
/**
 * Banner pesan inline (info / sukses / peringatan / bahaya) dengan tombol tutup opsional.
 * Dipakai untuk memberi tahu bahwa suatu aksi belum tersambung ke backend pada fase ini, dan untuk hasil simpan form.
 *
 * Reusable. `role="status"` (sopan) untuk info/sukses; `role="alert"` untuk peringatan/bahaya.
 *
 * CR-190: `appearance="v5"` (aditif) = V5 · Alert (spesifikasi §3.3): latar tint per tipe, radius 12, ikon 20, judul
 * opsional (`title`, Body/Medium warna *-strong) di atas isi slot. Tanpa `title`, isi slot memakai gaya judul supaya
 * pesan satu baris tetap menonjol. Aturan role sama dengan tampilan bawaan.
 */
import { CircleAlert, CircleCheck, Info, TriangleAlert, X } from 'lucide-vue-next'

withDefaults(
  defineProps<{
    tone?: 'info' | 'success' | 'warning' | 'danger'
    dismissible?: boolean
    appearance?: 'default' | 'v5'
    /** Judul Alert (opsional; berlaku untuk tampilan bawaan dan `v5`). */
    title?: string
  }>(),
  {
    tone: 'info',
    dismissible: false,
    appearance: 'default',
    title: '',
  },
)

defineEmits<{ dismiss: [] }>()

const TONES = {
  // CR-195: tampilan bawaan ikut V5 · Alert (tint *-subtle, ikon 20 warna status, teks *-strong); judul opsional.
  info: { box: 'bg-info-soft text-info-strong', icon: Info },
  success: { box: 'bg-success-soft text-success-strong', icon: CircleCheck },
  warning: { box: 'bg-warning-soft text-warning-strong', icon: TriangleAlert },
  danger: { box: 'bg-danger-soft text-danger-strong', icon: CircleAlert },
} as const

/** V5: latar `*-subtle`, ikon warna status, judul `*-strong` (kontras >= 4.5:1 di atas tint). */
const TONES_V5 = {
  info: { box: 'bg-v5-info-subtle', icon: 'text-v5-info', title: 'text-v5-info-strong' },
  success: { box: 'bg-v5-success-subtle', icon: 'text-v5-success', title: 'text-v5-success-strong' },
  warning: { box: 'bg-v5-warning-subtle', icon: 'text-v5-warning', title: 'text-v5-warning-strong' },
  danger: { box: 'bg-v5-error-subtle', icon: 'text-v5-error', title: 'text-v5-error-strong' },
} as const
</script>

<template>
  <div
    v-if="appearance === 'v5'"
    class="flex w-full items-start gap-3 rounded-v5-md border border-[rgb(15_23_41/0.06)] py-3 pl-4 pr-3"
    :class="TONES_V5[tone].box"
    :role="tone === 'warning' || tone === 'danger' ? 'alert' : 'status'"
    data-appearance="v5"
  >
    <component :is="TONES[tone].icon" class="h-5 w-5 shrink-0" :class="TONES_V5[tone].icon" aria-hidden="true" />
    <div class="min-w-0 flex-1">
      <p v-if="title" class="text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px]" :class="TONES_V5[tone].title">
        {{ title }}
      </p>
      <div
        :class="
          title
            ? 'mt-0.5 text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text'
            : ['text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px]', TONES_V5[tone].title]
        "
      >
        <slot />
      </div>
    </div>
    <button
      v-if="dismissible"
      type="button"
      class="-m-1 rounded-v5-sm p-1 text-v5-text-muted transition hover:text-v5-text focus-visible:ring-2 focus-visible:ring-v5-blue focus-visible:ring-offset-2 focus-visible:ring-offset-white focus-visible:outline-none"
      aria-label="Tutup pesan"
      @click="$emit('dismiss')"
    >
      <X class="h-4 w-4" aria-hidden="true" />
    </button>
  </div>

  <div
    v-else
    class="flex items-start gap-3 rounded-v5-md border border-[rgb(15_23_41/0.06)] py-3 pl-4 pr-3"
    :class="TONES[tone].box"
    :role="tone === 'warning' || tone === 'danger' ? 'alert' : 'status'"
  >
    <component :is="TONES[tone].icon" class="h-5 w-5 shrink-0" :class="TONES_V5[tone].icon" aria-hidden="true" />
    <div class="min-w-0 flex-1">
      <p v-if="title" class="text-[0.875rem] font-medium leading-[1.375rem]" :class="TONES_V5[tone].title">{{ title }}</p>
      <div
        :class="
          title
            ? 'mt-0.5 text-[0.8125rem] leading-5 tracking-[-0.05px] text-v5-text'
            : 'text-[0.875rem] font-medium leading-[1.375rem] tracking-[-0.1px]'
        "
      >
        <slot />
      </div>
    </div>
    <button
      v-if="dismissible"
      type="button"
      class="-m-1 rounded-v5-sm p-1 text-v5-text-muted transition hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
      aria-label="Tutup pesan"
      @click="$emit('dismiss')"
    >
      <X class="h-4 w-4" aria-hidden="true" />
    </button>
  </div>
</template>
